<header class="page-head"><h1 hidden><?= t('Prices') ?></h1></header>
<form method="post" action="/prices" class="panel form pricing"><?= csrf_field() ?><button class="default-submit" tabindex="-1" aria-hidden="true"></button>
  
  <h3><?= t('Durations') ?></h3>
  <div class="block"><div class="choices"><?php $on = $bill->months(); foreach (Billing::DURATIONS as $m): ?><label><input type="checkbox" name="months[]" value="<?= $m ?>" <?= in_array($m, $on, true) ? 'checked' : '' ?>><span><?= e(months_label($m)) ?></span></label><?php endforeach ?></div></div>
  
  <?php $prices = $bill->prices(); $names = $bill->names(); ?>
  <h3><?= t('Packages') ?></h3>
  <div class="price-list">
  <?php $new = isset($_GET['new']); // "add package" shows the first free number
  for ($g = 1; $g <= min(64, $bill->groupCount() + 1); $g++):
    if ($g > 1 && ($names[$g] ?? '') === '' && empty($prices[$g])) { if (!$new) { continue; } $new = false; }
    elseif ($g > $bill->groupCount()) { continue; } ?>
    <div class="pcard">
      <div class="pcard-head"><b title="<?= t('OSCam group') ?>"><?= $g ?></b><input type="text" name="name[<?= $g ?>]" value="<?= e($names[$g] ?? '') ?>" maxlength="30" placeholder="<?= t('Group') ?> <?= $g ?>" aria-label="<?= t('Package name') ?>"><button class="btn icon danger" formnovalidate name="remove" value="<?= $g ?>" title="<?= t('Delete') ?>" aria-label="<?= e(t('Delete') . ' ' . $bill->name($g)) ?>" data-confirm="<?= t('Delete this package and its prices?') ?>"><?= icon('trash') ?></button></div>
      <div class="pgrid"><?php foreach ($on as $m): ?><label><span><?= e(months_label($m)) ?></span><input type="number" min="0" name="price[<?= $g ?>][<?= $m ?>]" value="<?= e((string) ($prices[$g][$m] ?? '')) ?>" placeholder="—" aria-label="<?= e($bill->name($g) . ' — ' . months_label($m)) ?>"></label><?php endforeach ?></div>
    </div>
  <?php endfor ?>
  </div>
  <div class="block"><div class="chips"><button class="btn small" name="step" value="1"><?= icon('plus') ?><?= t('Add package') ?></button></div></div>
  <h3><?= t('Bundles') ?></h3>
  <?php $bundles = $bill->bundles();
  /* one bundle card; a saved one has its number, the blank one for the button has __i__ */
  $card = function ($i, ?array $b) use ($bill, $on, $names, $prices): void { ?>
    <div class="pcard bundle">
      <div class="pcard-head"><input type="text" name="bundle[<?= $i ?>][name]" value="<?= e($b['name'] ?? '') ?>" maxlength="30" placeholder="<?= t('Bundle name') ?>" aria-label="<?= t('Bundle name') ?>"><button <?= $b ? 'formnovalidate name="remove_bundle" value="' . (int) $i . '" data-confirm="' . t('Delete this bundle?') . '"' : 'type="button" data-drop-bundle' ?> class="btn icon danger" title="<?= t('Delete') ?>" aria-label="<?= t('Delete') ?>"><?= icon('trash') ?></button></div>
      <div class="choices members" role="group" aria-label="<?= t('Packages') ?>"><?php for ($g = 1; $g <= $bill->groupCount(); $g++): if ($g > 1 && ($names[$g] ?? '') === '' && empty($prices[$g]) && !in_array($g, $b['groups'] ?? [], true)) continue; ?><label><input type="checkbox" name="bundle[<?= $i ?>][groups][]" value="<?= $g ?>" <?= in_array($g, $b['groups'] ?? [], true) ? 'checked' : '' ?>><span><?= e($bill->name($g)) ?></span></label><?php endfor ?></div>
      <div class="pgrid"><?php foreach ($on as $m): ?><label><span><?= e(months_label($m)) ?></span><input type="number" min="0" name="bundle[<?= $i ?>][price][<?= $m ?>]" value="<?= e((string) ($b['price'][$m] ?? '')) ?>" placeholder="—"></label><?php endforeach ?></div>
    </div>
  <?php }; ?>
  <div class="price-list" id="bundle-list" data-next="<?= count($bundles) ?>"><?php foreach ($bundles as $i => $b) $card($i, $b); ?></div>
  <template id="bundle-blank"><?php $card('__i__', null); ?></template>
  <div class="block"><div class="chips"><button type="button" class="btn small" data-add-bundle><?= icon('plus') ?><?= t('New bundle') ?></button></div></div>
  <label class="check only"><input type="checkbox" name="only_bundles" value="1"<?= $bill->bundlesOnly() ? ' checked' : '' ?>> <?= t('Sellers see bundles only') ?></label>
  <div class="form-foot"><button class="btn primary"><?= icon('check') ?><?= t('Save') ?></button></div>
</form>
