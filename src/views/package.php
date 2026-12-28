<header class="page-head"><h1><?= icon('plus') ?><?= sprintf(t('New package for %s'), e($client['username'])) ?></h1></header>
<?php if (!$options): ?>
<?= empty_state('box', t('No package can be added to this client.'), '<a class="btn" data-close href="' . e(list_url()) . '">' . e(t('Back to clients')) . '</a>') ?>
<?php else: ?>
<form method="post" class="panel narrow form" data-add-package><?= csrf_field() ?><input type="hidden" name="expect" value="<?= e($client['expire_date']) ?>">
  <input type="hidden" name="prices" value="<?= $bill->stamp() ?>">
  <dl class="summary">
    <div><dt><?= t('Current package') ?></dt><dd><?= tags(array_map($bill->name(...), $current)) ?></dd></div>
    <div><dt><?= t('Current expiry date') ?></dt><dd><bdi><?= e($client['expire_date']) ?></bdi></dd></div>
  </dl>
  
  <div class="part"><h3><?= t('Packages') ?></h3>
  <div class="block" data-current="<?= e(implode(',', $groups)) ?>" data-days="<?= \Billing::feeDays($client) ?>" data-diff="<?= $bill->diffMode() ?>"><?= group_boxes($bill, $options, [], true, $groups) ?></div></div>
  <div class="plans" hidden data-prices="<?= e(json_encode($bill->prices())) ?>" data-only="<?= (int) $bill->bundlesOnly() ?>" data-bundles="<?= e(json_encode($bill->bundles())) ?>">
    <label><input type="radio" name="months" value="0" data-upgrade data-months="<?= e(implode(',', $months)) ?>" data-until="<?= e($client['expire_date']) ?>" data-cost="0" disabled><span><i></i><em hidden></em></span></label>
  </div>
  <dl class="summary" data-summary data-balance="<?= $balance ?>" data-verb="<?= t('Add') ?>" data-charge="<?= t('Add and deduct %s') ?>" aria-live="polite">
    <div><dt><?= t('Valid until') ?></dt><dd><bdi data-sum="until">—</bdi></dd></div>
    <div><dt><?= t('Your balance now') ?></dt><dd><?= e(money($balance)) ?></dd></div>
    <div class="cost"><dt><?= t('Will be deducted') ?></dt><dd data-sum="cost">—</dd></div>
    <div class="after"><dt><?= t('Balance after') ?></dt><dd data-sum="after">—</dd></div>
    <div class="missing" hidden><dt><?= t('You are short') ?></dt><dd data-sum="missing"></dd></div>
  </dl>
  <div class="form-foot"><a class="btn" data-close href="<?= e(list_url()) ?>"><?= t('Cancel') ?></a>
    <button class="btn primary" data-submit disabled><?= t('Add') ?></button></div>
</form>
<?php endif ?>
