<h1 class="h2">Orders</h1>
<form class="toolbar" method="get"><input type="search" name="q" value="<?= e($q) ?>" placeholder="Ref, email or ICCID"><select name="status"><option value="">All (paid)</option><?php foreach (['ready','paid','ordering','failed','refunded','pending_payment'] as $s): ?><option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(order_status_label($s)) ?></option><?php endforeach; ?></select><button class="btn btn-sm">Filter</button></form>
<?php require __DIR__ . '/_orders_table.php'; ?>
