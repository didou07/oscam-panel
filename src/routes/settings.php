<?php
declare(strict_types=1);

// Settings (admin).

function settings_routes(): array
{
    return [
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
    ];
}
