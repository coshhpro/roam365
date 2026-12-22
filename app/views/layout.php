<?php
/** @var string $content */
$title = $title ?? 'Roam365';
$description = $description ?? 'Travel eSIMs for 200+ destinations from £2.99. Instant delivery by email, no roaming charges.';
$path = '/' . trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
?><!doctype html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php if (preg_match('/id(\d+)/', (string) setting('app_store_url', ''), $am)): ?><meta name="apple-itunes-app" content="app-id=<?= e($am[1]) ?>"><?php endif; ?>
<title><?= e(mb_strlen($title) > 52 ? $title : $title . ' | Roam365') ?></title>
<meta name="description" content="<?= e($description) ?>">
<?php if (!empty($noindex)): ?><meta name="robots" content="noindex"><?php endif; ?>
<link rel="canonical" href="<?= e(base_url(ltrim($path, '/'))) ?>">
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:description" content="<?= e($description) ?>">
<meta property="og:type" content="website">
<meta property="og:url" content="<?= e(base_url(ltrim($path, '/'))) ?>">
<meta property="og:site_name" content="Roam365">
<meta name="twitter:card" content="summary_large_image">
<meta property="og:image" content="<?= e(base_url('assets/img/og.png')) ?>">
<meta name="theme-color" content="#0B1424">
<link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml">
<link rel="preload" href="/assets/fonts/space-grotesk-var.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => 'Roam365', 'url' => base_url(), 'logo' => base_url('assets/img/logo.svg'), 'parentOrganization' => ['@type' => 'Organization', 'name' => 'Hosts365 Web Services Limited', 'url' => 'https://hosts365.co.uk']], JSON_UNESCAPED_SLASHES) ?></script>
</head>
<body>
<?php if (demo_mode()): ?><div class="demo-bar">Preview mode: prices and eSIMs are for testing only. No real eSIMs are issued.</div><?php endif; ?>
<?php if (!str_starts_with($path, '/partner') && ($bn = promo_banner())): $applied = (promo_current()['code'] ?? '') === $bn['code']; ?>
<div class="launch-bar">🎉 <strong>Launch offer:</strong> <?= (int) $bn['value'] ?>% off every eSIM<?= !empty($bn['expires_at']) ? ' until ' . e(date('j F', strtotime($bn['expires_at']))) : '' ?> with code <strong><?= e($bn['code']) ?></strong><?= $applied ? ' <span class="lb-ok">✓ applied</span>' : ' · <a href="?code=' . e($bn['code']) . '">Apply now</a>' ?></div>
<?php endif; ?>
<header class="site-header">
  <div class="wrap header-inner">
    <a class="logo" href="/" aria-label="Roam365 home">roam<span>365</span></a>
    <nav class="nav" aria-label="Main">
      <a href="/destinations"<?= $path === '/destinations' ? ' aria-current="page"' : '' ?>>Destinations</a>
      <a href="/guides"<?= str_starts_with($path, '/guides') ? ' aria-current="page"' : '' ?>>Guides</a>
      <a href="/how-it-works"<?= $path === '/how-it-works' ? ' aria-current="page"' : '' ?>>How it works</a>
      <a href="/help"<?= $path === '/help' ? ' aria-current="page"' : '' ?>>Help</a>
      <a href="/affiliates"<?= $path === '/affiliates' ? ' aria-current="page"' : '' ?>>Affiliates</a>
    </nav>
    <a class="hdr-account" href="/account"<?= str_starts_with($path, '/account') ? ' aria-current="page"' : '' ?>>My eSIMs</a>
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
      <p class="muted">Travel data for 200+ destinations, delivered in seconds. Run from County Durham, UK.</p>
      <p class="muted small">Roam365 is a service of <a href="https://hosts365.co.uk">Hosts365 Web Services Limited</a>. Company no. 13180746.</p>
      <div class="footer-app"><?= app_store_button() ?></div>
      <p class="muted small">Built and run by <a href="https://hosts365.co.uk/work/roam365/">Hosts365</a>.</p>
    </div>
    <div>
      <h3>Popular</h3>
      <a href="/esim/spain">Spain eSIM</a><a href="/esim/europe">Europe eSIM</a><a href="/esim/turkey">Turkey eSIM</a><a href="/esim/united-states">USA eSIM</a><a href="/esim/greece">Greece eSIM</a>
    </div>
    <div>
      <h3>Help</h3>
      <a href="/account">My eSIMs</a><a href="/how-it-works">How it works</a><a href="/compatible-phones">Compatible phones</a><a href="/help">Installation guide</a><a href="/guides">Travel guides</a><a href="/affiliates">Affiliates: earn up to 25%</a><a href="mailto:<?= e(setting('support_email')) ?>">Email us</a><a href="https://wa.me/<?= e(setting('whatsapp')) ?>">WhatsApp: <?= e(preg_replace('/^44(\d{4})(\d{6})$/', '0$1 $2', (string) setting('whatsapp'))) ?></a>
    </div>
    <div>
      <h3>Stay safe abroad</h3>
      <p class="muted small">Using hotel or airport Wi-Fi? Add a <a href="https://hosts365.co.uk/our-plans/">Hosts365 VPN</a> to keep your logins private.</p>
      <a href="/terms">Terms</a><a href="/refunds">Refunds</a><a href="/privacy">Privacy</a>
    </div>
  </div>
  <div class="wrap footer-pay"><?= pay_badges('in-footer') ?></div>
  <div class="wrap footer-base small muted">© <?= date('Y') ?> Roam365. Prices include VAT where applicable.</div>
</footer>
<?php if (!str_starts_with($path, '/partner')): $wa = preg_replace('/\D/', '', (string) setting('whatsapp')); ?>
<a class="wa-float" href="https://wa.me/<?= e($wa) ?>?text=<?= rawurlencode('Hi Roam365, I have a question about a travel eSIM') ?>" target="_blank" rel="noopener" aria-label="Chat with us on WhatsApp">
  <svg viewBox="0 0 32 32" aria-hidden="true"><path fill="currentColor" d="M16 3C9 3 3.3 8.6 3.3 15.6c0 2.4.7 4.7 1.9 6.7L3 29l6.9-2.1c1.9 1 4 1.6 6.1 1.6 7 0 12.7-5.7 12.7-12.7S23 3 16 3zm0 23.2c-1.9 0-3.8-.5-5.4-1.5l-.4-.2-4.1 1.2 1.2-4-.3-.4c-1.1-1.7-1.7-3.7-1.7-5.7C5.3 9.8 10.1 5.2 16 5.2s10.6 4.7 10.6 10.5S21.9 26.2 16 26.2zm5.8-7.8c-.3-.2-1.9-.9-2.2-1-.3-.1-.5-.2-.7.2-.2.3-.8 1-.9 1.2-.2.2-.3.2-.6.1-.3-.2-1.3-.5-2.6-1.6-1-.9-1.6-1.9-1.8-2.2-.2-.3 0-.5.1-.6l.5-.5c.1-.2.2-.3.3-.5.1-.2 0-.4 0-.5-.1-.2-.7-1.7-1-2.3-.2-.6-.5-.5-.7-.5h-.6c-.2 0-.5.1-.8.4-.3.3-1 1-1 2.5s1.1 2.9 1.2 3.1c.2.2 2.1 3.2 5.1 4.5.7.3 1.3.5 1.7.6.7.2 1.4.2 1.9.1.6-.1 1.9-.8 2.1-1.5.3-.7.3-1.3.2-1.5-.1-.1-.3-.2-.6-.3z"/></svg>
  <span class="wa-label">Questions? WhatsApp us</span>
</a>
<?php endif; ?>
<script src="<?= asset('js/app.js') ?>" defer></script>
</body>
</html>
