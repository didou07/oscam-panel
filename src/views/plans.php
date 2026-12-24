<?php
/* Durations and cost summary. Needs $plans, $balance, $action, $bill. */
$picked = null;
foreach ($plans as $o) {
    if ($o['checked']) {
        $picked = $o;
    }
}
$verb = $action === 'renew' ? t('Renew') : t('Add');
$charge = $action === 'renew' ? t('Renew and deduct %s') : t('Add and deduct %s');
?>
<div class="plans" data-prices="<?= e(json_encode($balance === null ? [] : $bill->prices())) ?>" data-only="<?= (int) $bill->bundlesOnly() ?>" data-bundles="<?= e(json_encode($balance === null ? [] : $bill->bundles())) ?>">
<?php foreach ($plans as $o): ?>
  <label><input type="radio" name="months" value="<?= $o['months'] ?>" required data-cost="<?= $o['cost'] ?>" data-until="<?= $o['until'] ?>"<?= $o['checked'] ? ' checked' : '' ?><?= $o['off'] ? ' disabled' : '' ?>>
    <span><b><?= e($o['label']) ?></b>
    <?php if ($balance !== null): ?><i><?= $o['months'] === 0 ? t('Free') : ($o['cost'] === null ? t('not sold') : e(money($o['cost']))) ?></i>
    <em<?= $o['months'] > 0 && $o['cost'] !== null && $o['cost'] > $balance ? '' : ' hidden' ?>><?= t('low balance') ?></em><?php endif ?></span></label>
<?php endforeach ?>
<?php if (!empty($upgrade)): ?>
  <label hidden><input type="radio" name="months" value="0" data-upgrade data-until="<?= e($upgrade) ?>" data-cost="0" disabled>
    <span><b><?= t('Upgrade only') ?></b><i></i><em hidden><?= t('low balance') ?></em></span></label>
<?php endif ?>
</div>
<?php if ($balance !== null): ?><input type="hidden" name="prices" value="<?= $bill->stamp() ?>"><?php endif ?>
<?php if (!$plans): ?><p class="flash err"><?= t('No subscription available.') ?></p><?php endif ?>
<?php $lacks = $balance !== null && $picked ? max(0, (int) $picked['cost'] - $balance) : 0; ?>
<dl class="summary<?= $balance !== null && !$picked ? ' short' : '' ?>" data-summary<?= $balance !== null ? " data-balance=\"$balance\"" : '' ?> data-verb="<?= e($verb) ?>" data-charge="<?= e($charge) ?>" aria-live="polite">
  <div><dt><?= $action === 'renew' ? t('New expiry date') : t('Valid until') ?></dt><dd><bdi data-sum="until"><?= e($picked['until'] ?? '—') ?></bdi></dd></div>
  <?php if ($balance !== null): ?>
  <div><dt><?= t('Your balance now') ?></dt><dd><?= e(money($balance)) ?></dd></div>
  <?php if ($action === 'renew'): ?><div class="fee" hidden><dt><?= t('Includes upgrade') ?></dt><dd data-sum="fee"></dd></div><?php endif ?>
  <div class="cost"><dt><?= t('Will be deducted') ?></dt><dd data-sum="cost"><?= $picked ? e(money((int) $picked['cost'])) : '—' ?></dd></div>
  <div class="after"><dt><?= t('Balance after') ?></dt><dd data-sum="after"><?= $picked && !$lacks ? e(money($balance - (int) $picked['cost'])) : '—' ?></dd></div>
  <div class="missing"<?= $lacks ? '' : ' hidden' ?>><dt><?= t('You are short') ?></dt><dd data-sum="missing"><?= e(money($lacks)) ?></dd></div>
  <?php endif ?>
</dl>
