<?php
declare(strict_types=1);

// My account: name, password, two-factor.

function account_routes(): array
{
    return [
        ['GET', '/account', 'user', function (Panel $p, array $u): void {
            $_SESSION['back'] = '/account';
            if ($u['totp_enc'] === '') {
                $_SESSION['totp_new'] ??= Security::totpSecret();
            }
            view('account', ['secret' => $_SESSION['totp_new'] ?? '',
                'cccam' => $u['role'] === 'admin' ? ($p->cccamFor((int) $u['id']) ?? $p->cccamOf((int) $u['id'])) : null]);
        }],
        ['POST', '/account/password', 'user', function (Panel $p, array $u): void {
            if (!password_verify(post('current'), $u['pw_hash'])) {
                throw new UserError(t('The current password is wrong'));
            }
            $new = post('new');
            if ($new === '' && !empty($_SESSION['weak'])) {
                throw new UserError(t('Choose a new password'));
            }
            $name = $p->db->tx(function () use ($p, $u, $new): string {
                $name = $p->rename((int) $u['id'], post('username'));
                if ($new !== '') {
                    $p->setPassword((int) $u['id'], $new);
                }
                return $name;
            });
            if ($new !== '') {
                $_SESSION['rev'] = $u['session_rev'] + 1;
                unset($_SESSION['weak']);
            }
            $p->audit($name, 'account_edit', $u['username'], '', client_ip());
            flash(t('Account saved'));
            go('/account');
        }],
        ['POST', '/account/perms', 'admin', function (Panel $p, array $u): void {
            $p->db->run('UPDATE users SET perms=? WHERE id=?', [implode(',', Panel::permList((array) ($_POST['perms'] ?? []))), $u['id']]);
            $p->audit($u['username'], 'account_edit', $u['username'], 'permissions', client_ip());
            flash(t('Account saved'));
            go('/account');
        }],
        ['POST', '/account/cccam', 'admin', function (Panel $p, array $u): void {
            $p->saveCccam((int) $u['id'], $_POST);
            $p->audit($u['username'], 'account_edit', $u['username'], 'cccam', client_ip());
            flash(t('Account saved'));
            go('/account');
        }],
        ['POST', '/account/2fa', 'user', function (Panel $p, array $u): void {
            if (!password_verify(post('password'), $u['pw_hash'])) {
                throw new UserError(t('The password is wrong'));
            }
            $context = 'totp:' . $u['id'];
            $enable = $u['totp_enc'] === '';
            $secret = $enable ? (string) ($_SESSION['totp_new'] ?? '') : $p->sec->decrypt($u['totp_enc'], $context);
            $step = Security::totpMatch($secret, post('code'), (int) $u['totp_step']);
            if ($secret === '' || $step === null) {
                throw new UserError('That code is not valid');
            }
            $p->db->run('UPDATE users SET totp_enc=?, totp_step=? WHERE id=?',
                [$enable ? $p->sec->encrypt($secret, $context) : '', $step, $u['id']]);
            unset($_SESSION['totp_new']);
            $p->audit($u['username'], $enable ? '2fa_on' : '2fa_off', '', '', client_ip());
            flash($enable ? 'Two-factor sign-in is on' : 'Two-factor sign-in is off');
            go('/account');
        }],
    ];
}
