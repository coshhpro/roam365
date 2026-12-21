<section class="aff-hero">
  <div class="wrap aff-hero-grid">
    <div>
      <p class="pill-tag"><span class="dot"></span> Affiliate programme</p>
      <h1>Share travel eSIMs. <span class="hl">Earn up to 25%.</span></h1>
      <p class="lead">Travel blogger, creator, holiday group admin or travel business? Recommend Roam365 and earn commission on every eSIM your audience buys, paid monthly.</p>
      <div class="aff-cta-row"><a class="btn" href="#join">Apply now, it's free</a><a class="btn btn-ghost" href="#tiers">See the rewards</a></div>
      <ul class="trust-row"><li>✓ 30-day cookie</li><li>✓ Live dashboard</li><li>✓ Paid monthly</li><li>✓ UK team</li></ul>
    </div>
    <div class="aff-hero-media">
      <img src="/assets/img/dest/thailand.webp" alt="" width="720" height="540">
      <div class="float-card fc1"><span class="fc-ico">£</span><span><b>+£2.80 commission</b><small>Spain 10GB sold</small></span></div>
      <div class="float-card fc2"><span class="fc-ico">↑</span><span><b>Globetrotter</b><small>20% this month</small></span></div>
    </div>
  </div>
</section>

<section class="section" id="tiers">
  <div class="wrap">
    <div class="center-head"><p class="eyebrow">Rewards that grow with you</p><h2>The more you sell, the more you earn</h2>
      <p class="lead center-lead">Your tier is set by your sales each calendar month, and the rate applies to <strong>every</strong> sale that month, not just the ones above the line.</p></div>
    <div class="tier-grid">
      <?php foreach (AFF_TIERS as $i => $t): $next = AFF_TIERS[$i + 1] ?? null; ?>
      <div class="tier tier-<?= e($t['key']) ?>">
        <p class="tier-name"><?= e($t['name']) ?></p>
        <p class="tier-rate"><?= (int) $t['rate'] ?><span>%</span></p>
        <p class="tier-range"><?= $next ? ($t['min'] === 0 ? 'Up to ' . ($next['min'] - 1) : $t['min'] . '–' . ($next['min'] - 1)) . ' sales a month' : $t['min'] . '+ sales a month' ?></p>
        <ul class="ticks small">
          <?php foreach (array_slice(AFF_TIERS, 0, $i + 1) as $p): ?><li><?= e($p['perk']) ?></li><?php endforeach; ?>
        </ul>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="aff-example">
      <h3>What that looks like</h3>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Plan sold</th><th>Price</th><th>Explorer 10%</th><th>Voyager 15%</th><th>Globetrotter 20%</th><th>Ambassador 25%</th></tr></thead>
        <tbody>
        <?php foreach ([['Spain 10GB · 30 days', 13.99], ['Europe Unlimited · 7 days', 18.99], ['USA Unlimited · 15 days', 38.99]] as [$n, $p]): $net = $p / 1.2; ?>
          <tr><td><?= e($n) ?></td><td><?= money($p) ?></td><?php foreach (AFF_TIERS as $t): ?><td><?= money(floor($net * $t['rate']) / 100) ?></td><?php endforeach; ?></tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <p class="small muted">Commission is a percentage of the sale excluding VAT. Refunded orders don't count.</p>
    </div>
  </div>
</section>

<section class="section alt">
  <div class="wrap">
    <div class="center-head"><p class="eyebrow">How it works</p><h2>Three steps to your first payout</h2></div>
    <div class="feat-grid">
      <div class="feat"><span class="feat-ico">📝</span><h3>1. Apply</h3><p>Tell us where you'll share Roam365. We review every application, usually within two working days.</p></div>
      <div class="feat"><span class="feat-ico">🔗</span><h3>2. Share your link</h3><p>Add <code>?ref=yourname</code> to any Roam365 page. Anyone who buys within 30 days of clicking counts as yours.</p></div>
      <div class="feat"><span class="feat-ico">💸</span><h3>3. Get paid</h3><p>Watch sales on your live dashboard. We pay monthly by PayPal or bank transfer once you're owed £<?= (int) AFF_MIN_PAYOUT ?> or more.</p></div>
    </div>
  </div>
</section>

<section class="section" id="join">
  <div class="wrap split">
    <div>
      <p class="eyebrow">Join free</p>
      <h2>Apply to become an affiliate</h2>
      <p class="lead">Perfect for travel bloggers, TikTok and Instagram creators, holiday Facebook groups, travel agents, tour guides and student or expat communities.</p>
      <ul class="ticks">
        <li>Prices your audience will like: from <?= money(2.99) ?>, and around a third cheaper than the big brands</li>
        <li>A product people need for every trip abroad</li>
        <li>No cost, no targets, leave whenever you like</li>
      </ul>
    </div>
    <div class="card aff-form-card">
      <?php if ($sent): ?>
        <h3>Thanks, application received</h3>
        <p>We'll review it and email you within two working days. Once you're approved, you'll get your link and your dashboard.</p>
      <?php else: ?>
      <form method="post" action="/affiliates#join" class="stack-form">
        <?= csrf_field() ?>
        <?php if ($err): ?><p class="alert"><?= e($err) ?></p><?php endif; ?>
        <label>Your name<input name="name" required maxlength="80" value="<?= e($_POST['name'] ?? '') ?>"></label>
        <label>Email<input name="email" type="email" required value="<?= e($_POST['email'] ?? '') ?>"></label>
        <label>Website or social profile <span class="muted small">(optional)</span><input name="website" maxlength="200" placeholder="e.g. tiktok.com/@yourname" value="<?= e($_POST['website'] ?? '') ?>"></label>
        <label>How will you promote Roam365?<textarea name="audience" rows="4" required minlength="20" placeholder="Who your audience is, roughly how big it is and where you'll share your link"><?= e($_POST['audience'] ?? '') ?></textarea></label>
        <input type="text" name="company_site" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">
        <label class="check"><input type="checkbox" name="agree" value="1" required> I agree to the <a href="#rules">affiliate terms</a> below.</label>
        <button class="btn btn-block">Send application</button>
      </form>
      <?php endif; ?>
    </div>
  </div>
</section>

<section class="section alt" id="rules">
  <div class="wrap faq-wrap">
    <h2>Affiliate terms in plain English</h2>
    <details><summary>How is commission worked out?</summary><p>Your tier for a calendar month is based on how many sales you referred that month, and that rate applies to all of them. Commission is a percentage of the sale price excluding VAT. On a small number of very low-margin plans, commission is capped at half of our profit on that order, so you'll always see the exact amount per sale on your dashboard.</p></details>
    <details><summary>When do I get paid?</summary><p>Each sale is held for <?= AFF_HOLD_DAYS ?> days in case of a refund, then becomes payable. We pay at the start of each month by PayPal or UK bank transfer once you're owed £<?= (int) AFF_MIN_PAYOUT ?> or more. Smaller balances roll over.</p></details>
    <details><summary>How long does a referral last?</summary><p><?= AFF_COOKIE_DAYS ?> days from their last click on your link, on the same device and browser. If they click another affiliate's link afterwards, the latest link gets the sale.</p></details>
    <details><summary>What isn't allowed?</summary><p>Buying through your own link, bidding on "Roam365" in paid search ads, spam, misleading claims (for example calling Unlimited plans "full speed unlimited"), and coupon or cashback sites unless we agree it in writing. We can pause accounts and withhold commission from sales that break these rules.</p></details>
    <details><summary>Do I need to tell my audience?</summary><p>Yes. UK advertising rules require you to make clear that it's an affiliate link, for example by adding #ad or "affiliate link" next to it.</p></details>
    <details><summary>Tax</summary><p>Commission is paid gross. You're responsible for declaring it as income.</p></details>
  </div>
</section>
