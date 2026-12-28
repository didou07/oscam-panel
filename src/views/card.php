<header class="page-head"><h1><?= e($client['username']) ?></h1><a class="btn icon" href="<?= e(list_url()) ?>" title="<?= t('Back') ?>" aria-label="<?= t('Back') ?>"><?= icon('back') ?></a></header>
<?php if (!$card['server']): ?>
<div class="panel empty"><?= t('No CCcam info yet.') ?><?php if ($user['role'] === 'admin'): ?> <a href="/account"><?= t('CCcam info') ?></a><?php endif ?></div>
<?php else: ?>
<div id="card-app" class="panel narrow body" data-card="<?= e(json_encode($card)) ?>">
  <div id="card-canvas" dir="ltr"></div>
  <div class="card-actions">
    <button type="button" id="card-share" class="btn primary" hidden><?= t('Share') ?></button>
    <a id="card-download" class="btn primary" href="#"><?= icon('download') ?><?= t('Save image') ?></a>
  </div>
  <div class="card-info">
    <pre id="card-text" dir="ltr"></pre>
    <button type="button" id="card-copy" class="btn" data-done="<?= t('Copied') ?>"><?= icon('copy') ?><span><?= t('Copy text') ?></span></button>
  </div>
</div>
<script src="<?= asset('card.js') ?>" defer></script>
<?php endif ?>
