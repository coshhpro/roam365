<?php $ready = $order['status'] === 'ready'; ?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Order <?= e($order['ref']) ?></p>
    <h1><?= $ready ? 'Your eSIM is ready' : ($order['status'] === 'pending_payment' ? 'Confirming your payment' : e(order_status_label($order['status']))) ?></h1>
    <p class="lead"><?= e($order['plan_name']) ?> · <?= money($order['amount_pence'] / 100) ?></p>
  </div>
</section>
<section class="section tight">
  <div class="wrap">
  <?php if (!$ready && in_array($order['status'], ['pending_payment', 'paid', 'ordering'], true)): ?>
    <div class="card center" data-poll="/order/<?= e($order['token']) ?>/status" data-status="<?= e($order['status']) ?>">
      <div class="spinner" aria-hidden="true"></div>
      <h2 class="h3"><?= $order['status'] === 'pending_payment' ? 'Checking your payment with Stripe…' : 'Preparing your eSIM…' ?></h2>
      <p class="muted">This usually takes under a minute. We'll also email it to <?= e($order['email']) ?>. You can leave this page.</p>
    </div>
  <?php elseif (!$ready): ?>
    <div class="card">
      <h2 class="h3">We're looking into this</h2>
      <p>Your order needs a quick check by our team. We've been alerted and will email you shortly. Need help now? <a href="https://wa.me/<?= e(setting('whatsapp')) ?>">WhatsApp us</a> quoting <?= e($order['ref']) ?>.</p>
    </div>
  <?php else: ?>
    <div class="install-grid">
      <div class="card center">
        <h2 class="h3">Scan to install</h2>
        <?php if ($order['qr_url']): ?>
          <img class="qr" src="<?= e(qr_src($order)) ?>" alt="eSIM QR code" width="240" height="240">
        <?php else: ?>
          <div class="qr qr-demo" aria-label="Demo QR code">QR<br><small>demo</small></div>
        <?php endif; ?>
        <p class="small muted">Scan from another screen, on Wi-Fi.</p>
        <?php if ($ios = esim_ios_install_url($order)): ?><a class="btn btn-block" href="<?= e($ios) ?>">On this iPhone? Install directly</a><?php endif; ?>
      </div>
      <div class="card">
        <h2 class="h3">Install in a minute</h2>
        <div class="tabs" data-tabs>
          <button type="button" class="tab is-on" data-tab="ios">iPhone</button>
          <button type="button" class="tab" data-tab="android">Android</button>
        </div>
        <ol class="steps-list" data-panel="ios">
          <li>Open <strong>Settings › Mobile Service</strong> (or Mobile Data) › <strong>Add eSIM</strong>.</li>
          <li>Choose <strong>Use QR Code</strong> and scan the code, or tap <em>Enter details manually</em> and paste the activation code below.</li>
          <li>Label it <strong>Roam365</strong>. Keep your UK line as the default for calls and texts.</li>
          <li><strong>When you land:</strong> turn on Roam365, set it for <strong>Mobile Data</strong> and switch on <strong>Data Roaming</strong> for it.</li>
        </ol>
        <ol class="steps-list" data-panel="android" hidden>
          <li>Open <strong>Settings › Connections</strong> (or Network & internet) › <strong>SIM manager › Add eSIM</strong>.</li>
          <li>Scan the QR code, or choose to enter the code and paste the activation code below.</li>
          <li>Name it <strong>Roam365</strong> and keep your UK SIM for calls and texts.</li>
          <li><strong>When you land:</strong> set Roam365 as your <strong>mobile data</strong> SIM and turn on <strong>Roaming</strong> for it.</li>
        </ol>
        <label class="small muted" for="ac">Activation code</label>
        <div class="copy-row"><input id="ac" readonly value="<?= e($order['activation_code']) ?>"><button type="button" class="btn btn-sm" data-copy="#ac">Copy</button></div>
        <p class="small muted">ICCID <?= e($order['iccid']) ?> · Each eSIM can only be installed once. Don't delete it until your trip is over.</p>
      </div>
    </div>
    <div class="card account-cta"><strong>Your eSIM is saved in My eSIMs.</strong> Sign in any time with <?= e($order['email']) ?> to get this QR code again, check your data and top up. <a href="/account">Go to My eSIMs</a><?php if (setting('app_store_url', '') !== ''): ?><br>Or get the Roam365 iPhone app to check your data and top up on the go.<div style="margin-top:10px"><?= app_store_button() ?></div><?php endif; ?></div>
    <div class="card vpn-card">
      <strong>Staying somewhere with public Wi-Fi?</strong> Keep your logins private with a <a href="https://hosts365.co.uk/our-plans/">Hosts365 VPN</a>.
    </div>
  <?php endif; ?>
    <p class="small muted center">Need help? <a href="mailto:<?= e(setting('support_email')) ?>?subject=<?= rawurlencode('Order ' . $order['ref']) ?>">Email us</a> or <a href="https://wa.me/<?= e(setting('whatsapp')) ?>">WhatsApp us</a> quoting <?= e($order['ref']) ?>.</p>
  </div>
</section>
