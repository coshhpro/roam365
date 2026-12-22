<?php
declare(strict_types=1);

/**
 * JSON API for the Roam365 iPhone app: /api/v1/...
 * Customers sign in with the same emailed 6-digit code as the website and get a bearer token.
 * Payments use Stripe Checkout opened in the in-app browser (eSIMs count as a service used
 * outside the app, so Apple in-app purchase isn't used).
 *
 * Expects $path and $method from public/index.php.
 */

header('Content-Type: application/json');
header('Cache-Control: no-store');
// Token auth only (no cookies), so any origin may call it. Lets the app's web preview work too.
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Authorization, Content-Type, X-Roam-Token');
header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$route = substr($path, strlen('/api/v1')) ?: '/';
$body = json_decode((string) file_get_contents('php://input'), true);
$in = is_array($body) ? $body : $_POST;

function api_fail(string $msg, int $code = 400, string $err = 'bad_request'): never
{
    json_out(['error' => $err, 'message' => $msg], $code);
}

/** The signed-in customer's email from "Authorization: Bearer ...", or null. */
function api_email(): ?string
{
    $h = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if ($h === '' && !empty($_SERVER['HTTP_X_ROAM_TOKEN'])) {
        $h = 'Bearer ' . $_SERVER['HTTP_X_ROAM_TOKEN'];
    }
    if (!preg_match('/^Bearer\s+([a-f0-9]{64})$/i', $h, $m)) {
        return null;
    }
    $hash = hash('sha256', strtolower($m[1]));
    $st = db()->prepare('SELECT * FROM api_tokens WHERE token_hash = ?');
    $st->execute([$hash]);
    $t = $st->fetch();
    if (!$t) {
        return null;
    }
    if ($t['last_used_at'] && strtotime((string) $t['last_used_at']) < time() - 180 * 86400) {
        db()->prepare('DELETE FROM api_tokens WHERE id = ?')->execute([$t['id']]);
        return null;
    }
    if (!$t['last_used_at'] || strtotime((string) $t['last_used_at']) < time() - 3600) {
        db()->prepare('UPDATE api_tokens SET last_used_at = ? WHERE id = ?')->execute([now(), $t['id']]);
    }
    return (string) $t['email'];
}

function api_need_email(): string
{
    return api_email() ?? api_fail('Please sign in again.', 401, 'unauthorised');
}

function api_location(array $l, ?float $from = null): array
{
    return ['slug' => $l['slug'], 'name' => $l['name'], 'region' => (bool) $l['is_region'], 'popular' => (bool) $l['popular'],
        'flag' => base_url(ltrim(flag_url($l['flag']), '/')), 'from' => $from];
}

function api_esim(array $o, bool $full = false): array
{
    $live = $o['status'] === 'ready' ? esim_live($o) : null;
    $d = [
        'token' => $o['token'], 'ref' => $o['ref'], 'plan' => $o['plan_name'], 'destination' => $o['location_slug'],
        'flag' => ($l = location_get((string) $o['location_slug'])) ? base_url(ltrim(flag_url($l['flag']), '/')) : null,
        'status' => $o['status'], 'status_label' => $live['label'] ?? order_status_label($o['status']),
        'unlimited' => (int) ($o['period_days'] ?? 0) > 0, 'bought' => date('c', strtotime((string) $o['created_at'])),
        'data' => $live ? ['used_bytes' => $live['used'], 'total_bytes' => $live['total'], 'left_bytes' => $live['left'],
            'left_label' => bytes_label($live['left']), 'total_label' => bytes_label($live['total']), 'expires' => $live['expires'],
            'active' => $live['active'], 'expired' => $live['expired']] : null,
    ];
    if ($full && $o['status'] === 'ready') {
        $d['install'] = ['ios_url' => esim_ios_install_url($o), 'qr_url' => $o['qr_url'] ?: null, 'activation_code' => $o['activation_code'], 'iccid' => $o['iccid']];
        $block = topup_blocker($o);
        $d['topup'] = ['available' => $block === null, 'reason' => $block,
            'options' => $block ? [] : array_map(fn ($x) => ['package' => $x['code'], 'label' => $x['name'], 'gb' => $x['gb'], 'days' => $x['days'], 'price' => $x['price'], 'price_label' => money($x['price'])], topup_options($o)),
            'history' => array_map(fn ($t) => ['ref' => $t['ref'], 'label' => $t['name'], 'price_label' => money($t['amount_pence'] / 100), 'status' => $t['status'], 'date' => date('c', strtotime((string) $t['created_at']))], account_topups($o))];
    }
    return $d;
}

switch (true) {
    case $route === '/config' && $method === 'GET':
        // Lets the app show a message or require an update without a new release.
        json_out(['min_version' => (string) setting('app_min_version', '1.0.0'), 'notice' => (string) setting('app_notice', ''),
            'support_email' => setting('support_email'), 'whatsapp' => setting('whatsapp'), 'demo' => demo_mode(),
            'publishable_key' => setting('stripe_publishable_key'), 'native_pay' => setting('app_native_pay', '1') === '1' && !demo_mode()]);

    case $route === '/auth/code' && $method === 'POST':
        $err = account_send_code((string) ($in['email'] ?? ''));
        $err ? api_fail($err, 429, 'code_not_sent') : json_out(['ok' => true]);

    case $route === '/auth/verify' && $method === 'POST':
        $email = strtolower(trim((string) ($in['email'] ?? '')));
        $err = account_check_code($email, (string) ($in['code'] ?? ''));
        if ($err) {
            api_fail($err, 401, 'bad_code');
        }
        $token = bin2hex(random_bytes(32));
        db()->prepare('INSERT INTO api_tokens(token_hash, email, device, created_at, last_used_at) VALUES(?,?,?,?,?)')
            ->execute([hash('sha256', $token), $email, mb_substr((string) ($in['device'] ?? ''), 0, 80), now(), now()]);
        json_out(['token' => $token, 'email' => $email]);

    case $route === '/auth/logout' && $method === 'POST':
        $h = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (preg_match('/^Bearer\s+([a-f0-9]{64})$/i', $h, $m)) {
            db()->prepare('DELETE FROM api_tokens WHERE token_hash = ?')->execute([hash('sha256', strtolower($m[1]))]);
        }
        json_out(['ok' => true]);

    case $route === '/me' && $method === 'GET':
        json_out(['email' => api_need_email()]);

    case $route === '/me' && $method === 'DELETE':
        // Account deletion (required by the App Store): signs out everywhere and forgets the account.
        // Orders are kept for accounting, as the privacy policy explains.
        $email = api_need_email();
        db()->prepare('DELETE FROM api_tokens WHERE email = ?')->execute([$email]);
        db()->prepare('DELETE FROM customers WHERE email = ?')->execute([$email]);
        db()->prepare('DELETE FROM login_codes WHERE email = ?')->execute([$email]);
        json_out(['ok' => true]);

    case $route === '/esims' && $method === 'GET':
        $email = api_need_email();
        json_out(['esims' => array_map(fn ($o) => api_esim($o), account_orders($email))]);

    case (bool) preg_match('#^/esims/([a-f0-9]{32})$#', $route, $m) && $method === 'GET':
        $o = account_order(api_need_email(), $m[1]) ?? api_fail('Not found', 404, 'not_found');
        json_out(['esim' => api_esim($o, true)]);

    case (bool) preg_match('#^/esims/([a-f0-9]{32})/topup$#', $route, $m) && $method === 'POST':
        $o = account_order(api_need_email(), $m[1]) ?? api_fail('Not found', 404, 'not_found');
        if ($block = topup_blocker($o)) {
            api_fail($block, 409, 'topup_unavailable');
        }
        $opt = null;
        foreach (topup_options($o) as $x) {
            if ($x['code'] === (string) ($in['package'] ?? '')) {
                $opt = $x;
            }
        }
        $opt ?? api_fail('That top-up isn\'t available any more. Please choose another.', 409, 'topup_unavailable');
        if (demo_mode() && preg_match('/^(sk|rk)_live_/', (string) setting('stripe_secret_key', ''))) {
            api_fail('Top-ups aren\'t available just yet.', 503, 'closed');
        }
        $t = topup_create($o, $opt);
        if (demo_mode() && setting('stripe_secret_key', '') === '') {
            topup_mark_paid($t, ['id' => 'demo']);
            json_out(['topup' => $t['token'], 'checkout_url' => base_url('app/return?to=' . rawurlencode('topup/' . $t['token']))]);
        }
        if (!empty($in['native'])) {
            $pi = stripe_payment_intent((int) $t['amount_pence'], (string) $o['email'], 'Roam365 ' . $t['ref'] . ' – top-up ' . $t['name'],
                ['topup_token' => $t['token'], 'order_ref' => (string) $t['ref']]);
            if (empty($pi['client_secret'])) {
                api_fail('Payment isn\'t available right now. Please try again in a few minutes.', 503, 'payment');
            }
            topup_update((int) $t['id'], ['stripe_payment_intent' => $pi['id']]);
            json_out(['topup' => $t['token'], 'client_secret' => $pi['client_secret'], 'amount_label' => money($t['amount_pence'] / 100),
                'publishable_key' => setting('stripe_publishable_key'), 'email' => $o['email']]);
        }
        $s = stripe_checkout_topup($t, $o, true);
        if (empty($s['url'])) {
            api_fail('Payment isn\'t available right now. Please try again in a few minutes.', 503, 'payment');
        }
        topup_update((int) $t['id'], ['stripe_session' => $s['id']]);
        json_out(['topup' => $t['token'], 'checkout_url' => $s['url']]);

    case (bool) preg_match('#^/topups/([a-f0-9]{32})$#', $route, $m) && $method === 'GET':
        $email = api_need_email();
        $t = topup_by('token', $m[1]);
        $o = $t ? account_order($email, (string) (order_by('id', (string) $t['order_id'])['token'] ?? '')) : null;
        if (!$t || !$o) {
            api_fail('Not found', 404, 'not_found');
        }
        ignore_user_abort(true);
        $t = topup_check_stripe($t);
        if ($t['status'] === 'paid') {
            topup_fulfil($t);
            $t = topup_by('id', (string) $t['id']);
        }
        json_out(['status' => $t['status'], 'label' => $t['name'], 'esim' => $o['token']]);

    case $route === '/destinations' && $method === 'GET':
        // One query for every "from" price instead of one per destination.
        $from = [];
        $locs = [];
        foreach (locations_all() as $l) {
            $locs[$l['slug']] = $l;
        }
        foreach (db()->query('SELECT * FROM plans WHERE hidden = 0 AND daily = 0')->fetchAll() as $p) {
            if (isset($locs[$p['location_slug']]) && ($pr = plan_price($p, $locs[$p['location_slug']])) !== null) {
                $from[$p['location_slug']] = min($from[$p['location_slug']] ?? INF, $pr);
            }
        }
        $out = [];
        foreach ($locs as $slug => $l) {
            if (isset($from[$slug])) {
                $out[] = api_location($l, $from[$slug]);
            }
        }
        $aliases = [];
        foreach (SEARCH_ALIASES as $k => $v) {
            $aliases[$v][] = $k;
        }
        json_out(['destinations' => $out, 'aliases' => $aliases]);

    case (bool) preg_match('#^/destinations/([a-z0-9-]+)$#', $route, $m) && $method === 'GET':
        $l = location_get($m[1]);
        if (!$l || $l['hidden']) {
            api_fail('Not found', 404, 'not_found');
        }
        $plans = location_plans($l);
        $promo = isset($_GET['code']) ? promo_get((string) $_GET['code']) : null;
        $fx = (float) setting('usd_to_gbp', '0.80');
        $unl = location_unlimited($l);
        json_out([
            'destination' => api_location($l, $plans ? min(array_column($plans, 'price')) : null),
            'code' => $promo ? ['code' => $promo['code'], 'valid' => true] : (isset($_GET['code']) && $_GET['code'] !== '' ? ['code' => (string) $_GET['code'], 'valid' => false] : null),
            'plans' => array_map(fn ($p) => ['plan' => $p['package_code'] . ':0', 'label' => gb_label((float) $p['gb']) . ' · ' . (int) $p['days'] . ' days', 'gb' => (float) $p['gb'], 'days' => (int) $p['days'],
                'price' => $p['price'], 'price_label' => money($p['price']), 'pay' => promo_price($p['price'], (float) $p['cost_usd'] * $fx, $promo), 'pay_label' => money(promo_price($p['price'], (float) $p['cost_usd'] * $fx, $promo)),
                'topup' => (bool) $p['topup'], 'speed' => $p['speed'], 'networks' => $p['networks']], $plans),
            'unlimited' => $unl ? array_map(fn ($d, $pr) => ['plan' => $unl['plan']['package_code'] . ':' . $d, 'label' => 'Unlimited · ' . $d . ' days', 'days' => $d,
                'price' => $pr, 'price_label' => money($pr), 'pay' => promo_price($pr, (float) $unl['plan']['cost_usd'] * $d * $fx, $promo), 'pay_label' => money(promo_price($pr, (float) $unl['plan']['cost_usd'] * $d * $fx, $promo))],
                array_keys($unl['options']), $unl['options']) : [],
            'unlimited_note' => $unl ? 'Unlimited: 2GB a day at full speed, then up to 1 Mbps. Resets every 24 hours.' : null,
        ]);

    case $route === '/checkout' && $method === 'POST':
        [$code, $days] = array_pad(explode(':', (string) ($in['plan'] ?? ''), 2), 2, '0');
        $email = trim((string) ($in['email'] ?? '')) ?: (api_email() ?? '');
        $promo = !empty($in['code']) ? promo_get((string) $in['code']) : null;
        $native = !empty($in['native']) && !demo_mode();
        $r = checkout_start(plan_get($code), (int) $days, $email, !empty($in['compatible']), $promo, true, $native);
        if (isset($r['error'])) {
            $msgs = ['invalid' => 'Please check your email address and confirm your phone supports eSIM.', 'not_found' => 'That plan isn\'t available any more.',
                'closed' => 'Roam365 isn\'t taking orders just yet.', 'payment' => 'Payment isn\'t available right now. Please try again in a few minutes.'];
            api_fail($msgs[$r['error']] ?? 'Something went wrong.', $r['error'] === 'invalid' ? 422 : 503, $r['error']);
        }
        if (isset($r['client_secret'])) {
            json_out(['order' => $r['order']['token'], 'client_secret' => $r['client_secret'], 'amount_label' => money($r['order']['amount_pence'] / 100),
                'publishable_key' => setting('stripe_publishable_key'), 'email' => $email]);
        }
        json_out(['order' => $r['order']['token'], 'checkout_url' => $r['url'] ?? $r['redirect']]);

    case (bool) preg_match('#^/orders/([a-f0-9]{32})$#', $route, $m) && $method === 'GET':
        // The order token is the secret (same as the website's order page).
        $o = order_by('token', $m[1]) ?? api_fail('Not found', 404, 'not_found');
        ignore_user_abort(true);
        if ($o['status'] === 'pending_payment') {
            $o = order_check_stripe($o);
        } elseif ($o['status'] === 'paid') {
            order_fulfil($o, false);
            $o = order_by('id', (string) $o['id']);
        } elseif ($o['status'] === 'ordering') {
            order_poll($o);
            $o = order_by('id', (string) $o['id']);
        }
        $d = api_esim($o);
        if ($o['status'] === 'ready') {
            $d['install'] = ['ios_url' => esim_ios_install_url($o), 'qr_url' => $o['qr_url'] ?: null, 'activation_code' => $o['activation_code'], 'iccid' => $o['iccid']];
        }
        $d['email'] = $o['email'];
        json_out(['order' => $d]);

    default:
        api_fail('Not found', 404, 'not_found');
}
