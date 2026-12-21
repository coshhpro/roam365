<!doctype html>
<html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?= e($title) ?> | Roam365</title><link rel="icon" href="/assets/img/favicon.svg"><link rel="stylesheet" href="<?= asset('css/app.css') ?>"></head>
<body class="admin">
<header class="admin-bar"><div class="wrap admin-bar-inner">
  <a class="logo logo-light" href="/admin">roam<span>365</span> <small>admin</small></a>
  <?php if (!empty($_SESSION['admin'])): ?>
  <nav><a href="/admin">Dashboard</a><a href="/admin/orders">Orders</a><a href="/admin/destinations">Destinations</a><a href="/admin/pricing">Prices</a><a href="/admin/settings">Settings</a><a href="/" target="_blank">View site ↗</a><a href="/admin/logout">Sign out</a></nav>
  <?php endif; ?>
</div></header>
<main class="wrap admin-main">
<?php if (demo_mode()): ?><p class="alert soft">Preview mode is on: no real eSIMs are ordered and checkout skips payment unless Stripe keys are added. Turn it off in <a href="/admin/settings">Settings</a> when you go live.</p><?php endif; ?>
<?php if (!empty($_SESSION['flash'])): [$k, $m] = $_SESSION['flash']; unset($_SESSION['flash']); ?><p class="alert <?= $k === 'err' ? '' : 'ok' ?>"><?= e($m) ?></p><?php endif; ?>
<?= $content ?>
</main></body></html>
