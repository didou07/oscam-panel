<?php
declare(strict_types=1);

require __DIR__ . '/routes.php';

function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function icon(string $name): string
{
    return '<svg class="ic ic-' . $name . '" aria-hidden="true"><use href="#i-' . $name . '"/></svg>';
}

/** Puts an icon before known headings, labels, columns and plain buttons, on every page. */
function decorate(string $html): string
{
    static $groups = [
        'users' => 'Clients|Resellers', 
        'user' => 'My account', 
        'shield' => 'Two-factor sign-in|Sign-in|Login protection|Permissions|HTTPS certificate|Blocked sign-ins|Sign in', 
        'server' => 'Servers|Panel service', 
        'globe' => 'Free domain', 
        'calendar' => '+1 year|+30 days', 
        'clock' => 'Unlimited', 
        'box' => 'Bundles', 
        'coins' => 'Prices|Balance|Your balance|Deduct', 
        'sliders' => 'Settings|Limits|System', 
        'list' => 'Log|Details|Show text|Show', 
        'activity' => 'Cleanup', 
        'plus' => 'Add|Add reseller|Add a server', 
        'check' => 'Save', 'x' => 'Cancel', 'copy' => 'Copy|Copy text', 'share' => 'Share', 'search' => 'Search', 'back' => 'Back to clients', 
    ];
    static $map;
    if ($map === null) {
        $map = [];
        foreach ($groups as $ic => $keys) {
            foreach (explode('|', $keys) as $key) {
                $map[t($key)] = $ic;
            }
        }
        uksort($map, fn(string $a, string $b) => strlen($b) <=> strlen($a));
    }
    $words = implode('|', array_map(fn(string $w) => preg_quote($w, '~'), array_keys($map)));
    return preg_replace_callback("~(<(?:h1|h2|h3|summary|button|a)\\b[^>]*>(?:\\s*<span>\\d</span>)?)\\s*($words)(?=\\s*[<(])~u",
        fn(array $m) => $m[1] . '<i class="lb">' . icon($map[$m[2]]) . $m[2] . '</i>', $html) ?? $html;
}

/** Add the file time to the URL so browsers reload changed files. */
function asset(string $file): string
{
    return "/assets/$file?v=" . filemtime(dirname(__DIR__) . "/public/assets/$file");
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

/** A list with nothing in it: an icon, one line, and the next step if there is one. */
function empty_state(string $icon, string $text, string $action = ''): string
{
    return '<div class="panel empty">' . icon($icon) . '<p>' . e($text) . '</p>' . $action . '</div>';
}

/** A one-button POST form. */
function action_button(string $url, string $icon, string $label, string $class = '', string $confirm = ''): string
{
    return '<form method="post" action="' . e($url) . '"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>'
        . csrf_field() . (str_contains($class, 'icon')
            ? '<button class="btn ' . $class . '" title="' . e($label) . '" aria-label="' . e($label) . '">' . icon($icon)
            : '<button class="btn small ' . $class . '">' . icon($icon) . e($label)) . '</button></form>';
}

/** Package names as small tags, one each. An <i>, because choice boxes style every span. */
function tags(array $names): string
{
    return '<i class="tags">' . implode('', array_map(fn($n) => '<bdi>' . e($n) . '</bdi>', $names)) . '</i>';
}

/** Package checkboxes for the defined and selected packages. */
function group_boxes(Billing $bill, array $options, array $selected, bool $price = false, array $owned = [], bool $packsOnly = false): string
{
    $prices = $price ? $bill->prices() : [];
    $box = function (int $g) use ($bill, $selected, $prices, $price): string {
        $row = $price && $bill->bundlesOnly() ? [] : ($prices[$g] ?? []);
        ksort($row);
        $from = $row ? '<small>' . e(money(reset($row)) . ' / ' . months_label(key($row))) . '</small>' : '';
        // bundles-only: members stay ticked behind their bundle row
        $packed = $bill->bundlesOnly() && array_filter($bill->bundles(), fn(array $b) => in_array($g, $b['groups'], true));
        $hide = $price && !$row && ($packed || !in_array($g, $selected, true)) ? ' hidden' : '';
        return '<label' . $hide . '><input type="checkbox" name="groups[]" value="' . $g . '"' . (in_array($g, $selected, true) ? ' checked' : '') . '>'
            . '<span><b>' . e($bill->name($g)) . '</b>' . $from . '</span></label>';
    };
    $used = array_filter($bill->names()) + $bill->prices();
    $main = array_filter($options, fn(int $g) => isset($used[$g]) || in_array($g, $selected, true)) ?: array_slice($options, 0, 1);
    // hidden boxes for bundle members that are not listed
    $members = array_merge([], ...array_column($bill->bundles(), 'groups'));
    $unlisted = array_intersect(array_diff($options, $main), $members);
    $packs = '';
    foreach ($bill->bundles() as $b) {
        // a bundle may include packages the client already has
        if (!array_diff($b['groups'], $options, $owned) && array_diff($b['groups'], $owned)) {
            ksort($b['price']);
            $from = $price ? '<small>' . e(money(reset($b['price'])) . ' / ' . months_label(key($b['price']))) . '</small>' : '';
            $packs .= '<label><input type="checkbox" data-bundle="' . implode(',', $b['groups']) . '"' . (array_diff($b['groups'], $selected) ? '' : ' checked') . '>'
                . '<span><b>' . e(bidi($b['name'])) . '<em>' . tags(array_map($bill->name(...), $b['groups'])) . '</em></b>' . $from . '</span></label>';
        }
    }
    $singles = '<div class="choices picks">' . implode('', array_map($box, $main)) . '</div>'
        . ($unlisted ? '<div hidden>' . implode('', array_map($box, $unlisted)) . '</div>' : '');
    // $packsOnly keeps the single boxes hidden for bundle ticking
    return ($packs ? '<div class="choices picks packs">' . $packs . '</div>' : '') . ($packsOnly && $packs ? "<div hidden>$singles</div>" : $singles);
}

/** Durations with price and expiry. Null $balance is the admin; $trials adds a free day. */
function plan_options(Billing $bill, array $months, array $groups, string $from, ?int $balance, ?int $trials = null, ?int $wanted = null): array
{
    $from = max(date('Y-m-d'), $from);
    $out = [];
    foreach ($months as $m) {
        $cost = $balance === null ? null : $bill->quote($groups, $m);
        $out[] = ['months' => $m, 'label' => months_label($m), 'cost' => $cost, 'until' => Billing::addMonths($from, $m),
            'off' => $balance !== null && $cost === null];
    }
    if ($trials !== null) {
        $out[] = ['months' => 0, 'label' => t('One-day trial'), 'cost' => 0, 'until' => date('Y-m-d', strtotime('+1 day')), 'off' => $trials < 1];
    }
    // the duration asked for, else the first one the balance covers, else the first one sold
    $sold = array_filter($out, fn(array $o) => !$o['off']);
    $asked = array_filter($sold, fn(array $o) => $o['months'] === $wanted);
    $fits = array_filter($sold, fn(array $o) => $balance === null || $o['cost'] <= $balance);
    $pick = array_key_first($asked ?: $fits ?: $sold);
    foreach ($out as $i => &$o) {
        $o['checked'] = $i === $pick;
    }
    return $out;
}

/** A username stays left-to-right inside an Arabic sentence. */
function bidi_user(string $name): string
{
    return "\u{2066}$name\u{2069}";
}

/** Ledger notes are stored in English; show them in the visitor's language. */
function ledger_note(Billing $bill, string $note): string
{
    if (preg_match('/^New (.+): (\d+) month\(s\), groups ([\d,]+)$/D', $note, $m)) {
        $packages = implode(lang() === 'ar' ? '، ' : ', ', array_map(fn($g) => $bill->name((int) $g), explode(',', $m[3])));
        return sprintf(t('New client %s — %s — %s'), bidi_user($m[1]), months_label((int) $m[2]), $packages);
    }
    if (preg_match('/^Renew (.+): 0 month\(s\), groups ([\d,]+)$/D', $note, $m)) {
        return sprintf(t('Upgrade of %s — %s'), bidi_user($m[1]), implode(' + ', array_map(fn($g) => $bill->name((int) $g), explode(',', $m[2]))));
    }
    if (preg_match('/^Renew (.+): (\d+) month\(s\)(?:, groups ([\d,]+))?$/D', $note, $m)) {
        $text = sprintf(t('Renewal of %s — %s'), bidi_user($m[1]), months_label((int) $m[2]));
        if (isset($m[3])) {
            $text .= ' — ' . implode(' + ', array_map(fn($g) => $bill->name((int) $g), explode(',', $m[3])));
        }
        return $text;
    }
    return t($note);
}

/** What was typed, so a refused form does not come back empty. */
function keep_input(): void
{
    $_SESSION['old'] = array_intersect_key($_POST, array_flip(['username', 'password', 'groups', 'months', 'expire_date', 'wilaya']));
}

/** The database keeps UTC; pages show the configured time zone. */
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
    require dirname(__DIR__) . "/src/views/$template.php";
    $body = ob_get_clean();
    $flash = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    // the admin is told about a newer release on every page
    $newer = ($user['role'] ?? '') === 'admin' && empty($_SESSION['weak'])
        ? (new System())->updater(dirname(panel_boot()->db->path) . '/releases.json')->newer(PANEL_VERSION) : null;
    require dirname(__DIR__) . '/src/views/layout.php';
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

/** A form field from the request, always a string. */
function post(string $key): string
{
    return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
}

function client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
}

function web_run(): void
{
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store');

    $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    try {
        $panel = panel_boot();
        $keep = 30 * 86400;
        $dir = dirname($panel->db->path) . '/sessions';
        if (!is_dir($dir)) {
            mkdir($dir, 0700);
        }
        // separate folder, so system cleanup does not end sessions
        ini_set('session.save_path', $dir);
        ini_set('session.gc_maxlifetime', (string) $keep);
        ini_set('session.gc_probability', '1');
        // Lax keeps the sign-in when the panel is opened from a link
        session_name('panel');
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => (bool) $panel->cfg['security']['secure_cookies'], 'path' => '/']);
        ini_set('session.use_strict_mode', '1');
        session_start();
        $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
        if (isset($_SESSION['seen']) && time() - $_SESSION['seen'] > (empty($_SESSION['remember']) ? 1800 : $keep)) {
            $_SESSION = ['csrf' => bin2hex(random_bytes(32))];
        }
        // the list's own refresh must not keep an idle session alive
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

        // [method, pattern, who (guest|user|admin|permission), handler]
        foreach (array_merge(auth_routes(), client_routes(), admin_routes()) as [$m, $pattern, $who, $handler]) {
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
