<?php $field = fn(string $k, string $label, string $type, mixed $value, string $more = '', string $class = 'field', string $hint = '') => '<label class="' . $class . '">' . '<span>' . e($label) . ($hint !== '' ? '<small>' . e($hint) . '</small>' : '') . '</span>'
    . '<input type="' . $type . '" name="' . $k . '" value="' . e($value) . '" ' . $more . '></label>';
$num = fn(string $k) => $field($k, t(Panel::SETTINGS[$k][0]), 'number', $values[$k], 'min="0"', 'field full row', isset(Panel::SETTINGS[$k][4]) ? t(Panel::SETTINGS[$k][4]) : ''); ?>
<h1 hidden><?= t('Settings') ?></h1>
<form method="post" class="cards" id="settings"><?= csrf_field() ?>
  <section class="panel"><h2><?= t('OSCam connection') ?></h2><div class="fields">
    <?= $field('url', t('WebIf URL'), 'url', $cfg['oscam']['url'], 'dir="ltr"', 'field full') ?>
    <?= $field('username', t('User'), 'text', $cfg['oscam']['username'], 'autocomplete="off" dir="ltr"', 'field full') ?>
    <?= $field('password', t('Password'), 'password', '', 'placeholder="' . t('Unchanged') . '" autocomplete="new-password" dir="ltr"', 'field full') ?>
    <?= $field('default_group', t('Default group'), 'number', $cfg['default_group'], 'min="1" max="64"', 'field full') ?>
  </div></section>
  <section class="panel"><h2><?= t('Panel') ?></h2><div class="fields">
    <label class="field full"><?= t('Currency') ?><select name="currency" dir="ltr"><?php foreach (require __DIR__ . '/../currencies.php' as $code => $name): ?><option value="<?= $code ?>"<?= $code === $cfg['currency'] ? ' selected' : '' ?>><?= e("$code — $name") ?></option><?php endforeach ?></select></label>
    <label class="field full"><?= t('Time zone') ?><select name="timezone" dir="ltr"><?php foreach (DateTimeZone::listIdentifiers() as $zone): ?><option<?= $zone === $cfg['timezone'] ? ' selected' : '' ?>><?= e($zone) ?></option><?php endforeach ?></select></label>
  </div></section>
  <section class="panel"><h2><?= t('Cleanup') ?></h2><div class="fields"><?= $num('purge_expired_days') ?><?= $num('purge_audit_days') ?></div></section>
  <section class="panel"><h2><?= t('Login protection') ?></h2><div class="fields">
    <?= $num('ban_after') ?><?= $num('ban_minutes') ?>
  </div></section>
</form>
<div class="cards">
  <section class="panel"><h2><?= t('Blocked sign-ins') ?></h2>
    <?php if (!$blocked): ?><p class="hint"><?= t('Nothing is blocked.') ?></p><?php else: ?><table><tbody><?php foreach ($blocked as $b): ?><tr>
      <td><?= e($b['ip']) ?><small><?= (int) $b['fails'] ?> <?= t('failed attempts') ?></small></td>
      <td class="actions"><?= action_button('/system/unblock/' . (int) $b['id'], 'trash', t('Unblock'), 'danger', sprintf(t('Unblock %s?'), $b['ip'])) ?></td>
    </tr><?php endforeach ?></tbody></table><?php endif ?>
  </section>
</div>
<div class="save-bar"><button class="btn primary" form="settings"><?= icon('check') ?><?= t('Save settings') ?></button></div>
