<header class="page-head"><h1><?= e($client['username']) ?></h1><a class="btn icon" href="<?= e(list_url()) ?>" title="<?= t('Back') ?>" aria-label="<?= t('Back') ?>"><?= icon('back') ?></a></header>
<?php if (!$card['servers']): ?>
<div class="panel empty"><?= t('No card server yet.') ?><?php if ($user['role'] === 'admin'): ?> <a href="/servers"><?= t('Add a server') ?></a><?php else: ?> <?= t('Ask the admin to add one.') ?><?php endif ?></div>
<?php else: ?>
<div id="card-app" class="panel narrow body" data-card="<?= e(json_encode($card)) ?>">
  <label class="field"<?= count($card['servers']) > 1 ? '' : ' hidden' ?>><?= t('Server') ?>
    <select id="card-server"><?php foreach ($card['servers'] as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach ?></select></label>
  <div id="card-canvas" dir="ltr"></div>
  <div class="buttons"><button type="button" id="card-share" class="btn primary" hidden><?= t('Share') ?></button><a id="card-download" class="btn primary" href="#"><?= icon('download') ?><?= t('Save PNG') ?></a><button type="button" id="card-copy" class="btn"><?= t('Copy text') ?></button></div>
  <details><summary><?= t('Show text') ?></summary><pre id="card-text" dir="ltr"></pre></details>
</div>
<script src="<?= asset('card.js') ?>" defer></script>
<?php endif ?>
