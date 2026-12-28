<?php $ready = $sys->available(); [$name, $end] = $sys->read('cert') + ['', '']; $last = $sys->read('status');
$since = (int) ($_GET['since'] ?? 0);
$waiting = isset($_GET['wait']) && $_GET['wait'] !== 'v' . PANEL_VERSION && time() - $since < 600 && $sys->modified('status') < $since; ?>
<header class="page-head"><h1 hidden><?= t('System') ?></h1></header>
<?php if ($waiting || ($ready && $sys->pending())): ?><div class="flash notice"<?= $waiting ? ' data-waiting' : '' ?>><?= icon('refresh') ?><span><?= $waiting ? t('Installing') : t('In progress') ?></span></div><?php endif ?>
<div class="cards">
  <form method="post" action="/system/duckdns" class="panel"><?= csrf_field() ?>
    <h2><?= t('Free domain') ?> (DuckDNS)</h2>
    <div class="fields">
      <label class="field full"><?= t('Name') ?><input type="text" name="name" dir="ltr" value="<?= e($duck->get('name')) ?>" autocapitalize="none" autocomplete="off"></label>
      <label class="field full">Token<input type="password" name="token" dir="ltr" autocomplete="new-password"></label>
      <small class="full hint"><?= $duck->get('at') !== '' ? t('Last update:') . ' ' . e($duck->get('result')) . ', ' . e(local_time(gmdate('Y-m-d H:i:s', (int) $duck->get('at')))) : '' ?></small>
    </div>
    <div class="form-foot"><button class="btn primary"><?= t('Save') ?></button></div>
  </form>
  <form method="post" action="/system/certificate" class="panel"><?= csrf_field() ?>
    <h2><?= t('HTTPS certificate') ?></h2>
    <div class="fields">
      <label class="field full"><?= t('Domain') ?><input type="text" name="domain" dir="ltr" value="<?= e($domain) ?>" required autocapitalize="none"></label>
      <label class="field full"><?= t('Email') ?><input type="email" name="email" dir="ltr" value="<?= e($email) ?>" required></label>
      <small class="full hint"><?= $end ? e($name) . ' — ' . t('expires') . ' ' . e($end) : '' ?></small>
    </div>
    <div class="form-foot"><button class="btn primary" <?= $ready ? '' : 'disabled' ?>><?= t('Get or renew') ?></button></div>
  </form>
  <section class="panel">
    <h2><?= t('Updates') ?> <bdi dir="ltr">v<?= PANEL_VERSION ?></bdi></h2>
    <form method="post" action="/system/update-check"><?= csrf_field() ?><label class="check"><input type="checkbox" name="on" value="1" data-autosubmit<?= $checking ? ' checked' : '' ?>> <?= t('Update alerts') ?></label></form>
    <?php if (!$checking): ?>
    <?php elseif ($repo === ''): ?><p class="hint"><?= t('No GitHub repository is set.') ?></p>
    <?php elseif ($versions === null): ?><p class="hint"><?= t('Cannot reach GitHub.') ?></p>
    <?php elseif (!$versions): ?><p class="hint"><?= t('No releases yet.') ?></p>
    <?php else: ?>
    <table><tbody><?php foreach (array_slice($versions, 0, 3) as $tag): $n = substr($tag, 1); $new = version_compare($n, PANEL_VERSION, '>'); ?><tr>
      <td><bdi dir="ltr"><?= e($tag) ?></bdi></td>
      <td class="actions"><?php if ($n === PANEL_VERSION): ?><?= t('Installed') ?><?php elseif ($ready): ?><?= action_button('/system/update/' . $tag, $new ? 'refresh' : 'alert', t($new ? 'Update' : 'Go back'), $new ? '' : 'danger', sprintf(t($new ? 'Install %s?' : '%s is older: newer features will be removed. Go back?'), $tag)) ?><?php endif ?></td>
    </tr><?php endforeach ?></tbody></table><?php endif ?>
    <?php if ($checking): ?><div class="form-foot"><a class="btn" href="/system?check=1"><?= t('Check now') ?></a></div><?php endif ?>
  </section>
  <?php if ($last): ?>
  <section class="panel">
    <h2><?= t('Panel service') ?></h2>
    <div class="fields"><div class="full hint"><strong><?= t('Last action:') ?> <?= e($last[1] ?? '') ?></strong><small><?= e($last[0]) ?></small></div>
      <details class="full"><summary><?= t('Details') ?></summary><pre><?= e(implode("\n", array_slice($last, 2))) ?></pre></details></div>
  </section>
  <?php endif ?>
</div>
