<?php
declare(strict_types=1);

/**
 * Affiliate programme.
 * Tier is set by the number of qualifying sales in a calendar month and applies to every sale that month.
 * Commission is a % of the net sale (excluding VAT, if registered), capped at half of our gross profit on that order
 * so low-margin plans never cost us money.
 */
const AFF_TIERS = [
    ['key' => 'explorer', 'name' => 'Explorer', 'min' => 0, 'rate' => 10, 'perk' => 'Your own link and live dashboard'],
    ['key' => 'voyager', 'name' => 'Voyager', 'min' => 10, 'rate' => 15, 'perk' => 'Ready-made social posts and banners'],
    ['key' => 'globetrotter', 'name' => 'Globetrotter', 'min' => 30, 'rate' => 20, 'perk' => 'A discount code for your audience'],
    ['key' => 'ambassador', 'name' => 'Ambassador', 'min' => 100, 'rate' => 25, 'perk' => 'Your own landing page and a direct line to us'],
];
const AFF_COOKIE_DAYS = 30;
const AFF_HOLD_DAYS = 30;      // commission becomes payable after this (refund window)
const AFF_MIN_PAYOUT = 20.00;  // £

function aff_tier_for(int $sales): array
{
    $t = AFF_TIERS[0];
    foreach (AFF_TIERS as $tier) {
        if ($sales >= $tier['min']) {
            $t = $tier;
        }
    }
    return $t;
}

function aff_next_tier(int $sales): ?array
{
    foreach (AFF_TIERS as $tier) {
        if ($sales < $tier['min']) {
            return $tier;
        }
    }
    return null;
}

function aff_get(string $field, string $value): ?array
{
    if (!in_array($field, ['id', 'code', 'token', 'email'], true)) {
        return null;
    }
    $st = db()->prepare("SELECT * FROM affiliates WHERE $field = ? COLLATE NOCASE");
    $st->execute([$value]);
    return $st->fetch() ?: null;
}

/** Called on every public page: remember ?ref=CODE for 30 days and count the click. */
function aff_track(): void
{
    $code = strtolower(trim((string) ($_GET['ref'] ?? '')));
    if ($code === '' || !preg_match('/^[a-z0-9-]{3,30}$/', $code)) {
        return;
    }
    $a = aff_get('code', $code);
    if (!$a || $a['status'] !== 'active') {
        return;
    }
    setcookie('r365_ref', $a['code'], ['expires' => time() + AFF_COOKIE_DAYS * 86400, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Lax']);
    $_COOKIE['r365_ref'] = $a['code'];
    $bot = preg_match('/bot|crawl|spider|preview|facebookexternalhit|slurp/i', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if (!$bot) {
        db()->prepare('INSERT INTO aff_clicks(affiliate_id, day, clicks) VALUES(?,?,1) ON CONFLICT(affiliate_id, day) DO UPDATE SET clicks = clicks + 1')
            ->execute([$a['id'], date('Y-m-d')]);
    }
}

/** Affiliate id for a new order, from the referral cookie (no self-referrals). */
function aff_for_order(string $email): ?int
{
    $code = (string) ($_COOKIE['r365_ref'] ?? '');
    if ($code === '') {
        return null;
    }
    $a = aff_get('code', $code);
    if (!$a || $a['status'] !== 'active' || strcasecmp($a['email'], $email) === 0) {
        return null;
    }
    return (int) $a['id'];
}

/** Gross profit (£, ex VAT, after wholesale and Stripe fee) of an order. */
function aff_order_profit(array $o): float
{
    $sale = $o['amount_pence'] / 100;
    $net = $sale / vat_divisor();
    $cost = (float) $o['cost_usd'] * (float) setting('usd_to_gbp', '0.80');
    $fee = $sale * 0.015 + 0.20;
    return $net - $cost - $fee;
}

/**
 * Full statement for an affiliate: months with sales, tier, commission per order.
 * Returns ['months' => [...], 'earned' => £, 'payable' => £, 'pending' => £, 'paid' => £, 'owed' => £].
 */
function aff_statement(array $a): array
{
    $st = db()->prepare("SELECT id, ref, plan_name, amount_pence, cost_usd, status, created_at FROM orders
        WHERE affiliate_id = ? AND status IN ('paid','ordering','ready','failed') ORDER BY created_at");
    $st->execute([$a['id']]);
    $byMonth = [];
    foreach ($st->fetchAll() as $o) {
        $byMonth[substr($o['created_at'], 0, 7)][] = $o;
    }
    $months = [];
    $earned = $payable = 0.0;
    $holdCut = date('Y-m-d H:i:s', time() - AFF_HOLD_DAYS * 86400);
    foreach ($byMonth as $m => $orders) {
        $tier = aff_tier_for(count($orders));
        $total = 0.0;
        foreach ($orders as &$o) {
            $byRate = round(($o['amount_pence'] / 100 / vat_divisor()) * $tier['rate'] / 100, 2);
            $cap = max(0, round(aff_order_profit($o) / 2, 2));
            $o['commission'] = min($byRate, $cap);
            $o['payable'] = $o['created_at'] <= $holdCut;
            $total += $o['commission'];
            if ($o['payable']) {
                $payable += $o['commission'];
            }
        }
        unset($o);
        $earned += $total;
        $months[$m] = ['tier' => $tier, 'orders' => $orders, 'sales' => count($orders), 'commission' => $total,
            'value' => array_sum(array_column($orders, 'amount_pence')) / 100];
    }
    krsort($months);
    $pst = db()->prepare('SELECT COALESCE(SUM(amount_pence), 0) FROM aff_payouts WHERE affiliate_id = ?');
    $pst->execute([$a['id']]);
    $paid = $pst->fetchColumn() / 100;
    return ['months' => $months, 'earned' => $earned, 'payable' => $payable, 'pending' => $earned - $payable,
        'paid' => $paid, 'owed' => max(0, $payable - $paid)];
}

function aff_clicks(int $id, ?string $month = null): int
{
    $st = db()->prepare('SELECT COALESCE(SUM(clicks), 0) FROM aff_clicks WHERE affiliate_id = ? AND day LIKE ?');
    $st->execute([$id, ($month ?? '') . '%']);
    return (int) $st->fetchColumn();
}

function aff_unique_code(string $name): string
{
    $base = substr(slugify($name), 0, 18) ?: 'partner';
    $code = $base;
    $i = 2;
    while (aff_get('code', $code)) {
        $code = $base . $i++;
    }
    return $code;
}

function aff_dashboard_url(array $a): string
{
    return base_url('partner/' . $a['token']);
}

function mail_aff_approved(array $a): bool
{
    $link = base_url('?ref=' . $a['code']);
    $body = '<p style="line-height:1.6">Hi ' . e($a['name']) . ',</p>'
        . '<p style="line-height:1.6">Welcome to the Roam365 affiliate programme. Your account is live.</p>'
        . '<p style="line-height:1.6"><strong>Your link:</strong><br><a href="' . e($link) . '">' . e($link) . '</a><br>'
        . '<span style="color:#64748B">Add <code>?ref=' . e($a['code']) . '</code> to any Roam365 page, e.g. ' . e(base_url('esim/spain?ref=' . $a['code'])) . '</span></p>'
        . '<p style="line-height:1.6"><strong>Your dashboard</strong> (keep this link private):<br><a href="' . e(aff_dashboard_url($a)) . '">' . e(aff_dashboard_url($a)) . '</a></p>'
        . '<p style="line-height:1.6">You start on 10% of every sale and move up to 25% as your monthly sales grow. Commission is paid monthly once it passes £' . number_format(AFF_MIN_PAYOUT, 0) . '.</p>';
    return mail_send((string) $a['email'], 'You\'re in: your Roam365 affiliate link', mail_layout('Welcome to Roam365 affiliates', $body));
}
