<?php
declare(strict_types=1);

// The Clients page: search, filters, sorting and paging.

/** Data for the client list on the Clients page. */
function client_listing(Panel $p, array $u): array
{
    $packages = array_filter((new Billing($p))->names());
    $_SESSION['back'] = $_SESSION['list'] = $_SERVER['REQUEST_URI'];
    $admin = $u['role'] === 'admin';
    $q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
    $filter = is_string($_GET['state'] ?? null) ? $_GET['state'] : '';
    if (!in_array($filter, ['', 'active', 'expired', 'disabled', 'online'], true)) {
        $filter = '';
    }

    $liveSorts = ['address', 'protocol', 'ms', 'ok', 'nok', 'cache'];
    $sort = in_array($_GET['sort'] ?? '', ['name', 'expiry', 'online', 'package', ...$liveSorts], true) ? $_GET['sort'] : '';
    $dir = ($_GET['dir'] ?? '') === 'desc' ? 'desc' : '';
    $online = null;
    $stats = [];
    if (Panel::can($u, 'online')) {
        try {
            ['online' => $online, 'stats' => $stats] = $p->liveSnapshot();
        } catch (ApiDown | ApiRejected) {
            $online = null;
        }
    }
    $names = array_map('strval', array_keys($online ?? []));
    $isOnline = $names ? 'c.username IN (' . implode(',', array_fill(0, count($names), '?')) . ')' : '0';

    $today = date('Y-m-d');
    $stateExpr = "CASE WHEN c.disabled=1 THEN 'disabled' WHEN c.expire_date<>'' AND c.expire_date<? THEN 'expired' ELSE 'active' END";
    $scope = "c.sync_op<>'delete'" . ($admin ? '' : ' AND c.reseller_id=?');
    $args = $admin ? [] : [(int) $u['id']];
    $owner = $admin ? (int) ($_GET['owner'] ?? 0) : 0;
    if ($owner > 0) {
        $scope .= ' AND c.reseller_id=?';
        $args[] = $owner;
    }

    $counts = ['active' => 0, 'expired' => 0, 'disabled' => 0];
    foreach ($p->db->all("SELECT $stateExpr AS state, COUNT(*) AS total FROM clients c WHERE $scope GROUP BY state", [$today, ...$args]) as $row) {
        $counts[$row['state']] = (int) $row['total'];
    }

    if ($online !== null) {
        $counts['online'] = (int) $p->db->value("SELECT COUNT(*) FROM clients c WHERE $scope AND $isOnline", [...$args, ...$names]);
    }

    $where = $scope;
    if ($filter === 'online') {
        $where .= " AND $isOnline";
        array_push($args, ...$names);
    } elseif ($filter !== '') {
        $where .= " AND $stateExpr=?";
        array_push($args, $today, $filter);
    }
    if ($q !== '') {
        $where .= " AND c.username LIKE ? ESCAPE '\\'";
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $args[] = $like;
    }
    $total = (int) $p->db->value("SELECT COUNT(*) FROM clients c WHERE $where", $args);
    $pages = max(1, (int) ceil($total / 50));
    $page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
    $d = $dir === 'desc' ? ' DESC' : '';
    $order = match ($sort) {
        'name' => "c.username COLLATE NOCASE$d",
        'expiry' => "c.expire_date=''$d, c.expire_date$d, c.id",
        'package' => "c.groups$d, c.id",
        default => "c.id$d",
    };
    $orderArgs = [];
    if ($sort === 'online' && $names) {
        $order = "CASE WHEN $isOnline THEN 0 ELSE 1 END$d, c.id";
        $orderArgs = $names;
    }
    $select = "SELECT c.*, r.username AS reseller, $stateExpr AS state
        FROM clients c JOIN users r ON r.id=c.reseller_id WHERE $where
        ORDER BY $order";
    if ($online !== null && in_array($sort, $liveSorts, true)) {
        // OSCam values: sort before paging
        $rows = $p->db->all($select, [$today, ...$args]);
        $value = function (array $c) use ($sort, $online, $stats): int|string|null {
            $name = $c['username'];
            if ($sort === 'address') {
                $ip = @inet_pton((string) ($online[$name]['ip'] ?? ''));
                return $ip === false ? null : bin2hex($ip);
            }
            if ($sort === 'protocol') {
                return ($online[$name]['protocol'] ?? '') ?: null;
            }
            return isset($stats[$name][$sort]) ? (int) $stats[$name][$sort] : null;
        };
        usort($rows, function (array $x, array $y) use ($value, $dir): int {
            $a = $value($x);
            $b = $value($y);
            if ($a === null || $b === null) {
                return ($a === null) <=> ($b === null);
            }
            return $dir === 'desc' ? $b <=> $a : $a <=> $b;
        });
        $shown = array_slice($rows, ($page - 1) * 50, 50);
    } else {
        $shown = $p->db->all("$select LIMIT 50 OFFSET ?", [$today, ...$args, ...$orderArgs, ($page - 1) * 50]);
    }

    $all = $counts['active'] + $counts['expired'] + $counts['disabled'];
    return compact('packages', 'owner', 'shown', 'counts', 'all', 'online', 'q', 'filter', 'sort', 'dir', 'stats', 'page', 'pages', 'admin', 'total');
}

function owners(Panel $p): array
{
    return $p->db->all("SELECT r.id, r.username, r.role, COUNT(c.id) AS total FROM users r
        LEFT JOIN clients c ON c.reseller_id=r.id AND c.sync_op<>'delete'
        GROUP BY r.id HAVING r.role='reseller' OR COUNT(c.id)>0 ORDER BY r.id");
}

function page_clients(Panel $p, array $u): void
{
    $admin = $u['role'] === 'admin';
    view('clients', client_listing($p, $u) + ['owners' => $admin ? owners($p) : [], 'balance' => $admin ? null : (int) $u['balance']]);
}
