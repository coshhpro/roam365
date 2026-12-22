<?php
$ready = $order['status'] === 'ready';
$ios = $ready ? esim_ios_install_url($order) : '';
$installed = $live && !in_array($live['status'], ['GOT_RESOURCE', 'RELEASED', ''], true);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow"><a href="/account">‹ My eSIMs</a></p>
    <h1><?= e($order['plan_name']) ?></h1>
    <p class="lead"><?= e($order['ref']) ?> · bought <?= e(date('j M Y', strtotime((string) $order['created_at']))) ?></p>
  </div>
</section>
<section class="section tight">
  <div class="wrap">
    <?php if ($msg): ?><p class="alert <?= $msg[0] === 'ok' ? 'ok' : ($msg[0] === 'info' ? 'soft' : '') ?>"><?= e($msg[1]) ?></p><?php endif; ?>

    <?php if (!$ready): ?>
      <div class="card">
        <h2 class="h3"><?= e(order_status_label($order['status'])) ?></h2>
        <p><a href="/order/<?= e($order['token']) ?>">See the order page</a> for the latest, or <a href="https://wa.me/<?= e(setting('whatsapp')) ?>">WhatsApp us</a> quoting <?= e($order['ref']) ?>.</p>
      </div>
    <?php else: ?>
      <div class="install-grid">
        <div class="card">
          <h2 class="h3">Data</h2>
          <?php if ($live): ?>
            <p><span class="status-pill <?= $live['expired'] ? 'is-off' : ($live['active'] ? 'is-on' : '') ?>"><?= e($live['label']) ?></span></p>
            <?php if ($live['total'] > 0): $pct = min(100, (int) round($live['used'] / $live['total'] * 100)); ?>
              <div class="usage"><div class="usage-bar"><span style="width:<?= 100 - $pct ?>%"></span></div>
                <p><strong><?= e(bytes_label($live['left'])) ?> left</strong> <span class="muted">of <?= e(bytes_label($live['total'])) ?> · <?= e(bytes_label($live['used'])) ?> used</span></p></div>
            <?php endif; ?>
            <?php if ($live['expires']): ?><p class="small muted"><?= $live['expired'] ? 'Expired' : 'Expires' ?> <?= e($live['expires']) ?></p>
            <?php elseif (!$live['expired']): ?><p class="small muted">Your plan starts when you first connect at your destination.</p><?php endif; ?>
            <p class="small muted">Usage updates every few hours, so it can lag a little behind your phone.</p>
          <?php else: ?>
            <p class="muted">We couldn't get the latest balance just now. Please try again in a few minutes.</p>
          <?php endif; ?>
          <p class="small muted">ICCID <?= e($order['iccid']) ?></p>
        </div>

        <div class="card center">
          <h2 class="h3"><?= $installed ? 'Need to install it again?' : 'Install your eSIM' ?></h2>
          <?php if ($installed): ?><p class="small muted">It's already been installed. An eSIM can usually only be installed once, so only reinstall if you were told to by us.</p><?php endif; ?>
          <?php if ($ios): ?><a class="btn btn-block" href="<?= e($ios) ?>">On this iPhone? Install in one tap</a><p class="small muted">Needs iOS 17.4 or later.</p><?php endif; ?>
          <?php if ($order['qr_url']): ?>
            <img class="qr" src="<?= e($order['qr_url']) ?>" alt="eSIM QR code" width="220" height="220" loading="lazy">
          <?php else: ?>
            <div class="qr qr-demo" aria-label="Demo QR code">QR<br><small>demo</small></div>
          <?php endif; ?>
          <p class="small muted">Or scan the QR code from another screen.</p>
          <label class="small muted" for="ac">Activation code (for entering by hand)</label>
          <div class="copy-row"><input id="ac" readonly value="<?= e($order['activation_code']) ?>"><button type="button" class="btn btn-sm" data-copy="#ac">Copy</button></div>
          <p class="small"><a href="/order/<?= e($order['token']) ?>">Step-by-step install guide</a></p>
        </div>
      </div>

      <div class="card topup-card" id="topup">
        <h2 class="h3">Top up this eSIM</h2>
        <?php if ($block): ?>
          <p class="muted"><?= e($block) ?></p>
          <?php if ($order['location_slug']): ?><a class="btn btn-ghost btn-sm" href="/esim/<?= e($order['location_slug']) ?>">See plans</a><?php endif; ?>
        <?php elseif (!$options): ?>
          <p class="muted">No top-ups are available for this eSIM right now. Please try again later or <a href="https://wa.me/<?= e(setting('whatsapp')) ?>">WhatsApp us</a>.</p>
        <?php else: ?>
          <p class="muted">Add more data and days to the eSIM already on your phone. There's nothing new to install.</p>
          <form method="post" action="/account/esim/<?= e($order['token']) ?>#topup" class="topup-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="topup">
            <div class="topup-grid">
              <?php foreach ($options as $i => $op): ?>
                <label class="topup-opt"><input type="radio" name="package" value="<?= e($op['code']) ?>" <?= $i === 0 ? 'checked' : '' ?>>
                  <span><strong><?= e(gb_label((float) $op['gb'])) ?></strong><small><?= (int) $op['days'] ?> days</small><b><?= money($op['price']) ?></b></span></label>
              <?php endforeach; ?>
            </div>
            <button class="btn" type="submit">Top up</button>
            <?= pay_badges('small') ?>
          </form>
          <p class="small muted">A top-up adds its data and its days to what you have left. Each eSIM can be topped up up to <?= TOPUP_MAX ?> times.</p>
        <?php endif; ?>
        <?php if ($topups): ?>
          <h3 class="h4">Top-ups on this eSIM</h3>
          <ul class="topup-history">
            <?php foreach ($topups as $t): ?>
              <li><?= e($t['name']) ?> · <?= money($t['amount_pence'] / 100) ?> · <?= e(date('j M Y', strtotime((string) $t['created_at']))) ?> · <span class="muted"><?= e(['done' => 'Added', 'paid' => 'Adding…', 'applying' => 'Adding…', 'failed' => 'Being checked', 'refunded' => 'Refunded'][$t['status']] ?? $t['status']) ?></span></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <p class="small muted center">Need help? <a href="https://wa.me/<?= e(setting('whatsapp')) ?>">WhatsApp us</a> or <a href="mailto:<?= e(setting('support_email')) ?>?subject=<?= rawurlencode('Order ' . $order['ref']) ?>">email us</a> quoting <?= e($order['ref']) ?>.</p>
  </div>
</section>
