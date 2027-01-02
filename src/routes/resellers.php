<?php
declare(strict_types=1);

// Sellers (admin).

function resellers_routes(): array
{
    $reseller = fn(Panel $p, string $id) => $p->db->one("SELECT * FROM users WHERE id=? AND role='reseller'", [(int) $id])
        ?? throw new UserError(t('Reseller not found'));

    return [
        ['GET', '/resellers', 'admin', function (Panel $p): void {
            $_SESSION['back'] = '/resellers';
            $count = fn(string $more) => "(SELECT COUNT(*) FROM clients c WHERE c.reseller_id=u.id AND c.sync_op<>'delete'$more)";
            view('resellers', ['bill' => new Billing($p), 'rows' => $p->db->all('SELECT u.*, ' . $count('') . ' AS used, '
                . $count(" AND c.disabled=0 AND c.expire_date<>'' AND c.expire_date<?") . " AS expired,
                (SELECT created_at FROM audit a WHERE a.action='login' AND a.detail='uid:'||u.id ORDER BY a.id DESC LIMIT 1) AS seen
                FROM users u WHERE role='reseller' ORDER BY id", [date('Y-m-d')])]);
        }],
        ['POST', '/resellers', 'admin', function (Panel $p, array $u): void {
            $id = $p->createUser(post('username'), post('password'), 'reseller');
            $p->db->run("UPDATE users SET perms='add,edit', trial_limit=10 WHERE id=?", [$id]);
            $p->audit($u['username'], 'reseller_add', post('username'), '', client_ip());
            flash(t('Reseller added'));
            go("/resellers/$id");
        }],
        ['GET', '/resellers/(\d+)', 'admin', function (Panel $p, array $u, string $id) use ($reseller): void {
            $_SESSION['back'] = "/resellers/$id";
            $r = $reseller($p, $id);
            $bill = new Billing($p, $r);
            $held = [];
            foreach ($p->db->all("SELECT DISTINCT groups FROM clients WHERE reseller_id=? AND sync_op<>'delete'", [$r['id']]) as $c) {
                $held = array_merge($held, V::groups($c['groups']));
            }
            view('reseller_form', ['cccam' => $p->cccamOf((int) $r['id']), 'rules' => $p->rulesOf((int) $r['id']), 'held' => array_unique($held), 'r' => $r, 'bill' => $bill, 'all' => (new Billing($p))->bundles(), 'durations' => $bill->months(),
                'priced' => array_filter(seller_groups($p, $r), fn(int $g) => $bill->sellable($g, $bill->months(), seller_groups($p, $r)))]);
        }],
        ['POST', '/resellers/(\d+)', 'admin', function (Panel $p, array $u, string $id) use ($reseller): void {
            $r = $reseller($p, $id);
            $name = $p->db->tx(function () use ($p, $r): string {
                $name = $p->rename((int) $r['id'], post('username'));
                $p->updateReseller((int) $r['id'], $_POST);
                if (!empty($_POST['cccam_sent'])) {
                    $p->saveCccam((int) $r['id'], $_POST);
                }
                if (post('password') !== '') {
                    $p->setPassword((int) $r['id'], post('password'));
                }
                if (!empty($_POST['reset_2fa'])) {
                    $p->db->run("UPDATE users SET totp_enc='' WHERE id=?", [$r['id']]);
                }
                return $name;
            });
            $p->audit($u['username'], 'reseller_edit', $name, $name === $r['username'] ? '' : "was {$r['username']}", client_ip());
            flash(t('Reseller saved'));
            go('/resellers');
        }],
        ['POST', '/resellers/(\d+)/balance', 'admin', function (Panel $p, array $u, string $id) use ($reseller): void {
            $_SESSION['back'] = "/resellers/$id";
            $r = $reseller($p, $id);
            $amount = V::int(ltrim(post('amount'), '+'), -100000000, 100000000, 'Amount');
            if (post('op') === 'deduct') {
                $amount = -abs($amount);
            }
            if ($amount === 0) {
                throw new UserError(t('Enter an amount'));
            }
            $note = $amount > 0 ? 'Top-up' : 'Correction';
            $p->db->tx(fn() => (new Billing($p))->move((int) $r['id'], $amount, $note, $u['username']));
            $p->audit($u['username'], 'balance', $r['username'], (string) $amount, client_ip());
            flash(t('Balance updated'));
            go("/resellers/$id");
        }],
        ['POST', '/resellers/(\d+)/delete', 'admin', function (Panel $p, array $u, string $id) use ($reseller): void {
            $r = $reseller($p, $id);
            $p->db->tx(function () use ($p, $u, $r): void {
                $p->db->run('UPDATE clients SET reseller_id=? WHERE reseller_id=?', [$u['id'], $r['id']]);
                $p->db->run('DELETE FROM settings WHERE key IN (?,?,?)', ["seller_offers_{$r['id']}", "seller_rules_{$r['id']}", "cccam_{$r['id']}"]);
                $p->db->run('DELETE FROM users WHERE id=?', [$r['id']]);
            });
            $p->audit($u['username'], 'reseller_delete', $r['username'], '', client_ip());
            flash(t('Reseller deleted. Their clients now belong to you.'));
            go('/resellers');
        }],
    ];
}
