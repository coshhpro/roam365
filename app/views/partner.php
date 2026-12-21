<?php
$thisMonth = date('Y-m');
$cur = $stmt['months'][$thisMonth] ?? ['sales' => 0, 'commission' => 0.0, 'tier' => aff_tier_for(0), 'orders' => []];
$next = aff_next_tier($cur['sales']);
$link = base_url('?ref=' . $a['code']);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Affiliate dashboard</p>
    <h1>Hi <?= e(explode(' ', $a['name'])[0]) ?> 👋</h1>
    <?php if ($a['status'] === 'paused'): ?><p class="alert">Your account is paused, so new sales aren't being tracked. Please contact us.</p><?php endif; ?>
    <?php if (!empty($_GET['saved'])): ?><p class="alert soft">Payout details saved.</p><?php endif; ?>
  </div>
</section>
<section class="section tight">
  <div class="wrap">
    <div class="stat-row">
      <div class="stat"><span class="stat-label">This month</span><span class="stat-big"><?= (int) $cur['sales'] ?></span><span class="small muted">sales · <?= aff_clicks((int) $a['id'], $thisMonth) ?> clicks</span></div>
      <div class="stat"><span class="stat-label">Your tier</span><span class="stat-big"><?= e($cur['tier']['name']) ?></span><span class="small muted"><?= (int) $cur['tier']['rate'] ?>% on every sale this month</span></div>
      <div class="stat"><span class="stat-label">Earned this month</span><span class="stat-big"><?= money($cur['commission']) ?></span><span class="small muted">payable after <?= AFF_HOLD_DAYS ?> days</span></div>
      <div class="stat hi"><span class="stat-label">Ready to pay</span><span class="stat-big"><?= money($stmt['owed']) ?></span><span class="small"><?= $stmt['owed'] >= AFF_MIN_PAYOUT ? 'Paid at the start of next month' : 'Paid once you reach ' . money(AFF_MIN_PAYOUT) ?></span></div>
    </div>
    <?php if ($next): $pct = min(100, round($cur['sales'] / $next['min'] * 100)); ?>
    <div class="card tier-progress">
      <p><strong><?= $next['min'] - $cur['sales'] ?> more sale<?= $next['min'] - $cur['sales'] === 1 ? '' : 's' ?></strong> this month to reach <strong><?= e($next['name']) ?></strong> and earn <?= (int) $next['rate'] ?>% on all of them.</p>
      <div class="bar"><i style="width:<?= $pct ?>%"></i></div>
    </div>
    <?php endif; ?>

    <div class="two-col aff-dash">
      <div class="card">
        <h2 class="h3">Your link</h2>
        <div class="copy-row"><input id="afflink" readonly value="<?= e($link) ?>"><button class="btn btn-sm" type="button" data-copy="#afflink">Copy</button></div>
        <p class="small muted">Works on any page. Add <code>?ref=<?= e($a['code']) ?></code> to the end, for example:</p>
        <ul class="small link-list">
          <?php foreach (['spain' => 'Spain', 'europe' => 'Europe', 'turkey' => 'Turkey', 'united-states' => 'USA'] as $s => $n): ?>
          <li><?= e($n) ?>: <code><?= e(base_url("esim/$s?ref=" . $a['code'])) ?></code></li>
          <?php endforeach; ?>
        </ul>
        <p class="small muted">Remember to label it as an affiliate link, e.g. #ad.</p>
      </div>
      <div class="card">
        <h2 class="h3">Payouts</h2>
        <p class="small">Earned in total: <strong><?= money($stmt['earned']) ?></strong> · Paid so far: <strong><?= money($stmt['paid']) ?></strong> · Waiting for the refund window: <strong><?= money($stmt['pending']) ?></strong></p>
        <form method="post" class="stack-form"><?= csrf_field() ?>
          <label>PayPal email for payouts<input type="email" name="paypal" value="<?= e((string) $a['payout_details']) ?>" placeholder="you@example.com"></label>
          <button class="btn btn-sm">Save</button>
        </form>
        <p class="small muted">Prefer bank transfer? Email <a href="mailto:<?= e(setting('support_email')) ?>"><?= e(setting('support_email')) ?></a>.</p>
      </div>
    </div>


    <div class="card" style="margin:1.5rem 0">
      <h2 class="h3">Your starter pack</h2>
      <p class="small">Ready-made banners and posts. Right-click (or long-press) a banner to save it, then use your link with it.</p>
      <div class="pack-grid">
        <?php foreach ([['roam365-1080x1080.jpg', 'Square post (Instagram, Facebook)'], ['roam365-story-1080x1920.jpg', 'Story / Reel cover'], ['roam365-1200x628.jpg', 'Blog / link preview'], ['roam365-300x250.jpg', 'Website sidebar (300×250)'], ['roam365-728x90.jpg', 'Website banner (728×90)']] as [$f, $label]): ?>
          <a class="pack-item" href="/assets/affiliates/<?= e($f) ?>" download><img src="/assets/affiliates/<?= e($f) ?>" alt="<?= e($label) ?>" loading="lazy"><span class="small"><?= e($label) ?> · Download</span></a>
        <?php endforeach; ?>
      </div>
      <?php $posts = [
          "Never paying roaming charges again ✈️ I use Roam365 travel eSIMs: buy before you go, get a QR code by email, and you're online the moment you land. Data from £2.99 in 217 destinations. #ad\n$link",
          "Going away this year? Swap your UK roaming bill for one fixed price. Roam365 has data and Unlimited eSIMs for Spain, Turkey, Greece, the USA and 200+ more. You keep your UK number for calls and texts. #ad\n$link",
          "Quick holiday tip: install a travel eSIM at home on Wi-Fi before you fly. It won't start until you arrive. I use Roam365 (from £2.99). #ad\n$link",
      ]; foreach ($posts as $i => $txt): ?>
        <label class="small" for="post<?= $i ?>">Ready-to-post caption <?= $i + 1 ?></label>
        <div class="copy-row"><textarea id="post<?= $i ?>" rows="4" readonly><?= e(str_replace('\\n', "\n", $txt)) ?></textarea><button class="btn btn-sm" type="button" data-copy="#post<?= $i ?>">Copy</button></div>
      <?php endforeach; ?>
      <p class="small muted">Tips: destination pages convert best (e.g. a Spain post linking to your Spain link). Mention that it works on most phones from 2019 onwards, and always label posts as #ad.</p>
    </div>

    <h2 class="h3">Sales</h2>
    <?php if (!$stmt['months']): ?>
      <p class="muted">No sales yet. Share your link and they'll appear here straight away.</p>
    <?php endif; ?>
    <?php foreach ($stmt['months'] as $m => $mo): ?>
      <h3 class="h4"><?= e(date('F Y', strtotime($m . '-01'))) ?> · <?= (int) $mo['sales'] ?> sales · <?= e($mo['tier']['name']) ?> (<?= (int) $mo['tier']['rate'] ?>%) · <?= money($mo['commission']) ?></h3>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Date</th><th>Plan</th><th>Sale</th><th>Commission</th><th>Status</th></tr></thead>
        <tbody><?php foreach (array_reverse($mo['orders']) as $o): ?>
          <tr><td><?= e(date('j M', strtotime($o['created_at']))) ?></td><td><?= e($o['plan_name']) ?></td><td><?= money($o['amount_pence'] / 100) ?></td><td><?= money($o['commission']) ?></td><td><?= $o['payable'] ? 'Payable' : 'In refund window' ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
    <?php endforeach; ?>
  </div>
</section>
