<?php
declare(strict_types=1);

// The add and edit client form.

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
                isset($old['months']) ? (int) $old['months'] : null, (string) $u['trial_hours'])] + $data;
    } else {
        $data['options'] = [];
        $data['selected'] = V::groups($c['groups']);
    }
    view('client_form', $data);
}
