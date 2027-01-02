<?php
$link = fn(array $change) => '/?' . e(http_build_query(array_filter($change + ['owner' => $owner, 'q' => $q, 'state' => $filter, 'sort' => $sort, 'dir' => $dir], fn($v) => $v !== '' && $v !== 0)));
$by = function (string $key, string $label, string $first = '') use ($link, $sort, $dir): string {
    $on = $sort === $key;
    return '<a class="' . ($on ? 'on' : '') . '" href="' . $link(['sort' => $key, 'dir' => $on ? ($dir === 'desc' ? '' : 'desc') : $first]) . '"><span>'
        . $label . ($on ? ($dir === 'desc' ? ' ▼' : ' ▲') : '') . '</span></a>';
};
$sorts = ['' => t('Added'), 'name' => t('Name'), 'expiry' => t('Expiry')] + ($online !== null ? ['online' => t('Online')] : []);
$states = ['' => [t('All'), $all], 'active' => [t('Active'), $counts['active']], 'expired' => [t('Expired'), $counts['expired']], 'disabled' => [t('Disabled'), $counts['disabled']]]
    + ($online !== null ? ['online' => [t('Online'), $counts['online']]] : []);
$soon = date('Y-m-d', strtotime('+7 days'));
$today = new DateTimeImmutable(date('Y-m-d'));
$may = fn(string $perm) => Panel::can($user, $perm);
$bulk = $may('toggle') || $may('delete');
?>
<header class="page-head">
  <h1 hidden><?= t('Clients') ?></h1>
</header>
<form method="get" action="/" class="search list-search toolbar">
  <?php if ($may('add')): ?><a class="btn primary add-client" data-window="" href="/clients/new"><?= icon('user-plus') ?><?= t('Add client') ?></a><?php endif ?>
  <?php if ($filter !== ''): ?><input type="hidden" name="state" value="<?= e($filter) ?>"><?php endif ?>
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= t('Search by name') ?>" aria-label="<?= t('Search by name') ?>" autocomplete="off">
  <?php if (count($owners) > 1): ?><select name="owner" aria-label="<?= t('Seller') ?>" data-autosubmit>
    <option value=""><?= t('All sellers') ?></option>
    <?php foreach ($owners as $o): ?><option value="<?= (int) $o['id'] ?>"<?= $owner === (int) $o['id'] ? ' selected' : '' ?>><?= $o['role'] === 'admin' ? '★ ' : '' ?><?= e($o['username']) ?> (<?= (int) $o['total'] ?>)</option><?php endforeach ?>
  </select><?php endif ?>
  <?php if ($sort !== ''): ?><input type="hidden" name="sort" value="<?= e($sort) ?>"><?php endif ?>
  <?php if ($dir !== ''): ?><input type="hidden" name="dir" value="desc"><?php endif ?>
  <select class="phone-only" data-go aria-label="<?= t('Sort:') ?>"><?php foreach ($sorts as $key => $label): ?><option value="<?= $link(['sort' => $key, 'dir' => '']) ?>"<?= $sort === $key ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select>
  <?php if ($bulk): ?><input type="checkbox" class="phone-only" data-pick-all title="<?= t('Select all') ?>" aria-label="<?= t('Select all') ?>"><?php endif ?>
  <noscript><button class="btn"><?= t('Search') ?></button></noscript>
</form>
<div id="results">
<?php if ($online === null && $may('online')): ?><div class="flash err"><?= icon('alert') ?><span><?= t('OSCam is not answering.') ?></span></div><?php endif ?>
<nav class="stats" aria-label="<?= t('Filter') ?>">
<?php foreach ($states as $k => [$label, $n]): ?>
  <a class="stat <?= $k ?><?= $filter === $k ? ' picked' : '' ?>" href="<?= $link(['state' => $k]) ?>"><b><?= $n ?></b><span><?= icon(['' => 'users', 'active' => 'check', 'expired' => 'alert', 'disabled' => 'pause', 'online' => 'radio'][$k]) ?><?= $label ?></span></a>
<?php endforeach ?>
</nav>
<?php if ($shown): ?>
<div class="sort-bar"><?php if ($bulk): ?><label class="pick-all"><input type="checkbox" data-pick-all title="<?= t('Select all') ?>" aria-label="<?= t('Select all') ?>"></label><?php endif ?><?= t('Sort:') ?><?php foreach ($sorts as $key => $label) echo $by($key, $label); ?></div>
<?php
$live_cols = $online !== null;
$counters = ['ms' => lang() === 'ar' ? t('Response time') : 'Time', 'ok' => t('Ok'), 'nok' => t('Nok'), 'cache' => t('Cache')];
?>
<?php if ($bulk): ?>
<form id="bulk" class="bulk-bar" method="post" action="/clients/bulk" hidden>
  <?= csrf_field() ?>
  <span><?= t('Selected') ?> <b data-picked>0</b></span>
  <?php if ($may('toggle')): ?>
  <button class="btn small" name="action" value="enable"><?= icon('play') ?><?= t('Enable') ?></button>
  <button class="btn small" name="action" value="disable"><?= icon('pause') ?><?= t('Disable') ?></button>
  <?php endif ?>
  <?php if ($may('delete')): ?><button class="btn small danger" name="action" value="delete" data-ask="<?= e(t('Delete the selected clients?') . ($balance !== null ? ' ' . t('No refund.') : '')) ?>"><?= icon('trash') ?><?= t('Delete') ?></button><?php endif ?>
</form>
<?php endif ?>
<div class="panel"><table class="users">
  <thead><tr><?php if ($bulk): ?><th class="c-pick"><input type="checkbox" data-pick-all title="<?= t('Select all') ?>" aria-label="<?= t('Select all') ?>"></th><?php endif ?><th><?= $by('name', t('Client')) ?></th><th><?= $live_cols ? $by('address', t('Address')) : t('Status') ?></th><?php if ($live_cols): ?><th><?= $by('protocol', t('Protocol')) ?></th><?php endif ?><th><?= $by('package', t('Package')) ?></th><?php if ($live_cols): foreach ($counters as $key => $label): ?><th><?= $by($key, $label, 'desc') ?></th><?php endforeach; endif ?><th><?= $by('expiry', t('Expiry date')) ?></th><th><?= t('Actions') ?></th></tr></thead>
  <tbody>
<?php foreach ($shown as $c):
    $id = (int) $c['id'];
    $name = $c['username'];
    $live = $online[$name] ?? null;
    $n = $stats[$name] ?? null;
    $date = $c['expire_date'];
    $days = $date === '' ? null : (int) $today->diff(new DateTimeImmutable($date))->format('%r%a');
    if ($c['state'] === 'disabled') {
        [$row, $status] = ['disabled', t('Disabled')];
    } elseif ($c['state'] === 'expired') {
        [$row, $status] = ['expired', t('Expired')];
    } elseif ($live) {
        [$row, $status] = $live['active'] ? ['online', t('Online')] : ['connected', t('Connected')];
    } else {
        [$row, $status] = ['offline', $live_cols ? t('Offline') : t('Active')];
    } ?>
    <tr class="<?= $row ?>">
      <?php if ($bulk): ?><td class="c-pick"><input type="checkbox" class="pick" name="ids[]" value="<?= $id ?>" form="bulk" aria-label="<?= e(t('Select') . ' ' . $name) ?>"></td><?php endif ?>
      <td class="c-user"><strong title="<?= e($name) ?>"><?= e($name) ?></strong>
        <?php if ($c['sync_op'] !== ''): ?> <span class="badge pending<?= $c['sync_error'] !== '' ? ' failed' : '' ?>" title="<?= e(t($c['sync_error'])) ?>"><?= $c['sync_error'] !== '' ? t('Not synced') : t('Syncing') ?></span><?php endif ?>
        <?php if ($GLOBALS['panel']->showsWilaya($user) && isset(WILAYAS[$c['wilaya']])): ?><small><?= e(WILAYAS[$c['wilaya']]) ?></small><?php endif ?></td>
      <td class="c-status"><?= e($status) ?><?php if ($live): ?><bdi class="ip" dir="ltr"><?= e($live['ip']) ?></bdi><?php endif ?></td>
      <?php if ($live_cols): ?><td class="c-proto" data-label="<?= t('Protocol') ?>"><bdi dir="ltr"><?= e($live['protocol'] ?? '') ?></bdi></td><?php endif ?>
      <td class="c-groups" data-label="<?= t('Package') ?>"><?= tags(array_map(fn($g) => $packages[$g] ?? t('Group') . " $g", V::groups($c['groups']))) ?></td>
      <?php if ($live_cols): foreach ($counters as $key => $label): ?><td class="c-num<?= $key === 'nok' && $n && $n['nok'] > 0 && $n['nok'] * 9 >= $n['ok'] ? ' bad' : '' ?>" data-label="<?= $label ?>"><?= $n ? (int) $n[$key] : '' ?></td><?php endforeach; endif ?>
      <td class="c-exp<?= $days !== null && $days >= 0 && $date <= $soon ? ' soon' : '' ?><?= $days !== null && $days < 0 ? ' past' : '' ?>" data-label="<?= t('Expiry date') ?>">
        <?php if ($days === null): ?><?= t('Unlimited') ?><?php else: ?><bdi><?= e($date) ?></bdi><small><?= $days < 0 ? sprintf(t('%s ago'), days_label(-$days, true)) : ($days === 0 ? t('Today') : sprintf(t('%s left'), days_label($days))) ?></small><?php endif ?></td>
      <td class="c-act"><div>
        <?php if ($may('toggle')) echo action_button("/clients/$id/toggle", $c['disabled'] ? 'play' : 'pause', $c['disabled'] ? t('Enable') : t('Disable'), 'icon'); ?>
        <?php if ($may('renew') && $date !== ''): ?><a class="btn icon" data-window="" href="/clients/<?= $id ?>/renew" title="<?= t('Renew') ?>" aria-label="<?= t('Renew') ?>"><?= icon('renew') ?></a><?php elseif ($may('renew')): ?><i class="btn icon ghost" aria-hidden="true"></i><?php endif ?>
        <?php if ($balance !== null && $may('addpack') && $days !== null && $days > 0): ?><a class="btn icon" data-window="" href="/clients/<?= $id ?>/package" title="<?= t('New package') ?>" aria-label="<?= t('New package') ?>"><?= icon('plus') ?></a><?php elseif ($may('addpack') && $balance !== null): ?><i class="btn icon ghost" aria-hidden="true"></i><?php endif ?>
        <?php if ($may('edit')): ?><a class="btn icon" data-window="" href="/clients/<?= $id ?>/edit" title="<?= t('Edit') ?>" aria-label="<?= t('Edit') ?>"><?= icon('edit') ?></a><?php endif ?>
        <?php if ($may('card')): ?><a class="btn icon" href="/clients/<?= $id ?>/card" title="<?= t('Card') ?>" aria-label="<?= t('Card') ?>"><?= icon('card') ?></a><?php endif ?>
        <?php if ($may('delete')) echo action_button("/clients/$id/delete", 'trash', t('Delete'), 'icon danger',
            sprintf(t('Delete %s?'), $name) . ($balance !== null ? ' ' . t('No refund.') : '')); ?>
      </div></td>
    </tr>
<?php endforeach ?>
  </tbody>
</table></div>
<?php else: ?>
<?= $all || $q !== '' ? empty_state('search', t('No clients match.'), '<a class="btn" href="/">' . e(t('Show all')) . '</a>')
    : empty_state('users', t('No clients yet.'), $may('add') ? '<a class="btn primary" data-window="" href="/clients/new">' . icon('user-plus') . e(t('Add client')) . '</a>' : '') ?>
<?php endif ?>
<?php if ($pages > 1): ?><nav class="pages" aria-label="<?= t('Pages') ?>"><?php for ($i = 1; $i <= $pages; $i++): ?><a class="btn<?= $i === $page ? ' primary' : '' ?>" href="<?= $link(['page' => $i]) ?>"><?= $i ?></a><?php endfor ?></nav><?php endif ?>
</div>
