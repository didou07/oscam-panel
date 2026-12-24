<form method="post" action="/login"><?= csrf_field() ?>
  <div class="fields one">
    <label class="field"><?= t('Username') ?><input type="text" name="username" dir="ltr" autocomplete="username" required autofocus></label>
    <label class="field"><?= t('Password') ?><input type="password" name="password" dir="ltr" autocomplete="current-password" required></label>
    <?php if ($twofa): ?><label class="field"><?= t('2FA code') ?><input type="text" name="code" inputmode="numeric" autocomplete="one-time-code"></label><?php endif ?>
    <label class="check"><input type="checkbox" name="remember" value="1"> <?= t('Keep me signed in') ?></label>
    <button class="btn primary"><?= t('Sign in') ?></button>
  </div>
</form>
