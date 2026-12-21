<?php $fx = (float) setting('usd_to_gbp', '0.80'); ?>
<p><a href="/admin/destinations">← Destinations</a></p>
<h1 class="h2"><?= e($loc['name']) ?></h1>
<form method="post"><?= csrf_field() ?>
<div class="table-wrap"><table class="table"><thead><tr><th>Plan</th><th>Wholesale</th><th>Band price</th><th>Your price (optional)</th><th>Margin</th><th>Show</th></tr></thead><tbody>
<?php foreach ($plans as $p): $band = plan_price(array_merge($p, ['retail_override' => null]), $loc); $sell = plan_price($p, $loc); $cost = $p['cost_usd'] * $fx; ?>
<tr><td><?= e(gb_label((float) $p['gb'])) ?> · <?= (int) $p['days'] ?> days<br><span class="small muted"><?= e($p['package_code']) ?></span></td>
<td>$<?= number_format((float) $p['cost_usd'], 2) ?> <span class="muted small">(<?= money($cost) ?>)</span></td>
<td><?= $band !== null ? money($band) : '—' ?></td>
<td><input type="number" step="0.01" min="0" name="plan[<?= e($p['package_code']) ?>][price]" value="<?= e($p['retail_override'] !== null ? number_format((float) $p['retail_override'], 2, '.', '') : '') ?>" placeholder="<?= $band !== null ? number_format($band, 2, '.', '') : '' ?>" style="width:7rem"></td>
<td><?= $sell ? money($sell - $cost - 0.2 - $sell * 0.015) : '—' ?></td>
<td><input type="checkbox" name="plan[<?= e($p['package_code']) ?>][show]" value="1" <?= $p['hidden'] ? '' : 'checked' ?>></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<p><button class="btn">Save plans</button></p></form>

<?php if (!empty($unlimited)): $u = $unlimited['plan']; $fx = (float) setting('usd_to_gbp', '0.80'); ?>
<h2 class="h3" style="margin-top:2rem">Unlimited</h2>
<p class="small muted"><?= e($u['name']) ?> (<?= e($u['package_code']) ?>) · wholesale $<?= number_format((float) $u['cost_usd'], 2) ?>/day · then <?= e($u['fup'] ?: '512 Kbps') ?>. Prices come from the band under Prices.</p>
<div class="table-wrap"><table class="table"><thead><tr><th>Days</th><th>Price</th><th>Wholesale</th><th>Profit before VAT</th></tr></thead><tbody>
<?php foreach ($unlimited['options'] as $d => $price): $c = $u['cost_usd'] * $d * $fx; $fee = $price * 0.015 + 0.20; ?>
<tr><td><?= $d ?></td><td><?= money($price) ?></td><td><?= money($c) ?></td><td><?= money($price - $c - $fee) ?></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
