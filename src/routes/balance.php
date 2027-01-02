<?php
declare(strict_types=1);

// Balance movements.

function balance_routes(): array
{
    return [
        ['GET', '/balance', 'user', function (Panel $p, array $u): void {
            $_SESSION['back'] = '/balance';
            $admin = $u['role'] === 'admin';
            $owner = $admin ? (int) ($_GET['owner'] ?? 0) : (int) $u['id'];
            $month = preg_match('/^\d{4}-\d{2}$/', (string) ($_GET['month'] ?? '')) ? $_GET['month'] : '';
            $where = "WHERE (CAST(? AS INTEGER)=0 OR user_id=?) AND (?='' OR substr(created_at,1,7)=?)";
            $args = [$owner, $owner, $month, $month];
            $months = array_column($p->db->all('SELECT DISTINCT substr(created_at,1,7) AS m FROM ledger WHERE CAST(? AS INTEGER)=0 OR user_id=? ORDER BY m DESC', [$owner, $owner]), 'm');
            view('balance', ['points' => (int) $u['points'], 'pointsMin' => max(1, $p->setting('points_min')), 'months' => $months, 'balance' => $admin ? null : (int) $u['balance'], 'month' => $month, 'owner' => $admin ? $owner : 0,
                'bill' => new Billing($p, $u), 'options' => $admin ? [] : seller_groups($p, $u),
                'durations' => $admin ? [] : (new Billing($p, $u))->monthsFor($u),
                'sellers' => $admin ? $p->db->all("SELECT id, username FROM users WHERE role='reseller' ORDER BY id") : [],
                'sum' => $p->db->one("SELECT COALESCE(SUM(MAX(amount,0)),0) AS added, COALESCE(SUM(MAX(-amount,0)),0) AS spent FROM ledger $where", $args),
                'rows' => $p->db->all("SELECT * FROM ledger $where ORDER BY id DESC LIMIT 300", $args)]);
        }],
        ['POST', '/balance/points', 'user', function (Panel $p, array $u): void {
            $points = (new Billing($p, $u))->redeem((int) $u['id']);
            $p->audit($u['username'], 'balance', $u['username'], (string) $points, client_ip());
            flash(t('Balance updated'));
            go('/balance');
        }],
        ['POST', '/balance/clear', 'admin', function (Panel $p, array $u): void {
            $owner = (int) post('owner');
            $month = preg_match('/^\d{4}-\d{2}$/D', post('month')) ? post('month') : '';
            if ($p->db->purge('ledger', "WHERE (CAST(? AS INTEGER)=0 OR user_id=?) AND (?='' OR substr(created_at,1,7)=?)", [$owner, $owner, $month, $month])) {
                $p->audit($u['username'], 'ledger_clear', '', $month, client_ip());
                flash(t('Movements cleared'));
            }
            go('/balance?' . http_build_query(['owner' => $owner ?: '', 'month' => $month]));
        }],
    ];
}
