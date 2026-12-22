<?php
$photo = fn (string $slug) => is_file(PUBLIC_DIR . "/assets/img/dest/$slug.webp") ? "/assets/img/dest/$slug.webp" : null;
$unlFrom = null;
foreach ($popular as $p) { if ($p['unl_from'] !== null) { $unlFrom = $unlFrom === null ? $p['unl_from'] : min($unlFrom, $p['unl_from']); } }
$dataFrom = $popular ? min(array_column($popular, 'from')) : 2.99;
?>
<section class="hero2">
  <div class="wrap hero2-grid">
    <div class="hero2-copy">
      <p class="pill-tag"><span class="dot"></span> <?= count($all) ?> destinations · instant delivery</p>
      <h1>Travel data that just <span class="hl">works.</span></h1>
      <p class="lead">Land, switch on, you're online. No roaming charges, no plastic SIM, and you keep your UK number for calls and texts.</p>
      <ul class="hero-feats">
        <li><b>Unlimited</b> plans<?= $unlFrom !== null ? ' from ' . money($unlFrom) : '' ?></li>
        <li><b>Data</b> plans from <?= money($dataFrom) ?></li>
        <li>QR code by <b>email in seconds</b></li>
      </ul>
      <div class="search-card">
        <p class="search-label">Where are you going?</p>
        <form class="search" action="/destinations" method="get" role="search" data-search>
        <label class="sr-only" for="q">Where are you going?</label>
        <input id="q" name="q" type="search" placeholder="Where are you going? e.g. Spain" autocomplete="off" data-search-input>
        <button class="btn" type="submit">Find plans</button>
        <ul class="suggest" data-suggest hidden role="listbox"></ul>
      </form>
      <script type="application/json" id="search-index"><?= json_encode(search_index(), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
        <p class="search-pop">Popular: <?php foreach (array_slice($popular, 0, 5) as $p): ?><a href="/esim/<?= e($p['slug']) ?>"><?= e(preg_replace('/\s*\(.*\)$/', '', $p['name'])) ?></a><?php endforeach; ?></p>
      </div>
      <?= pay_badges('in-hero') ?>
      <ul class="trust-row">
        <li>🇬🇧 UK company</li><li>⚡ eSIM by email in seconds</li><li><a class="wa-inline" href="https://wa.me/<?= e(setting('whatsapp')) ?>" target="_blank" rel="noopener">💬 WhatsApp support</a></li>
      </ul>
    </div>
    <div class="hero2-media">
      <img class="hero2-img" src="/assets/img/hero.webp" alt="Traveller connected on her phone overlooking the sea" width="800" height="1000" fetchpriority="high">
      <div class="float-card fc1"><span class="fc-ico">📶</span><span><b>Connected</b><small>Spain · 5G</small></span></div>
      <div class="float-card fc2"><span class="fc-ico">✓</span><span><b>eSIM delivered</b><small>QR code by email</small></span></div>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="section-head">
      <div><p class="eyebrow">Where to next?</p><h2>Popular destinations</h2></div>
      <a class="link" href="/destinations">All <?= count($all) ?> destinations →</a>
    </div>
    <div class="photo-grid">
      <?php foreach ($popular as $l): $img = $photo($l['slug']); ?>
      <a class="photo-card<?= $img ? '' : ' no-img' ?>" href="/esim/<?= e($l['slug']) ?>">
        <?php if ($img): ?><img src="<?= e($img) ?>" alt="" loading="lazy" width="720" height="540"><?php endif; ?>
        <span class="pc-shade"></span>
        <span class="pc-flag"><img src="<?= e($l['is_region'] ? '/assets/img/globe.svg' : flag_url($l['flag'])) ?>" alt=""></span>
        <span class="pc-body">
          <span class="pc-name"><?= e(preg_replace('/\s*\(.*\)$/', '', $l['name'])) ?></span>
          <span class="pc-price">from <b><?= money($l['from']) ?></b><?= $l['unl_from'] !== null ? ' · Unlimited ' . money($l['unl_from']) : '' ?></span>
        </span>
      </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section alt">
  <div class="wrap">
    <div class="center-head"><p class="eyebrow">Two ways to stay online</p><h2>Pick the plan that fits your trip</h2></div>
    <div class="plan-types">
      <div class="ptype">
        <span class="ptype-ico">📦</span>
        <h3>Data plans</h3>
        <p class="ptype-price">from <b><?= money($dataFrom) ?></b></p>
        <ul class="ticks"><li>1GB to 20GB, valid up to 30 days</li><li>Full 4G/5G speed the whole time</li><li>Best for light users and short breaks</li></ul>
        <a class="btn btn-ghost" href="/destinations">Choose a destination</a>
      </div>
      <div class="ptype featured">
        <span class="ptype-badge">Most popular</span>
        <span class="ptype-ico">∞</span>
        <h3>Unlimited</h3>
        <p class="ptype-price"><?= $unlFrom !== null ? 'from <b>' . money($unlFrom) . '</b>' : 'Coming soon' ?></p>
        <ul class="ticks"><li>Fresh full-speed data every day</li><li>Never run out: stays connected after your daily allowance</li><li>Pay for the days you travel: 3 to 30</li></ul>
        <a class="btn" href="/esim/spain#unlimited">See Unlimited plans</a>
      </div>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap split">
    <div class="split-media">
      <img src="/assets/img/dest/traveller.webp" alt="Traveller taking a photo of a lake on her phone" loading="lazy" width="720" height="540">
    </div>
    <div>
      <p class="eyebrow">How it works</p>
      <h2>Sorted before you board</h2>
      <ol class="steps2">
        <li><span class="n">1</span><div><h3>Pick your plan</h3><p>Choose where you're going and how much data you need. Clear prices, no hidden extras.</p></div></li>
        <li><span class="n">2</span><div><h3>Install at home</h3><p>Your QR code arrives by email in seconds. Scan it on Wi-Fi before you travel; it takes about a minute.</p></div></li>
        <li><span class="n">3</span><div><h3>Switch on when you land</h3><p>Your plan starts when you connect abroad. Your UK SIM stays in for calls and texts.</p></div></li>
      </ol>
      <a class="btn" href="/how-it-works">More about how it works</a>
    </div>
  </div>
</section>

<section class="section alt">
  <div class="wrap">
    <div class="center-head"><p class="eyebrow">Why Roam365</p><h2>Everything you need, nothing you don't</h2></div>
    <div class="feat-grid">
      <div class="feat"><span class="feat-ico">💷</span><h3>Cheaper than roaming</h3><p>One price for your whole trip, often far less than your UK network's daily roaming charge.</p></div>
      <div class="feat"><span class="feat-ico">⚡</span><h3>Instant delivery</h3><p>No SIM in the post. Your QR code lands in your inbox seconds after you pay.</p></div>
      <div class="feat"><span class="feat-ico">📡</span><h3>Fast local networks</h3><p>4G and 5G where available, on leading local operators in every country.</p></div>
      <div class="feat"><span class="feat-ico">📱</span><h3>Keep your UK number</h3><p>Your normal SIM stays in, so calls and texts still reach you.</p></div>
      <div class="feat"><span class="feat-ico">🌍</span><h3><?= count($all) ?> destinations</h3><p>Single countries and regional plans, like one eSIM for 35 European countries.</p></div>
      <div class="feat"><span class="feat-ico">🙋</span><h3>Real people</h3><p>Stuck? <a href="https://wa.me/<?= e(setting('whatsapp')) ?>" target="_blank" rel="noopener">WhatsApp us on <?= e(preg_replace('/^44(\d{4})(\d{6})$/', '0$1 $2', (string) setting('whatsapp'))) ?></a> or email, and a real person in the UK will help.</p></div>
    </div>
  </div>
</section>

<section class="section app-sec" id="app">
  <div class="wrap split">
    <div>
      <p class="eyebrow">The Roam365 app</p>
      <h2>Your eSIMs in your pocket</h2>
      <p class="lead">Buy an eSIM in a few taps with Apple Pay, install it straight onto your iPhone, see how much data you've got left and top up in seconds.</p>
      <ul class="ticks">
        <li>Apple Pay with Face ID, no forms to fill in</li>
        <li>One-tap install on iPhone, no QR code to scan</li>
        <li>Live data balance and top-ups on the same eSIM</li>
        <li>Sign in with a code by email, no password to remember</li>
      </ul>
      <?= app_store_button() ?>
    </div>
    <div class="app-media"><img src="<?= asset('img/app-phones.webp') ?>" alt="The Roam365 iPhone app: destination search, Unlimited plans for Spain and topping up an eSIM" width="1600" height="1090" loading="lazy"></div>
  </div>
</section>

<section class="section alt">
  <div class="wrap faq-wrap">
    <h2>Questions</h2>
    <details><summary>Will my phone work with an eSIM?</summary><p>Most phones from 2019 onwards do: iPhone XR and newer, Google Pixel 3 and newer, Samsung Galaxy S20 and newer. Your phone also needs to be unlocked. <a href="/compatible-phones">Check your phone</a>.</p></details>
    <details><summary>Do I keep my UK number?</summary><p>Yes. Your normal SIM stays in your phone, so you can still get calls and texts. Roam365 eSIMs are for data only, and you choose which SIM uses mobile data.</p></details>
    <details><summary>When does my plan start?</summary><p>When your phone first connects to a network in your destination, not when you buy or install it. Install it at home whenever suits you.</p></details>
    <details><summary>Can I use WhatsApp and make calls over data?</summary><p>Yes. WhatsApp, FaceTime and other internet calls work normally over your eSIM data.</p></details>
    <details><summary>What if it doesn't work?</summary><p>Message us and we'll sort it. If an eSIM hasn't been installed, we can refund it. See our <a href="/refunds">refund policy</a>.</p></details>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <a class="aff-teaser" href="/affiliates">
      <span><span class="eyebrow">For creators, bloggers and travel groups</span><strong>Earn up to 25% sharing Roam365</strong><span class="muted">Join our affiliate programme: your own link, a live dashboard and monthly payouts.</span></span>
      <span class="btn">Become an affiliate</span>
    </a>
  </div>
</section>

<section class="cta-photo">
  <img src="/assets/img/dest/phone-plane.webp" alt="" loading="lazy">
  <div class="wrap cta-photo-inner">
    <h2>Where are you off to?</h2>
    <p>Get your eSIM now and be online the moment you land.</p>
    <a class="btn btn-light" href="/destinations">Choose your destination</a>
  </div>
</section>
