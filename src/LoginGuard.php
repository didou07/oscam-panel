<?php
declare(strict_types=1);

/** Counts wrong sign-ins per address and blocks the address, never the account. */
final class LoginGuard
{
    private const FOREVER = 4102444800;

    public function __construct(private Panel $p)
    {
    }

    /** Failure key: known browsers are counted apart from others on the same IP. */
    public function key(?array $user, string $ip): string
    {
        $parts = $user ? explode('.', (string) ($_COOKIE['device_' . $user['id']] ?? '')) : [];
        if (count($parts) === 2 && hash_equals($this->sign($user, $parts[0]), $parts[1])) {
            return 'device ' . substr($parts[0], 0, 8) . ' (' . $user['username'] . ')';
        }
        return $ip;
    }

    /** Called after a successful sign-in. Changing the password forgets all devices. */
    public function remember(array $user): void
    {
        $id = bin2hex(random_bytes(16));
        setcookie('device_' . $user['id'], $id . '.' . $this->sign($user, $id), [
            'expires' => time() + 180 * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
            'secure' => (bool) ($this->p->cfg['security']['secure_cookies'] ?? true),
        ]);
    }

    private function sign(array $user, string $id): string
    {
        return hash_hmac('sha256', "device|{$user['id']}|{$user['session_rev']}|$id", (string) base64_decode($this->p->cfg['app_key']));
    }

    public function blocked(string $ip): bool
    {
        return (int) $this->p->db->value('SELECT blocked_until FROM ip_fails WHERE ip=?', [$ip]) > time();
    }

    /** Records a failure and returns how many attempts are left. */
    public function fail(string $ip): int
    {
        $limit = $this->p->setting('ban_after');
        $minutes = $this->p->setting('ban_minutes');
        return $this->p->db->tx(function () use ($ip, $limit, $minutes): int {
            // failures older than a day are forgotten
            $this->p->db->run('DELETE FROM ip_fails WHERE ip=? AND last_at<? AND blocked_until<?', [$ip, time() - 86400, time()]);
            $this->p->db->run('INSERT INTO ip_fails(ip,fails,last_at) VALUES(?,1,?)
                ON CONFLICT(ip) DO UPDATE SET fails=fails+1, last_at=excluded.last_at', [$ip, time()]);
            $fails = (int) $this->p->db->value('SELECT fails FROM ip_fails WHERE ip=?', [$ip]);
            if ($fails >= $limit) {
                $this->p->db->run('UPDATE ip_fails SET blocked_until=? WHERE ip=?', [$minutes ? time() + $minutes * 60 : self::FOREVER, $ip]);
            }
            return max(0, $limit - $fails);
        });
    }

    public function clear(string $ip): void
    {
        $this->p->db->run('DELETE FROM ip_fails WHERE ip=?', [$ip]);
    }

    public function list(): array
    {
        return $this->p->db->all('SELECT rowid AS id, * FROM ip_fails WHERE blocked_until>? ORDER BY last_at DESC', [time()]);
    }
}
