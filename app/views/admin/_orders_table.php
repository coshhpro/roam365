<div class="table-wrap"><table class="table"><thead><tr><th>Ref</th><th>Date</th><th>Customer</th><th>Plan</th><th>Paid</th><th>Status</th></tr></thead><tbody>
<?php foreach ($orders as $o): ?>
<tr><td><a href="/admin/order?id=<?= (int) $o['id'] ?>"><?= e($o['ref']) ?></a></td><td><?= e(date('j M H:i', strtotime($o['created_at']))) ?></td><td><?= e($o['email']) ?></td><td><?= e($o['plan_name']) ?></td><td><?= money($o['amount_pence'] / 100) ?></td><td><span class="pill s-<?= e($o['status']) ?>"><?= e(order_status_label($o['status'])) ?></span></td></tr>
<?php endforeach; ?>
<?php if (!$orders): ?><tr><td colspan="6" class="muted">No orders yet.</td></tr><?php endif; ?>
</tbody></table></div>
