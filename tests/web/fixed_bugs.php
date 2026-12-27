<?php
declare(strict_types=1);

// One test for each bug that was fixed, so that it does not come back.

test('bug: searching the log for _ or % matches only those characters, also when clearing', function (): void {
    [$base, $p] = site();
    $p->audit('seller_a', 'client_add', 'one');
    $p->audit('sellerXa', 'client_add', 'two');
    $b = (new Browser($base))->signIn('boss', 'Boss-Passw0rd');
    $b->get('/audit?q=seller_a');
    $b->sees('>one<');
    ok(!str_contains($b->body, '>two<'), 'the search also shows sellerXa');
    $b->post('/audit/clear', ['q' => 'seller_a', 'type' => '']);
    same(0, (int) $p->db->value("SELECT COUNT(*) FROM audit WHERE actor='seller_a'"));
    same(1, (int) $p->db->value("SELECT COUNT(*) FROM audit WHERE actor='sellerXa'"), 'rows of another account:');
});

test('bug: signing out is written in the log', function (): void {
    [$base, $p] = site();
    $b = (new Browser($base))->signIn('boss', 'Boss-Passw0rd');
    $b->get('/');
    $b->post('/logout', [], false);
    same(1, (int) $p->db->value("SELECT COUNT(*) FROM audit WHERE action='logout' AND actor='boss'"));
});

test('bug: an allowed IPv6 address matches however it was typed', function (): void {
    $_SERVER['REMOTE_ADDR'] = '2001:db8::1';
    ok(ip_allowed(['allowed_ips' => '2001:DB8:0:0:0:0:0:1']), 'long form refused');
    ok(ip_allowed(['allowed_ips' => '10.0.0.1,2001:db8::1']), 'short form refused');
    ok(!ip_allowed(['allowed_ips' => '2001:db8::2']), 'another address accepted');
    ok(ip_allowed(['allowed_ips' => '']), 'no list must allow all');
    unset($_SERVER['REMOTE_ADDR']);
});

test('bug: searching for 0 is kept by the sort and filter links', function (): void {
    [$base, $p] = site();
    $b = (new Browser($base))->signIn('boss', 'Boss-Passw0rd');
    $b->get('/clients/new');
    $b->post('/clients/new', ['username' => 'box0', 'password' => 'secret12', 'groups' => ['1']]);
    $b->get('/?q=0');
    $b->sees('/?sort=name&amp;q=0');
});
