<?php
declare(strict_types=1);

require __DIR__ . '/web/helpers.php';
require __DIR__ . '/web/components.php';
require __DIR__ . '/routes.php';

function web_run(): void
{
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store');

    $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    try {
        $panel = $GLOBALS['panel'] = panel_boot();
        $keep = 30 * 86400;
        $dir = dirname($panel->db->path) . '/sessions';
        if (!is_dir($dir)) {
            mkdir($dir, 0700);
        }
        ini_set('session.save_path', $dir);
        ini_set('session.gc_maxlifetime', (string) $keep);
        ini_set('session.gc_probability', '1');
        // Lax keeps links signed in
        session_name('panel');
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => (bool) $panel->cfg['security']['secure_cookies'], 'path' => '/']);
        ini_set('session.use_strict_mode', '1');
        session_start();
        $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
        if (isset($_SESSION['seen']) && time() - $_SESSION['seen'] > (empty($_SESSION['remember']) ? 1800 : $keep)) {
            $_SESSION = ['csrf' => bin2hex(random_bytes(32))];
        }
        // auto refresh does not extend session
        if (!isset($_SERVER['HTTP_X_AUTO'])) {
            $_SESSION['seen'] = time();
        }
        if (!empty($_SESSION['remember'])) {
            $cookie = session_get_cookie_params();
            unset($cookie['lifetime']);
            setcookie(session_name(), session_id(), ['expires' => time() + $keep] + $cookie);
        }

        $user = isset($_SESSION['uid']) ? $panel->db->one('SELECT * FROM users WHERE id=?', [$_SESSION['uid']]) : null;
        if ($user && (!$user['active'] || $user['session_rev'] !== $_SESSION['rev'] || !ip_allowed($user))) {
            $user = null;
            unset($_SESSION['uid']);
        }
        $GLOBALS['user'] = $user;

        if ($method === 'POST' && !hash_equals($_SESSION['csrf'], post('csrf'))) {
            view('error', ['message' => 'Your session expired. Go back, reload the page and try again.'], 403);
            return;
        }

        foreach (routes() as [$m, $pattern, $who, $handler]) {
            if ($m !== $method || !preg_match('#^' . $pattern . '$#D', $path, $args)) {
                continue;
            }
            if ($who !== 'guest') {
                if (!$user) {
                    go('/login');
                }
                if ($who === 'admin' && $user['role'] !== 'admin' || !in_array($who, ['admin', 'user'], true) && !Panel::can($user, $who)) {
                    view('error', ['message' => 'You are not allowed to do this.'], 403);
                    return;
                }
                if (!empty($_SESSION['weak']) && !str_starts_with($path, '/account') && $path !== '/logout') {
                    flash(t('Change the default password to continue.'), 'notice');
                    go('/account');
                }
            }
            try {
                $handler($panel, $user, ...array_slice($args, 1));
            } catch (UserError | ApiDown | ApiRejected $ex) {
                flash($ex->getMessage(), 'err');
                go($method === 'POST' ? ($_SESSION['back'] ?? '/') : '/');
            }
            return;
        }
        view('error', ['message' => 'Page not found.'], 404);
    } catch (Throwable $ex) {
        error_log((string) $ex);
        http_response_code(500);
        echo 'The panel hit an internal error. See the PHP error log.';
    }
}
