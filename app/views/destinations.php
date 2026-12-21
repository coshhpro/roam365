<section class="page-hero">
  <div class="wrap">
    <h1>Where are you going?</h1>
    <p class="lead">Choose a country or a regional plan that covers several countries.</p>
    <label class="sr-only" for="filter">Search destinations</label>
    <input id="filter" class="filter" type="search" placeholder="Search e.g. Spain, Thailand, Europe" value="<?= e($_GET['q'] ?? '') ?>" data-filter autofocus>
  </div>
</section>
<section class="section tight">
  <div class="wrap">
    <?php $regions = array_filter($all, fn ($l) => $l['is_region']); $countries = array_filter($all, fn ($l) => !$l['is_region']); ?>
    <h2 class="h3" data-group>Countries</h2>
    <div class="dest-list" data-group-list>
      <?php foreach ($countries as $l): ?>
      <a class="dest-row" href="/esim/<?= e($l['slug']) ?>" data-name="<?= e(strtolower($l['name'])) ?>" data-codes="<?= e(strtolower($l['codes'])) ?>">
        <img class="flag" src="<?= e(flag_url($l['flag'])) ?>" alt="" loading="lazy"><span><?= e($l['name']) ?></span><span class="chev">›</span>
      </a>
      <?php endforeach; ?>
    </div>
    <?php if ($regions): ?>
    <h2 class="h3" data-group data-region-title>Regional plans</h2>
    <div class="dest-list" data-group-list>
      <?php foreach ($regions as $l): ?>
      <a class="dest-row" href="/esim/<?= e($l['slug']) ?>" data-name="<?= e(strtolower($l['name'])) ?>" data-codes="<?= e(strtolower($l['codes'])) ?>">
        <img class="flag" src="/assets/img/globe.svg" alt="" loading="lazy"><span><?= e($l['name']) ?></span><span class="muted small"><?= count(explode(',', $l['codes'])) ?> countries</span>
      </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <p class="empty muted" data-empty hidden>No destinations match. Try a regional plan like Europe, or <a href="mailto:<?= e(setting('support_email')) ?>">ask us</a>.</p>
  </div>
</section>
