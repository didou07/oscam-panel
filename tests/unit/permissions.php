<?php
declare(strict_types=1);

/** Saves the seller's rules the way the admin's form does. */
function rules(Panel $p, array $seller, array $more, array $perms = ['add', 'renew', 'addpack', 'removepack']): void
{
    $p->updateReseller((int) $seller['id'], ['active' => '1', 'perms' => $perms, 'groups' => ['1', '2'],
        'max_clients' => '0', 'rules_sent' => '1', ...$more]);
}

test('permissions: an older "add" still renews and changes packages', function (): void {
    [, $seller] = shop();
    foreach (['add', 'renew', 'addpack', 'removepack'] as $perm) {
        ok(Panel::can($seller(), $perm), $perm);
    }
});

test('permissions: each one can be switched off on its own', function (): void {
    [$p, $seller, , $client] = shop();
    add($p, $seller(), 'karim');
    $c = $client('karim');
    rules($p, $seller(), [], ['add']);
    refused('may not renew', fn() => $p->renewClient($seller(), (int) $c['id'], 1));
    refused('may not add packages', fn() => $p->renewClient($seller(), (int) $c['id'], 0, '', null, ['groups' => ['1', '2']]));
    same(9000, (int) $seller()['balance']);
});

test('permissions: the admin can limit their own account', function (): void {
    [$p, , $admin, $client] = shop();
    add($p, $admin(), 'private', ['expire_date' => date('Y-m-d', strtotime('+30 days'))]);
    $p->db->run("UPDATE users SET perms=? WHERE role='admin'", [implode(',', Panel::permList(['add']))]);
    ok(Panel::can($admin(), 'add'));
    ok(!Panel::can($admin(), 'delete'));
    refused('may not renew', fn() => $p->renewClient($admin(), (int) $client('private')['id'], 1));
});

test('rules: the difference can be free or for whole periods', function (): void {
    [$p, $seller, , $client] = shop();
    add($p, $seller(), 'karim', ['months' => '3']);
    $id = (int) $client('karim')['id'];
    rules($p, $seller(), ['diff' => 'full']);
    $bill = new Billing($p, $seller());
    same(200, $bill->upgradeFee([1], [1, 2], 3, 20));
    same(200, $bill->upgradeFee([1], [1, 2], 1, 31));
    same(600, $bill->upgradeFee([1], [1, 2], 1, 90));
    rules($p, $seller(), ['diff' => 'none']);
    same(0, $p->renewClient($seller(), $id, 0, '', null, ['groups' => ['1', '2']]));
    same('1,2', $client('karim')['groups']);
});

test('rules: removal at renewal when the admin allows it', function (): void {
    [$p, $seller, , $client] = shop();
    add($p, $seller(), 'karim', ['groups' => ['1', '2']]);
    $id = (int) $client('karim')['id'];
    rules($p, $seller(), ['remove' => 'anytime']);
    same(1000, $p->renewClient($seller(), $id, 1, '', null, ['groups' => ['1']]));
    same('1', $client('karim')['groups']);
});

test('rules: renewal opens only near the expiry date', function (): void {
    [$p, $seller, $admin, $client] = shop();
    add($p, $seller(), 'karim', ['months' => '3']);
    $id = (int) $client('karim')['id'];
    rules($p, $seller(), ['renew_days' => '10']);
    refused('Renewal opens on', fn() => $p->renewClient($seller(), $id, 1));
    same(0, $p->renewClient($admin(), $id, 1));
});

test('permissions: removing a package needs its own permission', function (): void {
    [$p, $seller, , $client] = shop();
    add($p, $seller(), 'karim', ['groups' => ['1', '2']]);
    $id = (int) $client('karim')['id'];
    rules($p, $seller(), ['remove' => 'anytime'], ['add', 'renew', 'addpack']);
    refused('may not remove packages', fn() => $p->renewClient($seller(), $id, 1, '', null, ['groups' => ['1']]));
    same('1,2', $client('karim')['groups']);
});
