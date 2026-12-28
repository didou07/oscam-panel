<?php
$typed = fn(string $k, string $default) => (string) (is_string($old[$k] ?? null) ? $old[$k] : $default);
$blocked = !$client && !$admin && ($full || !$options);
$picked = current(array_filter($plans, fn(array $o) => $o['checked'])) ?: null;
$sec = fn(string $title) => '<section class="sec"><h3>' . $title . '</h3>';
?>
<header class="page-head"><h1><?= icon($client ? 'edit' : 'plus') ?><?= $client ? sprintf(t('Edit %s'), e($client['username'])) : t('New client') ?></h1></header>
<?php if ($blocked): ?>
<?= empty_state('alert', $full ? t('Client limit reached.') : t('No prices yet.'), '<a class="btn" data-close href="' . e(list_url()) . '">' . e(t('Back to clients')) . '</a>') ?>
<?php else: ?>
<form method="post" id="client-sheet" class="panel narrow form<?= $client && !$admin ? '' : ' split' ?><?= $client ? '' : ' new-client' ?>">
  <?= csrf_field() ?>
  <div class="col">
  <?= $sec(t('Client details')) ?>
  <div class="fields">
    <?php if (!$client || $rename): ?><label class="field"><?= t('Username') ?><input type="text" name="username" id="username" dir="ltr" value="<?= e($typed('username', $client['username'] ?? '')) ?>" required minlength="3" maxlength="32"<?= $client ? '' : ' autofocus' ?> autocapitalize="none" autocomplete="off"></label><?php endif ?>
    <div class="field"><label for="password"><?= t('Password') ?></label>
      <div class="input-row"><input id="password" type="text" name="password" dir="ltr" minlength="6" maxlength="32" autocomplete="off" autocapitalize="none" spellcheck="false" value="<?= e($password !== '' || $client ? $password : (string) random_int(10000000, 99999999)) ?>" required>
        <button type="button" class="btn icon" data-fill-password="password" title="<?= t('Generate') ?>" aria-label="<?= t('Generate') ?>"><?= icon('key') ?></button></div></div>
    <?php if ($GLOBALS['panel']->showsWilaya($user)): ?>
    <label class="field"><?= t('Wilaya') ?><select name="wilaya"><option value="0"><?= t('Not set') ?></option><?php $wilaya = (int) $typed('wilaya', (string) ($client['wilaya'] ?? 0)); foreach (WILAYAS as $n => $name): ?><option value="<?= $n ?>"<?= $wilaya === $n ? ' selected' : '' ?>><?= sprintf('%02d - %s', $n, e($name)) ?></option><?php endforeach ?></select></label>
    <?php endif ?>
  </div>
  </section>

  <?php if ($admin): ?>
    <?= $sec(t('Duration')) ?>
    <?php $until = $typed('expire_date', $client['expire_date'] ?? Billing::addMonths(date('Y-m-d'), 1)); ?>
    <?php if (!$client): ?>
    <div class="block"><div class="choices terms" role="group" aria-label="<?= t('Choose the duration') ?>"><?php foreach ([...Billing::DURATIONS, 0] as $m): $end = $m ? Billing::addMonths(date('Y-m-d'), $m) : ''; ?><label><input type="radio" name="term" value="<?= $m ?>" data-until="<?= $end ?>"<?= $until === $end ? ' checked' : '' ?>><span><?= e($m ? months_label($m) : t('Unlimited')) ?></span></label><?php endforeach ?><?php $tomorrow = date('Y-m-d', strtotime('+1 day')); ?><label><input type="radio" name="term" value="trial" data-until="<?= $tomorrow ?>"<?= $until === $tomorrow ? ' checked' : '' ?>><span><?= t('One-day trial') ?></span></label></div></div>
    <?php endif ?>
    <?php if ($client): ?><div class="block"><div class="chips dates"><?php foreach (Billing::DURATIONS as $m): ?><button type="button" class="btn small" data-add-months="<?= $m ?>">+<?= e(months_label($m)) ?></button><?php endforeach ?><button type="button" class="btn small" data-add-months="0"><?= t('Unlimited') ?></button></div></div><?php endif ?>
    <div class="fields">
      <div class="field"><label for="expire_date"><?= t('Expiry date') ?></label>
        <input id="expire_date" type="date" name="expire_date" min="<?= date('Y-m-d') ?>" value="<?= e($until) ?>"></div>
    </div>
    </section>
    </div><div class="col">
    <?= $sec(t('Packages')) ?>
    <div class="block"><?= group_boxes($bill, $options, $selected) ?></div>
    </section>
  <?php elseif (!$client): ?>
    <?= $sec(t('Packages')) ?>
    <div class="block"><?= group_boxes($bill, $options, $selected, true) ?></div>
    </section>
    </div><div class="col">
    <?= $sec(t('Duration')) ?>
    <div class="block">
      <?php $action = 'add'; require __DIR__ . '/plans.php'; ?>
      <?php if ($trials !== null): ?><small><?= t('Trials left today:') ?> <?= $trials ?></small><?php endif ?>
    </div>
    </section>
  <?php else: ?>
    <dl class="summary">
      <div><dt><?= t('Package') ?></dt><dd><?= tags(array_map($bill->name(...), $selected)) ?></dd></div>
      <div><dt><?= t('Expiry date') ?></dt><dd><bdi><?= e($client['expire_date'] ?: t('Unlimited')) ?></bdi></dd></div>
      
    </dl>
  <?php endif ?>

  </div>
  <div class="form-foot"><a class="btn" data-close href="<?= e(list_url()) ?>"><?= t('Cancel') ?></a>
    <button class="btn primary"<?= !$client && !$admin ? ' data-submit' . ($picked && ($balance === null || $picked['cost'] <= $balance) ? '' : ' disabled') : '' ?>><?=
      $client ? t('Save') : (!$admin && ($picked['cost'] ?? 0) > 0 ? e(sprintf(t('Add and deduct %s'), money($picked['cost']))) : t('Add')) ?></button></div>
</form>
<?php endif ?>
