<div class="fields">
  <input type="hidden" name="cccam_sent" value="1">
  <label class="field row"><span><?= t('Card title') ?></span><input type="text" name="cccam_name" maxlength="40" value="<?= e($cccam['name']) ?>"></label>
  <label class="field row"><span><?= t('Host') ?></span><input type="text" name="cccam_host" dir="ltr" value="<?= e($cccam['host']) ?>" autocapitalize="none"></label>
  <label class="field row"><span><?= t('Port') ?></span><input type="number" name="cccam_port" min="1" max="65535" value="<?= e((string) $cccam['port']) ?>"></label>
</div>
