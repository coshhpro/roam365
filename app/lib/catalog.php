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
            $u = location_unlimited($l);
            $l['unl_from'] = $u ? min($u['options']) : null;
            if ($l['from'] !== null) {
                $out[] = $l;
            }
        }
    }
    return $out;
}

function location_plans(array $loc): array
{
    $st = db()->prepare('SELECT * FROM plans WHERE location_slug = ? AND hidden = 0 AND daily = 0 ORDER BY gb, days');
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
    $daily = [];
    foreach ($packages as $p) {
        $name = (string) ($p['name'] ?? '');
        if ((int) ($p['dataType'] ?? 0) === 2 || stripos($name, '/day') !== false) {
            $d = daily_candidate($p);
            if ($d && (!isset($daily[$d['slug']]) || [$d['score'], $d['cost']] < [$daily[$d['slug']]['score'], $daily[$d['slug']]['cost']])) {
                $daily[$d['slug']] = $d;
            }
            continue;
        }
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
    $unl = 0;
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
        if (isset($daily[$slug])) {
            $d = $daily[$slug];
            $planUp->execute([$d['code'], $slug, $d['name'], $d['gb'], 0, $d['cost'], $d['speed'], $first['nets'], 0, now()]);
            $pdo->prepare('UPDATE plans SET daily = 1, fup = ? WHERE package_code = ?')->execute([$d['fup'], $d['code']]);
            $seen[] = $d['code'];
            $unl++;
        }
    }
    // Plans no longer offered by the supplier are hidden, not deleted (orders reference them).
    if ($seen) {
        $in = implode(',', array_fill(0, count($seen), '?'));
        $pdo->prepare("UPDATE plans SET hidden = 1 WHERE package_code NOT IN ($in)")->execute($seen);
    }
    $pdo->commit();
    setting_set('last_sync', now());
    return "Synced $count data plans and $unl unlimited plans across " . count($best) . ' destinations.';
}

/**
 * Pick the day-pass plan to sell as "Unlimited" for a destination.
 * Preference: 2GB/day then 1 Mbps, 2GB/day, 1GB/day then 1 Mbps, 3GB/day then 1 Mbps, 1GB/day.
 */
function daily_candidate(array $p): ?array
{
    $name = trim(preg_replace('/\s+/', ' ', (string) ($p['name'] ?? '')));
    if (!preg_match('#^(.*?)\s+(\d+(?:\.\d+)?)\s*GB/Day\s*(.*)$#i', $name, $m)) {
        return null;
    }
    $gb = (float) $m[2];
    $suffix = strtolower(trim($m[3]));
    if ($suffix !== '' && $suffix !== 'fup1mbps') {
        return null; // skip special variants (premium routes, alternate IP)
    }
    $fast = $suffix === 'fup1mbps';
    $scores = ['2|1' => 1, '2|0' => 2, '1|1' => 3, '3|1' => 4, '1|0' => 5];
    $score = $scores[(int) $gb . '|' . (int) $fast] ?? null;
    if ($score === null || abs($gb - round($gb)) > 0.05) {
        return null;
    }
    $slug = slugify($m[1]);
    if ($slug === '') {
        return null;
    }
    $fup = $fast ? '1 Mbps' : trim((string) ($p['fupPolicy'] ?? ''));
    $fup = $fup === '' ? '512 Kbps' : preg_replace('/(\d)\s*(kbps|mbps)/i', '$1 $2', $fup);
    $fup = str_ireplace(['kbps', 'mbps'], ['Kbps', 'Mbps'], $fup);
    return [
        'slug' => $slug, 'score' => $score, 'cost' => ((float) ($p['price'] ?? 0)) / 10000,
        'code' => (string) $p['packageCode'], 'name' => $name, 'gb' => $gb, 'fup' => $fup, 'speed' => (string) ($p['speed'] ?? ''),
    ];
}

/** The unlimited plan for a destination plus its prices by trip length, or null. */
function location_unlimited(array $loc): ?array
{
    $st = db()->prepare('SELECT * FROM plans WHERE location_slug = ? AND hidden = 0 AND daily = 1 LIMIT 1');
    $st->execute([$loc['slug']]);
    $plan = $st->fetch();
    if (!$plan) {
        return null;
    }
    $options = [];
    foreach (UNLIMITED_DAYS as $d) {
        $price = unlimited_price($plan, $d, $loc);
        if ($price !== null) {
            $options[$d] = $price;
        }
    }
    return $options ? ['plan' => $plan, 'options' => $options] : null;
}

/** Retail £ for an unlimited plan for $days, or null if not offered. */
function unlimited_price(array $plan, int $days, ?array $loc = null): ?float
{
    if (!in_array($days, UNLIMITED_DAYS, true)) {
        return null;
    }
    $loc = $loc ?: location_get($plan['location_slug']);
    if (!$loc) {
        return null;
    }
    $all = unlimited_prices();
    $band = $all[location_band($loc)] ?? $all['longhaul'];
    $price = (float) ($band[$days] ?? $band[(string) $days] ?? 0);
    if ($price <= 0) {
        return null;
    }
    // Safety net: never below wholesale x days + Stripe fees + 25%.
    $cost = (float) $plan['cost_usd'] * $days * (float) setting('usd_to_gbp', '0.80');
    $floor = ceil(($cost * 1.25 + 0.20) / 0.985) - 0.01;
    // If the cost floor pushes the price more than 50% above the band price, don't offer
    // that length at all (e.g. Mexico 30 days would be £108.99) rather than show a silly price.
    if ($floor > $price * 1.5) {
        return null;
    }
    return max($price, (float) $floor);
}

// Common names travellers type, mapped to destination slugs.
const SEARCH_ALIASES = [
    'usa' => 'united-states', 'us' => 'united-states', 'america' => 'united-states', 'new york' => 'united-states', 'florida' => 'united-states', 'orlando' => 'united-states', 'las vegas' => 'united-states',
    'uk' => 'united-kingdom', 'england' => 'united-kingdom', 'scotland' => 'united-kingdom', 'wales' => 'united-kingdom', 'britain' => 'united-kingdom',
    'uae' => 'united-arab-emirates', 'dubai' => 'united-arab-emirates', 'abu dhabi' => 'united-arab-emirates', 'emirates' => 'united-arab-emirates',
    'holland' => 'netherlands', 'amsterdam' => 'netherlands', 'czechia' => 'czech-republic', 'prague' => 'czech-republic', 'korea' => 'south-korea',
    'tenerife' => 'spain', 'lanzarote' => 'spain', 'gran canaria' => 'spain', 'fuerteventura' => 'spain', 'canary islands' => 'spain', 'canaries' => 'spain',
    'majorca' => 'spain', 'mallorca' => 'spain', 'menorca' => 'spain', 'ibiza' => 'spain', 'benidorm' => 'spain', 'barcelona' => 'spain', 'madrid' => 'spain', 'costa del sol' => 'spain',
    'crete' => 'greece', 'corfu' => 'greece', 'rhodes' => 'greece', 'zante' => 'greece', 'kos' => 'greece', 'santorini' => 'greece', 'mykonos' => 'greece',
    'algarve' => 'portugal', 'madeira' => 'portugal', 'lisbon' => 'portugal', 'sicily' => 'italy', 'sardinia' => 'italy', 'rome' => 'italy', 'paris' => 'france',
    'bali' => 'indonesia', 'phuket' => 'thailand', 'bangkok' => 'thailand', 'tokyo' => 'japan', 'sharm' => 'egypt', 'hurghada' => 'egypt', 'cairo' => 'egypt',
    'antalya' => 'turkey', 'dalaman' => 'turkey', 'bodrum' => 'turkey', 'istanbul' => 'turkey', 'turkiye' => 'turkey', 'marmaris' => 'turkey',
    'cancun' => 'mexico', 'punta cana' => 'dominican-republic', 'goa' => 'india', 'maldive' => 'maldives', 'hong kong' => 'hong-kong',
];

/** Best single destination for a search, or null if it's ambiguous. */
function search_destination(string $q): ?array
{
    $q = strtolower(trim(preg_replace('/\s+/', ' ', $q)));
    if (mb_strlen($q) < 2) {
        return null;
    }
    $all = locations_all();
    $bySlug = array_column($all, null, 'slug');
    if (isset(SEARCH_ALIASES[$q], $bySlug[SEARCH_ALIASES[$q]])) {
        return $bySlug[SEARCH_ALIASES[$q]];
    }
    $exact = [];
    $starts = [];
    foreach ($all as $l) {
        $n = strtolower(preg_replace('/\s*\(.*\)$/', '', $l['name']));
        if ($n === $q || (!$l['is_region'] && strtolower($l['codes']) === $q)) {
            $exact[] = $l;
        } elseif (str_starts_with($n, $q)) {
            $starts[] = $l;
        }
    }
    if ($exact) {
        usort($exact, fn ($a, $b) => $a['is_region'] <=> $b['is_region']);
        return $exact[0];
    }
    $countries = array_values(array_filter($starts, fn ($l) => !$l['is_region']));
    return count($countries) === 1 ? $countries[0] : (count($starts) === 1 ? $starts[0] : null);
}

/** Compact list for the instant search box. */
function search_index(): array
{
    $out = [];
    foreach (locations_all() as $l) {
        $out[] = [
            'n' => preg_replace('/\s*\(.*\)$/', '', $l['name']), 's' => $l['slug'], 'r' => (int) $l['is_region'],
            'c' => strtolower($l['codes']), 'f' => $l['is_region'] ? '/assets/img/globe.svg' : flag_url($l['flag']),
        ];
    }
    $aliases = [];
    foreach (SEARCH_ALIASES as $a => $slug) {
        $aliases[$slug][] = $a;
    }
    foreach ($out as &$o) {
        $o['a'] = implode(' ', $aliases[$o['s']] ?? []);
    }
    return $out;
}

/** Regional plans that also cover this country (e.g. Europe for Spain). */
function regions_covering(array $loc): array
{
    $code = strtoupper((string) $loc['codes']);
    $out = [];
    foreach (locations_all() as $l) {
        if ($l['is_region'] && in_array($code, explode(',', strtoupper($l['codes'])), true)) {
            $l['from'] = location_from_price($l);
            $out[] = $l;
        }
    }
    usort($out, fn ($a, $b) => count(explode(',', $a['codes'])) <=> count(explode(',', $b['codes'])));
    return array_slice($out, 0, 3);
}

function guides_all(): array
{
    static $g = null;
    return $g ??= require APP_DIR . '/guides.php';
}

/** Guide slug for a destination, if one exists. */
function guide_for(string $destSlug): ?string
{
    foreach (guides_all() as $slug => $g) {
        if ($g['dest'] === $destSlug) {
            return $slug;
        }
    }
    return null;
}
