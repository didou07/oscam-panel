<?php
$picked = current(array_filter($plans, fn(array $o) => $o['checked'])) ?: null;
$never = $client['expire_date'] === '';
?>
<header class="page-head"><h1><?= icon('refresh') ?><?= sprintf(t('Renew %s'), e($client['username'])) ?></h1></header>
<?php if ($never || !$options): ?>
<?= empty_state('alert', $never ? t('This client has no expiry date') : t('No package is available to you. Ask the admin.'), '<a class="btn" data-close href="' . e(list_url()) . '">' . e(t('Back to clients')) . '</a>') ?>
<?php else: ?>
<form method="post" class="panel narrow form split"><?= csrf_field() ?><input type="hidden" name="expect" value="<?= e($client['expire_date']) ?>">
  <?php if ($dropped): ?><p class="flash notice full"><?= e(sprintf($paid ? t('No longer available: %s. Renewal opens after %s.') : t('No longer available: %s. Renewing removes it from this client now.'), implode(', ', array_map($bill->name(...), $dropped)), $client['expire_date'])) ?></p><?php endif ?>
  <?php if ($loose): ?><p class="flash notice full"><?= e(sprintf($locked ? t('%s is sold only in a bundle. Choose a bundle that has it.') : t('%s is sold only in a bundle. Choose a bundle that has it, or renewing removes it.'), implode(', ', array_map($bill->name(...), $loose)))) ?></p><?php endif ?>
  <div class="col">
  <dl class="summary">
    <div><dt><?= t('Current package') ?></dt><dd><?= tags(array_map($bill->name(...), $current)) ?></dd></div>
    <div><dt><?= t('Current expiry date') ?></dt><dd><bdi><?= e($client['expire_date']) ?></bdi></dd></div>
  </dl>
  
  <div class="part"><h3><?= t('Packages') ?></h3>
  <div class="block" data-current="<?= e(implode(',', $groups)) ?>"<?= $locked ? ' data-lock="' . e(implode(',', $groups)) . '"' : '' ?> data-days="<?= \Billing::feeDays($client) ?>" data-diff="<?= $bill->diffMode() ?>"><?= group_boxes($bill, $options, $ticked, $balance !== null) ?></div></div>
  </div>
  <div class="col">
  
  <div class="part"><h3><?= t('Duration') ?></h3>
  <div class="block">
    <?php $action = 'renew'; $upgrade = $balance !== null && \Billing::daysLeft($client['expire_date']) ? $client['expire_date'] : ''; require __DIR__ . '/plans.php'; ?></div></div>
  </div>
  <div class="form-foot"><a class="btn" data-close href="<?= e(list_url()) ?>"><?= t('Cancel') ?></a>
    <button class="btn primary" data-submit<?= $picked && ($balance === null || $picked['cost'] <= $balance) ? '' : ' disabled' ?>><?= icon('refresh') ?><?= $balance !== null && $picked ? e(sprintf(t('Renew and deduct %s'), money((int) $picked['cost']))) : t('Renew') ?></button></div>
</form>
<?php endif ?>
