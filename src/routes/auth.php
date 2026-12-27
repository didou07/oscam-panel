<?php
declare(strict_types=1);

// Signing in and out.

function auth_routes(): array
{
    return [
        ['GET', '/login', 'guest', fn(Panel $p, ?array $u) => $u ? go('/') : view('login', ['twofa' => (bool) $p->db->value("SELECT 1 FROM users WHERE totp_enc<>'' LIMIT 1")])],
        ['POST', '/login', 'guest', 'do_login'],
        ['POST', '/logout', 'user', function (Panel $p, array $u): void {
            $p->audit($u['username'], 'logout', '', '', client_ip());
            $_SESSION = [];
            session_destroy();
            go('/login');
        }],
    ];
}

function ip_allowed(array $user): bool
{
    if ($user['allowed_ips'] === '') {
        return true;
    }
    // compare addresses, not their spelling: one IPv6 address can be written in many ways
    $packed = fn(string $ip): ?string => filter_var($ip, FILTER_VALIDATE_IP) ? inet_pton($ip) : null;
    $mine = $packed(client_ip());
    return $mine !== null && in_array($mine, array_map($packed, explode(',', $user['allowed_ips'])), true);
}

function do_login(Panel $p): void
{
    $ip = client_ip();
    $_SESSION['back'] = '/login';
    $u = $p->db->one('SELECT * FROM users WHERE username=?', [trim(post('username'))]);
    $guard = new LoginGuard($p);
    $key = $guard->key($u, $ip);
    if ($guard->blocked($key)) {
        throw new UserError(t('Blocked after too many wrong attempts. Try again later.'));
    }
    // constant timing for unknown users
    static $dummy = null;
    $good = password_verify(post('password'), $u['pw_hash'] ?? ($dummy ??= Security::hash('x')));
    $step = 0;
    if ($good && $u && $u['totp_enc'] !== '') {
        $step = Security::totpMatch($p->sec->decrypt($u['totp_enc'], 'totp:' . $u['id']), post('code'), (int) $u['totp_step']);
    }
    if (!$u || !$good || $step === null || !$u['active'] || !ip_allowed($u)) {
        if ($u) {
            $p->audit($u['username'], 'login_failed', '', '', $ip);
        }
        $left = $guard->fail($key);
        if ($left === 0) {
            $p->audit('system', 'ip_blocked', $key, '', $ip);
        }
        throw new UserError($left ? sprintf(t('Sign-in failed. Attempts left: %s'), $left) : 'Too many wrong attempts. You are now blocked.');
    }
    $guard->clear($key);
    $guard->remember($u);
    $p->db->run('UPDATE users SET totp_step=MAX(totp_step,?) WHERE id=?', [$step, $u['id']]);
    session_regenerate_id(true);
    $_SESSION['uid'] = $u['id'];
    $_SESSION['rev'] = $u['session_rev'];
    $_SESSION['remember'] = post('remember') === '1';
    $_SESSION['weak'] = post('password') === 'admin';
    $p->audit($u['username'], 'login', '', 'uid:' . $u['id'], $ip);
    go('/');
}
