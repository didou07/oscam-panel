<?php
declare(strict_types=1);

// nginx hands everything outside /assets/ to this file, the service worker included
if (parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) === '/sw.js') {
    header('Content-Type: text/javascript');
    readfile(__DIR__ . '/sw.js');
    exit;
}

require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__) . '/src/web.php';

// `php -S` serves existing files itself
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))
    && !str_ends_with(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '.php')) {
    return false;
}
web_run();
