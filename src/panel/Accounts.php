<?php
declare(strict_types=1);

/** Staff accounts (admin and sellers) and what each may do. */
trait PanelAccounts
{
    /** The wilaya field follows the account's permission. */
    public function showsWilaya(array $user): bool
    {
        return self::can($user, 'wilaya');
    }

    /** CCcam address saved for one account; empty when none. */
    public function cccamOf(int $id): array
    {
        $v = $this->db->value('SELECT value FROM settings WHERE key=?', ["cccam_$id"]);
        return ($v === false ? [] : (array) json_decode((string) $v, true)) + ['name' => '', 'host' => '', 'port' => ''];
    }

    /** What a client card shows: the seller's own, else the admin's, else an old server row. */
    public function cccamFor(int $owner): ?array
    {
        $admin = (int) $this->db->value("SELECT id FROM users WHERE role='admin' ORDER BY id LIMIT 1");
        foreach ([$owner, $admin] as $id) {
            $info = $this->cccamOf($id);
            if ($info['host'] !== '') {
                return $info;
            }
        }
        return $this->db->one('SELECT name,host,port FROM servers ORDER BY id LIMIT 1');
    }

    public function saveCccam(int $id, array $in): void
    {
        $name = mb_substr(trim((string) ($in['cccam_name'] ?? '')), 0, 40);
        $host = trim((string) ($in['cccam_host'] ?? ''));
        $port = trim((string) ($in['cccam_port'] ?? ''));
        if ($host === '' && $port === '') {
            $this->db->run('DELETE FROM settings WHERE key=?', ["cccam_$id"]);
            return;
        }
        if (!preg_match('/^[A-Za-z0-9.:-]{1,253}$/D', $host)) {
            throw new UserError(t('Check the host'));
        }
        $info = ['name' => $name, 'host' => $host, 'port' => V::int($port, 1, 65535, 'Port')];
        $this->db->run('REPLACE INTO settings(key,value) VALUES(?,?)', ["cccam_$id", json_encode($info)]);
    }

    public static function can(array $user, string $perm): bool
    {
        if ($perm === 'password' || $perm === 'card') {
            return true;
        }
        $list = explode(',', (string) ($user['perms'] ?? ''));
        // "-name" is switched off; the admin has everything else
        if (in_array("-$perm", $list, true)) {
            return false;
        }
        if ($user['role'] === 'admin' || in_array($perm, $list, true)) {
            return true;
        }
        // accounts saved before these were separate got them with "add"
        return in_array($perm, ['renew', 'addpack', 'removepack'], true) && in_array('add', $list, true);
    }

    public function createUser(string $username, string $password, string $role): int
    {
        $username = V::panelUser($username);
        V::staffPassword($password, $username);
        if ($this->db->value('SELECT 1 FROM users WHERE username=?', [$username])) {
            throw new UserError(t('This username is already taken'));
        }
        $this->db->run('INSERT INTO users(username,pw_hash,role,created_at) VALUES(?,?,?,?)',
            [$username, Security::hash($password), $role, date('Y-m-d H:i:s')]);
        return $this->db->id();
    }

    public function rename(int $userId, string $username): string
    {
        $username = V::panelUser($username);
        if ($this->db->value('SELECT 1 FROM users WHERE username=? AND id<>?', [$username, $userId])) {
            throw new UserError(t('This username is already taken'));
        }
        $this->db->run('UPDATE users SET username=? WHERE id=?', [$username, $userId]);
        return $username;
    }

    public function setPassword(int $userId, string $password): void
    {
        $user = $this->db->one('SELECT * FROM users WHERE id=?', [$userId]) ?? throw new UserError(t('Account not found'));
        V::staffPassword($password, $user['username']);
        // signs out all sessions
        $this->db->run('UPDATE users SET pw_hash=?, session_rev=session_rev+1 WHERE id=?',
            [Security::hash($password), $userId]);
    }
}
