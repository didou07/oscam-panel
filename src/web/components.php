<?php
declare(strict_types=1);

// Pieces of HTML shared by several pages.

function decorate(string $html): string
{
    static $groups = [
        'users' => 'Clients', 
        'store' => 'Resellers', 
        'user' => 'My account', 
        'shield' => 'Two-factor sign-in|Sign-in|Login protection|Permissions|HTTPS certificate|Blocked sign-ins|Sign in', 
        'server' => 'CCcam info|Servers|Panel service', 
        'globe' => 'Free domain', 
        'box' => 'Bundles', 
        'chart' => 'Prices', 
        'wallet' => 'Balance|Your balance', 'clock' => 'Trials', 
        'coins' => 'Deduct|Points', 
        'renew' => 'Renew', 
        'sliders' => 'Settings|Limits|System', 
        'swap' => 'Movements', 'history' => 'Log', 'list' => 'Details|Show text|Show', 
        'activity' => 'Cleanup', 
        'plus' => 'Add|Add a server', 'user-plus' => 'Add reseller', 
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

function admin_star(bool $admin): string
{
    return $admin ? '<span class="star" role="img" title="' . e(t('Admin')) . '" aria-label="' . e(t('Admin')) . '">★</span>' : '';
}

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

function tags(array $names): string
{
    return '<i class="tags">' . implode('', array_map(fn($n) => '<bdi>' . e($n) . '</bdi>', $names)) . '</i>';
}

function group_boxes(Billing $bill, array $options, array $selected, bool $price = false, array $owned = [], bool $packsOnly = false): string
{
    $prices = $price ? $bill->prices() : [];
    $box = function (int $g) use ($bill, $selected, $prices, $price): string {
        $row = $price && $bill->bundlesOnly() ? [] : ($prices[$g] ?? []);
        ksort($row);
        $from = $row ? '<small>' . e(money(reset($row)) . ' / ' . months_label(key($row))) . '</small>' : '';
        $only = $price && !$row ? ' data-packonly' : '';
        $hide = $only ? ' hidden' : '';
        return '<label' . $hide . '><input type="checkbox" name="groups[]" value="' . $g . '"' . (in_array($g, $selected, true) ? ' checked' : '') . $only . '>'
            . '<span><b>' . e($bill->name($g)) . '</b>' . $from . '</span></label>';
    };
    $used = array_filter($bill->names()) + $bill->prices();
    $main = array_filter($options, fn(int $g) => isset($used[$g]) || in_array($g, $selected, true)) ?: array_slice($options, 0, 1);
    $members = array_merge([], ...array_column($bill->bundles(), 'groups'));
    $unlisted = array_intersect(array_diff($options, $main), $members);
    $packs = '';
    foreach ($bill->bundles() as $b) {
        if (!array_diff($b['groups'], $options, $owned) && array_diff($b['groups'], $owned)) {
            ksort($b['price']);
            $from = $price ? '<small>' . e(money(reset($b['price'])) . ' / ' . months_label(key($b['price']))) . '</small>' : '';
            $packs .= '<label><input type="checkbox" data-bundle="' . implode(',', $b['groups']) . '"' . (array_diff($b['groups'], $selected) ? '' : ' checked') . '>'
                . '<span><b>' . e(bidi($b['name'])) . '<em>' . tags(array_map($bill->name(...), $b['groups'])) . '</em></b>' . $from . '</span></label>';
        }
    }
    $singles = '<div class="choices picks">' . implode('', array_map($box, $main)) . '</div>'
        . ($unlisted ? '<div hidden>' . implode('', array_map($box, $unlisted)) . '</div>' : '');
    return ($packs ? '<div class="choices picks packs">' . $packs . '</div>' : '') . ($packsOnly && $packs ? "<div hidden>$singles</div>" : $singles);
}

function plan_options(Billing $bill, array $months, array $groups, string $from, ?int $balance, ?int $trials = null, ?int $wanted = null, string $hours = ''): array
{
    $from = max(date('Y-m-d'), $from);
    $out = [];
    foreach ($months as $m) {
        $cost = $balance === null ? null : $bill->quote($groups, $m);
        $out[] = ['months' => $m, 'label' => months_label($m), 'cost' => $cost, 'until' => Billing::addMonths($from, $m),
            'off' => $balance !== null && $cost === null];
    }
    if ($trials !== null) {
        $out[] = ['months' => 0, 'label' => t('One-day trial') . ($hours === '' ? '' : " \u{2066}($hours)\u{2069}"), 'cost' => 0, 'until' => date('Y-m-d', strtotime('+1 day')), 'off' => $trials < 1];
    }
    $sold = array_filter($out, fn(array $o) => !$o['off']);
    $asked = array_filter($sold, fn(array $o) => $o['months'] === $wanted);
    $fits = array_filter($sold, fn(array $o) => $balance === null || $o['cost'] <= $balance);
    $pick = array_key_first($asked ?: $fits ?: $sold);
    foreach ($out as $i => &$o) {
        $o['checked'] = $i === $pick;
    }
    return $out;
}

function bidi_user(string $name): string
{
    return "\u{2066}$name\u{2069}";
}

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
