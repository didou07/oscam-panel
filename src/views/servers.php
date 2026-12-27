<header class="page-head"><h1 hidden><?= t('Card servers') ?></h1><button type="button" class="btn primary" data-open="server-form"><?= icon('plus') ?><?= t('Add server') ?></button></header>
<?php if ($rows): ?><div class="panel"><table class="servers"><thead><tr><th><?= t('Name') ?></th><th><?= t('Address') ?></th><th><?= t('Actions') ?></th></tr></thead>
<tbody><?php foreach ($rows as $s): $id = (int) $s['id']; ?><tr><td><?= e($s['name']) ?></td><td><bdi dir="ltr"><?= e($s['host'] . ':' . $s['port']) ?></bdi></td>
  <td class="actions"><a class="btn icon" data-window="" href="/servers?edit=<?= $id ?>" title="<?= t('Edit') ?>" aria-label="<?= t('Edit') ?>"><?= icon('edit') ?></a> <?= action_button("/servers/$id/delete", 'trash', t('Delete'), 'icon danger', t('Delete') . " {$s['name']}?") ?></td></tr><?php endforeach ?></tbody></table></div><?php else: echo empty_state('server', t('No card server yet.'), '<button type="button" class="btn primary" data-open="server-form">' . icon('plus') . e(t('Add server')) . '</button>'); endif ?>
<dialog id="server-form" class="window"><form method="post" action="/servers" class="panel form"><?= csrf_field() ?>
  <h2><?= !empty($edit['id']) ? sprintf(t('Edit %s'), e($edit['name'])) : t('Add server') ?></h2>
  <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
  <div class="fields">
    <label class="field full"><?= t('Name') ?><input type="text" name="name" required value="<?= e($edit['name'] ?? '') ?>"></label>
    <label class="field full"><?= t('Host') ?><input type="text" name="host" dir="ltr" required value="<?= e($edit['host'] ?? '') ?>"></label>
    <label class="field full"><?= t('Port') ?><input type="number" name="port" min="1" max="65535" required value="<?= e($edit['port'] ?? '') ?>"></label>
  </div>
  <div class="form-foot"><button type="button" class="btn" data-close><?= t('Cancel') ?></button><button class="btn primary"><?= icon('check') ?><?= t('Save') ?></button></div>
</form></dialog>
