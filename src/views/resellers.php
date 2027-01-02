<header class="page-head"><h1 hidden><?= t('Resellers') ?></h1><?php if ($rows): ?><button type="button" class="btn primary" data-open="new-reseller"><?= icon('plus') ?><?= t('Add reseller') ?></button><?php endif ?></header>
<?php if ($rows): ?><div class="stats">
  <div class="stat"><b><?= count($rows) ?></b><span><?= icon('store') ?><?= t('Resellers') ?></span></div>
  <div class="stat"><b><?= number_format((int) array_sum(array_column($rows, 'balance'))) ?></b><span><?= icon('wallet') ?><?= t('Balances') ?></span></div>
  <div class="stat"><b><?= (int) array_sum(array_column($rows, 'used')) ?></b><span><?= icon('users') ?><?= t('Clients') ?></span></div>
</div>
<div class="panel"><table class="sellers">
  <thead><tr><th><?= t('Seller') ?></th><th><?= t('Balance') ?></th><th><?= t('Clients') ?></th><th><?= t('Last sign-in') ?></th><th><?= t('Actions') ?></th></tr></thead>
  <tbody><?php foreach ($rows as $r): $id = (int) $r['id']; ?><tr>
    <td data-label="<?= t('Seller') ?>"><strong><?= e($r['username']) ?></strong><?php if (!$r['active']): ?> <span class="badge disabled"><?= t('Disabled') ?></span><?php endif ?></td>
    <td data-label="<?= t('Balance') ?>"><b class="<?= $r['balance'] > 0 ? '' : 'minus' ?>"><?= e(money((int) $r['balance'])) ?></b></td>
    <td data-label="<?= t('Clients') ?>"><i class="ph"><?= icon('users') ?></i><a href="/?owner=<?= $id ?>"><bdi dir="ltr"><?= (int) $r['used'] ?><?= $r['max_clients'] ? ' / ' . (int) $r['max_clients'] : '' ?></bdi></a><?php if ($r['expired']): ?><small><?= t('Expired') ?>: <?= (int) $r['expired'] ?></small><?php endif ?></td>
    <td data-label="<?= t('Last sign-in') ?>"><bdi><?= $r['seen'] ? e(local_time($r['seen'])) : '—' ?></bdi></td>
    <td class="c-act"><div>
      <a class="btn icon" data-window="#topup" href="/resellers/<?= $id ?>" title="<?= t('Top up') ?>" aria-label="<?= t('Top up') ?>"><?= icon('coins') ?></a>
      <a class="btn icon" href="/resellers/<?= $id ?>" title="<?= t('Edit') ?>" aria-label="<?= t('Edit') ?>"><?= icon('edit') ?></a>
      <a class="btn icon" href="/balance?owner=<?= $id ?>" title="<?= t('Movements') ?>" aria-label="<?= t('Movements') ?>"><?= icon('swap') ?></a>
      <?= action_button("/resellers/$id/delete", 'trash', t('Delete'), 'icon danger', sprintf(t('Delete %s? Clients move to you; %s is lost.'), $r['username'], money((int) $r['balance']))) ?>
    </div></td>
  </tr><?php endforeach ?></tbody>
</table></div>
<?php else: ?><?= empty_state('store', t('No sellers yet.'), '<button type="button" class="btn primary" data-open="new-reseller">' . icon('user-plus') . e(t('Add reseller')) . '</button>') ?><?php endif ?>
<dialog id="new-reseller" class="window"><form method="post" action="/resellers" class="panel form"><?= csrf_field() ?>
  <h2><?= t('Add reseller') ?></h2>
  <div class="fields">
    <label class="field"><?= t('Username') ?><input type="text" name="username" dir="ltr" required autocapitalize="none"></label>
    <label class="field"><?= t('Password') ?><input type="password" name="password" dir="ltr" required minlength="10" autocomplete="new-password"></label>
  </div>
  <div class="form-foot"><button type="button" class="btn" data-close><?= t('Cancel') ?></button><button class="btn primary"><?= t('Add reseller') ?></button></div>
</form></dialog>
