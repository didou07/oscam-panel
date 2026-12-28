<?php
declare(strict_types=1);

/** Staff accounts (admin and sellers) and what each may do. */
trait PanelAccounts
{
    /** The wilaya field needs the panel setting on, and for a reseller the admin's permission. */
    public function showsWilaya(array $user): bool
    {
        return $this->cfg['wilaya'] && self::can($user, 'wilaya');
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
