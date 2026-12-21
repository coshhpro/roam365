<?php
declare(strict_types=1);

/**
 * Catalogue: locations and plans synced from eSIM Access, priced by band.
 * We only show a clear set of sizes per destination (1GB/7 days, 3, 5, 10, 20GB/30 days).
 */
const STANDARD_SIZES = ['1/7', '3/30', '5/30', '10/30', '20/30'];

// Destinations UK travellers buy most; shown on the homepage in this order.
const POPULAR = ['spain', 'europe', 'turkey', 'greece', 'portugal', 'italy', 'france', 'united-states', 'egypt', 'united-arab-emirates', 'thailand', 'japan'];

// Default band by ISO code (admin can override per destination).
const STANDARD_CODES = ['AD','AT','BE','BG','HR','CY','CZ','DK','EE','FI','FR','DE','GR','HU','IS','IE','IT','LV','LI','LT','LU','MT','MC','NL','NO','PL','PT','RO','SM','SK','SI','ES','SE','CH','TR','GB','AL','BA','ME','MK','RS','XK','GI','IM','JE','GG','FO','UA','MD','VA','AX','GL'];
const PREMIUM_COST_10GB = 8.0; // USD wholesale for 10GB/30d above which a destination is "premium"

function location_band(array $loc): string
{
    if (!empty($loc['band'])) {
        return $loc['band'];
    }
    $codes = array_filter(explode(',', (string) $loc['codes']));
    if ($codes && !array_diff($codes, STANDARD_CODES)) {
        return 'standard';
    }
    $st = db()->prepare("SELECT MIN(cost_usd) FROM plans WHERE location_slug = ? AND gb = 10 AND days = 30");
    $st->execute([$loc['slug']]);
    $c10 = (float) $st->fetchColumn();
    return ($c10 > PREMIUM_COST_10GB) ? 'premium' : 'longhaul';
}

/** Retail price in £ for a plan, or null if it shouldn't be sold. */
function plan_price(array $plan, ?array $loc = null): ?float
{
    if ($plan['retail_override'] !== null && $plan['retail_override'] !== '') {
        return (float) $plan['retail_override'];
    }
    $loc = $loc ?: location_get($plan['location_slug']);
    if (!$loc) {
        return null;
    }
    $band = bands()[location_band($loc)] ?? bands()['longhaul'];
    $key = (int) $plan['gb'] . '/' . (int) $plan['days'];
    $price = $band['prices'][$key] ?? null;
    if ($price === null) {
        return null;
    }
    // Safety net: never sell below cost + Stripe fees + a minimum margin.
    $cost = (float) $plan['cost_usd'] * (float) setting('usd_to_gbp', '0.80');
    $floor = ceil(($cost * 1.6 + 0.20) / 0.985) - 0.01;
    return max((float) $price, (float) $floor);
}

function location_get(string $slug): ?array
{
    $st = db()->prepare('SELECT * FROM locations WHERE slug = ?');
    $st->execute([$slug]);
    return $st->fetch() ?: null;
}

function locations_all(bool $includeHidden = false): array
{
    $sql = 'SELECT l.*, (SELECT COUNT(*) FROM plans p WHERE p.location_slug = l.slug AND p.hidden = 0) AS plan_count FROM locations l';
    if (!$includeHidden) {
        $sql .= ' WHERE l.hidden = 0';
    }
    $sql .= ' ORDER BY l.is_region, l.name';
    $rows = db()->query($sql)->fetchAll();
    return array_values(array_filter($rows, fn ($r) => $includeHidden || $r['plan_count'] > 0));
}

function locations_popular(): array
{
    $out = [];
    foreach (POPULAR as $slug) {
        $l = location_get($slug);
        if ($l && !$l['hidden']) {
            $l['from'] = location_from_price($l);
            if ($l['from'] !== null) {
                $out[] = $l;
            }
        }
    }
    return $out;
}

function location_plans(array $loc): array
{
    $st = db()->prepare('SELECT * FROM plans WHERE location_slug = ? AND hidden = 0 ORDER BY gb, days');
    $st->execute([$loc['slug']]);
    $out = [];
    foreach ($st->fetchAll() as $p) {
        $price = plan_price($p, $loc);
        if ($price !== null) {
            $p['price'] = $price;
            $out[] = $p;
        }
    }
    return $out;
}

function location_from_price(array $loc): ?float
{
    $prices = array_column(location_plans($loc), 'price');
    return $prices ? min($prices) : null;
}

function plan_get(string $packageCode): ?array
{
    $st = db()->prepare('SELECT * FROM plans WHERE package_code = ?');
    $st->execute([$packageCode]);
    return $st->fetch() ?: null;
}

/** Parse "Spain 10GB 30Days" / "Europe (35 areas) 1GB 7Days" into a location name. */
function package_location_name(string $name): string
{
    $n = preg_replace('/\s+\d+(\.\d+)?\s*(MB|GB).*$/i', '', $name);
    return trim((string) $n);
}

/**
 * Sync the catalogue from eSIM Access (or from the bundled demo file).
 * Keeps one plan per location for each standard size (the cheapest full-speed one).
 */
function catalog_sync(): string
{
    if (setting('esim_access_code', '') === '') {
        $packages = json_decode((string) file_get_contents(APP_DIR . '/demo-packages.json'), true) ?: [];
    } else {
        $packages = esim_packages();
        if (is_string($packages)) {
            return 'Sync failed: ' . $packages;
        }
    }
    $best = [];
    foreach ($packages as $p) {
        $name = (string) ($p['name'] ?? '');
        $unit = strtoupper((string) ($p['durationUnit'] ?? 'DAY'));
        if ($name === '' || $unit !== 'DAY' || stripos($name, '/day') !== false || stripos($name, 'daily') !== false) {
            continue;
        }
        $gb = round(((float) ($p['volume'] ?? 0)) / 1073741824, 1);
        $days = (int) ($p['duration'] ?? 0);
        $key = (int) $gb . '/' . $days;
        if (!in_array($key, STANDARD_SIZES, true) || abs($gb - round($gb)) > 0.05) {
            continue;
        }
        $locName = package_location_name($name);
        $slug = slugify($locName);
        if ($slug === '') {
            continue;
        }
        $cost = ((float) ($p['price'] ?? 0)) / 10000;
        if (!isset($best[$slug][$key]) || $cost < $best[$slug][$key]['cost']) {
            $codes = (string) ($p['location'] ?? '');
            $nets = [];
            foreach (($p['locationNetworkList'] ?? []) as $ln) {
                foreach (($ln['operatorList'] ?? []) as $op) {
                    $nets[] = trim(($op['operatorName'] ?? '') . ' ' . ($op['networkType'] ?? ''));
                }
            }
            $best[$slug][$key] = [
                'cost' => $cost, 'code' => (string) $p['packageCode'], 'name' => $name, 'gb' => $gb, 'days' => $days,
                'loc' => $locName, 'codes' => $codes, 'speed' => (string) ($p['speed'] ?? ''),
                'nets' => implode(', ', array_slice(array_unique(array_filter($nets)), 0, 6)),
                'topup' => (int) (($p['supportTopUpType'] ?? 1) == 2),
            ];
        }
    }
    $pdo = db();
    $pdo->beginTransaction();
    $seen = [];
    $locUp = $pdo->prepare('INSERT INTO locations(slug, name, codes, flag, is_region, popular) VALUES(?,?,?,?,?,?)
        ON CONFLICT(slug) DO UPDATE SET name = excluded.name, codes = excluded.codes, flag = excluded.flag, is_region = excluded.is_region');
    $planUp = $pdo->prepare('INSERT INTO plans(package_code, location_slug, name, gb, days, cost_usd, speed, networks, topup, updated_at) VALUES(?,?,?,?,?,?,?,?,?,?)
        ON CONFLICT(package_code) DO UPDATE SET location_slug = excluded.location_slug, name = excluded.name, gb = excluded.gb, days = excluded.days,
        cost_usd = excluded.cost_usd, speed = excluded.speed, networks = excluded.networks, topup = excluded.topup, updated_at = excluded.updated_at');
    $count = 0;
    foreach ($best as $slug => $sizes) {
        $first = reset($sizes);
        $codes = array_values(array_filter(array_map('trim', explode(',', $first['codes']))));
        $isRegion = count($codes) > 1 ? 1 : 0;
        $flag = $isRegion ? 'region' : strtolower($codes[0] ?? '');
        $locUp->execute([$slug, $first['loc'], implode(',', $codes), $flag, $isRegion, in_array($slug, POPULAR, true) ? 1 : 0]);
        foreach ($sizes as $s) {
            $planUp->execute([$s['code'], $slug, $s['name'], $s['gb'], $s['days'], $s['cost'], $s['speed'], $s['nets'], $s['topup'], now()]);
            $seen[] = $s['code'];
            $count++;
        }
    }
    // Plans no longer offered by the supplier are hidden, not deleted (orders reference them).
    if ($seen) {
        $in = implode(',', array_fill(0, count($seen), '?'));
        $pdo->prepare("UPDATE plans SET hidden = 1 WHERE package_code NOT IN ($in)")->execute($seen);
    }
    $pdo->commit();
    setting_set('last_sync', now());
    return "Synced $count plans across " . count($best) . ' destinations.';
}
