<header class="page-head"><h1 hidden><?= $balance !== null ? t('Balance') : t('Movements') ?></h1></header>
<?php if ($balance !== null): ?>

<?php ?><div class="side"><?php require __DIR__ . '/price_list.php'; endif ?>
<div class="panel feed">
<form method="get" action="/balance" class="toolbar">
  <?php if ($balance === null): ?><select name="owner" aria-label="<?= t('Seller') ?>" data-autosubmit><option value=""><?= t('All sellers') ?></option>
    <?php foreach ($sellers as $s): ?><option value="<?= (int) $s['id'] ?>"<?= $owner === (int) $s['id'] ? ' selected' : '' ?>><?= e($s['username']) ?></option><?php endforeach ?></select><?php endif ?>
  <select name="month" aria-label="<?= t('Month') ?>" data-autosubmit><option value=""><?= t('All months') ?></option>
    <?php foreach (array_unique(array_filter([$month, ...$months])) as $m): ?><option value="<?= e($m) ?>"<?= $month === $m ? ' selected' : '' ?>><?= e(month_name($m)) ?></option><?php endforeach ?></select>
  <noscript><button class="btn"><?= t('Show') ?></button></noscript>
</form>
<?php if ($rows): ?><p class="totals"><span><?= t('Added:') ?> <b class="plus"><?= e(money((int) $sum['added'])) ?></b></span><span><?= t('Spent:') ?> <b class="minus"><?= e(money((int) $sum['spent'])) ?></b></span></p><?php endif ?>
<?php $days = []; foreach ($rows as $r) $days[substr($r['created_at'], 0, 10)][] = $r; ?>
<?php if (!$rows): ?><p class="no-moves"><?= t('No movements yet.') ?></p><?php endif ?>
<?php foreach ($days as $date => $list): ?>
<h2><bdi dir="ltr"><?= e((string) $date) ?></bdi></h2>
<ul><?php foreach ($list as $r): [$title, $more] = array_pad(explode(' — ', ledger_note($bill, $r['note']), 2), 2, ''); $amount = (int) $r['amount'];
  // the package list ends these notes: show it as tags instead of text
  $packs = [];
  if (preg_match('/groups ([\d,]+)$/D', $r['note'], $m)) {
      $packs = array_map(fn($g) => $bill->name((int) $g), explode(',', $m[1]));
      $cut = strrpos($more, ' — ');
      $more = $cut === false ? '' : substr($more, 0, $cut);
  } ?>
  <li class="<?= $amount >= 0 ? 'ok' : 'err' ?>"><?= icon('coins') ?>
    <div class="what"><b><?= e($title) ?></b><?php if ($balance === null): ?> <bdi class="who"><?= e($r['username']) ?></bdi><?php endif ?>
      <?php if ($more !== ''): ?><small><?= e($more) ?></small><?php endif ?>
      <?php if ($packs): ?><small><?= tags($packs) ?></small><?php endif ?>
      <small><bdi dir="ltr"><?= e(substr($r['created_at'], 11, 5)) ?></bdi><?php if ($balance === null && $r['actor'] !== $r['username']): ?> — <?= t('By') ?> <bdi><?= e($r['actor']) ?></bdi><?php endif ?></small></div>
    <div class="when"><b class="amount"><bdi dir="ltr"><?= ($amount > 0 ? '+' : '') . number_format($amount) ?></bdi> <?= e(currency()) ?></b>
      <small><?= t('Balance after') ?>: <bdi><?= e(money((int) $r['balance'])) ?></bdi></small></div>
  </li><?php endforeach ?></ul>
<?php endforeach ?></div>
<?php if ($balance !== null): ?></div><?php endif ?>
