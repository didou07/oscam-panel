<?php
declare(strict_types=1);

// Every page of the panel: [method, path pattern, who may use it, handler].
// `who` is 'guest', 'user', 'admin' or a seller permission.

require __DIR__ . '/routes/auth.php';
require __DIR__ . '/routes/account.php';
require __DIR__ . '/routes/clients.php';
require __DIR__ . '/routes/client_list.php';
require __DIR__ . '/routes/client_form.php';
require __DIR__ . '/routes/balance.php';
require __DIR__ . '/routes/resellers.php';
require __DIR__ . '/routes/prices.php';
require __DIR__ . '/routes/servers.php';
require __DIR__ . '/routes/system.php';
require __DIR__ . '/routes/settings.php';
require __DIR__ . '/routes/audit.php';

function routes(): array
{
    return array_merge(
        auth_routes(),
        account_routes(),
        clients_routes(),
        balance_routes(),
        resellers_routes(),
        prices_routes(),
        servers_routes(),
        system_routes(),
        settings_routes(),
        audit_routes(),
    );
}
