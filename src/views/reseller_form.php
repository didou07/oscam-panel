<header class="page-head"><h1><?= sprintf(t('Seller %s'), e($r['username'])) ?></h1><a class="btn icon" href="/resellers" title="<?= t('Back') ?>" aria-label="<?= t('Back') ?>"><?= icon('back') ?></a></header>
<?php if ((int) $r['balance'] <= 0): ?><div class="flash notice"><?= t('Balance is 0.') ?></div><?php endif ?>
<?php if (!$priced): ?><div class="flash err"><?= t('No allowed package has a price.') ?></div><?php endif ?>
<form method="post" action="/resellers/<?= (int) $r['id'] ?>/balance" id="topup" class="panel narrow roomy form"><?= csrf_field() ?>
  <h2><?= t('Balance') ?>: <?= e(money((int) $r['balance'])) ?></h2>
  <div class="fields">
    <label class="field"><?= t('Amount') ?><input type="number" name="amount" min="1" list="amounts" required></label>
    <datalist id="amounts"><option value="1000"><option value="2000"><option value="5000"><option value="10000"><option value="20000"></datalist>
  </div>
  <div class="form-foot"><button class="btn danger" name="op" value="deduct"><?= t('Deduct') ?></button><button class="btn primary" name="op" value="add"><?= icon('plus') ?><?= t('Top up') ?></button></div>
</form>
<form method="post" action="/resellers/<?= (int) $r['id'] ?>" class="panel narrow form split"><?= csrf_field() ?>
  <div class="col">
  <div class="block"><b><?= t('Allowed packages') ?></b><?= group_boxes($bill, range(1, 64), V::groups($r['groups']), false, [], $bill->bundlesOnly()) ?></div>
  <div class="block"><b><?= t('Allowed subscriptions') ?></b><input type="hidden" name="months_sent" value="1"><div class="choices"><?php $own = $r['months'] === '' ? $durations : array_map('intval', explode(',', $r['months'])); foreach ($durations as $m): ?><label><input type="checkbox" name="months[]" value="<?= $m ?>" <?= in_array($m, $own, true) ? 'checked' : '' ?>><span><?= e(months_label($m)) ?></span></label><?php endforeach ?></div></div>
  </div>
  <div class="col">
  <details class="fold"><summary><?= t('Limits') ?></summary>
  <div class="fields">
    <label class="field row"><span><?= t('Client limit') ?><small><?= t('0 = unlimited') ?></small></span><input type="number" min="0" name="max_clients" value="<?= (int) $r['max_clients'] ?>"></label>
    <label class="field row"><span><?= t('Daily trials') ?><small><?= t('0 = off') ?></small></span><input type="number" min="0" max="100" name="trial_limit" value="<?= (int) $r['trial_limit'] ?>"></label>
  </div>
  </details>
  <details class="fold"><summary><?= t('Permissions') ?></summary>
  <div class="block checks perms"><?php foreach (Panel::PERMS as $k => $label): ?>
    <label><input type="checkbox" name="perms[]" value="<?= $k ?>" <?= Panel::can($r, $k) ? 'checked' : '' ?>> <?= e(t($label)) ?></label><?php endforeach ?>
  </div>
  </details>
  <details class="fold"><summary><?= t('Sign-in') ?></summary>
  <div class="fields">
    <label class="field"><?= t('Username') ?><input type="text" name="username" dir="ltr" value="<?= e($r['username']) ?>" required autocapitalize="none"></label>
    <label class="field"><?= t('New password') ?><input type="password" name="password" dir="ltr" autocomplete="new-password" placeholder="<?= t('Leave empty to keep it') ?>"></label>
    <label class="field"><?= t('Allowed sign-in IPs') ?><input type="text" name="allowed_ips" dir="ltr" value="<?= e($r['allowed_ips']) ?>" placeholder="<?= t('Any') ?>"></label>
    <label class="check"><input type="checkbox" name="active" value="1" <?= $r['active'] ? 'checked' : '' ?>> <?= t('Account is active') ?></label>
    <?php if ($r['totp_enc'] !== ''): ?><label class="check"><input type="checkbox" name="reset_2fa" value="1"> <?= t('Remove two-factor sign-in') ?></label><?php endif ?>
  </div>
  </details>
  </div>
  <div class="form-foot"><a class="btn" data-close href="/resellers"><?= t('Cancel') ?></a><button class="btn primary"><?= icon('check') ?><?= t('Save') ?></button></div>
</form>
