<?php
$fx = (float) setting('usd_to_gbp', '0.80');
$ex = []; // examples at each code's settings
foreach ([['Spain 1GB · 7 days', 2.99, 0.60], ['Spain 10GB · 30 days', 13.99, 4.28], ['Spain Unlimited · 7 days', 18.99, 8.40], ['USA Unlimited · 15 days', 38.99, 22.50]] as [$n, $p, $c]) { $ex[] = [$n, $p, $c]; }
?>
<h1 class="h2">Discount codes</h1>
<p class="muted">Friends and family codes sell every plan at <strong>your cost + Stripe fee + a small margin</strong> (and never above the normal price). Percentage codes take a % off but never go below cost. Share a code as a link, e.g. <code><?= e(base_url('?code=FAMILY')) ?></code>: it's remembered for 30 days, or they can type it on any plan page. Orders using a code don't earn affiliate commission.</p>

<div class="card">
<h2 class="h3">New code</h2>
<form method="post" class="inline-forms" style="align-items:flex-end"><?= csrf_field() ?><input type="hidden" name="act" value="create">
  <label class="small">Code<br><input name="code" required placeholder="FAMILY" style="width:9rem;text-transform:uppercase"></label>
  <label class="small">Type<br><select name="kind"><option value="costplus">Friends &amp; family (cost + margin)</option><option value="percent">% off normal price</option></select></label>
  <label class="small">Margin / % off<br><input type="number" name="value" value="15" min="0" max="90" step="1" style="width:5rem"></label>
  <label class="small">Max uses<br><input type="number" name="max_uses" min="0" placeholder="no limit" style="width:6.5rem"></label>
  <label class="small">Note<br><input name="note" placeholder="e.g. family WhatsApp group" style="width:12rem"></label>
  <button class="btn btn-sm">Create code</button>
</form>
<p class="small muted" style="margin-top:.8rem">Example with a 15% friends and family code:
<?php foreach ($ex as [$n, $p, $c]): ?> <?= e($n) ?> <s><?= money($p) ?></s> <strong><?= money(promo_price($p, $c * $fx, ['kind' => 'costplus', 'value' => 15])) ?></strong> ·<?php endforeach; ?></p>
</div>

<div class="table-wrap"><table class="table">
<thead><tr><th>Code</th><th>Type</th><th>Used</th><th>Sales</th><th>Note</th><th>Share link</th><th></th></tr></thead>
<tbody>
<?php foreach ($codes as $c): ?>
<tr>
  <td><strong><?= e($c['code']) ?></strong><?= $c['active'] ? '' : ' <span class="badge-s s-paused">Off</span>' ?></td>
  <td><?= $c['kind'] === 'costplus' ? 'Cost + ' . (float) $c['value'] . '%' : (float) $c['value'] . '% off' ?></td>
  <td><?= (int) $c['uses'] ?><?= $c['max_uses'] ? ' / ' . (int) $c['max_uses'] : '' ?></td>
  <td><?= (int) $c['sold'] ?> · <?= money($c['revenue'] / 100) ?></td>
  <td class="small"><?= e((string) $c['note']) ?><?= !empty($c['expires_at']) ? '<br>Ends ' . e(date('j M Y', strtotime($c['expires_at']))) : '' ?></td>
  <td class="small"><code><?= e(base_url('?code=' . $c['code'])) ?></code></td>
  <td><form method="post"><?= csrf_field() ?><input type="hidden" name="code" value="<?= e($c['code']) ?>"><button class="btn btn-sm btn-ghost" name="act" value="<?= $c['active'] ? 'off' : 'on' ?>"><?= $c['active'] ? 'Switch off' : 'Switch on' ?></button></form></td>
</tr>
<?php endforeach; ?>
<?php if (!$codes): ?><tr><td colspan="7" class="muted">No codes yet.</td></tr><?php endif; ?>
</tbody></table></div>
