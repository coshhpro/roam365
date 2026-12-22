<?php $mask = fn ($k) => setting($k, '') !== '' ? 'Saved (…' . e(substr((string) setting($k), -4)) . '). Type to replace.' : 'Not set'; ?>
<h1 class="h2">Settings</h1>
<form method="post" class="settings"><?= csrf_field() ?>
<div class="card"><h2 class="h3">eSIM Access</h2>
<label>Access code<input name="esim_access_code" autocomplete="off" placeholder="<?= $mask('esim_access_code') ?>"></label>
<label>Secret key<input name="esim_secret_key" type="password" autocomplete="off" placeholder="<?= $mask('esim_secret_key') ?>"></label>
<p class="small muted">From your eSIM Access Console › Developer. eSIM webhook URL: <code><?= e(base_url('webhook/esim')) ?></code> (set automatically when you test the connection).</p></div>
<div class="card"><h2 class="h3">Stripe</h2>
<label>Publishable key<input name="stripe_publishable_key" value="<?= e(setting('stripe_publishable_key', '')) ?>"></label>
<label>Secret key<input name="stripe_secret_key" type="password" autocomplete="off" placeholder="<?= $mask('stripe_secret_key') ?>"></label>
<label>Webhook signing secret<input name="stripe_webhook_secret" type="password" autocomplete="off" placeholder="<?= $mask('stripe_webhook_secret') ?>"></label>
<p class="small muted">Created automatically when you click "Save and test connections". To add it by hand instead: in Stripe › Developers › Webhooks, add endpoint <code><?= e(base_url('webhook/stripe')) ?></code> with the events <code>checkout.session.completed</code> and <code>checkout.session.async_payment_succeeded</code>, then paste its signing secret here.</p></div>
<div class="card"><h2 class="h3">Site</h2>
<label>Site address<input name="site_url" value="<?= e(setting('site_url', '')) ?>" placeholder="https://roam365.co.uk"></label>
<label>Support email<input name="support_email" value="<?= e(setting('support_email')) ?>"></label>
<label>Emails come from<input name="mail_from" value="<?= e(setting('mail_from')) ?>"></label>
<label>Email password for <?= e(preg_match('/<([^>]+)>/', (string) setting('mail_from'), $mm) ? $mm[1] : setting('mail_from')) ?> (optional: sends through the mailbox itself, which improves delivery)<input name="smtp_password" type="password" autocomplete="off" placeholder="<?= setting('smtp_password', '') !== '' ? 'Saved. Type to replace.' : 'Not set' ?>"></label>
<label>App Store link (leave empty until Apple approves the app)<input name="app_store_url" value="<?= e(setting('app_store_url', '')) ?>" placeholder="https://apps.apple.com/gb/app/id6850551896"></label>
<label>WhatsApp number (international, no +)<input name="whatsapp" value="<?= e(setting('whatsapp')) ?>"></label>
<label class="check"><input type="checkbox" name="vat_registered" value="1" <?= setting('vat_registered', '0') === '1' ? 'checked' : '' ?>> Hosts365 is VAT-registered. Leave unticked if not: customer prices stay the same either way; this only changes the profit and affiliate commission sums (20% VAT taken off the sale when ticked) and friends-and-family break-even prices</label>
<label class="check"><input type="checkbox" name="hide_paypal" value="1" <?= setting('hide_paypal', '0') === '1' ? 'checked' : '' ?>> Hide the PayPal badge (only if PayPal is switched off in Stripe)</label>
<label class="check"><input type="checkbox" name="hide_klarna" value="1" <?= setting('hide_klarna', '0') === '1' ? 'checked' : '' ?>> Hide the Klarna badge (only if Klarna is switched off in Stripe)</label>
<label class="check"><input type="checkbox" name="demo_mode" value="1" <?= setting('demo_mode', '1') === '1' ? 'checked' : '' ?>> Preview mode (no real eSIMs ordered)</label>
<label>New admin password (optional)<input name="new_password" type="password" autocomplete="new-password" minlength="12"></label>
<p class="small muted">Background job last ran: <?= e(setting('last_cron', 'never')) ?> (cPanel cron every 5 minutes: <code>/opt/cpanel/ea-php83/root/usr/bin/php /home/roam365co/roam365_app/app/cron.php</code>)</p></div>
<p><button class="btn" name="action" value="save">Save</button> <button class="btn btn-ghost" name="action" value="test">Save and test connections</button></p>
</form>

<div class="card" style="margin-top:1.5rem">
  <h2 class="h3">Backups</h2>
  <p class="small">The database (orders, affiliates, codes and settings) is backed up automatically every day and kept for 30 days on the server. Last backup: <strong><?= e(setting('last_backup', '') ?: 'not yet') ?></strong>.</p>
  <p class="small muted">The file includes your API keys, so store downloads somewhere private.</p>
  <a class="btn btn-sm btn-ghost" href="/admin/backup">Download latest backup</a>
</div>
