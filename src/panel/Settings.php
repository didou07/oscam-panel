<?php
declare(strict_types=1);

/** Panel settings. */
trait PanelSettings
{
    public function setting(string $key): int
    {
        $value = $this->db->value('SELECT value FROM settings WHERE key=?', [$key]);
        return $value === false ? self::SETTINGS[$key][3] : (int) $value;
    }

    /** Off means the panel never asks GitHub for releases. */
    public function updatesOn(): bool
    {
        return $this->db->value("SELECT value FROM settings WHERE key='update_check'") !== '0';
    }

    public function saveSettings(array $input): void
    {
        $clean = [];
        foreach (self::SETTINGS as $key => [$label, $min, $max, $default]) {
            $clean[$key] = V::int((string) ($input[$key] ?? $default), $min, $max, $label);
        }
        if ($clean['purge_audit_days'] > 0 && $clean['purge_audit_days'] < 30) {
            throw new UserError('Audit rows are kept at least 30 days');
        }
        if (isset($input['url'])) {
            $url = trim((string) $input['url']);
            if (!preg_match('~^https?://[^\s]+$~i', $url)) {
                throw new UserError('OSCam URL must start with http:// or https://');
            }
            if (!in_array($input['timezone'] ?? '', DateTimeZone::listIdentifiers(), true)) {
                throw new UserError('Unknown time zone');
            }
            $currency = (string) ($input['currency'] ?? 'DZD');
            if (!isset((require dirname(__DIR__) . '/currencies.php')[$currency])) {
                throw new UserError('Unknown currency');
            }
            $clean += ['cfg_url' => $url, 'cfg_username' => trim((string) $input['username']), 'cfg_timezone' => $input['timezone'], 'cfg_currency' => $currency];
            if (($input['password'] ?? '') !== '') {
                $clean['cfg_password'] = $this->sec->encrypt((string) $input['password'], 'oscam');
            }
        }
        foreach ($clean as $key => $value) {
            $this->db->run('REPLACE INTO settings(key,value) VALUES(?,?)', [$key, $value]);
        }
    }
}
