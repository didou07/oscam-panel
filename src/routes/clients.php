<?php
declare(strict_types=1);

// Client actions.

function clients_routes(): array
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
        ['GET', '/clients/(\d+)/package', 'addpack', function (Panel $p, array $u, string $id): void {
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
        ['POST', '/clients/(\d+)/package', 'addpack', function (Panel $p, array $u, string $id): void {
            $_SESSION['back'] = "/clients/$id/package";
            $c = $p->client($u, (int) $id);
            $added = array_map('intval', array_filter((array) ($_POST['groups'] ?? []), 'is_string'));
            // renewClient reads the packages as strings
            $all = array_map('strval', array_unique(array_merge(V::groups($c['groups']), $added)));
            $charged = $p->renewClient($u, (int) $id, 0, client_ip(), post('expect'), ['groups' => $all, 'prices' => post('prices')]);
            saved($p, 'Package added.', $u, $charged);
            go(list_url());
        }],
        ['GET', '/clients/(\d+)/renew', 'renew', function (Panel $p, array $u, string $id): void {
            $_SESSION['back'] = "/clients/$id/renew";
            $c = $p->client($u, (int) $id);
            $bill = new Billing($p, $u);
            $admin = $u['role'] === 'admin';
            if (($opens = $p->renewOpens($u, $c)) !== null) {
                throw new UserError(sprintf(t('Renewal opens on %s.'), bidi($opens)));
            }
            $current = V::groups($c['groups']);
            $groups = $current;
            $dropped = [];
            $options = range(1, 64);
            if (!$admin) {
                [$groups, $dropped] = $p->splitGroups($bill, $u, $current);
                [$options] = $p->splitGroups($bill, $u, seller_groups($p, $u));
            }
            if (!Panel::can($u, 'addpack')) {
                $options = array_values(array_intersect($options, $current));
            }
            $loose = $admin ? [] : $bill->loose($groups);
            // a reseller cannot remove a paid package before it expires
            $paid = !$admin && $p->rulesOf((int) $u['id'])['remove'] !== 'anytime'
                && (int) $c['trial'] !== 1 && $c['expire_date'] !== '' && Billing::daysLeft($c['expire_date']) > 0;
            // or the account may never remove one
            $locked = $paid || !Panel::can($u, 'removepack');
            $picked = $locked ? $groups : array_values(array_diff($groups, $loose));
            view('renew', ['client' => $c, 'bill' => $bill, 'current' => $current, 'groups' => $groups, 'dropped' => $dropped,
                'ticked' => $picked, 'loose' => $loose, 'locked' => $locked, 'paid' => $paid,
                'options' => $options, 'balance' => $admin ? null : (int) $u['balance'],
                'plans' => plan_options($bill, $paid && $dropped ? [] : $bill->monthsFor($u), $picked, $c['expire_date'], $admin ? null : (int) $u['balance'])]);
        }],
        ['POST', '/clients/(\d+)/renew', 'renew', function (Panel $p, array $u, string $id): void {
            $_SESSION['back'] = "/clients/$id/renew";
            $charged = $p->renewClient($u, (int) $id, (int) post('months'), client_ip(), post('expect'), $_POST);
            saved($p, 'Client renewed.', $u, $charged);
            go(list_url());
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
                'server' => $p->cccamFor((int) $c['reseller_id']), 'user' => $c['username'],
                'password' => $p->password($c), 'expire_date' => $c['expire_date']]]);
        }],
    ];
}

function saved(Panel $p, string $text, array $user, int $charged = 0): void
{
    $text = t($text);
    if ($charged > 0) {
        $balance = (int) $p->db->value('SELECT balance FROM users WHERE id=?', [$user['id']]);
        $text .= ' ' . sprintf(t('%s was deducted. Your balance is now %s.'), money($charged), money($balance));
    }
    if ($p->renamedTo !== '') {
        $text .= ' ' . sprintf(t('New username: %s'), $p->renamedTo);
    }
    $r = $p->sync();
    $r['failed'] ? flash("$text " . t('OSCam: will retry.'), 'err') : flash($text);
}

function list_url(): string
{
    return $_SESSION['list'] ?? '/';
}

/** Packages an account may sell. */
function seller_groups(Panel $p, array $u): array
{
    return V::groups($u['groups']);
}
