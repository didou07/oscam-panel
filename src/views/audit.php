<?php
$events = [
    'client_add' => ['user-plus', 'ok', 'Client added'], 'client_edit' => ['edit', '', 'Client edited'],
    'client_rename' => ['edit', '', 'Client renamed'], 'client_renew' => ['renew', 'ok', 'Client renewed'],
    'client_enable' => ['play', 'ok', 'Client enabled'], 'client_disable' => ['pause', 'warn', 'Client disabled'],
    'client_delete' => ['user-x', 'err', 'Client deleted'], 'client_auto_delete' => ['user-x', 'err', 'Expired client removed'],
    'client_card' => ['card', '', 'Card opened'], 'account_edit' => ['user', '', 'Account changed'],
    'reseller_add' => ['user-plus', 'ok', 'Seller added'], 'reseller_edit' => ['edit', '', 'Seller edited'],
    'reseller_delete' => ['user-x', 'err', 'Seller deleted'], 'balance' => ['dollar', 'ok', 'Balance changed'],
    'log_clear' => ['eraser', 'err', 'Log cleared'], 'ledger_clear' => ['eraser', 'err', 'Movements cleared'],
    'prices' => ['coins', '', 'Prices changed'], 'settings' => ['sliders', '', 'Settings saved'],
    'server_save' => ['server', '', 'Server saved'], 'server_delete' => ['trash', 'err', 'Server deleted'],
    'duckdns' => ['globe', '', 'Domain updated'], 'certificate' => ['shield', '', 'Certificate requested'], 'update' => ['update', '', 'Version change'],
    'login' => ['login', 'quiet', 'Signed in'], 'logout' => ['out', 'quiet', 'Signed out'],
    'login_failed' => ['alert', 'err', 'Sign-in failed'], 'ip_blocked' => ['ban', 'err', 'Address blocked'],
    'ip_unblocked' => ['unlock', 'ok', 'Address unblocked'], '2fa_on' => ['shield', 'ok', 'Two-factor on'],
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
<div id="results"><?php if (!$rows): echo empty_state('list', t('Nothing in the log.')); else: ?>
  <form method="post" action="/audit/clear" class="toolbar" data-confirm="<?= t('Clear the shown log?') ?>"><?= csrf_field() ?><input type="hidden" name="type" value="<?= e($type) ?>"><input type="hidden" name="q" value="<?= e($q) ?>"><button class="btn small danger"><?= icon('trash') ?><?= t('Clear') ?></button></form>
  <section class="panel feed">
  <?php foreach ($days as $date => $list): $date = (string) $date; ?>
  <table class="moves events">
    <thead><tr class="day"><th colspan="6"><?= $date === $today ? (lang() === 'ar' ? 'اليوم' : 'Today') . ' · ' : ($date === $yesterday ? t('Yesterday') . ' · ' : '') ?><bdi dir="ltr"><?= e($date) ?></bdi></th></tr>
    <tr><th><?= t('Time') ?></th><th><?= t('Operation') ?></th><th><?= t('Target account') ?></th><th><?= t('Details') ?></th><th><?= t('Done by') ?></th><th>IP</th></tr></thead>
    <tbody>
    <?php foreach ($list as $r): [, $tone, $title] = $events[$r['action']] ?? ['activity', '', ucfirst(str_replace('_', ' ', $r['action']))]; $extra = $detail($r); $target = (string) $r['target']; ?>
    <tr class="move <?= $tone ?><?= $target === '' ? ' plain' : '' ?>">
      <td class="m-time" data-label="<?= t('Time') ?>"><time><?= e(local_time($r['created_at'], 'H:i')) ?></time></td>
      <td class="m-op"><b><?= e(t($title)) ?></b></td>
      <td class="m-client<?= $target === '' ? ' none' : '' ?>"><?= $target === '' ? '—' : '<bdi>' . e($target) . '</bdi>' ?></td>
      <td class="m-packs<?= $extra === '' ? ' none' : '' ?>"><?= $extra === '' ? '—' : '<bdi>' . e($extra) . '</bdi>' ?></td>
      <td class="m-seller" data-label="<?= t('Done by') ?>"><span dir="ltr"><bdi><?= e($r['actor']) ?></bdi><?= admin_star((bool) $r['by_admin']) ?></span></td>
      <td class="m-after"<?= (string) $r['ip'] === '' ? '' : ' data-label="IP"' ?>><bdi dir="ltr"><?= e($r['ip']) ?></bdi></td>
    </tr><?php endforeach ?></tbody>
  </table><?php endforeach ?>
  </section><?php endif ?></div>
