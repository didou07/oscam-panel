<?php
declare(strict_types=1);

const PANEL_VERSION = '1.1';

require __DIR__ . '/support/text.php';
require __DIR__ . '/support/wilayas.php';

require __DIR__ . '/Db.php';
require __DIR__ . '/Security.php';
require __DIR__ . '/Validator.php';
require __DIR__ . '/OscamApi.php';
require __DIR__ . '/Panel.php';
require __DIR__ . '/Billing.php';
require __DIR__ . '/LoginGuard.php';
require __DIR__ . '/System.php';
require_once __DIR__ . '/Updater.php';
require __DIR__ . '/DuckDns.php';

function panel_boot(): Panel
{
    $file = getenv('PANEL_CONFIG') ?: dirname(__DIR__) . '/config.php';
    if (!is_file($file)) {
        throw new RuntimeException('config.php is missing. Run: php bin/panel init');
    }

    $cfg = require $file;
    if (!is_array($cfg) || empty($cfg['app_key']) || empty($cfg['oscam']['url'])) {
        throw new RuntimeException('config.php is incomplete. Run: php bin/panel init');
    }

    $cfg = array_replace_recursive([
        'timezone' => 'Africa/Algiers',
        'oscam' => ['url' => '', 'username' => '', 'password' => ''],
        'security' => ['secure_cookies' => true],
        'ignored_users' => [],
    ], $cfg);

    if (!in_array(strtolower((string) parse_url($cfg['oscam']['url'], PHP_URL_SCHEME)), ['http', 'https'], true)) {
        throw new RuntimeException('OSCam URL must use HTTP or HTTPS.');
    }
    date_default_timezone_set($cfg['timezone']);
    return new Panel($cfg);
}
