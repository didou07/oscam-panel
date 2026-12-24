<?php
declare(strict_types=1);

/** Keeps a free duckdns.org name pointing at this server's public IP. */
final class DuckDns
{
    private const INTERVAL = 300;

    public function __construct(private Panel $panel)
    {
    }

    public function get(string $key): string
    {
        $value = $this->panel->db->value('SELECT value FROM settings WHERE key=?', ['duck_' . $key]);
        return $value === false ? '' : (string) $value;
    }

    /** An empty name turns DuckDNS off; an empty token keeps the saved one. */
    public function save(string $name, string $token): void
    {
        $name = preg_replace('/\.duckdns\.org$/', '', strtolower(trim($name)));
        $token = strtolower(trim($token));
        if ($name === '') {
            $this->panel->db->run("DELETE FROM settings WHERE key LIKE 'duck\\_%' ESCAPE '\\'");
            return;
        }
        if (!preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/D', $name)) {
            throw new UserError('Enter a valid DuckDNS name');
        }
        if ($token !== '' && !preg_match('/^[a-f0-9-]{36}$/D', $token)) {
            throw new UserError('The DuckDNS token is not valid');
        }
        if ($token === '' && $this->get('token') === '') {
            throw new UserError('Enter your DuckDNS token');
        }
        $this->set('name', $name);
        if ($token !== '') {
            $this->set('token', $this->panel->sec->encrypt($token, 'duckdns'));
        }
        $this->update(true);
    }

    /** Called every minute by cron; contacts DuckDNS at most once per interval. */
    public function update(bool $force = false): void
    {
        $name = $this->get('name');
        if ($name === '' || (!$force && time() - (int) $this->get('at') < self::INTERVAL)) {
            return;
        }
        $token = $this->panel->sec->decrypt($this->get('token'), 'duckdns');
        $ch = curl_init('https://www.duckdns.org/update?' . http_build_query(['domains' => $name, 'token' => $token, 'ip' => '']));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5]);
        $reply = curl_exec($ch);
        $this->set('at', (string) time());
        $this->set('result', match (true) {
            $reply === false => 'DuckDNS is unreachable',
            trim($reply) === 'OK' => 'OK',
            default => 'DuckDNS refused: check the name and token',
        });
    }

    private function set(string $key, string $value): void
    {
        $this->panel->db->run('REPLACE INTO settings(key,value) VALUES(?,?)', ['duck_' . $key, $value]);
    }
}
