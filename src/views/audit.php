<?php
/* action => [icon, tone, title]; sign-ins stay quiet so real changes stand out */
$events = [
    'client_add' => ['plus', 'ok', 'Client added'], 'client_edit' => ['edit', '', 'Client edited'],
    'client_rename' => ['edit', '', 'Client renamed'], 'client_renew' => ['refresh', 'ok', 'Client renewed'],
    'client_enable' => ['play', 'ok', 'Client enabled'], 'client_disable' => ['pause', 'warn', 'Client disabled'],
    'client_delete' => ['trash', 'err', 'Client deleted'], 'client_auto_delete' => ['trash', 'err', 'Expired client removed'],
    'client_card' => ['card', '', 'Card opened'], 'account_edit' => ['user', '', 'Account changed'],
    'reseller_add' => ['plus', 'ok', 'Seller added'], 'reseller_edit' => ['edit', '', 'Seller edited'],
    'reseller_delete' => ['trash', 'err', 'Seller deleted'], 'balance' => ['coins', 'ok', 'Balance changed'],
    'prices' => ['coins', '', 'Prices changed'], 'settings' => ['sliders', '', 'Settings saved'],
    'server_save' => ['server', '', 'Server saved'], 'server_delete' => ['trash', 'err', 'Server deleted'],
    'duckdns' => ['globe', '', 'Domain updated'], 'certificate' => ['shield', '', 'Certificate requested'], 'update' => ['refresh', '', 'Version change'],
    'login' => ['key', 'quiet', 'Signed in'], 'logout' => ['out', 'quiet', 'Signed out'],
    'login_failed' => ['alert', 'err', 'Sign-in failed'], 'ip_blocked' => ['x', 'err', 'Address blocked'],
    'ip_unblocked' => ['check', 'ok', 'Address unblocked'], '2fa_on' => ['shield', 'ok', 'Two-factor on'],
    '2fa_off' => ['shield', 'warn', 'Two-factor off'],
];
$detail = function (array $r): string {
    $d = (string) $r['detail'];
    if (str_starts_with($d, 'uid:')) return '';
    if (str_starts_with($d, 'was ')) return sprintf(t('was %s'), substr($d, 4));
    if (preg_match('/^(\d+) month/', $d, $m)) return months_label((int) $m[1]);
    if ($r['action'] === 'balance') return ((int) $d > 0 ? '+' : '') . money((int) $d);
    return $d;
};
$today = local_time(gmdate('Y-m-d H:i:s'), 'Y-m-d');
$yesterday = (new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d');
$days = [];
foreach ($rows as $r) $days[local_time($r['created_at'], 'Y-m-d')][] = $r;
?>
<header class="page-head"><h1 hidden><?= t('Log') ?></h1></header>
<nav class="log-tabs"><?php foreach (['' => 'All', 'clients' => 'Clients', 'sellers' => 'Sellers', 'money' => 'Money', 'signin' => 'Sign-ins', 'system' => 'System'] as $k => $label): ?>
  <a class="btn<?= $type === $k ? ' on' : '' ?>" href="/audit?<?= e(http_build_query(['type' => $k, 'q' => $q])) ?>"><span><?= t($label) ?></span></a><?php endforeach ?></nav>
<form method="get" action="/audit" class="search"><input type="hidden" name="type" value="<?= e($type) ?>"><input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= t('Search') ?>" aria-label="<?= t('Search') ?>"></form>
<div id="results"><?php if (!$rows): echo empty_state('list', t('Nothing in the log.')); else: foreach ($days as $date => $list): $date = (string) $date; ?>
  <section class="panel feed">
    <h2><?= $date === $today ? (lang() === 'ar' ? 'اليوم' : 'Today') : ($date === $yesterday ? t('Yesterday') : '<bdi dir="ltr">' . e($date) . '</bdi>') ?></h2>
    <ul><?php foreach ($list as $r): [$ic, $tone, $title] = $events[$r['action']] ?? ['activity', '', ucfirst(str_replace('_', ' ', $r['action']))]; $extra = $detail($r); ?>
      <li class="<?= $tone ?>"><?= icon($ic) ?>
        <div class="what"><b><?= e(t($title)) ?></b><?php if ($r['target'] !== ''): ?> <bdi class="who"><?= e($r['target']) ?></bdi><?php endif ?>
          <small><?= t('By') ?> <bdi><?= e($r['actor']) ?></bdi><?php if ($extra !== ''): ?> — <bdi><?= e($extra) ?></bdi><?php endif ?></small></div>
        <div class="when"><time><?= e(local_time($r['created_at'], 'H:i')) ?></time><small dir="ltr"><?= e($r['ip']) ?></small></div>
      </li><?php endforeach ?></ul>
  </section><?php endforeach; endif ?></div>
