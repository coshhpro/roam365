<?php
/** @var string $content */
$title = $title ?? 'Roam365';
$description = $description ?? 'Travel eSIMs for 150+ countries. Instant delivery, no roaming charges.';
$path = '/' . trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
?><!doctype html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | Roam365</title>
<meta name="description" content="<?= e($description) ?>">
<?php if (!empty($noindex)): ?><meta name="robots" content="noindex"><?php endif; ?>
<link rel="canonical" href="<?= e(base_url(ltrim($path, '/'))) ?>">
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:description" content="<?= e($description) ?>">
<meta property="og:type" content="website">
<meta property="og:image" content="<?= e(base_url('assets/img/og.png')) ?>">
<meta name="theme-color" content="#0B1424">
<link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml">
<link rel="preload" href="/assets/fonts/space-grotesk-var.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => 'Roam365', 'url' => base_url(), 'logo' => base_url('assets/img/logo.svg'), 'parentOrganization' => ['@type' => 'Organization', 'name' => 'Hosts365 Web Services Limited', 'url' => 'https://hosts365.co.uk']], JSON_UNESCAPED_SLASHES) ?></script>
</head>
<body>
<?php if (demo_mode()): ?><div class="demo-bar">Preview mode: prices and eSIMs are for testing only. No real eSIMs are issued.</div><?php endif; ?>
<header class="site-header">
  <div class="wrap header-inner">
    <a class="logo" href="/" aria-label="Roam365 home">roam<span>365</span></a>
    <nav class="nav" aria-label="Main">
      <a href="/destinations"<?= $path === '/destinations' ? ' aria-current="page"' : '' ?>>Destinations</a>
      <a href="/how-it-works"<?= $path === '/how-it-works' ? ' aria-current="page"' : '' ?>>How it works</a>
      <a href="/help"<?= $path === '/help' ? ' aria-current="page"' : '' ?>>Help</a>
    </nav>
    <a class="btn btn-sm" href="/destinations">Get an eSIM</a>
  </div>
</header>
<main>
<?= $content ?>
</main>
<footer class="site-footer">
  <div class="wrap footer-grid">
    <div>
      <a class="logo logo-light" href="/">roam<span>365</span></a>
      <p class="muted">Travel data for 150+ countries, delivered in seconds. Run from County Durham, UK.</p>
      <p class="muted small">Roam365 is a service of <a href="https://hosts365.co.uk">Hosts365 Web Services Limited</a>. Company no. 13180746.</p>
    </div>
    <div>
      <h3>Popular</h3>
      <a href="/esim/spain">Spain eSIM</a><a href="/esim/europe">Europe eSIM</a><a href="/esim/turkey">Turkey eSIM</a><a href="/esim/united-states">USA eSIM</a><a href="/esim/greece">Greece eSIM</a>
    </div>
    <div>
      <h3>Help</h3>
      <a href="/how-it-works">How it works</a><a href="/compatible-phones">Compatible phones</a><a href="/help">Installation guide</a><a href="mailto:<?= e(setting('support_email')) ?>">Email us</a><a href="https://wa.me/<?= e(setting('whatsapp')) ?>">WhatsApp us</a>
    </div>
    <div>
      <h3>Stay safe abroad</h3>
      <p class="muted small">Using hotel or airport Wi-Fi? Add a <a href="https://hosts365.co.uk/our-plans/">Hosts365 VPN</a> to keep your logins private.</p>
      <a href="/terms">Terms</a><a href="/refunds">Refunds</a><a href="/privacy">Privacy</a>
    </div>
  </div>
  <div class="wrap footer-base small muted">© <?= date('Y') ?> Roam365. Prices include VAT where applicable.</div>
</footer>
<script src="<?= asset('js/app.js') ?>" defer></script>
</body>
</html>
