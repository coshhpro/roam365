<?php
declare(strict_types=1);

/**
 * Customer accounts: sign in with a 6-digit code sent by email (no passwords),
 * see every eSIM bought with that email, install it again, check data left, and top up.
 * Written so the same functions can back a JSON API for the iPhone app later.
 */

const TOPUP_MAX = 9;                 // eSIM Access allows 9 top-ups per eSIM
const LOGIN_CODE_MINUTES = 15;

/** Small file cache in storage/cache (shared by the website and the app API). */
function cache_get(string $key, int $maxAge)
{
    $f = STORAGE_DIR . '/cache/' . preg_replace('/[^a-z0-9_]/i', '', $key) . '.json';
    if (is_file($f) && filemtime($f) > time() - $maxAge) {
        return json_decode((string) file_get_contents($f), true);
    }
    return null;
}

function cache_set(string $key, $value): void
{
    $dir = STORAGE_DIR . '/cache';
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }
    file_put_contents($dir . '/' . preg_replace('/[^a-z0-9_]/i', '', $key) . '.json', json_encode($value), LOCK_EX);
}

function cache_forget(string $key): void
{
    @unlink(STORAGE_DIR . '/cache/' . preg_replace('/[^a-z0-9_]/i', '', $key) . '.json');
}

function app_secret(): string
{
    $s = (string) setting('app_secret', '');
    if ($s === '') {
        $s = random_token(32);
        setting_set('app_secret', $s);
    }
    return $s;
}

function login_code_hash(string $email, string $code): string
{
    return hash_hmac('sha256', strtolower(trim($email)) . '|' . $code, app_secret());
}

/** Returns null on success, or a message for the customer. */
function account_send_code(string $email): ?string
{
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'Please enter a valid email address.';
    }
    $pdo = db();
    $pdo->prepare('DELETE FROM login_codes WHERE created_at < ?')->execute([time() - 86400]);
    $perEmail = $pdo->prepare('SELECT COUNT(*) FROM login_codes WHERE email = ? AND created_at > ?');
    $perEmail->execute([$email, time() - 3600]);
    $perIp = $pdo->prepare('SELECT COUNT(*) FROM login_codes WHERE ip = ? AND created_at > ?');
    $perIp->execute([client_ip(), time() - 3600]);
    if ($perEmail->fetchColumn() >= 5 || $perIp->fetchColumn() >= 20) {
        return 'Too many codes requested. Please wait a while and try again.';
    }
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $pdo->prepare('INSERT INTO login_codes(email, code_hash, ip, expires_at, created_at) VALUES(?,?,?,?,?)')
        ->execute([$email, login_code_hash($email, $code), client_ip(), time() + LOGIN_CODE_MINUTES * 60, time()]);
    $body = '<p style="line-height:1.6;margin:0 0 12px">Here\'s your code to sign in to Roam365:</p>'
        . '<p style="font-size:32px;font-weight:bold;letter-spacing:6px;margin:12px 0;font-family:monospace">' . $code . '</p>'
        . '<p style="line-height:1.6;color:#64748B;margin:12px 0 0">It works for ' . LOGIN_CODE_MINUTES . ' minutes. If you didn\'t ask for it, you can ignore this email.</p>';
    // Same reply whether or not the email has orders, so the form can't be used to find customers.
    mail_send($email, $code . ' is your Roam365 sign-in code', mail_layout('Your sign-in code', $body));
    return null;
}

/** Returns null on success (and signs the customer in on the website), or a message. */
function account_verify_code(string $email, string $code): ?string
{
    $err = account_check_code($email, $code);
    if ($err) {
        return $err;
    }
    session_regenerate_id(true);
    $_SESSION['customer'] = strtolower(trim($email));
    $_SESSION['customer_at'] = time();
    return null;
}

/** Checks a code (used by the website and the app). Returns null if it's right, or a message. */
function account_check_code(string $email, string $code): ?string
{
    $email = strtolower(trim($email));
    $code = preg_replace('/\D/', '', $code);
    $st = db()->prepare('SELECT * FROM login_codes WHERE email = ? AND used = 0 AND expires_at > ? ORDER BY id DESC LIMIT 1');
    $st->execute([$email, time()]);
    $row = $st->fetch();
    if (!$row || $row['attempts'] >= 5) {
        return 'That code has expired. Please ask for a new one.';
    }
    if (strlen($code) !== 6 || !hash_equals($row['code_hash'], login_code_hash($email, $code))) {
        db()->prepare('UPDATE login_codes SET attempts = attempts + 1 WHERE id = ?')->execute([$row['id']]);
        return 'That code isn\'t right. Please check the email and try again.';
    }
    db()->prepare('UPDATE login_codes SET used = 1 WHERE email = ?')->execute([$email]);
    db()->prepare('INSERT INTO customers(email, created_at, last_login_at) VALUES(?,?,?) ON CONFLICT(email) DO UPDATE SET last_login_at = excluded.last_login_at')
        ->execute([$email, now(), now()]);
    return null;
}

/** The signed-in customer's email, or null. Sessions last 30 days of activity. */
function account_email(): ?string
{
    $e = $_SESSION['customer'] ?? null;
    if (!$e || ($_SESSION['customer_at'] ?? 0) < time() - 30 * 86400) {
        return null;
    }
    $_SESSION['customer_at'] = time();
    return $e;
}

function account_sign_out(): void
{
    unset($_SESSION['customer'], $_SESSION['customer_at']);
    session_regenerate_id(true);
}

/** Every eSIM order for this email, newest first (unpaid checkouts left out). */
function account_orders(string $email): array
{
    $st = db()->prepare("SELECT * FROM orders WHERE email = ? COLLATE NOCASE AND status NOT IN ('pending_payment','cancelled') ORDER BY id DESC");
    $st->execute([$email]);
    return $st->fetchAll();
}

function account_order(string $email, string $token): ?array
{
    $o = order_by('token', $token);
    return $o && strcasecmp((string) $o['email'], $email) === 0 && $o['status'] !== 'pending_payment' ? $o : null;
}

/** Apple's one-tap install link (iOS 17.4+). Falls back to the supplier's link. */
function esim_ios_install_url(array $o): string
{
    if (!empty($o['activation_code']) && str_starts_with((string) $o['activation_code'], 'LPA:')) {
        return 'https://esimsetup.apple.com/esim_qrcode_provisioning?carddata=' . rawurlencode((string) $o['activation_code']);
    }
    return (string) ($o['short_url'] ?? '');
}

/**
 * Live details from eSIM Access: status, data used and left, expiry. Cached for 5 minutes.
 * Returns ['status','label','used','total','left','expires','active','expired'] or null.
 */
function esim_live(array $o): ?array
{
    if ($o['status'] !== 'ready' || empty($o['iccid'])) {
        return null;
    }
    static $mem = [];
    $key = 'esim_live_' . $o['id'];
    if (isset($mem[$key])) {
        return $mem[$key];
    }
    if (($c = cache_get($key, 300)) !== null) {
        return $mem[$key] = $c;
    }
    if (demo_mode()) {
        $e = ['esimStatus' => $o['esim_status'] ?: 'GOT_RESOURCE', 'totalVolume' => (int) (1073741824 * 3), 'orderUsage' => 0, 'expiredTime' => ''];
    } else {
        $res = esim_call('/esim/query', ['orderNo' => '', 'iccid' => (string) $o['iccid'], 'pager' => ['pageNum' => 1, 'pageSize' => 5]]);
        $e = esim_ok($res) ? ($res['obj']['esimList'][0] ?? null) : null;
        if (!$e) {
            return $mem[$key] = null;
        }
        if (($e['esimStatus'] ?? '') !== '' && $e['esimStatus'] !== $o['esim_status']) {
            order_update((int) $o['id'], ['esim_status' => (string) $e['esimStatus']]);
        }
    }
    $st = strtoupper((string) ($e['esimStatus'] ?? ''));
    $total = (float) ($e['totalVolume'] ?? 0);
    $used = (float) ($e['orderUsage'] ?? 0);
    $exp = (string) ($e['expiredTime'] ?? '');
    $expTs = $exp !== '' ? strtotime($exp) : false;
    $expired = in_array($st, ['USED_EXPIRED', 'UNUSED_EXPIRED', 'CANCEL', 'REVOKED'], true) || ($expTs && $expTs < time());
    $d = [
        'status' => $st,
        'label' => esim_status_label($st, $expired),
        'used' => $used, 'total' => $total, 'left' => max(0, $total - $used),
        'expires' => $expTs ? date('j M Y', $expTs) : null,
        'active' => in_array($st, ['IN_USE', 'ENABLED', 'USED_UP'], true),
        'expired' => (bool) $expired,
        'used_up' => $st === 'USED_UP' || ($total > 0 && $used >= $total),
    ];
    cache_set($key, $d);
    return $mem[$key] = $d;
}

function esim_status_label(string $st, bool $expired = false): string
{
    if ($expired) {
        return 'Expired';
    }
    return [
        'GOT_RESOURCE' => 'Ready to install',
        'RELEASED' => 'Ready to install',
        'INSTALLATION' => 'Installed, not used yet',
        'ENABLED' => 'Installed, not used yet',
        'IN_USE' => 'In use',
        'USED_UP' => 'Data used up',
        'SUSPENDED' => 'Suspended',
        'CANCEL' => 'Cancelled',
        'REVOKED' => 'Cancelled',
    ][$st] ?? 'Ready';
}

function bytes_label(float $b): string
{
    return $b >= 1073741824 ? rtrim(rtrim(number_format($b / 1073741824, 2), '0'), '.') . 'GB' : max(0, round($b / 1048576)) . 'MB';
}

/* ---------------- Top-ups ---------------- */

/** Can this eSIM take a top-up at all? Returns null if yes, or the reason it can't. */
function topup_blocker(array $o): ?string
{
    if ($o['status'] !== 'ready' || empty($o['iccid'])) {
        return 'This eSIM isn\'t ready yet.';
    }
    if ((int) ($o['period_days'] ?? 0) > 0) {
        return 'Top-ups for Unlimited plans are coming soon. For now, buy a new Unlimited plan for extra days.';
    }
    $plan = plan_get((string) $o['package_code']);
    if ($plan && !(int) $plan['topup']) {
        return 'This plan can\'t be topped up. You can buy a new eSIM for the same destination instead.';
    }
    $n = db()->prepare("SELECT COUNT(*) FROM topups WHERE order_id = ? AND status IN ('paid','done')");
    $n->execute([$o['id']]);
    if ($n->fetchColumn() >= TOPUP_MAX) {
        return 'This eSIM has had the most top-ups allowed (' . TOPUP_MAX . '). Please buy a new eSIM.';
    }
    $live = esim_live($o);
    if ($live && $live['expired']) {
        return 'This eSIM has expired, so it can\'t be topped up. Please buy a new eSIM.';
    }
    return null;
}

/**
 * Top-up options for an eSIM, priced like our normal plans (same band, same safety margin).
 * Returns a list of ['code','name','gb','days','cost_usd','price'] sorted by size.
 */
function topup_options(array $o): array
{
    $loc = location_get((string) $o['location_slug']);
    if (!$loc) {
        return [];
    }
    if (demo_mode()) {
        $pk = [];
        foreach (location_plans($loc) as $p) {
            $pk[] = ['packageCode' => 'TOPUP_' . $p['package_code'], 'name' => $p['name'], 'volume' => $p['gb'] * 1073741824, 'duration' => $p['days'], 'price' => (int) round($p['cost_usd'] * 10000)];
        }
    } else {
        if (($c = cache_get('topup_opts_' . $o['id'], 600)) !== null) {
            return $c;
        }
        $res = esim_call('/package/list', ['locationCode' => '', 'type' => 'TOPUP', 'slug' => '', 'packageCode' => '', 'iccid' => (string) $o['iccid']]);
        if (!esim_ok($res)) {
            return [];
        }
        $pk = $res['obj']['packageList'] ?? [];
    }
    $best = [];
    foreach ($pk as $p) {
        $gb = round(((float) ($p['volume'] ?? 0)) / 1073741824, 1);
        $days = (int) ($p['duration'] ?? 0);
        if (strtoupper((string) ($p['durationUnit'] ?? 'DAY')) !== 'DAY' || $gb < 1 || $days < 1) {
            continue;
        }
        $cost = ((float) ($p['price'] ?? 0)) / 10000;
        $price = plan_price(['retail_override' => null, 'location_slug' => $loc['slug'], 'gb' => $gb, 'days' => $days, 'cost_usd' => $cost], $loc);
        if ($price === null) {
            continue; // only sizes we sell (1GB/7d, 3GB, 5GB, 10GB, 20GB/30d)
        }
        $k = (int) $gb . '/' . $days;
        if (!isset($best[$k]) || $cost < $best[$k]['cost_usd']) {
            $best[$k] = ['code' => (string) $p['packageCode'], 'name' => gb_label($gb) . ' · ' . $days . ' days', 'gb' => $gb, 'days' => $days, 'cost_usd' => $cost, 'price' => $price];
        }
    }
    usort($best, fn ($a, $b) => [$a['gb'], $a['days']] <=> [$b['gb'], $b['days']]);
    if (!demo_mode()) {
        cache_set('topup_opts_' . $o['id'], $best);
    }
    return $best;
}

function topup_by(string $field, string $value): ?array
{
    if (!in_array($field, ['id', 'token', 'stripe_session'], true)) {
        return null;
    }
    $st = db()->prepare("SELECT * FROM topups WHERE $field = ?");
    $st->execute([$value]);
    return $st->fetch() ?: null;
}

function topup_update(int $id, array $f): void
{
    $f['updated_at'] = now();
    $set = implode(', ', array_map(fn ($k) => "$k = ?", array_keys($f)));
    db()->prepare("UPDATE topups SET $set WHERE id = ?")->execute([...array_values($f), $id]);
}

function topup_create(array $o, array $opt): array
{
    $token = random_token(16);
    db()->prepare('INSERT INTO topups(token, order_id, status, package_code, name, gb, days, amount_pence, cost_usd, created_at, updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$token, $o['id'], 'pending_payment', $opt['code'], $opt['name'], $opt['gb'], $opt['days'], (int) round($opt['price'] * 100), $opt['cost_usd'], now(), now()]);
    $id = (int) db()->lastInsertId();
    topup_update($id, ['ref' => $o['ref'] . '-T' . $id]);
    log_event((int) $o['id'], 'topup_created', 'Top-up checkout started: ' . $opt['name'] . ' at ' . money($opt['price']));
    return topup_by('id', (string) $id);
}

/** Payment confirmed (webhook, page check or cron). Idempotent. */
function topup_mark_paid(array $t, array $session): void
{
    $st = db()->prepare("UPDATE topups SET status = 'paid', updated_at = ? WHERE id = ? AND status = 'pending_payment'");
    $st->execute([now(), $t['id']]);
    if ($st->rowCount() !== 1) {
        return;
    }
    topup_update((int) $t['id'], ['stripe_session' => $session['id'] ?? $t['stripe_session'], 'stripe_payment_intent' => $session['payment_intent'] ?? $t['stripe_payment_intent']]);
    log_event((int) $t['order_id'], 'topup_paid', 'Top-up paid ' . money($t['amount_pence'] / 100) . ' (' . $t['name'] . ')');
    topup_fulfil(topup_by('id', (string) $t['id']));
}

/** Add the data to the eSIM with eSIM Access (once). */
function topup_fulfil(array $t): bool
{
    if (!in_array($t['status'], ['paid', 'failed'], true)) {
        return $t['status'] === 'done';
    }
    $claim = db()->prepare("UPDATE topups SET status = 'applying', updated_at = ? WHERE id = ? AND status IN ('paid','failed')");
    $claim->execute([now(), $t['id']]);
    if ($claim->rowCount() !== 1) {
        return false;
    }
    $o = order_by('id', (string) $t['order_id']);
    if (demo_mode()) {
        $ok = true;
        $err = '';
    } else {
        $res = esim_call('/esim/topup', [
            'esimTranNo' => (string) ($o['esim_tran_no'] ?? ''),
            'iccid' => (string) $o['iccid'],
            'packageCode' => (string) $t['package_code'],
            'transactionId' => (string) $t['ref'],
            'amount' => (int) round((float) $t['cost_usd'] * 10000),
        ]);
        $ok = esim_ok($res);
        $err = $ok ? '' : esim_err($res);
    }
    if (!$ok) {
        topup_update((int) $t['id'], ['status' => 'failed', 'last_error' => $err]);
        log_event((int) $o['id'], 'topup_error', $err);
        mail_admin_alert($o, 'Top-up ' . $t['ref'] . ' (' . $t['name'] . ', ' . money($t['amount_pence'] / 100) . ') was paid but could not be added: ' . $err . '. Retry or refund it in Stripe.');
        return false;
    }
    topup_update((int) $t['id'], ['status' => 'done', 'last_error' => null]);
    cache_forget('esim_live_' . $o['id']);
    cache_forget('topup_opts_' . $o['id']);
    log_event((int) $o['id'], 'topup_done', 'Top-up added: ' . $t['name']);
    $body = '<p style="line-height:1.6;margin:0 0 12px">We\'ve added <strong>' . e($t['name']) . '</strong> to your ' . e($o['plan_name']) . ' eSIM. There\'s nothing to install: it\'s already on the eSIM in your phone.</p>'
        . '<p style="margin:16px 0"><a href="' . e(base_url('account/esim/' . $o['token'])) . '" style="display:inline-block;background:#0EA5A4;color:#fff;text-decoration:none;font-weight:bold;padding:12px 20px;border-radius:10px">See your data balance</a></p>'
        . '<p style="color:#64748B;font-size:13px;margin:16px 0 0">Top-up ' . e($t['ref']) . ' · ' . money($t['amount_pence'] / 100) . ' · ICCID ' . e($o['iccid']) . '</p>';
    mail_send((string) $o['email'], 'Your top-up has been added', mail_layout('Top-up added', $body));
    return true;
}

function topup_check_stripe(array $t): array
{
    if ($t['status'] === 'pending_payment' && empty($t['stripe_session']) && !empty($t['stripe_payment_intent'])) {
        $pi = stripe_call('GET', '/payment_intents/' . rawurlencode((string) $t['stripe_payment_intent']));
        if (($pi['status'] ?? '') === 'succeeded' && ($pi['metadata']['topup_token'] ?? '') === $t['token']) {
            topup_mark_paid($t, ['id' => null, 'payment_intent' => $pi['id']]);
            return topup_by('id', (string) $t['id']);
        }
        return $t;
    }
    if ($t['status'] !== 'pending_payment' || empty($t['stripe_session'])) {
        return $t;
    }
    $s = stripe_call('GET', '/checkout/sessions/' . rawurlencode((string) $t['stripe_session']));
    if (($s['payment_status'] ?? '') === 'paid' && ($s['metadata']['topup_token'] ?? '') === $t['token']) {
        topup_mark_paid($t, $s);
        return topup_by('id', (string) $t['id']);
    }
    return $t;
}

/** Cron: finish paid top-ups that weren't applied. */
function topups_retry_pending(): void
{
    foreach (db()->query("SELECT * FROM topups WHERE status = 'pending_payment' AND (stripe_session IS NOT NULL OR stripe_payment_intent IS NOT NULL) AND created_at > datetime('now','-2 days')")->fetchAll() as $t) {
        topup_check_stripe($t);
    }
    foreach (db()->query("SELECT * FROM topups WHERE status = 'paid'")->fetchAll() as $t) {
        topup_fulfil($t);
    }
    // A request that died mid-call: we don't know if the data was added, so never retry blindly.
    foreach (db()->query("SELECT * FROM topups WHERE status = 'applying' AND updated_at < datetime('now','localtime','-10 minutes')")->fetchAll() as $t) {
        topup_update((int) $t['id'], ['status' => 'failed', 'last_error' => 'Result unknown: check the eSIM in the eSIM Access console before retrying']);
        mail_admin_alert(order_by('id', (string) $t['order_id']), 'Top-up ' . $t['ref'] . ' stopped part-way. Check the eSIM in the eSIM Access console: if the data is not there, retry it in admin; otherwise mark it done.');
    }
}

function account_topups(array $o): array
{
    $st = db()->prepare("SELECT * FROM topups WHERE order_id = ? AND status != 'pending_payment' ORDER BY id DESC");
    $st->execute([$o['id']]);
    return $st->fetchAll();
}
