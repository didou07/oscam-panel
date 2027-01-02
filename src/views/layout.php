<!doctype html>
<html lang="<?= lang() ?>" dir="<?= lang() === 'ar' ? 'rtl' : 'ltr' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0a63d1">
<link rel="icon" type="image/svg+xml" href="<?= asset('icon.svg') ?>">
<link rel="manifest" href="/assets/manifest.webmanifest">
<link rel="apple-touch-icon" href="/assets/icon-192.png">
<title><?= preg_match('~<h1[^>]*>(.*?)</h1>~s', $body, $h) ? trim(strip_tags($h[1])) . ' - ' : '' ?>OSCam Panel</title>
<link rel="stylesheet" href="<?= asset('css/base.css') ?>">
<?php // css/phone and css/computer hold the same file names: shared pieces, then one file per page.
// All pages load, because pop-up windows show one page inside another. A missing file is skipped.
foreach (['phone' => '(max-width: 760px)', 'computer' => '(min-width: 761px)'] as $device => $media):
    foreach (['base', 'shell', 'components', 'forms', 'tables', 'dialogs',
        'pages/login', 'pages/clients', 'pages/client-form', 'pages/card', 'pages/resellers', 'pages/reseller-form',
        'pages/prices', 'pages/balance', 'pages/audit', 'pages/settings', 'pages/account', 'compact'] as $sheet):
        if (is_file(dirname(__DIR__, 2) . "/public/assets/css/$device/$sheet.css")): ?>
<link rel="stylesheet" href="<?= asset("css/$device/$sheet.css") ?>" media="<?= $media ?>">
<?php endif; endforeach; endforeach ?>
<script src="<?= asset('theme.js') ?>"></script>
<script src="<?= asset('app.js') ?>" defer></script>
</head>
<body data-currency="<?= e(currency()) ?>">
<?php require __DIR__ . '/sprite.svg.php';
$messages = '';
foreach ($flash as [$kind, $text]) {
    $messages .= '<div class="flash ' . e($kind) . '" role="status">' . icon($kind === 'ok' ? 'check' : 'alert') . '<span>' . e($text) . '</span></div>';
}
// saved and error messages float over the page, so nothing below them moves
if ($messages !== '') {
    $messages = '<div class="toasts">' . $messages . '</div>';
}
$here = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$link = fn(string $url, string $ic, string $label, bool $on = false, string $class = '', string $mark = '') =>
    '<a href="' . $url . '" class="' . $class . ($on || $here === $url ? ' active' : '') . '">' . icon($ic) . ($mark === '' ? '<span>' . e($label) . '</span>' : '<span dir="ltr">' . e($label) . $mark . '</span>') . '</a>';
$other = lang() === 'ar' ? 'English' : 'العربية';
$brand = '<div class="brand">' . icon('logo') . '<span dir="ltr">OSCam Panel' . ' <small dir="ltr">v' . PANEL_VERSION . '</small>' . '</span><button type="button" class="btn icon lang-btn" data-lang="' . (lang() === 'ar' ? 'en' : 'ar') . '" title="' . $other . '" aria-label="' . $other . '">' . icon('lang') . '</button>'
    . '<button type="button" class="btn icon" data-theme-toggle title="' . t('Theme') . '" aria-label="' . t('Theme') . '"><span class="in-light">' . icon('moon') . '</span><span class="in-dark">' . icon('sun') . '</span></button></div>';
if ($user):
    $admin = $user['role'] === 'admin';
    $setup = ['/settings' => t('General'), '/system' => t('System'), '/audit' => t('Log')];
    $sellers = str_starts_with($here, '/resellers');
    $clients = $here === '/' || str_starts_with($here, '/clients'); ?>
<div class="app">
  <input type="checkbox" id="menu" class="menu-toggle" aria-label="<?= t('More') ?>">
  <nav class="nav" aria-label="<?= t('Main menu') ?>">
    <?= $brand ?>
    <div class="spacer"></div>
    <?= $link('/', 'users', t('Clients'), $clients && $here !== '/clients/new', 'in-bar') ?>
    <?php if ($admin): ?>
      <?= $link('/resellers', 'store', t('Resellers'), $sellers, 'in-bar') ?>
      <?= $link('/prices', 'chart', t('Prices'), false, 'in-bar') ?>
      <?= $link('/balance', 'swap', t('Movements')) ?>
      <?= $link('/settings', 'sliders', t('Settings'), isset($setup[$here])) ?>
    <?php else: ?>
      <?php if (Panel::can($user, 'add')) echo $link('/clients/new', 'user-plus', t('Add client'), false, 'in-bar'); ?>
      <?= $link('/balance', 'wallet', t('Balance'), false, 'in-bar') ?>
    <?php endif ?>
    <div class="spacer"></div>
    <?php if (!$admin): ?><a class="wallet" href="/balance"><span><?= t('Your balance') ?></span> <b><?= money((int) $user['balance']) ?></b></a><?php endif ?>
    <?= $link('/account', 'user', $user['username'], false, '', admin_star($admin)) ?>
    <form method="post" action="/logout" data-confirm="<?= t('Log out?') ?>"><?= csrf_field() ?><button title="<?= t('Log out') ?>"><?= icon('out') ?><span><?= t('Log out') ?></span></button></form>
  </nav>
  <main class="content"><?php if ($admin && isset($setup[$here])): ?><nav class="tabs" aria-label="<?= t('Settings') ?>"><?php foreach ($setup as $url => $label): ?><a class="btn<?= $here === $url ? ' primary' : '' ?>" href="<?= $url ?>"><?= icon(['/settings' => 'sliders', '/system' => 'refresh', '/audit' => 'list'][$url]) ?><?= $label ?></a><?php endforeach ?></nav><?php endif ?><?php if ($newer !== null && $here !== '/system'): ?><a class="flash notice update-note" href="/system"><?= icon('refresh') ?><span><?= e(sprintf(t('Version %s is available'), $newer)) ?></span></a><?php endif ?><?= $messages . decorate($body) ?></main>
  <nav class="tabbar" aria-label="<?= t('Quick navigation') ?>">
    <?= $link('/', 'users', t('Clients')) ?>
    <?= $admin ? $link('/resellers', 'store', t('Resellers'), $sellers) : $link('/balance', 'wallet', t('Balance')) ?>
    <?php if (Panel::can($user, 'add')): ?><a class="fab" data-window="" href="/clients/new" aria-label="<?= t('Add client') ?>"><?= icon('user-plus') ?></a><?php endif ?>
    <?= $admin ? $link('/prices', 'chart', t('Prices')) : $link('/account', 'user', t('My account')) ?>
    <?php if ($admin): ?><label for="menu"><?= icon('grid') ?><span><?= t('More') ?></span></label>
    <?php else: /* no menu needed */ ?><form method="post" action="/logout" data-confirm="<?= t('Log out?') ?>"><?= csrf_field() ?><button><?= icon('out') ?><span><?= t('Log out') ?></span></button></form><?php endif ?>
  </nav>
</div>
<?php else: ?>
<main class="login"><div class="panel">
  <?= $brand . $messages . decorate($body) ?>
</div></main>
<?php endif ?>
</body>
</html>
