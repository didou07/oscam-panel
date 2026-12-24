<?php $prices = $bill->prices(); $sold = $bill->bundlesOnly() ? [] : array_filter($options, fn($g) => !empty($prices[$g])); ?>
<div class="panel narrow">
<?php $packs = array_filter($bill->bundles(), fn(array $b) => !array_diff($b['groups'], $options)); if ((!$sold && !$packs) || !$durations): ?><p class="hint"><?= t('No prices yet.') ?></p>
<?php else: ?><div class="scroll"><table><thead><tr><th><?= t('Package') ?></th><?php foreach ($durations as $m): ?><th><?= e(months_label($m)) ?></th><?php endforeach ?></tr></thead><tbody>
<?php foreach ($sold as $g): ?><tr><td><?= e($bill->name((int) $g)) ?></td><?php foreach ($durations as $m): ?><td><?= isset($prices[$g][$m]) ? e(money($prices[$g][$m])) : '—' ?></td><?php endforeach ?></tr><?php endforeach ?>
<?php foreach ($packs as $b): ?><tr><td><?= e(bidi($b['name'])) ?><small><?= tags(array_map($bill->name(...), $b['groups'])) ?></small></td><?php foreach ($durations as $m): ?><td><?= isset($b['price'][$m]) ? e(money($b['price'][$m])) : '—' ?></td><?php endforeach ?></tr><?php endforeach ?>
</tbody></table></div><?php endif ?></div>
