<?php
$picked = current(array_filter($plans, fn(array $o) => $o['checked'])) ?: null;
$never = $client['expire_date'] === '';
?>
<header class="page-head"><h1><?= sprintf(t('Renew %s'), e($client['username'])) ?></h1></header>
<?php if ($never || $blocked): ?>
<?= empty_state('alert', $never ? t('This client has no expiry date') : t('Package not allowed. Contact the admin.'), '<a class="btn" data-close href="' . e(list_url()) . '">' . e(t('Back to clients')) . '</a>') ?>
<?php else: ?>
<form method="post" class="panel narrow form split"><?= csrf_field() ?><input type="hidden" name="expect" value="<?= e($client['expire_date']) ?>">
  <div class="col">
  <dl class="summary">
    <div><dt><?= t('Current package') ?></dt><dd><?= tags(array_map($bill->name(...), $groups)) ?></dd></div>
    <div><dt><?= t('Current expiry date') ?></dt><dd><bdi><?= e($client['expire_date']) ?></bdi></dd></div>
  </dl>
  <?php if ($client['disabled']): ?><p class="flash notice"><?= t('Disabled client: renewing does not enable it.') ?></p><?php endif ?>
  
  <div class="block" data-current="<?= e(implode(',', $groups)) ?>" data-days="<?= \Billing::daysLeft($client['expire_date']) ?>"><?= group_boxes($bill, $options, $groups, $balance !== null) ?></div>
  </div>
  <div class="col">
  
  <div class="block"><small class="kept"><?= t('Remaining days are kept.') ?></small>
    <?php $action = 'renew'; $upgrade = $balance !== null && \Billing::daysLeft($client['expire_date']) ? $client['expire_date'] : ''; require __DIR__ . '/plans.php'; ?></div>
  </div>
  <div class="form-foot"><a class="btn" data-close href="<?= e(list_url()) ?>"><?= t('Cancel') ?></a>
    <button class="btn primary" data-submit<?= $picked && ($balance === null || $picked['cost'] <= $balance) ? '' : ' disabled' ?>><?= $balance !== null && $picked ? e(sprintf(t('Renew and deduct %s'), money((int) $picked['cost']))) : t('Renew') ?></button></div>
</form>
<?php endif ?>
