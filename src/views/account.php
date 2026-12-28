<header class="page-head"><h1><?= t('My account') ?></h1></header>
<div class="cards">
<form method="post" action="/account/password" class="panel narrow form"><?= csrf_field() ?>
  <h2><?= t('Sign-in') ?></h2>
  <div class="fields">
    <label class="field"><?= t('Username') ?><input type="text" name="username" dir="ltr" value="<?= e($user['username']) ?>" required autocomplete="username" autocapitalize="none"></label>
    <label class="field"><?= t('Current password') ?><input type="password" name="current" dir="ltr" required></label>
    <label class="field"><?= t('New password') ?><input type="password" name="new" dir="ltr" autocomplete="new-password"></label>
  </div>
  <div class="form-foot"><button class="btn primary"><?= icon('check') ?><?= t('Save') ?></button></div>
</form>
<form method="post" action="/account/2fa" class="panel narrow form"><?= csrf_field() ?>
  <h2><?= t('Two-factor sign-in') ?></h2>
  <?php if ($secret): ?><details><summary><?= t('Turn on') ?></summary><?php endif ?>
  <div class="fields">
    <?php if ($secret): ?>
    <div class="full">
      <div class="qr" data-qr="<?= e('otpauth://totp/' . rawurlencode('OSCam Panel:' . $user['username']) . '?secret=' . $secret . '&issuer=' . rawurlencode('OSCam Panel')) ?>"></div>
      <div class="input-row"><input id="secret" type="text" readonly value="<?= e($secret) ?>" aria-label="<?= t('Secret key') ?>"><button type="button" class="btn" data-copy-input="secret"><?= t('Copy') ?></button></div>
    </div>
    <?php endif ?>
    <label class="field"><?= t('Your password') ?><input type="password" name="password" required></label>
    <label class="field"><?= t('6-digit code') ?><input type="text" name="code" inputmode="numeric" required></label>
  </div>
  <div class="form-foot"><button class="btn primary"><?= $secret ? t('Turn on') : t('Turn off') ?></button></div>
  <?php if ($secret): ?></details><script src="<?= asset('qrcode.js') ?>"></script><?php endif ?>
</form>
<?php if ($user['role'] === 'admin'): ?>
<form method="post" action="/account/cccam" class="panel narrow form"><?= csrf_field() ?>
  <h2><?= t('CCcam info') ?></h2>
  <?php require __DIR__ . '/parts/cccam.php' ?>
  <div class="form-foot"><button class="btn primary"><?= icon('check') ?><?= t('Save') ?></button></div>
</form>
<form method="post" action="/account/perms" class="panel narrow form"><?= csrf_field() ?>
  <h2><?= t('Permissions') ?></h2>
  <div class="block checks perms"><?php foreach (Panel::PERMS as $k => $label): ?>
    <label><input type="checkbox" name="perms[]" value="<?= $k ?>" <?= Panel::can($user, $k) ? 'checked' : '' ?>> <?= e(t($label)) ?></label><?php endforeach ?>
  </div>
  <div class="form-foot"><button class="btn primary"><?= icon('check') ?><?= t('Save') ?></button></div>
</form>
<?php endif ?>
</div>
