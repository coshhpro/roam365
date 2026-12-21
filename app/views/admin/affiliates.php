<h1 class="h2">Affiliates</h1>
<p class="muted">Applications come from <a href="/affiliates" target="_blank">roam365.co.uk/affiliates</a>. Tiers: <?php foreach (AFF_TIERS as $t): ?><?= e($t['name']) ?> <?= $t['rate'] ?>% (<?= $t['min'] ?>+ sales/month) · <?php endforeach; ?>commission held <?= AFF_HOLD_DAYS ?> days, minimum payout <?= money(AFF_MIN_PAYOUT) ?>.</p>
<?php if (!$rows): ?><p class="muted">No applications yet.</p><?php endif; ?>
<?php foreach ($rows as $r): $st = $r['stmt']; $cur = $st['months'][date('Y-m')] ?? null; ?>
<div class="card aff-admin">
  <div class="aff-admin-head">
    <div><strong><?= e($r['name']) ?></strong> <span class="badge-s s-<?= e($r['status']) ?>"><?= e(ucfirst($r['status'])) ?></span><br>
      <span class="small muted"><?= e($r['email']) ?><?= $r['website'] ? ' · ' . e($r['website']) : '' ?> · applied <?= e(date('j M Y', strtotime($r['created_at']))) ?></span></div>
    <form method="post" class="inline-actions"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
      <?php if ($r['status'] !== 'active'): ?><button class="btn btn-sm" name="act" value="approve">Approve</button><?php endif; ?>
      <?php if ($r['status'] === 'active'): ?><button class="btn btn-sm btn-ghost" name="act" value="pause">Pause</button><?php endif; ?>
      <?php if ($r['status'] === 'pending'): ?><button class="btn btn-sm btn-ghost" name="act" value="reject">Reject</button><?php endif; ?>
    </form>
  </div>
  <p class="small"><?= nl2br(e((string) $r['audience'])) ?></p>
  <?php if ($r['status'] !== 'pending' && $r['status'] !== 'rejected'): ?>
  <p class="small">This month: <strong><?= (int) ($cur['sales'] ?? 0) ?> sales</strong>, <?= (int) $r['clicks'] ?> clicks, <?= e(($cur['tier'] ?? aff_tier_for(0))['name']) ?> · Earned <?= money($st['earned']) ?> · Paid <?= money($st['paid']) ?> · <strong>Owed now <?= money($st['owed']) ?></strong> (+<?= money($st['pending']) ?> in refund window)
    · PayPal: <?= $r['payout_details'] ? e($r['payout_details']) : '<span class="muted">not set</span>' ?></p>
  <p class="small">Link: <code><?= e(base_url('?ref=' . $r['code'])) ?></code> · <a href="<?= e(aff_dashboard_url($r)) ?>" target="_blank">Their dashboard ↗</a></p>
  <div class="inline-forms">
    <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="act" value="payout">
      <input type="number" step="0.01" min="0" name="amount" placeholder="£ amount" value="<?= $st['owed'] >= AFF_MIN_PAYOUT ? number_format($st['owed'], 2, '.', '') : '' ?>" style="width:7rem"><input name="note" placeholder="e.g. PayPal Dec" style="width:9rem"><button class="btn btn-sm btn-ghost">Record payout</button></form>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="act" value="code">
      <input name="code" value="<?= e($r['code']) ?>" style="width:9rem"><button class="btn btn-sm btn-ghost">Change link code</button></form>
  </div>
  <?php endif; ?>
</div>
<?php endforeach; ?>
