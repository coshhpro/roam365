<section class="page-hero">
  <div class="wrap account-head">
    <div>
      <p class="eyebrow">My eSIMs</p>
      <h1>Your eSIMs</h1>
      <p class="lead">Signed in as <?= e($email) ?></p>
    </div>
    <form method="post" action="/account/logout"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Sign out</button></form>
  </div>
</section>
<section class="section tight">
  <div class="wrap">
    <?php if (!$orders): ?>
      <div class="card center">
        <h2 class="h3">No eSIMs yet</h2>
        <p class="muted">We couldn't find any eSIMs bought with <?= e($email) ?>. If you used a different email at checkout, sign out and sign in with that one.</p>
        <a class="btn" href="/destinations">Find an eSIM</a>
      </div>
    <?php else: ?>
      <div class="esim-list">
        <?php foreach ($orders as $o): $live = $o['status'] === 'ready' ? esim_live($o) : null; ?>
          <a class="card esim-row" href="/account/esim/<?= e($o['token']) ?>">
            <img class="esim-flag" src="<?= e(flag_url((string) (location_get((string) $o['location_slug'])['flag'] ?? ''))) ?>" alt="" width="40" height="30" loading="lazy">
            <span class="esim-main">
              <strong><?= e($o['plan_name']) ?></strong>
              <span class="small muted"><?= e($o['ref']) ?> · bought <?= e(date('j M Y', strtotime((string) $o['created_at']))) ?></span>
            </span>
            <span class="esim-side">
              <?php if ($live): ?>
                <span class="status-pill <?= $live['expired'] ? 'is-off' : ($live['active'] ? 'is-on' : '') ?>"><?= e($live['label']) ?></span>
                <?php if (!$live['expired'] && $live['total'] > 0): ?><span class="small muted"><?= e(bytes_label($live['left'])) ?> left</span><?php endif; ?>
              <?php else: ?>
                <span class="status-pill"><?= e(order_status_label($o['status'])) ?></span>
              <?php endif; ?>
            </span>
            <span class="esim-go" aria-hidden="true">›</span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <p class="small muted center">Need help? <a href="https://wa.me/<?= e(setting('whatsapp')) ?>">WhatsApp us</a> or <a href="mailto:<?= e(setting('support_email')) ?>">email us</a>.</p>
  </div>
</section>
