<?php
$short = preg_replace('/\s*\(.*\)$/', '', $loc['name']);
$codes = array_filter(explode(',', $loc['codes']));
$best = null;
foreach ($plans as $p) {
    if ((int) $p['gb'] === 10) { $best = $p['package_code']; }
}
$best = $best ?: ($plans[intdiv(count($plans), 2)]['package_code'] ?? null);
$networks = array_unique(array_filter(array_map(fn ($p) => $p['networks'], $plans)));
$speeds = array_unique(array_filter(array_map(fn ($p) => $p['speed'], $plans)));
?>
<?php
$fx = (float) setting('usd_to_gbp', '0.80');
$promo = $promo ?? null;
$pp = fn (float $price, float $costUsd) => promo_price($price, $costUsd * $fx, $promo);
$show = function (float $price, float $costUsd) use ($pp): string {
    $n = $pp($price, $costUsd);
    return $n < $price ? '<s class="was">' . money($price) . '</s> ' . money($n) : money($price);
};
?>
<?php $bg = is_file(PUBLIC_DIR . '/assets/img/dest/' . $loc['slug'] . '.webp') ? '/assets/img/dest/' . $loc['slug'] . '.webp' : null; ?>
<section class="<?= $bg ? 'loc-hero' : 'page-hero' ?>">
  <?php if ($bg): ?><img class="bg" src="<?= e($bg) ?>" alt="" fetchpriority="high"><?php endif; ?>
  <div class="wrap loc-head">
    <img class="flag flag-lg" src="<?= e($loc['is_region'] ? '/assets/img/globe.svg' : flag_url($loc['flag'])) ?>" alt="">
    <div>
      <p class="eyebrow"><a href="/destinations">Destinations</a> › <?= e($short) ?></p>
      <h1><?= e($short) ?> eSIM</h1>
      <p class="lead">Data for your trip to <?= e($short) ?>, delivered instantly by email. Install before you go, and it switches on when you arrive.</p>
    </div>
  </div>
</section>

<section class="section tight">
  <div class="wrap buy-grid">
    <form class="plans" method="post" action="/checkout" data-buy>
      <?php if (!empty($_GET['error'])): ?><p class="alert">Please choose a plan, enter your email and confirm your phone supports eSIM.</p><?php endif; ?>
      <?php if ($promo): ?><p class="alert soft promo-on">🎁 Code <strong><?= e(strtoupper($promo['code'])) ?></strong> applied: <?= $promo['kind'] === 'costplus' ? 'friends and family prices' : (int) $promo['value'] . '% off' ?>.</p><?php elseif (!empty($GLOBALS['promo_error'])): ?><p class="alert">That code isn't valid or has expired.</p><?php endif; ?>
      <?php if (!empty($_GET['cancelled'])): ?><p class="alert soft">Payment cancelled. Your plan is still here when you're ready.</p><?php endif; ?>
      <?php if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); } echo csrf_field(); ?>
      <?php if (!empty($unlimited)): $u = $unlimited['plan']; $uDefault = isset($unlimited['options'][7]) ? 7 : array_key_first($unlimited['options']); ?>
      <div class="tabs plan-tabs" role="tablist">
        <button type="button" class="tab is-on" role="tab" aria-selected="true" data-plan-tab="data">Data plans</button>
        <button type="button" class="tab" role="tab" aria-selected="false" data-plan-tab="unl">Unlimited <span class="tab-new">New</span></button>
      </div>
      <?php endif; ?>
      <fieldset data-plan-pane="data">
        <legend class="h3">Choose your data</legend>
        <div class="plan-list">
          <?php foreach ($plans as $p): ?>
          <label class="plan">
            <input type="radio" name="plan" value="<?= e($p['package_code']) ?>" data-price="<?= e(money($pp($p['price'], (float) $p['cost_usd']))) ?>" <?= $p['package_code'] === $best ? 'checked' : '' ?> required>
            <span class="plan-body">
              <span class="plan-gb"><?= e(gb_label((float) $p['gb'])) ?></span>
              <span class="plan-days"><?= (int) $p['days'] ?> days</span>
              <?php if ($p['package_code'] === $best): ?><span class="badge">Most popular</span><?php endif; ?>
              <span class="plan-price"><?= $show($p['price'], (float) $p['cost_usd']) ?></span>
            </span>
          </label>
          <?php endforeach; ?>
        </div>
      </fieldset>
      <?php if (!empty($unlimited)): ?>
      <fieldset data-plan-pane="unl" hidden>
        <legend class="h3">Unlimited data, by trip length</legend>
        <p class="unl-note"><strong><?= e(gb_label((float) $u['gb'])) ?> a day at full speed</strong>, then unlimited at up to <?= e($u['fup'] ?: '512 Kbps') ?>. Full speed comes back every 24 hours. Fine for maps, WhatsApp and email.</p>
        <div class="plan-list">
          <?php foreach ($unlimited['options'] as $d => $price): ?>
          <label class="plan">
            <input type="radio" name="plan" value="<?= e($u['package_code'] . ':' . $d) ?>" data-price="<?= e(money($pp($price, $u['cost_usd'] * $d))) ?>" <?= $d === $uDefault ? 'data-default' : '' ?>>
            <span class="plan-body">
              <span class="plan-gb unl">Unlimited</span>
              <span class="plan-days"><?= (int) $d ?> days</span>
              <?php if ($d === $uDefault): ?><span class="badge">Most popular</span><?php endif; ?>
              <span class="plan-price"><?= $show($price, $u['cost_usd'] * $d) ?></span>
              <span class="plan-per small muted"><?= money(floor($pp($price, $u['cost_usd'] * $d) / $d * 100) / 100) ?>/day</span>
            </span>
          </label>
          <?php endforeach; ?>
        </div>
      </fieldset>
      <?php endif; ?>
      <div class="checkout-box">
        <label for="email">Email for your eSIM</label>
        <input id="email" name="email" type="email" autocomplete="email" required placeholder="you@example.com">
        <label class="check"><input type="checkbox" name="compatible" value="1" required> My phone supports eSIM and is unlocked. <a href="/compatible-phones" target="_blank">Check</a></label>
        <button class="btn btn-block" type="submit">Buy for <span data-total><?php $bp = array_values(array_filter($plans, fn ($p) => $p['package_code'] === $best))[0] ?? $plans[0]; echo money($pp($bp['price'], (float) $bp['cost_usd'])); ?></span></button>
        <?= pay_badges('in-buy') ?>
        <?php if (!$promo): ?><details class="code-box"><summary>Have a code?</summary><div class="code-row"><input form="codeform" name="code" placeholder="Enter code" maxlength="30" autocomplete="off"><button form="codeform" class="btn btn-sm btn-ghost">Apply</button></div></details><?php endif; ?>
      </div>
    </form>

    <form id="codeform" method="get" action="/esim/<?= e($loc['slug']) ?>"></form>
    <aside class="side">
      <div class="card">
        <h2 class="h3">What you get</h2>
        <ul class="ticks">
          <li>Data-only eSIM: keep your UK number for calls and texts</li>
          <li>Starts when you connect in <?= e($short) ?></li>
          <li>QR code by email in seconds</li>
          <?php if ($speeds): ?><li><?= e(implode(' / ', $speeds)) ?> speeds</li><?php endif; ?>
          <li>Install at home before you travel</li>
        </ul>
      </div>
      <?php if ($networks): ?>
      <div class="card">
        <h2 class="h3">Networks</h2>
        <p class="small muted"><?= e(implode(', ', array_slice(array_unique(explode(', ', implode(', ', $networks))), 0, 8))) ?></p>
      </div>
      <?php endif; ?>
      <?php if ($loc['is_region'] && count($codes) > 1): ?>
      <div class="card">
        <h2 class="h3">Covers <?= count($codes) ?> countries</h2>
        <p class="flag-row"><?php foreach ($codes as $c): ?><img class="flag flag-sm" src="<?= e(flag_url($c)) ?>" alt="<?= e($c) ?>" title="<?= e($c) ?>" loading="lazy"><?php endforeach; ?></p>
      </div>
      <?php endif; ?>
      <?php if ($gs = guide_for($loc['slug'])): ?>
      <div class="card"><h2 class="h3">Before you go</h2><p class="small">Read our <a href="/guides/<?= e($gs) ?>"><?= e($short) ?> eSIM guide</a>: how much data you need, roaming tips and setup.</p></div>
      <?php endif; ?>
      <?php if (!empty($regional)): ?>
      <div class="card">
        <h2 class="h3">Visiting more countries?</h2>
        <?php foreach ($regional as $r): ?>
        <p class="small"><a href="/esim/<?= e($r['slug']) ?>"><?= e(preg_replace('/\s*\(.*\)$/', '', $r['name'])) ?></a> covers <?= e($short) ?> and <?= count(explode(',', $r['codes'])) - 1 ?> more countries<?= $r['from'] !== null ? ', from ' . money($r['from']) : '' ?>.</p>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <div class="card vpn-card">
        <h2 class="h3">Using hotel Wi-Fi too?</h2>
        <p class="small">Keep your banking and logins private on public Wi-Fi with a <a href="https://hosts365.co.uk/our-plans/">Hosts365 VPN</a>.</p>
      </div>
    </aside>
  </div>
</section>

<section class="section alt">
  <div class="wrap faq-wrap">
    <h2><?= e($short) ?> eSIM questions</h2>
    <details><summary>How much data do I need for a week in <?= e($short) ?>?</summary><p>For maps, messaging and social media, 3–5GB is plenty for a week. If you'll stream video or use your phone as a hotspot, go for 10GB or more.</p></details>
    <?php if (!empty($unlimited)): ?><details><summary>Is Unlimited really unlimited?</summary><p>You get <?= e(gb_label((float) $unlimited['plan']['gb'])) ?> a day at full 4G/5G speed. If you use that up, you stay connected at up to <?= e($unlimited['plan']['fup'] ?: '512 Kbps') ?> until your full-speed allowance resets 24 hours later. That's fine for maps, messaging and email, but slower for video. Need lots of fast data in one day? Choose a data plan instead.</p></details><?php endif; ?>
    <details><summary>When should I install it?</summary><p>Install it at home on Wi-Fi a few days before you fly. The 30 days don't start until your phone connects to a network in <?= e($short) ?>.</p></details>
    <details><summary>Will I still get calls and texts on my UK number?</summary><p>Yes. Your UK SIM stays active for calls and texts (your network's roaming charges may apply to those). Set the eSIM as your mobile data line.</p></details>
    <details><summary>Can I get a refund?</summary><p>If you haven't installed the eSIM, yes. See our <a href="/refunds">refund policy</a>.</p></details>
  </div>
</section>
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@type' => 'Product', 'name' => "$short travel eSIM", 'brand' => ['@type' => 'Brand', 'name' => 'Roam365'],
  'offers' => ['@type' => 'AggregateOffer', 'priceCurrency' => 'GBP', 'lowPrice' => number_format(min(array_column($plans, 'price')), 2, '.', ''), 'highPrice' => number_format(max(array_column($plans, 'price')), 2, '.', ''), 'offerCount' => count($plans), 'availability' => 'https://schema.org/InStock']], JSON_UNESCAPED_SLASHES) ?></script>
