<section class="hero">
  <div class="wrap hero-grid">
    <div>
      <p class="eyebrow">Travel eSIMs · <?= count($all) ?> destinations</p>
      <h1>Land, switch on, <span class="hl">you're online.</span></h1>
      <p class="lead">Mobile data abroad without roaming charges. Buy in two minutes, get your eSIM by email straight away, and keep your UK number for calls and texts.</p>
      <form class="search" action="/destinations" method="get" role="search" data-search>
        <label class="sr-only" for="q">Where are you going?</label>
        <input id="q" name="q" type="search" placeholder="Where are you going? e.g. Spain" autocomplete="off" data-search-input>
        <button class="btn" type="submit">Find plans</button>
        <ul class="suggest" data-suggest hidden role="listbox"></ul>
      </form>
      <script type="application/json" id="search-index"><?= json_encode(search_index(), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
      <ul class="ticks">
        <li>Instant QR code by email</li><li>No contracts or top-up apps</li><li>UK support by email and WhatsApp</li>
      </ul>
    </div>
    <div class="hero-card" aria-hidden="true">
      <div class="phone">
        <div class="phone-notch"></div>
        <div class="phone-screen">
          <div class="ps-row"><span>Roam365 · Spain</span><span class="ps-signal">4G/5G</span></div>
          <div class="ps-big">10<span>GB</span></div>
          <div class="ps-bar"><i style="width:72%"></i></div>
          <div class="ps-meta">7.2GB left · 24 days</div>
          <div class="ps-pill">Connected</div>
        </div>
      </div>
      <div class="float-tag t1"><img src="/assets/flags/es.svg" alt="">Spain from <?= money((float) (array_values(array_filter($popular, fn ($p) => $p['slug'] === 'spain'))[0]['from'] ?? 2.99)) ?></div>
      <div class="float-tag t2"><img src="/assets/flags/tr.svg" alt="">Turkey from <?= money((float) (array_values(array_filter($popular, fn ($p) => $p['slug'] === 'turkey'))[0]['from'] ?? 2.99)) ?></div>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="section-head">
      <h2>Popular destinations</h2>
      <a class="link" href="/destinations">All <?= count($all) ?> destinations →</a>
    </div>
    <div class="dest-grid">
      <?php foreach ($popular as $l): ?>
      <a class="dest-card" href="/esim/<?= e($l['slug']) ?>">
        <img class="flag" src="<?= e($l['is_region'] ? '/assets/img/globe.svg' : flag_url($l['flag'])) ?>" alt="" loading="lazy">
        <span class="dest-name"><?= e(preg_replace('/\s*\(.*\)$/', '', $l['name'])) ?></span>
        <span class="dest-from">from <?= money($l['from']) ?></span>
      </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section alt">
  <div class="wrap">
    <h2 class="center">Sorted before you board</h2>
    <div class="steps">
      <div class="step"><span class="num">1</span><h3>Pick your plan</h3><p>Choose your destination and how much data you need. Prices are clear, with no hidden extras.</p></div>
      <div class="step"><span class="num">2</span><h3>Install at home</h3><p>Your QR code arrives by email in seconds. Scan it on Wi-Fi before you travel. It takes about a minute.</p></div>
      <div class="step"><span class="num">3</span><h3>Switch on when you land</h3><p>Your plan starts when you connect abroad. Your UK SIM stays in your phone for calls and texts.</p></div>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap two-col">
    <div>
      <h2>Why travellers choose Roam365</h2>
      <p class="lead">We're a small UK business, not a faceless app. Your eSIM connects to leading local networks, at a fairer price than the big travel brands.</p>
    </div>
    <div class="why-grid">
      <div class="why"><h3>Cheaper than roaming</h3><p>One price for your whole trip, often far less than your UK network's daily roaming charge.</p></div>
      <div class="why"><h3>Fast local networks</h3><p>4G and 5G where available, on leading local operators. Network details are shown on every plan.</p></div>
      <div class="why"><h3>Instant delivery</h3><p>No waiting for a SIM card in the post. Your QR code arrives by email in seconds.</p></div>
      <div class="why"><h3>Real people</h3><p>Stuck? Message us on WhatsApp or email and a real person in the UK will help.</p></div>
    </div>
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

<section class="section cta-band">
  <div class="wrap cta-inner">
    <div><h2>Where are you off to?</h2><p>Get connected the moment you land.</p></div>
    <a class="btn btn-light" href="/destinations">Choose your destination</a>
  </div>
</section>
