<header class="page-head"><h1 hidden><?= t('Prices') ?></h1></header>
<form method="post" action="/prices" class="panel form pricing"><?= csrf_field() ?><button class="default-submit" tabindex="-1" aria-hidden="true"></button>
  
  <div class="part"><h3><?= t('Durations') ?></h3>
  <div class="block"><div class="choices"><?php $on = $bill->months(); foreach (Billing::DURATIONS as $m): ?><label><input type="checkbox" name="months[]" value="<?= $m ?>" <?= in_array($m, $on, true) ? 'checked' : '' ?>><span><?= e(months_label($m)) ?></span></label><?php endforeach ?></div></div></div>
  
  <?php $prices = $bill->prices(); $names = $bill->names(); $cols = 'ptable n' . count($on);
  $defined = fn(int $g) => ($names[$g] ?? '') !== '' || !empty($prices[$g]);
  $shown = array_values(array_filter(range(1, 64), $defined));
  $free = array_values(array_diff(range(1, 64), $shown));
  $new = (int) ($_GET['new'] ?? 0); // group of the new row
  if (in_array($new, $free, true)) { $shown[] = $new; sort($shown); $free = array_values(array_diff($free, [$new])); }
  $head = function (bool $packages) use ($on): void { ?>
    <div class="prow phead<?= $packages ? '' : ' bundle' ?>"><?php if ($packages): ?><span class="pgrp"><?= t('Group') ?></span><span class="pname"><?= t('Package name') ?></span><?php else: ?><span class="pname span2"><?= t('Bundle name') ?></span><?php endif ?><?php foreach ($on as $m): ?><span class="pcell"><?= e(months_label($m)) ?></span><?php endforeach ?><span class="pdel"></span></div>
  <?php }; ?>
  <div class="part"><h3><?= t('Packages') ?></h3>
  <div class="<?= $cols ?>">
  <?php if ($shown) { $head(true); } ?>
  <?php foreach ($shown as $g): ?>
    <div class="prow">
      <div class="pgrp"><b><?= $g ?></b></div>
      <div class="pname"><input type="text" dir="auto" name="name[<?= $g ?>]" value="<?= e($names[$g] ?? '') ?>" maxlength="30" aria-label="<?= t('Package name') ?>"<?= $g === $new ? ' autofocus' : '' ?>></div>
      <?php foreach ($on as $m): ?><div class="pcell"><input type="number" min="0" name="price[<?= $g ?>][<?= $m ?>]" value="<?= e((string) ($prices[$g][$m] ?? '')) ?>" placeholder="—" aria-label="<?= e($bill->name($g) . ' — ' . months_label($m)) ?>"></div><?php endforeach ?>
      <div class="pdel"><button class="btn icon danger" formnovalidate name="remove" value="<?= $g ?>" title="<?= t('Delete') ?>" aria-label="<?= e(t('Delete') . ' ' . $bill->name($g)) ?>" data-confirm="<?= t('Delete this package and its prices?') ?>"><?= icon('trash') ?></button></div>
    </div>
  <?php endforeach ?>
  </div>
  <?php if ($free): ?><div class="block padd"><label for="new-group"><?= t('OSCam group') ?></label><input type="number" id="new-group" name="new_group" min="1" max="64"><button class="btn small" name="step" value="1"><?= icon('plus') ?><?= t('Add package') ?></button></div><?php endif ?>
  </div>
  <div class="part"><h3><?= t('Bundles') ?></h3>
  <?php $bundles = $bill->bundles();
  /* bundle row; the blank template uses __i__ */
  $card = function ($i, ?array $b) use ($bill, $on, $defined): void { ?>
    <div class="prow bundle">
      <div class="pname span2"><input type="hidden" name="bundle[<?= $i ?>][id]" value="<?= e($b['id'] ?? '') ?>"><input type="text" dir="auto" name="bundle[<?= $i ?>][name]" value="<?= e($b['name'] ?? '') ?>" maxlength="30" placeholder="<?= t('Bundle name') ?>" aria-label="<?= t('Bundle name') ?>"></div>
      <div class="choices members" role="group" aria-label="<?= t('Packages') ?>"><?php for ($g = 1; $g <= $bill->groupCount(); $g++): if (!$defined($g) && !in_array($g, $b['groups'] ?? [], true)) continue; ?><label><input type="checkbox" name="bundle[<?= $i ?>][groups][]" value="<?= $g ?>" <?= in_array($g, $b['groups'] ?? [], true) ? 'checked' : '' ?>><span><?= e($bill->name($g)) ?></span></label><?php endfor ?></div>
      <?php foreach ($on as $m): ?><div class="pcell"><input type="number" min="0" name="bundle[<?= $i ?>][price][<?= $m ?>]" value="<?= e((string) ($b['price'][$m] ?? '')) ?>" placeholder="—" aria-label="<?= e(months_label($m)) ?>"></div><?php endforeach ?>
      <div class="pdel"><button <?= $b ? 'formnovalidate name="remove_bundle" value="' . (int) $i . '" data-confirm="' . t('Delete this bundle?') . '"' : 'type="button" data-drop-bundle' ?> class="btn icon danger" title="<?= t('Delete') ?>" aria-label="<?= t('Delete') ?>"><?= icon('trash') ?></button></div>
    </div>
  <?php }; ?>
  <div class="<?= $cols ?>"><?php $head(false) ?><div id="bundle-list" data-next="<?= count($bundles) ?>"><?php foreach ($bundles as $i => $b) $card($i, $b); ?></div></div>
  <template id="bundle-blank"><?php $card('__i__', null); ?></template>
  <div class="block"><div class="chips"><button type="button" class="btn small" data-add-bundle><?= icon('plus') ?><?= t('New bundle') ?></button></div></div></div>
  <div class="form-foot"><button class="btn primary"><?= icon('check') ?><?= t('Save') ?></button></div>
</form>
