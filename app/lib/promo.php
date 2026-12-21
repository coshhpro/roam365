<?php
declare(strict_types=1);

/**
 * Promo codes. "costplus" codes (friends and family) sell at wholesale + Stripe fee + a small margin,
 * never above the normal price. "percent" codes take a % off the normal price but never go below cost plus fees.
 */
function promo_get(string $code): ?array
{
    $code = trim($code);
    if ($code === '') {
        return null;
    }
    $st = db()->prepare('SELECT * FROM promo_codes WHERE code = ? AND active = 1');
    $st->execute([$code]);
    $p = $st->fetch();
    if (!$p || ($p['max_uses'] !== null && (int) $p['uses'] >= (int) $p['max_uses'])
        || (!empty($p['expires_at']) && $p['expires_at'] < date('Y-m-d H:i:s'))) {
        return null;
    }
    return $p;
}

/** The code in use: from ?code=, then the cookie. Remembers a valid ?code= for 30 days. */
function promo_current(): ?array
{
    static $cur = false;
    if ($cur !== false) {
        return $cur;
    }
    $cur = null;
    if (isset($_GET['code'])) {
        $p = promo_get((string) $_GET['code']);
        if ($p) {
            setcookie('r365_code', $p['code'], ['expires' => time() + 30 * 86400, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Lax']);
            return $cur = $p;
        }
        $GLOBALS['promo_error'] = true;
    }
    if (!empty($_COOKIE['r365_code'])) {
        $cur = promo_get((string) $_COOKIE['r365_code']);
    }
    return $cur;
}

/** Price after a promo. $costGbp is our wholesale cost for the whole order. */
function promo_price(float $price, float $costGbp, ?array $promo): float
{
    if (!$promo) {
        return $price;
    }
    $vat = setting('vat_registered', '0') === '1' ? 1.2 : 1.0;
    $breakEven = ($costGbp * $vat + 0.20) / 0.985; // wholesale (+VAT if registered) + Stripe fee
    if ($promo['kind'] === 'percent') {
        $p = $price * (1 - (float) $promo['value'] / 100);
        $p = max($p, $breakEven * 1.05);
    } else {
        $p = $breakEven * (1 + (float) $promo['value'] / 100);
    }
    $p = ceil($p * 100) / 100;
    return min($price, max(0.50, $p));
}

/** The site-wide launch banner code, if it's still running. */
function promo_banner(): ?array
{
    return promo_get((string) setting('banner_code', 'LAUNCH10'));
}
