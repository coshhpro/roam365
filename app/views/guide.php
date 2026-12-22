<?php
$img = is_file(PUBLIC_DIR . '/assets/img/dest/' . $loc['slug'] . '.webp') ? '/assets/img/dest/' . $loc['slug'] . '.webp' : null;
$from = $plans ? min(array_column($plans, 'price')) : null;
$networks = array_values(array_unique(array_filter(array_map('trim', explode(',', implode(',', array_column($plans, 'networks')))))));
?>
<section class="<?= $img ? 'loc-hero' : 'page-hero' ?>">
  <?php if ($img): ?><img class="bg" src="<?= e($img) ?>" alt="" fetchpriority="high"><?php endif; ?>
  <div class="wrap">
    <p class="eyebrow"><a href="/guides">Guides</a> › <?= e($g['name']) ?></p>
    <h1><?= e($g['title']) ?></h1>
    <p class="lead"><?= e($g['intro']) ?></p>
    <a class="btn" href="/esim/<?= e($loc['slug']) ?>">See <?= e($g['plan_name'] ?? $g['name']) ?> plans<?= $from !== null ? ' from ' . money($from) : '' ?></a>
  </div>
</section>

<section class="section">
  <div class="wrap guide-grid">
    <article class="guide-body">
      <h2><?php $pn = $g['plan_name'] ?? $g['name']; ?>What <?= preg_match('/^[AEIOU]/i', $pn) ? 'an' : 'a' ?> <?= e($pn) ?> eSIM costs</h2>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Plan</th><th>Valid for</th><th>Price</th></tr></thead>
        <tbody>
        <?php foreach ($plans as $p): ?><tr><td><?= e(gb_label((float) $p['gb'])) ?> data</td><td><?= (int) $p['days'] ?> days</td><td><strong><?= money($p['price']) ?></strong></td></tr><?php endforeach; ?>
        <?php if ($unlimited): foreach ($unlimited['options'] as $d => $pr): ?><tr><td>Unlimited<span class="small muted"> (<?= e(gb_label((float) $unlimited['plan']['gb'])) ?>/day full speed)</span></td><td><?= (int) $d ?> days</td><td><strong><?= money($pr) ?></strong></td></tr><?php endforeach; endif; ?>
        </tbody>
      </table></div>
      <p class="small muted">Live prices, including VAT. Your plan starts when you first connect in <?= e($g['name']) ?>, not when you buy it.</p>

      <h2>Where it works</h2>
      <ul class="ticks"><?php foreach ($g['places'] as $pl): ?><li><?= e($pl) ?></li><?php endforeach; ?></ul>
      <?php if ($networks): ?><p>Networks used: <?= e(implode(', ', array_slice($networks, 0, 6))) ?>.</p><?php endif; ?>

      <?php foreach ($g['sections'] as [$h, $t]): ?>
      <h2><?= e($h) ?></h2>
      <p><?= e($t) ?></p>
      <?php endforeach; ?>

      <h2>How much data do I need?</h2>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>How you use your phone</th><th>About</th><th>Suggested for a week</th></tr></thead>
        <tbody>
          <tr><td>Maps, WhatsApp, email</td><td>150–300MB a day</td><td>1–3GB</td></tr>
          <tr><td>Plus social media and photo uploads</td><td>400–700MB a day</td><td>5GB</td></tr>
          <tr><td>Plus video, streaming or hotspot</td><td>1GB+ a day</td><td>10–20GB or Unlimited</td></tr>
        </tbody>
      </table></div>

      <h2>How to set it up</h2>
      <ol class="steps-plain">
        <li>Buy your <?= e($g['plan_name'] ?? $g['name']) ?> plan. The QR code arrives by email in seconds.</li>
        <li>At home, on Wi-Fi, scan the QR code (Settings › Mobile Data › Add eSIM on iPhone; Settings › Connections › SIM manager on Samsung).</li>
        <li>When you land, set the eSIM as your mobile data line and turn on data roaming <strong>for the eSIM only</strong>.</li>
        <li>Keep your UK SIM on for calls and texts, with its data roaming switched off.</li>
      </ol>

      <h2>Questions</h2>
      <?php foreach ($g['faqs'] as [$q, $a]): ?><details><summary><?= e($q) ?></summary><p><?= e($a) ?></p></details><?php endforeach; ?>
      <details><summary>Will my phone work?</summary><p>Most phones from 2019 onwards support eSIM, as long as they're unlocked. <a href="/compatible-phones">Check your phone</a>.</p></details>
    </article>
    <aside class="guide-side">
      <div class="card sticky-card">
        <h3><?= e($g['plan_name'] ?? $g['name']) ?> eSIM</h3>
        <?php if ($from !== null): ?><p class="ptype-price">from <b><?= money($from) ?></b></p><?php endif; ?>
        <?php if ($unlimited): ?><p class="small">Unlimited from <?= money(min($unlimited['options'])) ?></p><?php endif; ?>
        <ul class="ticks small"><li>QR code by email in seconds</li><li>Keep your UK number</li><li>UK support on WhatsApp</li></ul>
        <a class="btn btn-block" href="/esim/<?= e($loc['slug']) ?>">Choose a plan</a>
        <?= pay_badges('in-buy') ?>
      </div>
      <div class="card">
        <h3 class="h4">More guides</h3>
        <ul class="link-list small"><?php foreach (array_slice(array_filter(guides_all(), fn ($x, $k) => $k !== $gslug, ARRAY_FILTER_USE_BOTH), 0, 6, true) as $k => $o): ?><li><a href="/guides/<?= e($k) ?>"><?= e($o['name']) ?> eSIM guide</a></li><?php endforeach; ?></ul>
      </div>
    </aside>
  </div>
</section>
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@graph' => [
  ['@type' => 'Article', 'headline' => $g['title'], 'description' => $g['desc'], 'publisher' => ['@type' => 'Organization', 'name' => 'Roam365'], 'dateModified' => date('Y-m-d')],
  ['@type' => 'FAQPage', 'mainEntity' => array_map(fn ($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], $g['faqs'])],
]], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
