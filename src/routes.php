<?php
declare(strict_types=1);

function ip_allowed(array $user): bool
{
    return $user['allowed_ips'] === '' || in_array(client_ip(), explode(',', $user['allowed_ips']), true);
}

function auth_routes(): array
{
    return [
        ['GET', '/login', 'guest', fn(Panel $p, ?array $u) => $u ? go('/') : view('login', ['twofa' => (bool) $p->db->value("SELECT 1 FROM users WHERE totp_enc<>'' LIMIT 1")])],
        ['POST', '/login', 'guest', 'do_login'],
        ['POST', '/logout', 'user', function (): void {
            $_SESSION = [];
            session_destroy();
            go('/login');
        }],
        ['GET', '/account', 'user', function (Panel $p, array $u): void {
            $_SESSION['back'] = '/account';
            if ($u['totp_enc'] === '') {
                $_SESSION['totp_new'] ??= Security::totpSecret();
            }
            view('account', ['secret' => $_SESSION['totp_new'] ?? '']);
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

function saved(Panel $p, string $text, array $user, int $charged = 0): void
{
    $text = t($text);
    if ($charged > 0) {
        $balance = (int) $p->db->value('SELECT balance FROM users WHERE id=?', [$user['id']]);
        $text .= ' ' . sprintf(t('%s was deducted. Your balance is now %s.'), money($charged), money($balance));
    }
    $r = $p->sync();
    $r['failed'] ? flash("$text " . t('OSCam: will retry.'), 'err') : flash($text);
}

function client_routes(): array
{
    return [
        ['GET', '/', 'user', 'page_clients'],
        ['GET', '/clients/new', 'add', fn(Panel $p, array $u) => client_form($p, $u, null)],
        ['POST', '/clients/new', 'add', function (Panel $p, array $u): void {
            $_SESSION['back'] = '/clients/new';
            keep_input();
            $charged = $p->addClient($u, $_POST, client_ip());
            unset($_SESSION['old']);
            saved($p, 'Client added.', $u, $charged);
            $count = (int) $p->db->value("SELECT COUNT(*) FROM clients WHERE sync_op<>'delete' AND (? OR reseller_id=?)",
                [(int) ($u['role'] === 'admin'), $u['id']]);
            go($count > 50 ? '/?page=' . (int) ceil($count / 50) : '/');
        }],
        ['GET', '/clients/(\d+)/edit', 'edit', fn(Panel $p, array $u, string $id) => client_form($p, $u, $p->client($u, (int) $id))],
        ['POST', '/clients/(\d+)/edit', 'edit', function (Panel $p, array $u, string $id): void {
            $_SESSION['back'] = "/clients/$id/edit";
            $p->editClient($u, (int) $id, $_POST, client_ip());
            saved($p, 'Client saved.', $u);
            go(list_url());
        }],
        ['GET', '/clients/(\d+)/package', 'add', function (Panel $p, array $u, string $id): void {
            $_SESSION['back'] = "/clients/$id/package";
            $c = $p->client($u, (int) $id);
            $bill = new Billing($p, $u);
            $current = V::groups($c['groups']);
            $groups = [];
            $options = [];
            if ($u['role'] !== 'admin' && $c['expire_date'] !== '' && Billing::daysLeft($c['expire_date']) > 0) {
                [$groups] = $p->splitGroups($bill, $u, $current);
                [$options] = $p->splitGroups($bill, $u, array_values(array_diff(seller_groups($p, $u), $current)));
            }
            view('package', ['client' => $c, 'bill' => $bill, 'current' => $current, 'groups' => $groups, 'options' => $options,
                'months' => $bill->monthsFor($u), 'balance' => (int) $u['balance']]);
        }],
        ['POST', '/clients/(\d+)/package', 'add', function (Panel $p, array $u, string $id): void {
            $_SESSION['back'] = "/clients/$id/package";
            $c = $p->client($u, (int) $id);
            $added = array_map('intval', array_filter((array) ($_POST['groups'] ?? []), 'is_string'));
            // renewClient reads the packages as strings
            $all = array_map('strval', array_unique(array_merge(V::groups($c['groups']), $added)));
            $charged = $p->renewClient($u, (int) $id, 0, client_ip(), post('expect'), ['groups' => $all, 'prices' => post('prices')]);
            saved($p, 'Package added.', $u, $charged);
            go(list_url());
        }],
        ['GET', '/clients/(\d+)/renew', 'add', function (Panel $p, array $u, string $id): void {
            $_SESSION['back'] = "/clients/$id/renew";
            $c = $p->client($u, (int) $id);
            $bill = new Billing($p, $u);
            $admin = $u['role'] === 'admin';
            $current = V::groups($c['groups']);
            $groups = $current;
            $dropped = [];
            $options = range(1, 64);
            if (!$admin) {
                [$groups, $dropped] = $p->splitGroups($bill, $u, $current);
                [$options] = $p->splitGroups($bill, $u, seller_groups($p, $u));
            }
            $loose = $admin ? [] : $bill->loose($groups);
            $picked = array_values(array_diff($groups, $loose));
            view('renew', ['client' => $c, 'bill' => $bill, 'current' => $current, 'groups' => $groups, 'dropped' => $dropped,
                'ticked' => $picked, 'loose' => $loose,
                'options' => $options, 'balance' => $admin ? null : (int) $u['balance'],
                'plans' => plan_options($bill, $bill->monthsFor($u), $picked, $c['expire_date'], $admin ? null : (int) $u['balance'])]);
        }],
        ['POST', '/clients/(\d+)/renew', 'add', function (Panel $p, array $u, string $id): void {
            $_SESSION['back'] = "/clients/$id/renew";
            $charged = $p->renewClient($u, (int) $id, (int) post('months'), client_ip(), post('expect'), $_POST);
            saved($p, 'Client renewed.', $u, $charged);
            go(list_url());
        }],
        ['GET', '/balance', 'user', function (Panel $p, array $u): void {
            $_SESSION['back'] = '/balance';
            $admin = $u['role'] === 'admin';
            $owner = $admin ? (int) ($_GET['owner'] ?? 0) : (int) $u['id'];
            $month = preg_match('/^\d{4}-\d{2}$/', (string) ($_GET['month'] ?? '')) ? $_GET['month'] : '';
            $where = "WHERE (CAST(? AS INTEGER)=0 OR user_id=?) AND (?='' OR substr(created_at,1,7)=?)";
            $args = [$owner, $owner, $month, $month];
            $months = array_column($p->db->all('SELECT DISTINCT substr(created_at,1,7) AS m FROM ledger WHERE CAST(? AS INTEGER)=0 OR user_id=? ORDER BY m DESC', [$owner, $owner]), 'm');
            view('balance', ['months' => $months, 'balance' => $admin ? null : (int) $u['balance'], 'month' => $month, 'owner' => $admin ? $owner : 0,
                'bill' => new Billing($p, $u), 'options' => $admin ? [] : seller_groups($p, $u),
                'durations' => $admin ? [] : (new Billing($p, $u))->monthsFor($u),
                'sellers' => $admin ? $p->db->all("SELECT id, username FROM users WHERE role='reseller' ORDER BY id") : [],
                'sum' => $p->db->one("SELECT COALESCE(SUM(MAX(amount,0)),0) AS added, COALESCE(SUM(MAX(-amount,0)),0) AS spent FROM ledger $where", $args),
                'rows' => $p->db->all("SELECT * FROM ledger $where ORDER BY id DESC LIMIT 300", $args)]);
        }],
        // several ticked clients at once
        ['POST', '/clients/bulk', 'user', function (Panel $p, array $u): void {
            $action = post('action');
            if (!in_array($action, ['enable', 'disable', 'delete'], true)) {
                throw new UserError('Page not found.');
            }
            if (!Panel::can($u, $action === 'delete' ? 'delete' : 'toggle')) {
                view('error', ['message' => 'You are not allowed to do this.'], 403);
                return;
            }
            $ids = is_array($_POST['ids'] ?? null) ? array_unique(array_map('intval', $_POST['ids'])) : [];
            // all or nothing
            $done = $p->db->tx(function () use ($p, $u, $ids, $action): int {
                $done = 0;
                foreach ($ids as $id) {
                    $c = $p->client($u, $id);
                    if ($action === 'delete') {
                        $p->deleteClient($u, $id, client_ip());
                    } elseif ((bool) $c['disabled'] === ($action === 'enable')) {
                        $p->toggleClient($u, $id, client_ip());
                    } else {
                        continue;
                    }
                    $done++;
                }
                return $done;
            });
            saved($p, sprintf(t('Clients changed: %s.'), $done), $u);
            go(list_url());
        }],
        ['POST', '/clients/(\d+)/toggle', 'toggle', function (Panel $p, array $u, string $id): void {
            $p->toggleClient($u, (int) $id, client_ip());
            saved($p, 'Client status changed.', $u);
            go(list_url());
        }],
        ['POST', '/clients/(\d+)/delete', 'delete', function (Panel $p, array $u, string $id): void {
            $p->deleteClient($u, (int) $id, client_ip());
            saved($p, 'Client deleted.', $u);
            go(list_url());
        }],
        ['GET', '/clients/(\d+)/card', 'card', function (Panel $p, array $u, string $id): void {
            $c = $p->client($u, (int) $id);
            $p->audit($u['username'], 'client_card', $c['username'], '', client_ip());
            view('card', ['client' => $c, 'card' => [
                'servers' => $p->db->all('SELECT * FROM servers ORDER BY name'), 'user' => $c['username'],
                'password' => $p->password($c), 'expire_date' => $c['expire_date']]]);
        }],
    ];
}

function list_url(): string
{
    return $_SESSION['list'] ?? '/';
}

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

/** Packages an account may sell. */
function seller_groups(Panel $p, array $u): array
{
    return V::groups($u['groups']);
}

function page_clients(Panel $p, array $u): void
{
    $admin = $u['role'] === 'admin';
    view('clients', client_listing($p, $u) + ['owners' => $admin ? owners($p) : [], 'balance' => $admin ? null : (int) $u['balance']]);
}

function client_form(Panel $p, array $u, ?array $c): void
{
    $_SESSION['back'] = $c ? "/clients/{$c['id']}/edit" : '/clients/new';
    $admin = $u['role'] === 'admin';
    $bill = new Billing($p, $u);
    $old = $c ? [] : ($_SESSION['old'] ?? []);
    unset($_SESSION['old']);
    $data = ['client' => $c, 'bill' => $bill, 'admin' => $admin, 'old' => $old,
        'password' => $c ? $p->password($c) : (string) ($old['password'] ?? ''), 'rename' => Panel::can($u, 'rename'),
        'balance' => $admin ? null : (int) $u['balance'], 'plans' => [], 'full' => false, 'trials' => null];
    $typed = array_map('intval', array_filter((array) ($old['groups'] ?? []), 'is_string'));
    if ($admin) {
        $data['options'] = range(1, 64);
        $data['selected'] = $typed ?: V::groups($c['groups'] ?? '');
    } elseif (!$c) {
        $prices = $bill->prices();
        $months = $bill->monthsFor($u);
        $options = array_values(array_filter(seller_groups($p, $u), fn(int $g) => $bill->sellable($g, $months, seller_groups($p, $u))));
        // the first package sold on its own, else the first bundle
        $single = array_values(array_filter($options, fn(int $g) => !$bill->loose([$g])));
        $packs = array_filter($bill->bundles(), fn(array $b) => !array_diff($b['groups'], $options));
        $first = $single ? [$single[0]] : ($packs ? reset($packs)['groups'] : []);
        $kept = array_values(array_intersect($typed, $options));
        $selected = array_values(array_diff($kept, $bill->loose($kept))) ?: $first;
        $trials = $u['trial_limit'] > 0 ? $p->trialsLeft($u) : null;
        $count = (int) $p->db->value("SELECT COUNT(*) FROM clients WHERE reseller_id=? AND sync_op<>'delete'", [$u['id']]);
        $data = ['options' => $options, 'selected' => $selected, 'trials' => $trials,
            'full' => $u['max_clients'] > 0 && $count >= $u['max_clients'],
            'plans' => plan_options($bill, $months, $selected, '', (int) $u['balance'], $trials,
                isset($old['months']) ? (int) $old['months'] : null)] + $data;
    } else {
        $data['options'] = [];
        $data['selected'] = V::groups($c['groups']);
    }
    view('client_form', $data);
}

function admin_routes(): array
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
            $p->db->run("UPDATE users SET perms='add,edit' WHERE id=?", [$id]);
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
            view('reseller_form', ['held' => array_unique($held), 'r' => $r, 'bill' => $bill, 'all' => (new Billing($p))->bundles(), 'durations' => $bill->months(),
                'priced' => array_filter(seller_groups($p, $r), fn(int $g) => $bill->sellable($g, $bill->months(), seller_groups($p, $r)))]);
        }],
        ['POST', '/resellers/(\d+)', 'admin', function (Panel $p, array $u, string $id) use ($reseller): void {
            $r = $reseller($p, $id);
            $name = $p->db->tx(function () use ($p, $r): string {
                $name = $p->rename((int) $r['id'], post('username'));
                $p->updateReseller((int) $r['id'], $_POST);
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
        ['GET', '/prices', 'admin', function (Panel $p): void {
            $_SESSION['back'] = '/prices';
            view('prices', ['bill' => new Billing($p)]);
        }],
        ['POST', '/prices', 'admin', function (Panel $p, array $u): void {
            $bill = new Billing($p);
            if (isset($_POST['remove_bundle'])) {
                $bill->deleteBundle((int) post('remove_bundle'));
                $done = 'Bundle deleted';
            } elseif (isset($_POST['remove'])) {
                $bill->deletePackage((int) post('remove'));
                $done = 'Package deleted';
            } else {
                $bill->savePrices($_POST);
                $done = 'Prices saved';
            }
            $p->audit($u['username'], 'prices', '', '', client_ip());
            flash(t($done));
            $new = 0;
            if (!empty($_POST['step'])) {
                // empty box: first free group
                $used = array_keys(array_filter($bill->names()) + $bill->prices());
                $typed = trim(post('new_group'));
                $new = $typed === '' ? (int) current(array_diff(range(1, 64), $used)) : (int) $typed;
                if ($new < 1 || $new > 64 || in_array($new, $used, true)) {
                    flash(t(in_array($new, $used, true) ? 'This group already has a package' : 'Choose a group number from 1 to 64'), 'err');
                    $new = 0;
                }
            }
            go($new ? "/prices?new=$new" : '/prices');
        }],
        ['POST', '/resellers/(\d+)/delete', 'admin', function (Panel $p, array $u, string $id) use ($reseller): void {
            $r = $reseller($p, $id);
            $p->db->tx(function () use ($p, $u, $r): void {
                $p->db->run('UPDATE clients SET reseller_id=? WHERE reseller_id=?', [$u['id'], $r['id']]);
                $p->db->run('DELETE FROM settings WHERE key=?', ["seller_offers_{$r['id']}"]);
                $p->db->run('DELETE FROM users WHERE id=?', [$r['id']]);
            });
            $p->audit($u['username'], 'reseller_delete', $r['username'], '', client_ip());
            flash(t('Reseller deleted. Their clients now belong to you.'));
            go('/resellers');
        }],

        ['GET', '/servers', 'admin', function (Panel $p): void {
            $_SESSION['back'] = '/servers';
            $edit = $p->db->one('SELECT * FROM servers WHERE id=?', [(int) ($_GET['edit'] ?? 0)]);
            view('servers', ['rows' => $p->db->all('SELECT * FROM servers ORDER BY name'), 'edit' => $edit]);
        }],
        ['POST', '/servers', 'admin', function (Panel $p, array $u): void {
            $name = mb_substr(trim(post('name')), 0, 40);
            $host = trim(post('host'));
            $id = (int) post('id');
            if ($name === '' || !preg_match('/^[A-Za-z0-9.:-]{1,253}$/D', $host)) {
                throw new UserError('Check the name and host');
            }
            if ($p->db->value('SELECT 1 FROM servers WHERE name=? AND id<>?', [$name, $id])) {
                throw new UserError(t('A server with this name already exists'));
            }
            $values = [$name, 'cccam', $host, V::int(post('port'), 1, 65535, 'Port'), ''];
            $id ? $p->db->run('UPDATE servers SET name=?,protocol=?,host=?,port=?,des_key=? WHERE id=?', [...$values, $id])
                : $p->db->run('INSERT INTO servers(name,protocol,host,port,des_key) VALUES(?,?,?,?,?)', $values);
            $p->audit($u['username'], 'server_save', $name, '', client_ip());
            flash(t('Server saved'));
            go('/servers');
        }],
        ['POST', '/servers/(\d+)/delete', 'admin', function (Panel $p, array $u, string $id): void {
            $p->db->run('DELETE FROM servers WHERE id=?', [(int) $id]);
            $p->audit($u['username'], 'server_delete', $id, '', client_ip());
            go('/servers');
        }],

        ['GET', '/system', 'admin', function (Panel $p): void {
            $_SESSION['back'] = '/system';
            $saved = fn(string $k) => (string) $p->db->value('SELECT value FROM settings WHERE key=?', [$k]);
            $duck = new DuckDns($p);
            $domain = $saved('sys_domain') ?: ($duck->get('name') !== '' ? $duck->get('name') . '.duckdns.org' : '');
            $updater = (new System())->updater(dirname($p->db->path) . '/releases.json');
            view('system', ['repo' => $updater->repo(), 'versions' => $updater->versions(isset($_GET['check'])), 'sys' => new System(), 'duck' => $duck, 'domain' => $domain, 'email' => $saved('sys_email')]);
        }],
        ['POST', '/system/duckdns', 'admin', function (Panel $p, array $u): void {
            $duck = new DuckDns($p);
            $duck->save(post('name'), post('token'));
            $p->audit($u['username'], 'duckdns', post('name'), '', client_ip());
            $result = $duck->get('result');
            flash($result === '' ? 'DuckDNS turned off' : ($result === 'OK' ? 'DuckDNS updated' : $result), in_array($result, ['', 'OK'], true) ? 'ok' : 'err');
            go('/system');
        }],
        ['POST', '/system/update/(v[0-9.]+)', 'admin', function (Panel $p, array $u, string $tag): void {
            $_SESSION['back'] = '/system';
            $sys = new System();
            // only a published release can be asked for
            if (!in_array($tag, $sys->updater(dirname($p->db->path) . '/releases.json')->versions() ?? [], true)) {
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
        ['GET', '/settings', 'admin', function (Panel $p): void {
            $_SESSION['back'] = '/settings';
            view('settings', ['blocked' => (new LoginGuard($p))->list(), 'cfg' => $p->cfg, 'values' => array_combine(array_keys(Panel::SETTINGS), array_map($p->setting(...), array_keys(Panel::SETTINGS)))]);
        }],
        ['POST', '/settings', 'admin', function (Panel $p, array $u): void {
            $p->saveSettings($_POST);
            $p->audit($u['username'], 'settings', '', '', client_ip());
            flash(t('Settings saved'));
            go('/settings');
        }],

        ['GET', '/audit', 'admin', function (Panel $p): void {
            [$q, $type, $where, $args] = audit_filter($_GET);
            view('audit', ['q' => $q, 'type' => $type, 'rows' => $p->db->all("SELECT * FROM audit $where ORDER BY id DESC LIMIT 200", $args)]);
        }],
        ['POST', '/audit/clear', 'admin', function (Panel $p, array $u): void {
            [$q, $type, $where, $args] = audit_filter($_POST);
            if ($p->db->purge('audit', $where, $args)) {
                $p->audit($u['username'], 'log_clear', '', '', client_ip());
                flash(t('Log cleared'));
            }
            go('/audit?' . http_build_query(['type' => $type, 'q' => $q]));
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

function audit_filter(array $in): array
{
    $q = is_string($in['q'] ?? null) ? trim($in['q']) : '';
    $types = [
        'clients' => "action LIKE 'client%'", 'sellers' => "action LIKE 'reseller%'",
        'money' => "action IN ('balance','prices','ledger_clear')",
        'signin' => "action IN ('login','logout','login_failed','ip_blocked','ip_unblocked','2fa_on','2fa_off')",
        'system' => "action IN ('settings','server_save','server_delete','duckdns','certificate','account_edit','update','log_clear')",
    ];
    $type = is_string($in['type'] ?? null) && isset($types[$in['type']]) ? $in['type'] : '';
    $like = '%' . $q . '%';
    return [$q, $type, 'WHERE (actor LIKE ? OR target LIKE ? OR action LIKE ?)' . ($type ? ' AND ' . $types[$type] : ''), [$like, $like, $like]];
}
