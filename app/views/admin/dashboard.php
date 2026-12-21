<?php $fx = (float) setting('usd_to_gbp', '0.80'); $profit = $stats['revenue'] / 100 - $stats['cost'] * $fx - $stats['sold'] * 0.2 - $stats['revenue'] / 100 * 0.015; ?>
<h1 class="h2">Dashboard</h1>
<div class="stat-grid">
  <div class="stat"><span>This month</span><strong><?= (int) $stats['month_sold'] ?> sold</strong><em><?= money($stats['month_revenue'] / 100) ?></em></div>
  <div class="stat"><span>All time</span><strong><?= (int) $stats['sold'] ?> sold</strong><em><?= money($stats['revenue'] / 100) ?></em></div>
  <div class="stat"><span>Est. profit</span><strong><?= money(max(0, $profit)) ?></strong><em>after wholesale + Stripe</em></div>
  <div class="stat <?= $balance !== null && $balance < 20 ? 'warn' : '' ?>"><span>Supplier balance</span><strong><?= $balance === null ? '—' : '$' . number_format($balance, 2) ?></strong><em><?= $balance !== null && $balance < 20 ? 'Top up soon!' : 'eSIM Access' ?></em></div>
  <div class="stat <?= $stats['attention'] ? 'warn' : '' ?>"><span>Need attention</span><strong><?= (int) $stats['attention'] ?></strong><em><a href="/admin/orders?status=failed">View</a></em></div>
</div>
<h2 class="h3">Latest orders</h2>
<?php $orders = $recent; require __DIR__ . '/_orders_table.php'; ?>
<p class="small muted">Catalogue last synced: <?= e(setting('last_sync', 'never')) ?>.</p>
