<header class="page-head"><h1><?= sprintf(t('Seller %s'), e($r['username'])) ?></h1><a class="btn icon" href="/resellers" title="<?= t('Back') ?>" aria-label="<?= t('Back') ?>"><?= icon('back') ?></a></header>
<?php if ((int) $r['balance'] <= 0): ?><div class="flash notice"><?= t('Balance is 0.') ?></div><?php endif ?>
<?php if (!$priced): ?><div class="flash err"><?= t('No allowed package has a price.') ?></div><?php endif ?>
<?php if ($missing = array_diff($held, V::groups($r['groups']))): ?><div class="flash err"><?= e(sprintf(t('Clients of this seller use packages not allowed: %s'), implode(', ', array_map($bill->name(...), $missing)))) ?></div><?php endif ?>
<form method="post" action="/resellers/<?= (int) $r['id'] ?>/balance" id="topup" class="panel narrow roomy form"><?= csrf_field() ?>
  <h2><bdi><?= e($r['username']) ?></bdi> · <?= t('Balance') ?>: <?= e(money((int) $r['balance'])) ?></h2>
  <div class="fields">
    <label class="field"><?= t('Amount') ?><input type="number" name="amount" min="1" list="amounts" required></label>
    <datalist id="amounts"><option value="1000"><option value="2000"><option value="5000"><option value="10000"><option value="20000"></datalist>
  </div>
  <div class="form-foot"><button class="btn danger" name="op" value="deduct"><?= t('Deduct') ?></button><button class="btn primary" name="op" value="add"><?= icon('plus') ?><?= t('Top up') ?></button></div>
</form>
<form method="post" action="/resellers/<?= (int) $r['id'] ?>" class="panel narrow form split reseller-edit"><?= csrf_field() ?>
  <div class="col">
  <div class="block part"><b><?= t('Allowed packages') ?></b><div class="choices picks"><?php
    $mine = V::groups($r['groups']); $used = array_keys(array_filter($bill->names()) + $bill->prices());
    $list = array_unique([...$used, ...$mine, ...$held]); sort($list);
    foreach ($list as $g): ?><label><input type="checkbox" name="groups[]" value="<?= $g ?>" <?= in_array($g, $mine, true) ? 'checked' : '' ?>><span><b><?= e($bill->name($g)) ?></b></span></label><?php endforeach ?></div></div>
  <?php $offers = $bill->offersOf((int) $r['id']); if ($all): ?>
  <div class="block part"><b><?= t('Bundles') ?></b><input type="hidden" name="offers_sent" value="1"><div class="choices picks"><?php foreach ($all as $o): ?><label><input type="checkbox" name="offers[]" value="<?= e($o['id']) ?>" <?= in_array($o['id'], $offers['hidden'], true) ? '' : 'checked' ?>><span><b><?= e(bidi($o['name'])) ?><em><?= tags(array_map($bill->name(...), $o['groups'])) ?></em></b></span></label><?php endforeach ?></div>
    <label class="check only"><input type="checkbox" name="offers_only" value="1" <?= $offers['only'] ? 'checked' : '' ?>> <?= t('Bundles only') ?></label></div>
  <?php endif ?>
  <div class="block part"><b><?= t('Allowed subscriptions') ?></b><input type="hidden" name="months_sent" value="1"><div class="choices"><?php $own = $r['months'] === '' ? $durations : array_map('intval', explode(',', $r['months'])); foreach ($durations as $m): ?><label><input type="checkbox" name="months[]" value="<?= $m ?>" <?= in_array($m, $own, true) ? 'checked' : '' ?>><span><?= e(months_label($m)) ?></span></label><?php endforeach ?></div></div>
  </div>
  <div class="col">
  <details class="fold part"><summary><?= t('Limits') ?></summary>
  <div class="fields">
    <label class="field row"><span><?= t('Client limit') ?></span><input type="number" min="0" name="max_clients" value="<?= (int) $r['max_clients'] ?>"></label>
    <input type="hidden" name="trial_sent" value="1">
    <label class="field row"><span><?= t('Daily trials') ?></span><input type="number" name="trial_limit" min="0" max="1000" value="<?= (int) $r['trial_limit'] ?>"></label>
    <?php [$from, $to] = array_pad(explode('-', $r['trial_hours']), 2, ''); ?>
    <label class="field row"><span><?= t('From hour') ?></span><input type="time" name="trial_from" value="<?= e($from) ?>"></label>
    <label class="field row"><span><?= t('To hour') ?></span><input type="time" name="trial_to" value="<?= e($to) ?>"></label>
  </div>
  </details>
  <details class="fold part"><summary><?= t('Permissions') ?></summary>
  <div class="block checks perms"><?php foreach (Panel::PERMS as $k => $label): ?>
    <label><input type="checkbox" name="perms[]" value="<?= $k ?>" <?= Panel::can($r, $k) ? 'checked' : '' ?>> <?= e(t($label)) ?></label><?php endforeach ?>
  </div>
  <input type="hidden" name="rules_sent" value="1">
  <div class="fields">
    <label class="field row"><span><?= t('Package difference') ?></span><select name="diff"><?php foreach (['days' => 'By days left', 'full' => 'Whole periods', 'none' => 'Free'] as $k => $label): ?><option value="<?= $k ?>"<?= $rules['diff'] === $k ? ' selected' : '' ?>><?= t($label) ?></option><?php endforeach ?></select></label>
    <label class="field row"><span><?= t('Package removal') ?></span><select name="remove"><?php foreach (['expired' => 'After expiry', 'anytime' => 'At renewal, no refund'] as $k => $label): ?><option value="<?= $k ?>"<?= $rules['remove'] === $k ? ' selected' : '' ?>><?= t($label) ?></option><?php endforeach ?></select></label>
    <label class="field row"><span><?= t('Renewal opens (days before expiry)') ?></span><input type="number" name="renew_days" min="0" max="3650" value="<?= (int) $rules['renew_days'] ?>" title="<?= t('0 = any time') ?>"></label>
  </div>
  </details>
  <details class="fold part"><summary><?= t('CCcam info') ?></summary>
  <?php require __DIR__ . '/parts/cccam.php' ?>
  </details>
  <details class="fold part"><summary><?= t('Sign-in') ?></summary>
  <div class="fields">
    <label class="field"><?= t('Username') ?><input type="text" name="username" dir="ltr" value="<?= e($r['username']) ?>" required autocapitalize="none"></label>
    <label class="field"><?= t('New password') ?><input type="password" name="password" dir="ltr" autocomplete="new-password"></label>
    <label class="field"><?= t('Allowed sign-in IPs') ?><input type="text" name="allowed_ips" dir="ltr" value="<?= e($r['allowed_ips']) ?>"></label>
    <label class="check"><input type="checkbox" name="active" value="1" <?= $r['active'] ? 'checked' : '' ?>> <?= t('Account is active') ?></label>
    <?php if ($r['totp_enc'] !== ''): ?><label class="check"><input type="checkbox" name="reset_2fa" value="1"> <?= t('Remove two-factor sign-in') ?></label><?php endif ?>
  </div>
  </details>
  </div>
  <div class="form-foot"><a class="btn" data-close href="/resellers"><?= t('Cancel') ?></a><button class="btn primary"><?= icon('check') ?><?= t('Save') ?></button></div>
</form>
