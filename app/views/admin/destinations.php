<h1 class="h2">Destinations &amp; prices</h1>
<div class="toolbar">
<form method="get"><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search destinations"><button class="btn btn-sm btn-ghost">Search</button></form>
<form method="post"><?= csrf_field() ?><button class="btn btn-sm" name="action" value="sync">Sync plans from eSIM Access</button></form>
</div>
<p class="small muted">Band sets the price list (edit the bands under <a href="/admin/pricing">Prices</a>). "Auto" picks Standard for Europe and Turkey, Premium where wholesale is high, otherwise Long-haul. Click a name to set individual plan prices.</p>
<form method="post"><?= csrf_field() ?>
<div class="table-wrap"><table class="table"><thead><tr><th>Destination</th><th>Plans</th><th>From</th><th>Band</th><th>Show</th></tr></thead><tbody>
<?php foreach ($locations as $l): $auto = location_band(array_merge($l, ['band' => null])); ?>
<tr><td><img class="flag flag-sm" src="<?= e($l['is_region'] ? '/assets/img/globe.svg' : flag_url($l['flag'])) ?>" alt=""> <a href="/admin/plans?loc=<?= e($l['slug']) ?>"><?= e($l['name']) ?></a></td>
<td><?= (int) $l['plan_count'] ?></td><td><?= ($f = location_from_price($l)) !== null ? money($f) : '—' ?></td>
<td><select name="loc[<?= e($l['slug']) ?>][band]"><option value="">Auto (<?= e(bands()[$auto]['label'] ?? $auto) ?>)</option><?php foreach (bands() as $k => $b): ?><option value="<?= e($k) ?>" <?= $l['band'] === $k ? 'selected' : '' ?>><?= e($b['label']) ?></option><?php endforeach; ?></select></td>
<td><input type="checkbox" name="loc[<?= e($l['slug']) ?>][show]" value="1" <?= $l['hidden'] ? '' : 'checked' ?>></td></tr>
<?php endforeach; ?>
<?php if (!$locations): ?><tr><td colspan="5" class="muted">No destinations yet. Click "Sync plans".</td></tr><?php endif; ?>
</tbody></table></div>
<p><button class="btn">Save</button></p></form>
