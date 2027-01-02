<header class="page-head"><h1 hidden><?= $balance !== null ? t('Balance') : t('Movements') ?></h1></header>
<?php if ($balance !== null): ?>

<?php ?><div class="side"><?php require __DIR__ . '/price_list.php'; endif ?>
<div class="panel feed">
<?php if ($balance !== null): ?><div class="summary-row"><p class="totals"><span><?= t('Points') ?>: <b class="plus"><?= $points ?></b></span><span><?= e(sprintf(t('Minimum to convert: %d'), $pointsMin)) ?></span></p>
<?php if ($points >= $pointsMin): ?><form method="post" action="/balance/points" class="toolbar" data-confirm="<?= t('Convert all points to balance?') ?>"><?= csrf_field() ?><button class="btn small primary"><?= icon('coins') ?><?= t('Convert to balance') ?></button></form><?php endif ?></div><?php endif ?>
<form method="get" action="/balance" class="toolbar">
  <?php if ($balance === null): ?><select name="owner" aria-label="<?= t('Seller') ?>" data-autosubmit><option value=""><?= t('All sellers') ?></option>
    <?php foreach ($sellers as $s): ?><option value="<?= (int) $s['id'] ?>"<?= $owner === (int) $s['id'] ? ' selected' : '' ?>><?= e($s['username']) ?></option><?php endforeach ?></select><?php endif ?>
  <select name="month" aria-label="<?= t('Month') ?>" data-autosubmit><option value=""><?= t('All months') ?></option>
    <?php foreach (array_unique(array_filter([$month, ...$months])) as $m): ?><option value="<?= e($m) ?>"<?= $month === $m ? ' selected' : '' ?>><?= e(month_name($m)) ?></option><?php endforeach ?></select>
  <noscript><button class="btn"><?= t('Show') ?></button></noscript>
</form>
<?php if ($rows): ?><div class="summary-row">
<?php if ($rows): ?><p class="totals"><span><?= t('Added:') ?> <b class="plus"><?= e(money((int) $sum['added'])) ?></b></span><span><?= t('Spent:') ?> <b class="minus"><?= e(money((int) $sum['spent'])) ?></b></span></p><?php endif ?>
<?php if ($rows && $balance === null): ?><form method="post" action="/balance/clear" class="toolbar" data-confirm="<?= t('Clear the shown movements?') ?>"><?= csrf_field() ?><input type="hidden" name="owner" value="<?= $owner ?>"><input type="hidden" name="month" value="<?= e($month) ?>"><button class="btn small danger"><?= icon('trash') ?><?= t('Clear') ?></button></form><?php endif ?>
</div><?php endif ?>
<?php $days = []; foreach ($rows as $r) $days[substr($r['created_at'], 0, 10)][] = $r; ?>
<?php if (!$rows): ?><p class="no-moves"><?= t('No movements yet.') ?></p><?php endif ?>
<?php // split a note into operation, client, duration and packages
$parse = function (array $r) use ($bill): array {
  if (!preg_match('/^(New|Renew) (.+): (\d+) month\(s\)(?:, groups ([\d,]+))?$/D', $r['note'], $m)) {
      return [ledger_note($bill, $r['note']), '', '', []];
  }
  $months = (int) $m[3];
  $title = t($m[1] === 'New' ? 'New client' : ($months === 0 ? 'Upgrade' : 'Renewal'));
  $packs = isset($m[4]) ? array_map(fn($g) => $bill->name((int) $g), explode(',', $m[4])) : [];
  return [$title, $m[2], $months ? months_label($months) : '', $packs];
}; ?>
<?php if ($rows): $heads = ['time' => t('Time'), 'op' => t('Operation'), 'client' => t('Client'), 'term' => t('Duration'), 'packs' => t('Packages')]
  + ($balance === null ? ['seller' => t('Seller')] : []) + ['sum' => t('Amount'), 'after' => t('Balance after')]; ?>
<?php foreach ($days as $date => $list): ?>
<table class="moves">
  <thead><tr class="day"><th colspan="<?= count($heads) ?>"><bdi dir="ltr"><?= e((string) $date) ?></bdi></th></tr>
  <tr><?php foreach ($heads as $head): ?><th><?= $head ?></th><?php endforeach ?></tr></thead>
  <tbody><?php foreach ($list as $r): [$title, $client, $term, $packs] = $parse($r); $amount = (int) $r['amount']; ?>
  <tr class="move <?= $amount >= 0 ? 'ok' : 'err' ?><?= $client === '' ? ' plain' : '' ?>">
    <td class="m-time" data-label="<?= $heads['time'] ?>"><bdi dir="ltr"><?= e(substr($r['created_at'], 11, 5)) ?></bdi></td>
    <td class="m-op"><b><?= e($title) ?></b></td>
    <td class="m-client<?= $client === '' ? ' none' : '' ?>"><?= $client === '' ? '—' : '<bdi>' . e($client) . '</bdi>' ?></td>
    <td class="m-term<?= $term === '' ? ' none' : '' ?>" data-label="<?= $heads['term'] ?>"><?= $term === '' ? '—' : e($term) ?></td>
    <td class="m-packs<?= $packs ? '' : ' none' ?>"><?= $packs ? tags($packs) : '—' ?></td>
    <?php if ($balance === null): ?><td class="m-seller" data-label="<?= $heads['seller'] ?>"><bdi><?= e($r['username']) ?></bdi><?php if ($r['actor'] !== $r['username']): ?><small><?= t('By') ?> <bdi><?= e($r['actor']) ?></bdi></small><?php endif ?></td><?php endif ?>
    <td class="m-sum" data-label="<?= $heads['sum'] ?>"><b><bdi dir="ltr"><?= ($amount > 0 ? '+' : '') . number_format($amount) ?></bdi> <?= e(currency()) ?></b></td>
    <td class="m-after" data-label="<?= $heads['after'] ?>"><bdi><?= e(money((int) $r['balance'])) ?></bdi></td>
  </tr><?php endforeach ?></tbody>
</table><?php endforeach ?><?php endif ?></div>
<?php if ($balance !== null): ?></div><?php endif ?>
