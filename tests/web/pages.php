<?php
declare(strict_types=1);

test('web: sign-in, wrong password, block', function (): void {
    [$base, $p] = site();
    $b = new Browser($base);
    $b->get('/');
    same('/login', $b->location);
    $b->signIn('boss', 'wrong');
    $b->sees('Attempts left: 4');
    for ($i = 0; $i < 4; $i++) {
        $b->post('/login', ['username' => 'boss', 'password' => 'wrong']);
    }
    $b->post('/login', ['username' => 'boss', 'password' => 'Boss-Passw0rd']);
    $b->sees('Blocked after too many wrong attempts');
    same(1, (int) $p->db->value('SELECT COUNT(*) FROM ip_fails'));
});

test('web: a form without its token is refused', function (): void {
    [$base] = site();
    $b = (new Browser($base))->signIn('boss', 'Boss-Passw0rd');
    $b->post('/settings', ['csrf' => 'bad'], false);
    same(403, $b->status);
});

test('web: the default password must be changed first', function (): void {
    [$base, $p] = site();
    $p->db->run('UPDATE users SET pw_hash=?', [Security::hash('admin')]);
    $b = (new Browser($base))->signIn('boss', 'admin');
    $b->get('/prices');
    same('/account', $b->location);
});

test('web: every admin page opens, and sellers are kept out', function (): void {
    [$base, $p] = site();
    $admin = (new Browser($base))->signIn('boss', 'Boss-Passw0rd');
    $admin->post('/resellers', ['username' => 'seller', 'password' => 'Sell-Passw0rd']);
    $id = (int) $p->db->value("SELECT id FROM users WHERE username='seller'");
    $pages = ['/resellers', "/resellers/$id", '/prices', '/system', '/settings', '/audit'];
    foreach ([...$pages, '/', '/account', '/balance', '/clients/new'] as $path) {
        $admin->get($path);
        same(200, $admin->status, $path);
        $admin->sees('</html>');
    }
    $seller = (new Browser($base))->signIn('seller', 'Sell-Passw0rd');
    foreach ($pages as $path) {
        $seller->get($path);
        same(403, $seller->status, $path);
    }
    foreach (['/', '/account', '/balance', '/clients/new'] as $path) {
        $seller->get($path);
        same(200, $seller->status, $path);
    }
    $seller->get('/nothing');
    same(404, $seller->status);
});

test('web: client from creation to deletion, as OSCam sees it', function (): void {
    [$base, $p, $fake] = site();
    $b = (new Browser($base))->signIn('boss', 'Boss-Passw0rd');
    $b->get('/clients/new');
    $b->post('/clients/new', ['username' => 'karim', 'password' => 'secret12', 'groups' => ['1'], 'expire_date' => '2040-01-01']);
    $b->sees('Client added.');
    same('secret12', oscam_users($fake)['karim']['pwd']);
    $id = (int) $p->db->value("SELECT id FROM clients WHERE username='karim'");
    foreach (["/clients/$id/edit", "/clients/$id/renew", "/clients/$id/card", '/?q=kar', '/?state=active&sort=name'] as $path) {
        $b->get($path);
        same(200, $b->status, $path);
        $b->sees('karim');
    }
    $b->post("/clients/$id/edit", ['username' => 'karim', 'password' => 'newpass99', 'groups' => ['1', '2'], 'expire_date' => '2040-01-01']);
    $b->sees('Client saved.');
    same('newpass99', oscam_users($fake)['karim']['pwd']);
    $b->post("/clients/$id/renew", ['months' => '1', 'expect' => '2040-01-01']);
    $b->sees('Client renewed.');
    same('2040-02-01', oscam_users($fake)['karim']['expdate']);
    $b->post("/clients/$id/toggle");
    same('1', oscam_users($fake)['karim']['disabled']);
    $b->post('/clients/bulk', ['action' => 'enable', 'ids' => [(string) $id]]);
    same('0', oscam_users($fake)['karim']['disabled']);
    $b->post("/clients/$id/delete");
    $b->sees('Client deleted.');
    same([], oscam_users($fake));
});

test('web: prices, seller settings, balance and movements', function (): void {
    [$base, $p] = site();
    $b = (new Browser($base))->signIn('boss', 'Boss-Passw0rd');
    $b->get('/prices');
    $b->post('/prices', ['months' => ['1'], 'name' => [1 => 'Gold'], 'price' => [1 => [1 => '900']]]);
    $b->sees('Prices saved');
    $b->sees('Gold');
    $b->post('/resellers', ['username' => 'seller', 'password' => 'Sell-Passw0rd']);
    $id = (int) $p->db->value("SELECT id FROM users WHERE username='seller'");
    $b->post("/resellers/$id", ['username' => 'seller', 'active' => '1', 'perms' => ['add', 'renew', 'addpack', 'removepack', 'edit'], 'groups' => ['1'], 'max_clients' => '5']);
    $b->sees('Reseller saved');
    $b->get("/resellers/$id");
    $b->post("/resellers/$id/balance", ['amount' => '2000', 'op' => 'add']);
    $b->sees('Balance updated');
    $b->post("/resellers/$id/balance", ['amount' => '500', 'op' => 'deduct']);
    same(1500, (int) $p->db->value('SELECT balance FROM users WHERE id=?', [$id]));

    $s = (new Browser($base))->signIn('seller', 'Sell-Passw0rd');
    $s->get('/clients/new');
    $s->post('/clients/new', ['username' => 'amine', 'password' => 'secret12', 'groups' => ['1'], 'months' => '1']);
    $s->sees('900 DZD was deducted');
    $s->get('/balance');
    $s->sees('amine');
    $s->sees('600');
    $cid = (int) $p->db->value("SELECT id FROM clients WHERE username='amine'");
    $s->get("/clients/$cid/package");
    same(200, $s->status);
    $s->post("/clients/$cid/delete", [], false);
    same(403, $s->status);

    $b->get("/resellers/$id");
    $b->post("/resellers/$id/delete");
    $b->sees('Reseller deleted');
    same(0, (int) $p->db->value("SELECT COUNT(*) FROM users WHERE role='reseller'"));
    $b->get('/balance');
    $b->post('/balance/clear');
    same(0, (int) $p->db->value('SELECT COUNT(*) FROM ledger'));
});

test('web: cccam info, settings, account and two-factor', function (): void {
    [$base, $p] = site();
    $b = (new Browser($base))->signIn('boss', 'Boss-Passw0rd');
    $b->get('/account');
    $b->post('/account/cccam', ['cccam_name' => 'Main', 'cccam_host' => 'example.org', 'cccam_port' => '12000']);
    same('example.org', $p->cccamFor(999)['host']);
    $b->get('/settings');
    $b->post('/settings', ['ban_after' => '7']);
    $b->sees('Settings saved');
    same(7, $p->setting('ban_after'));
    $b->get('/account');
    preg_match('/secret=([A-Z2-7]{32})/', $b->body, $m) || preg_match('/\b([A-Z2-7]{32})\b/', str_replace(' ', '', $b->body), $m);
    ok($m, 'no 2FA secret on the account page');
    $b->post('/account/2fa', ['password' => 'Boss-Passw0rd', 'code' => Security::totpCode($m[1], intdiv(time(), 30))]);
    $b->sees('Two-factor sign-in is on');
    $b->post('/account/password', ['current' => 'Boss-Passw0rd', 'new' => 'Other-Passw0rd', 'username' => 'chief']);
    $b->sees('Account saved');
    $b->get('/');
    same(200, $b->status);
    $b->post('/logout', [], false);
    same('/login', $b->location);
});

test('web: the system page asks the root helper for an update only for a real release', function (): void {
    [$base] = site();
    $b = (new Browser($base))->signIn('boss', 'Boss-Passw0rd');
    $b->get('/system');
    $b->post('/system/update/v9.9');
    $b->sees('This version is not available');
});

test('web: seller rules and the admin\'s own permissions are saved and shown', function (): void {
    [$base, $p] = site();
    $b = (new Browser($base))->signIn('boss', 'Boss-Passw0rd');
    $b->post('/resellers', ['username' => 'seller', 'password' => 'Sell-Passw0rd']);
    $id = (int) $p->db->value("SELECT id FROM users WHERE username='seller'");
    $b->post("/resellers/$id", ['username' => 'seller', 'active' => '1', 'perms' => ['add'], 'groups' => ['1'],
        'max_clients' => '0', 'rules_sent' => '1', 'diff' => 'full', 'remove' => 'anytime', 'renew_days' => '7']);
    $b->sees('Reseller saved');
    same(['diff' => 'full', 'remove' => 'anytime', 'renew_days' => 7], $p->rulesOf($id));
    $b->get("/resellers/$id");
    $b->sees('Package difference');
    $b->post('/account/perms', ['perms' => ['add']]);
    $b->sees('Account saved');
    $b->post('/clients/1/delete', [], false);
    same(403, $b->status);
    $b->get('/account');
    same(200, $b->status);
});

test('web: edit, delete and disable are refused without the permission', function (): void {
    [$base, $p] = site();
    $admin = (new Browser($base))->signIn('boss', 'Boss-Passw0rd');
    $admin->get('/clients/new');
    $admin->post('/clients/new', ['username' => 'karim', 'password' => 'secret12', 'groups' => ['1'], 'expire_date' => '2040-01-01']);
    $id = (int) $p->db->value("SELECT id FROM clients WHERE username='karim'");
    $sid = $p->createUser('seller', 'Sell-Passw0rd', 'reseller');
    $p->db->run('UPDATE clients SET reseller_id=? WHERE id=?', [$sid, $id]);
    $p->db->run("UPDATE users SET perms='add,-edit,-delete,-toggle' WHERE id=?", [$sid]);
    $before = $p->db->one('SELECT * FROM clients WHERE id=?', [$id]);
    $seller = (new Browser($base))->signIn('seller', 'Sell-Passw0rd');
    $seller->get("/clients/$id/edit");
    same(403, $seller->status);
    foreach (["/clients/$id/edit", "/clients/$id/delete", "/clients/$id/toggle"] as $path) {
        $seller->get('/');
        $seller->post($path, [], false);
        same(403, $seller->status, $path);
    }
    foreach (['delete', 'disable', 'enable'] as $action) {
        $seller->get('/');
        $seller->post('/clients/bulk', ['action' => $action, 'ids' => [$id]]);
    }
    same($before, $p->db->one('SELECT * FROM clients WHERE id=?', [$id]));
});

test('web: update alerts off means no update check', function (): void {
    [$base, $p] = site();
    $b = (new Browser($base))->signIn('boss', 'Boss-Passw0rd');
    $b->get('/system');
    $b->sees('Check now');
    $b->post('/system/update-check', []);
    ok(!$p->updatesOn(), 'update alerts stayed on');
    ok(!str_contains($b->body, 'Check now'), 'check button still shown');
    $b->post('/system/update-check', ['on' => '1']);
    ok($p->updatesOn(), 'update alerts stayed off');
});
