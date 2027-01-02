<?php
declare(strict_types=1);

/** A panel with two priced packages, one bundle and a seller holding 10000. */
function shop(): array
{
    scratch();
    $p = panel_boot();
    $admin = $p->createUser('boss', 'Boss-Passw0rd', 'admin');
    $seller = $p->createUser('seller', 'Sell-Passw0rd', 'reseller');
    $p->db->run("UPDATE users SET perms='add,edit,delete,toggle,rename', groups='1,2' WHERE id=?", [$seller]);
    (new Billing($p))->savePrices(['months' => ['1', '3'], 'name' => [1 => 'One', 2 => 'Two'],
        'price' => [1 => [1 => '1000', 3 => '2700'], 2 => [1 => '500', 3 => '1400']],
        'bundle' => [['name' => 'Both', 'groups' => ['1', '2'], 'price' => [1 => '1200', 3 => '3300']]]]);
    $p->db->tx(fn() => (new Billing($p))->move($seller, 10000, 'Top-up', 'boss'));
    $user = fn(int $id): array => $p->db->one('SELECT * FROM users WHERE id=?', [$id]);
    $client = fn(string $name): ?array => $p->db->one("SELECT * FROM clients WHERE username=? AND sync_op<>'delete'", [$name]);
    return [$p, fn() => $user($seller), fn() => $user($admin), $client];
}

function add(Panel $p, array $by, string $name, array $more = []): int
{
    return $p->addClient($by, ['username' => $name, 'password' => 'secret12', 'groups' => ['1'], 'months' => '1', ...$more]);
}

test('billing: the cheapest of single prices and bundle', function (): void {
    [$p] = shop();
    $bill = new Billing($p);
    same(1000, $bill->cost('1', 1));
    same(1200, $bill->cost('1,2', 1));
    refused('duration', fn() => $bill->cost('1', 6));
});

test('billing: a new client is charged and dated', function (): void {
    [$p, $seller, , $client] = shop();
    same(1000, add($p, $seller(), 'karim'));
    same(9000, (int) $seller()['balance']);
    same(Billing::addMonths(date('Y-m-d'), 1), $client('karim')['expire_date']);
    same('secret12', $p->password($client('karim')));
});

test('billing: not enough balance leaves nothing behind', function (): void {
    [$p, $seller, , $client] = shop();
    $p->db->run("UPDATE users SET balance=10 WHERE role='reseller'");
    refused('Not enough balance', fn() => add($p, $seller(), 'karim'));
    same(null, $client('karim'));
    same(10, (int) $seller()['balance']);
});

test('billing: the same renewal is not charged twice', function (): void {
    [$p, $seller, , $client] = shop();
    add($p, $seller(), 'karim');
    $c = $client('karim');
    same(1000, $p->renewClient($seller(), (int) $c['id'], 1, '', $c['expire_date']));
    refused('Already renewed', fn() => $p->renewClient($seller(), (int) $c['id'], 1, '', $c['expire_date']));
    same(8000, (int) $seller()['balance']);
});

test('billing: adding a package charges only the days left', function (): void {
    [$p, $seller, , $client] = shop();
    add($p, $seller(), 'karim');
    $c = $client('karim');
    $days = Billing::daysLeft($c['expire_date']);
    $fee = $p->renewClient($seller(), (int) $c['id'], 0, '', $c['expire_date'], ['groups' => ['1', '2']]);
    same((int) ceil(200 * $days * 12 / 365), $fee);
    same('1,2', $client('karim')['groups']);
    same($c['expire_date'], $client('karim')['expire_date']);
});

test('billing: a seller cannot drop a paid package early', function (): void {
    [$p, $seller, , $client] = shop();
    add($p, $seller(), 'karim', ['groups' => ['1', '2']]);
    $c = $client('karim');
    refused('paid days', fn() => $p->renewClient($seller(), (int) $c['id'], 1, '', $c['expire_date'], ['groups' => ['1']]));
});

test('clients: a seller sees only their own', function (): void {
    [$p, $seller, $admin, $client] = shop();
    add($p, $admin(), 'private');
    refused('Client not found', fn() => $p->client($seller(), (int) $client('private')['id']));
    same('private', $p->client($admin(), (int) $client('private')['id'])['username']);
});

test('clients: rename keeps the password and removes the old account', function (): void {
    [$p, $seller, , $client] = shop();
    add($p, $seller(), 'karim');
    $p->editClient($seller(), (int) $client('karim')['id'], ['username' => 'karim2']);
    same('secret12', $p->password($client('karim2')));
    same('delete', $p->db->value("SELECT sync_op FROM clients WHERE username='karim'"));
});

test('clients: username taken, client limit, allowed groups', function (): void {
    [$p, $seller] = shop();
    add($p, $seller(), 'karim');
    refused('already in use', fn() => add($p, $seller(), 'karim'));
    refused('only use groups', fn() => add($p, $seller(), 'other', ['groups' => ['3']]));
    $p->db->run("UPDATE users SET max_clients=1 WHERE role='reseller'");
    refused('limit', fn() => add($p, $seller(), 'other'));
});

test('clients: one free trial a day', function (): void {
    [$p, $seller, , $client] = shop();
    $p->db->run("UPDATE users SET trial_limit=1 WHERE role='reseller'");
    same(0, add($p, $seller(), 'try1', ['months' => '0']));
    same(1, (int) $client('test-try1')['trial']);
    refused('No trials', fn() => add($p, $seller(), 'try2', ['months' => '0']));
});

test('trial: an ended trial is removed', function (): void {
    [$p, $seller] = shop();
    $p->db->run("UPDATE users SET trial_limit=10 WHERE role='reseller'");
    add($p, $seller(), 'tmp1', ['months' => '0']);
    $p->db->run("UPDATE clients SET expire_date='2000-01-01' WHERE username='tmp1'");
    $p->cron();
    same(0, (int) $p->db->value("SELECT COUNT(*) FROM clients WHERE username='tmp1' AND sync_op<>'delete'"));
});

test('points: earned on sales and moved to the balance', function (): void {
    [$p, $seller] = shop();
    add($p, $seller(), 'paid1');
    same(50, (int) $seller()['points']);
    $p->db->run("UPDATE users SET points=100");
    (new Billing($p))->redeem((int) $seller()['id']);
    same(9100, (int) $seller()['balance']);
    same(0, (int) $seller()['points']);
});

test('trial: prefixed, and renamed when it becomes paid', function (): void {
    [$p, $seller, , $client] = shop();
    $p->db->run("UPDATE users SET trial_limit=10 WHERE role='reseller'");
    add($p, $seller(), 'demo', ['months' => '0']);
    $id = (int) $client('test-demo')['id'];
    $p->renewClient($seller(), $id, 1);
    same('demo', $p->renamedTo);
    same(0, (int) $client('demo')['trial'] % 2);
    refused('trials only', fn() => add($p, $seller(), 'test-paid'));
});

test('trial: the test- prefix can be switched off', function (): void {
    [$p, $seller, , $client] = shop();
    $p->db->run("UPDATE users SET trial_limit=10 WHERE role='reseller'");
    $p->db->run("REPLACE INTO settings(key,value) VALUES('trial_prefix','0')");
    add($p, $seller(), 'demo', ['months' => '0']);
    same(1, (int) $client('demo')['trial']);
});

test('clients: cron removes long expired accounts', function (): void {
    [$p, , $admin, $client] = shop();
    add($p, $admin(), 'old');
    $p->db->run("UPDATE clients SET expire_date='2000-01-01'");
    $p->saveSettings(['purge_expired_days' => '30']);
    same(1, $p->cron()['purged']);
    same(null, $client('old'));
});

test('database: stays at version 6 so older releases can open it', function (): void {
    scratch();
    same(6, (int) panel_boot()->db->value('PRAGMA user_version'));
});

test('database: a version 7 file written by 1.8 goes back to 6', function (): void {
    scratch();
    panel_boot()->db->run('PRAGMA user_version=7');
    same(6, (int) panel_boot()->db->value('PRAGMA user_version'));
});

test('trial: adding a package is free and writes no movement', function (): void {
    [$p, $seller, , $client] = shop();
    $p->db->run("UPDATE users SET trial_limit=1 WHERE role='reseller'");
    add($p, $seller(), 'try1', ['months' => '0']);
    $c = $client('test-try1');
    same(0, $p->renewClient($seller(), (int) $c['id'], 0, '', $c['expire_date'], ['groups' => ['1', '2']]));
    same('1,2', $client('test-try1')['groups']);
    same(1, (int) $client('test-try1')['trial'], 'still a trial:');
    same(10000, (int) $seller()['balance']);
    same(1, (int) $p->db->value('SELECT COUNT(*) FROM ledger'), 'only the top-up:');
});

test('trial: renewing with a new package charges the subscription only', function (): void {
    [$p, $seller, , $client] = shop();
    $p->db->run("UPDATE users SET trial_limit=1 WHERE role='reseller'");
    add($p, $seller(), 'try1', ['months' => '0']);
    $c = $client('test-try1');
    same(1200, $p->renewClient($seller(), (int) $c['id'], 1, '', $c['expire_date'], ['groups' => ['1', '2']]));
    same(8800, (int) $seller()['balance']);
    same(2, (int) $client('try1')['trial'], 'trial ended, OSCam limits still to restore:');
});
