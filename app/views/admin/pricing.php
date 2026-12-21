<h1 class="h2">Price bands</h1>
<p class="muted">Every destination uses one band. Prices are in £ and include VAT. A safety check stops any plan selling for less than its wholesale cost plus fees and a minimum margin.</p>
<form method="post"><?= csrf_field() ?>
<div class="table-wrap"><table class="table"><thead><tr><th>Band</th><?php foreach (STANDARD_SIZES as $s): [$g, $d] = explode('/', $s); ?><th><?= $g ?>GB · <?= $d ?>d</th><?php endforeach; ?></tr></thead><tbody>
<?php foreach ($bands as $k => $b): ?><tr><td><strong><?= e($b['label']) ?></strong></td><?php foreach (STANDARD_SIZES as $s): ?><td><input type="number" step="0.01" min="0" name="bands[<?= e($k) ?>][<?= e($s) ?>]" value="<?= e(number_format((float) ($b['prices'][$s] ?? 0), 2, '.', '')) ?>" style="width:6.5rem"></td><?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></div>
<label class="inline">US$1 = £<input type="number" step="0.01" name="usd_to_gbp" value="<?= e(setting('usd_to_gbp', '0.80')) ?>" style="width:6rem"></label>
<p><button class="btn">Save prices</button></p></form>
