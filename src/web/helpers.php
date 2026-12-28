<?php
declare(strict_types=1);

// Small helpers used by the routes and the views.

function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function icon(string $name): string
{
    return '<svg class="ic ic-' . $name . '" aria-hidden="true"><use href="#i-' . $name . '"/></svg>';
}

function asset(string $file): string
{
    return "/assets/$file?v=" . filemtime(dirname(__DIR__, 2) . "/public/assets/$file");
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

function keep_input(): void
{
    $_SESSION['old'] = array_intersect_key($_POST, array_flip(['username', 'password', 'groups', 'months', 'expire_date', 'wilaya']));
}

function local_time(string $utc, string $format = 'Y-m-d H:i'): string
{
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format($format);
}

function view(string $template, array $vars = [], int $status = 200): void
{
    http_response_code($status);
    $user = $vars['user'] ?? $GLOBALS['user'] ?? null;
    extract($vars);
    ob_start();
    require dirname(__DIR__, 2) . "/src/views/$template.php";
    $body = ob_get_clean();
    $flash = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    $newer = ($user['role'] ?? '') === 'admin' && empty($_SESSION['weak']) && $GLOBALS['panel']->updatesOn()
        ? (new System())->updater(dirname($GLOBALS['panel']->db->path) . '/releases.json')->newer(PANEL_VERSION) : null;
    require dirname(__DIR__, 2) . '/src/views/layout.php';
}

function flash(string $text, string $kind = 'ok'): void
{
    $_SESSION['flash'][] = [$kind, t($text)];
}

function go(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}

function post(string $key): string
{
    return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
}

function client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
}
