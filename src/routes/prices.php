<?php
declare(strict_types=1);

// Packages and prices (admin).

function prices_routes(): array
{
    return [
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
    ];
}
