<?php
declare(strict_types=1);

// Domain, certificate, updates, blocked addresses (admin).

function system_routes(): array
{
    return [
        ['GET', '/system', 'admin', function (Panel $p): void {
            $_SESSION['back'] = '/system';
            $saved = fn(string $k) => (string) $p->db->value('SELECT value FROM settings WHERE key=?', [$k]);
            $duck = new DuckDns($p);
            $domain = $saved('sys_domain') ?: ($duck->get('name') !== '' ? $duck->get('name') . '.duckdns.org' : '');
            $updater = (new System())->updater(dirname($p->db->path) . '/releases.json');
            view('system', ['repo' => $updater->repo(), 'versions' => $p->updatesOn() ? $updater->versions(isset($_GET['check'])) : [], 'checking' => $p->updatesOn(), 'sys' => new System(), 'duck' => $duck, 'domain' => $domain, 'email' => $saved('sys_email')]);
        }],
        ['POST', '/system/duckdns', 'admin', function (Panel $p, array $u): void {
            $duck = new DuckDns($p);
            $duck->save(post('name'), post('token'));
            $p->audit($u['username'], 'duckdns', post('name'), '', client_ip());
            $result = $duck->get('result');
            flash($result === '' ? 'DuckDNS turned off' : ($result === 'OK' ? 'DuckDNS updated' : $result), in_array($result, ['', 'OK'], true) ? 'ok' : 'err');
            go('/system');
        }],
        ['POST', '/system/update-check', 'admin', function (Panel $p, array $u): void {
            $p->db->run('REPLACE INTO settings(key,value) VALUES(?,?)', ['update_check', post('on') === '1' ? '1' : '0']);
            $p->audit($u['username'], 'settings', 'update_check', post('on') === '1' ? 'on' : 'off', client_ip());
            flash('Saved');
            go('/system');
        }],
        ['POST', '/system/update/(v[0-9.]+)', 'admin', function (Panel $p, array $u, string $tag): void {
            $_SESSION['back'] = '/system';
            $sys = new System();
            // only a published release can be asked for
            if (!$p->updatesOn() || !in_array($tag, $sys->updater(dirname($p->db->path) . '/releases.json')->versions() ?? [], true)) {
                throw new UserError('This version is not available');
            }
            $since = time();
            $sys->update($tag);
            $p->audit($u['username'], 'update', $tag, '', client_ip());
            go('/system?wait=' . $tag . '&since=' . $since);
        }],
        ['POST', '/system/certificate', 'admin', function (Panel $p, array $u): void {
            (new System())->certificate(post('domain'), post('email'));
            foreach (['sys_domain' => post('domain'), 'sys_email' => post('email')] as $k => $v) {
                $p->db->run('REPLACE INTO settings(key,value) VALUES(?,?)', [$k, trim($v)]);
            }
            $p->audit($u['username'], 'certificate', post('domain'), '', client_ip());
            flash('Certificate requested');
            go('/system');
        }],
        ['POST', '/system/unblock/(\d+)', 'admin', function (Panel $p, array $u, string $id): void {
            $p->db->run('DELETE FROM ip_fails WHERE rowid=?', [(int) $id]);
            $p->audit($u['username'], 'ip_unblocked', $id, '', client_ip());
            flash(t('Address unblocked'));
            go('/settings');
        }],
    ];
}
