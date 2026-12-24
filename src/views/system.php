<?php $ready = $sys->available(); [$name, $end] = $sys->read('cert') + ['', '']; $last = $sys->read('status');
// an install is running until the version matches, or the helper has written its result
$since = (int) ($_GET['since'] ?? 0);
$waiting = isset($_GET['wait']) && $_GET['wait'] !== 'v' . PANEL_VERSION && time() - $since < 600 && $sys->modified('status') < $since; ?>
<header class="page-head"><h1 hidden><?= t('System') ?></h1></header>
<?php if ($waiting || ($ready && $sys->pending())): ?><div class="flash notice"<?= $waiting ? ' data-waiting' : '' ?>><?= icon('refresh') ?><span><?= $waiting ? t('Installing, the page reloads by itself.') : t('In progress. Reload in a minute.') ?></span></div><?php endif ?>
<div class="cards">
  <form method="post" action="/system/duckdns" class="panel"><?= csrf_field() ?>
    <h2><?= t('Free domain') ?> (DuckDNS)</h2>
    <div class="fields">
      <label class="field full"><?= t('Name') ?><input type="text" name="name" dir="ltr" value="<?= e($duck->get('name')) ?>" placeholder="myname" autocapitalize="none" autocomplete="off"></label>
      <label class="field full">Token<input type="password" name="token" dir="ltr" placeholder="<?= $duck->get('token') !== '' ? t('Unchanged') : 'duckdns.org' ?>" autocomplete="new-password"></label>
      <small class="full hint"><?= $duck->get('at') !== '' ? t('Last update:') . ' ' . e($duck->get('result')) . ', ' . e(local_time(gmdate('Y-m-d H:i:s', (int) $duck->get('at')))) : '' ?></small>
    </div>
    <div class="form-foot"><button class="btn primary"><?= t('Save') ?></button></div>
  </form>
  <form method="post" action="/system/certificate" class="panel"><?= csrf_field() ?>
    <h2><?= t('HTTPS certificate') ?></h2>
    <div class="fields">
      <label class="field full"><?= t('Domain') ?><input type="text" name="domain" dir="ltr" value="<?= e($domain) ?>" placeholder="panel.example.com" required autocapitalize="none"></label>
      <label class="field full"><?= t('Email') ?><input type="email" name="email" dir="ltr" value="<?= e($email) ?>" required></label>
      <small class="full hint"><?= $end ? e($name) . ' — ' . t('expires') . ' ' . e($end) : '' ?></small>
    </div>
    <div class="form-foot"><button class="btn primary" <?= $ready ? '' : 'disabled' ?>><?= t('Get or renew') ?></button></div>
  </form>
  <section class="panel">
    <h2><?= t('Updates') ?> <bdi dir="ltr">v<?= PANEL_VERSION ?></bdi></h2>
    <?php if ($repo === ''): ?><p class="hint"><?= t('No GitHub repository is set.') ?></p>
    <?php elseif ($versions === null): ?><p class="hint"><?= t('Cannot reach GitHub.') ?></p>
    <?php elseif (!$versions): ?><p class="hint"><?= t('No releases yet.') ?></p>
    <?php else: ?>
    <?php if (version_compare(PANEL_VERSION, substr($versions[0], 1), '>')): ?><p class="hint"><?= t('This version is newer than the published ones.') ?></p><?php endif ?>
    <table><tbody><?php foreach (array_slice($versions, 0, 3) as $tag): $n = substr($tag, 1); $new = version_compare($n, PANEL_VERSION, '>'); ?><tr>
      <td><bdi dir="ltr"><?= e($tag) ?></bdi></td>
      <td class="actions"><?php if ($n === PANEL_VERSION): ?><?= t('Installed') ?><?php elseif ($ready): ?><?= action_button('/system/update/' . $tag, $new ? 'refresh' : 'alert', t($new ? 'Update' : 'Go back'), $new ? '' : 'danger', sprintf(t($new ? 'Install %s?' : '%s is older: newer features will be removed. Go back?'), $tag)) ?><?php endif ?></td>
    </tr><?php endforeach ?></tbody></table><?php endif ?>
    <div class="form-foot"><a class="btn" href="/system?check=1"><?= t('Check now') ?></a></div>
  </section>
  <?php if (!$ready || $last): ?>
  <section class="panel">
    <h2><?= t('Panel service') ?></h2>
    <div class="fields"><div class="full hint"><?php if (!$ready): ?><?= t('Run') ?> <code>sudo ./install.sh</code> <?= t('to enable system actions.') ?><?php else: ?><strong><?= t('Last action:') ?> <?= e($last[1] ?? '') ?></strong><small><?= e($last[0]) ?></small><?php endif ?></div>
      <?php if ($last): ?><details class="full"><summary><?= t('Details') ?></summary><pre><?= e(implode("\n", array_slice($last, 2))) ?></pre></details><?php endif ?></div>
  </section>
  <?php endif ?>
</div>
