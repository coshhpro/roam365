<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Guides</p>
    <h1>Travel eSIM guides</h1>
    <p class="lead">Roaming tips, data advice and live prices for the places UK travellers go most.</p>
  </div>
</section>
<section class="section tight">
  <div class="wrap">
    <div class="photo-grid">
    <?php foreach (guides_all() as $k => $g): $img = is_file(PUBLIC_DIR . '/assets/img/dest/' . $g['dest'] . '.webp') ? '/assets/img/dest/' . $g['dest'] . '.webp' : null; ?>
      <a class="photo-card<?= $img ? '' : ' no-img' ?>" href="/guides/<?= e($k) ?>">
        <?php if ($img): ?><img src="<?= e($img) ?>" alt="" loading="lazy" width="720" height="540"><?php endif; ?>
        <span class="pc-shade"></span>
        <span class="pc-body"><span class="pc-name"><?= e($g['name']) ?></span><span class="pc-price">eSIM guide</span></span>
      </a>
    <?php endforeach; ?>
    </div>
  </div>
</section>
