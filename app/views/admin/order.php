<p><a href="/admin/orders">← Orders</a></p>
<h1 class="h2"><?= e($o['ref']) ?> <span class="pill s-<?= e($o['status']) ?>"><?= e(order_status_label($o['status'])) ?></span></h1>
<div class="admin-two">
<div class="card"><table class="kv">
<tr><th>Customer</th><td><?= e($o['name']) ?> <?= e($o['email']) ?></td></tr>
<tr><th>Plan</th><td><?= e($o['plan_name']) ?> (<?= e($o['package_code']) ?>)</td></tr>
<tr><th>Paid</th><td><?= money($o['amount_pence'] / 100) ?> · cost $<?= number_format((float) $o['cost_usd'], 2) ?></td></tr>
<tr><th>Created</th><td><?= e($o['created_at']) ?></td></tr>
<tr><th>Supplier order</th><td><?= e($o['esim_order_no']) ?></td></tr>
<tr><th>ICCID</th><td><?= e($o['iccid']) ?></td></tr>
<tr><th>eSIM status</th><td><?= e($o['esim_status']) ?></td></tr>
<?php if ($usage): ?><tr><th>Data used</th><td><?= round(((float) ($usage['dataUsage'] ?? 0)) / 1073741824, 2) ?>GB of <?= round(((float) ($usage['totalData'] ?? 0)) / 1073741824, 2) ?>GB</td></tr><?php endif; ?>
<tr><th>Emailed</th><td><?= e($o['emailed_at'] ?: 'not yet') ?></td></tr>
<tr><th>Stripe</th><td><?= $o['stripe_payment_intent'] ? '<a target="_blank" href="https://dashboard.stripe.com/payments/' . e($o['stripe_payment_intent']) . '">' . e($o['stripe_payment_intent']) . ' ↗</a>' : '—' ?></td></tr>
<?php if ($o['last_error']): ?><tr><th>Last error</th><td class="err"><?= e($o['last_error']) ?></td></tr><?php endif; ?>
<tr><th>Customer page</th><td><a target="_blank" href="/order/<?= e($o['token']) ?>">Open ↗</a></td></tr>
</table>
<form method="post" class="actions"><?= csrf_field() ?>
<button class="btn btn-sm" name="action" value="retry">Check with supplier / retry</button>
<?php if ($o['status'] === 'ready'): ?><button class="btn btn-sm btn-ghost" name="action" value="resend">Resend eSIM email</button><?php endif; ?>
<?php if (!in_array($o['status'], ['refunded', 'pending_payment'], true)): ?><button class="btn btn-sm btn-danger" name="action" value="refund" onclick="return confirm('Refund the customer in full and cancel the eSIM (if not installed)?')">Refund + cancel eSIM</button><?php endif; ?>
</form></div>
<div class="card"><h2 class="h3">Activity</h2><ul class="events"><?php foreach ($events as $ev): ?><li><span class="muted small"><?= e(date('j M H:i:s', strtotime($ev['created_at']))) ?></span> <strong><?= e($ev['kind']) ?></strong> <?= e($ev['message']) ?></li><?php endforeach; ?></ul></div>
</div>
