<?php
declare(strict_types=1);

function order_create(array $plan, float $price, string $email, int $days = 0, ?string $promo = null): array
{
    $pdo = db();
    $token = random_token(16);
    $st = $pdo->prepare('INSERT INTO orders(token, ref, status, email, package_code, plan_name, location_slug, amount_pence, cost_usd, period_days, created_at, updated_at)
        VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
    $tmpRef = 'TMP-' . $token;
    $loc = location_get($plan['location_slug']);
    $planName = $days > 0
        ? preg_replace('/\s*\(.*\)$/', '', (string) ($loc['name'] ?? '')) . ' Unlimited · ' . $days . ' days'
        : ($loc['name'] ?? '') . ' ' . gb_label((float) $plan['gb']) . ' · ' . (int) $plan['days'] . ' days';
    $st->execute([$token, $tmpRef, 'pending_payment', $email, $plan['package_code'], trim($planName), $plan['location_slug'],
        (int) round($price * 100), (float) $plan['cost_usd'] * max(1, $days), $days ?: null, now(), now()]);
    $id = (int) $pdo->lastInsertId();
    if ($promo !== null) {
        $pdo->prepare('UPDATE orders SET promo_code = ? WHERE id = ?')->execute([$promo, $id]);
    } elseif ($aff = aff_for_order($email)) {
        $pdo->prepare('UPDATE orders SET affiliate_id = ? WHERE id = ?')->execute([$aff, $id]);
    }
    $ref = 'R365-' . str_pad((string) (1000 + $id), 6, '0', STR_PAD_LEFT);
    $pdo->prepare('UPDATE orders SET ref = ? WHERE id = ?')->execute([$ref, $id]);
    log_event($id, 'created', "Checkout started for $planName at " . money($price));
    return order_by('id', (string) $id);
}

function order_by(string $field, string $value): ?array
{
    if (!in_array($field, ['id', 'token', 'ref', 'stripe_session', 'esim_order_no'], true)) {
        return null;
    }
    $st = db()->prepare("SELECT * FROM orders WHERE $field = ?");
    $st->execute([$value]);
    return $st->fetch() ?: null;
}

function order_update(int $id, array $fields): void
{
    $fields['updated_at'] = now();
    $set = implode(', ', array_map(fn ($k) => "$k = ?", array_keys($fields)));
    $st = db()->prepare("UPDATE orders SET $set WHERE id = ?");
    $st->execute([...array_values($fields), $id]);
}

/** Called from the Stripe webhook when payment succeeds. Idempotent. */
function order_mark_paid(array $order, array $session, bool $wait = true): void
{
    // Atomic: only one request (webhook, page check or cron) may move an order to paid.
    $st = db()->prepare("UPDATE orders SET status = 'paid', updated_at = ? WHERE id = ? AND status = 'pending_payment'");
    $st->execute([now(), $order['id']]);
    if ($st->rowCount() !== 1) {
        return;
    }
    order_update((int) $order['id'], [
        'email' => $session['customer_details']['email'] ?? $order['email'],
        'name' => $session['customer_details']['name'] ?? null,
        'stripe_session' => $session['id'] ?? $order['stripe_session'],
        'stripe_payment_intent' => $session['payment_intent'] ?? $order['stripe_payment_intent'],
    ]);
    if (!empty($order['promo_code'])) {
        db()->prepare('UPDATE promo_codes SET uses = uses + 1 WHERE code = ?')->execute([$order['promo_code']]);
    }
    log_event((int) $order['id'], 'paid', 'Payment received ' . money($order['amount_pence'] / 100));
    order_fulfil(order_by('id', (string) $order['id']), $wait);
}

/** Place the eSIM order with the supplier (once). */
function order_fulfil(array $order, bool $wait = true): void
{
    if (!in_array($order['status'], ['paid', 'failed'], true) || $order['esim_order_no']) {
        if ($order['status'] === 'ordering') {
            order_poll($order);
        }
        return;
    }
    $id = (int) $order['id'];
    $claim = db()->prepare("UPDATE orders SET status = 'ordering', attempts = attempts + 1, updated_at = ? WHERE id = ? AND status IN ('paid','failed') AND esim_order_no IS NULL");
    $claim->execute([now(), $id]);
    if ($claim->rowCount() !== 1) {
        return; // another request is already placing this order
    }

    if (demo_mode()) {
        order_update($id, ['esim_order_no' => 'DEMO' . $id]);
        log_event($id, 'esim_order', 'Demo mode: no real eSIM ordered.');
        order_poll(order_by('id', (string) $id));
        return;
    }
    $plan = plan_get($order['package_code']);
    $days = (int) ($order['period_days'] ?? 0);
    $unitCost = $plan ? (float) $plan['cost_usd'] : (float) $order['cost_usd'] / max(1, $days);
    $units = (int) round($unitCost * 10000);
    $res = esim_order($order['ref'], $order['package_code'], $units, $days);
    if (!esim_ok($res)) {
        order_update($id, ['status' => 'failed', 'last_error' => esim_err($res)]);
        log_event($id, 'esim_error', esim_err($res));
        mail_admin_alert($order, 'eSIM order failed: ' . esim_err($res));
        return;
    }
    $orderNo = (string) ($res['obj']['orderNo'] ?? '');
    order_update($id, ['esim_order_no' => $orderNo, 'last_error' => null]);
    log_event($id, 'esim_order', "Supplier order $orderNo placed");
    if (!$wait) {
        return; // the customer's page keeps asking every couple of seconds
    }
    // Profiles are usually ready within seconds; poll a few times, then cron/webhook finishes the job.
    for ($i = 0; $i < 4; $i++) {
        sleep($i === 0 ? 2 : 3);
        $o = order_by('id', (string) $id);
        if (order_poll($o)) {
            return;
        }
    }
}

/** Ask the supplier for the eSIM details. Returns true when the order is ready. */
function order_poll(array $order): bool
{
    if ($order['status'] === 'ready') {
        return true;
    }
    if (!$order['esim_order_no']) {
        return false;
    }
    $id = (int) $order['id'];
    if (demo_mode()) {
        order_update($id, [
            'status' => 'ready',
            'iccid' => '8944' . str_pad((string) $id, 15, '0', STR_PAD_LEFT),
            'activation_code' => 'LPA:1$demo.roam365.co.uk$DEMO-' . strtoupper(substr($order['token'], 0, 12)),
            'qr_url' => '',
            'short_url' => '',
            'esim_status' => 'GOT_RESOURCE',
        ]);
    } else {
        $res = esim_query_order($order['esim_order_no']);
        if (!esim_ok($res)) {
            order_update($id, ['last_error' => esim_err($res)]);
            return false;
        }
        $e = $res['obj']['esimList'][0] ?? null;
        if (!$e || empty($e['ac'])) {
            return false;
        }
        order_update($id, [
            'status' => 'ready',
            'iccid' => $e['iccid'] ?? null,
            'esim_tran_no' => $e['esimTranNo'] ?? null,
            'activation_code' => $e['ac'] ?? null,
            'qr_url' => $e['qrCodeUrl'] ?? null,
            'short_url' => $e['shortUrl'] ?? null,
            'esim_status' => $e['esimStatus'] ?? null,
            'last_error' => null,
        ]);
    }
    log_event($id, 'ready', 'eSIM ready');
    $o = order_by('id', (string) $id);
    // Atomic claim so two simultaneous checks can't both send the email.
    $claim = db()->prepare('UPDATE orders SET emailed_at = ? WHERE id = ? AND emailed_at IS NULL');
    $claim->execute([now(), $id]);
    if ($claim->rowCount() === 1 && !mail_esim_ready($o)) {
        db()->prepare('UPDATE orders SET emailed_at = NULL WHERE id = ?')->execute([$id]);
    }
    return true;
}

/** Cron: finish orders that are paid but not yet ready. */
/** Ask Stripe directly whether a checkout was paid (backup for a missed or slow webhook). */
function order_check_stripe(array $order): array
{
    if ($order['status'] === 'pending_payment' && empty($order['stripe_session']) && !empty($order['stripe_payment_intent'])) {
        // Paid in the app's payment sheet: ask Stripe about the PaymentIntent.
        $pi = stripe_call('GET', '/payment_intents/' . rawurlencode((string) $order['stripe_payment_intent']));
        if (($pi['status'] ?? '') === 'succeeded' && ($pi['metadata']['order_token'] ?? '') === $order['token']) {
            log_event((int) $order['id'], 'stripe_check', 'App payment confirmed with Stripe');
            order_mark_paid($order, ['id' => null, 'payment_intent' => $pi['id'], 'customer_details' => ['email' => $order['email']]], false);
            return order_by('id', (string) $order['id']);
        }
        return $order;
    }
    if ($order['status'] !== 'pending_payment' || empty($order['stripe_session'])) {
        return $order;
    }
    $s = stripe_call('GET', '/checkout/sessions/' . rawurlencode((string) $order['stripe_session']));
    if (($s['payment_status'] ?? '') === 'paid' && ($s['metadata']['order_token'] ?? $s['client_reference_id'] ?? '') === $order['token']) {
        log_event((int) $order['id'], 'stripe_check', 'Payment confirmed directly with Stripe');
        order_mark_paid($order, $s, false);
        return order_by('id', (string) $order['id']);
    }
    return $order;
}

function orders_retry_pending(): int
{
    $n = 0;
    foreach (db()->query("SELECT * FROM orders WHERE status = 'pending_payment' AND (stripe_session IS NOT NULL OR stripe_payment_intent IS NOT NULL) AND created_at > datetime('now','-2 days')")->fetchAll() as $o) {
        order_check_stripe($o);
    }
    $rows = db()->query("SELECT * FROM orders WHERE status IN ('paid','ordering') AND created_at > datetime('now','-2 days')")->fetchAll();
    foreach ($rows as $o) {
        $o['status'] === 'paid' ? order_fulfil($o) : order_poll($o);
        $n++;
    }
    // Alert once about orders stuck for more than 15 minutes.
    $stuck = db()->query("SELECT * FROM orders WHERE status IN ('paid','ordering','failed') AND updated_at < datetime('now','localtime','-15 minutes') AND alerted_at IS NULL")->fetchAll();
    foreach ($stuck as $o) {
        mail_admin_alert($o, 'Order has not completed after 15 minutes. Last error: ' . ($o['last_error'] ?: 'none'));
    }
    return $n;
}

function order_status_label(string $s): string
{
    return [
        'pending_payment' => 'Awaiting payment',
        'paid' => 'Paid – preparing your eSIM',
        'ordering' => 'Preparing your eSIM',
        'ready' => 'Ready to install',
        'failed' => 'Needs attention',
        'refunded' => 'Refunded',
        'cancelled' => 'Cancelled',
    ][$s] ?? $s;
}

/**
 * Start a checkout (website or app). Returns ['url'=>Stripe URL,'order'=>...], ['redirect'=>local URL,'order'=>...] (demo)
 * or ['error'=>'invalid'|'not_found'|'closed'|'payment'].
 */
function checkout_start(?array $plan, int $days, string $email, bool $compatible, ?array $promo, bool $app = false, bool $native = false): array
{
    if (!$plan || $plan['hidden'] || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$compatible) {
        return ['error' => 'invalid'];
    }
    if ((int) $plan['daily'] !== ($days > 0 ? 1 : 0)) {
        return ['error' => 'invalid'];
    }
    $price = $days > 0 ? unlimited_price($plan, $days) : plan_price($plan);
    if ($price === null) {
        return ['error' => 'not_found'];
    }
    $fx = (float) setting('usd_to_gbp', '0.80');
    $price = promo_price($price, (float) $plan['cost_usd'] * max(1, $days) * $fx, $promo);
    if (demo_mode() && preg_match('/^(sk|rk)_live_/', (string) setting('stripe_secret_key', ''))) {
        return ['error' => 'closed']; // never take real money while real eSIMs are switched off
    }
    $order = order_create($plan, $price, $email, $days, $promo['code'] ?? null);
    if (demo_mode() && setting('stripe_secret_key', '') === '') {
        order_mark_paid($order, ['id' => 'demo', 'customer_details' => ['email' => $email]]);
        return ['redirect' => $app ? base_url('app/return?to=' . rawurlencode('order/' . $order['token'])) : '/order/' . $order['token'] . '?paid=1', 'order' => $order];
    }
    if ($native) {
        $pi = stripe_payment_intent((int) $order['amount_pence'], $email, 'Roam365 ' . $order['ref'] . ' – ' . $order['plan_name'],
            ['order_token' => $order['token'], 'order_ref' => $order['ref']]);
        if (empty($pi['client_secret'])) {
            log_event((int) $order['id'], 'stripe_error', $pi['error']['message'] ?? 'PaymentIntent failed');
            return ['error' => 'payment'];
        }
        order_update((int) $order['id'], ['stripe_payment_intent' => $pi['id']]);
        return ['client_secret' => $pi['client_secret'], 'order' => $order];
    }
    $s = stripe_checkout($order, $email, $app);
    if (empty($s['url'])) {
        log_event((int) $order['id'], 'stripe_error', $s['error']['message'] ?? 'Checkout failed');
        return ['error' => 'payment'];
    }
    order_update((int) $order['id'], ['stripe_session' => $s['id']]);
    return ['url' => $s['url'], 'order' => $order];
}
