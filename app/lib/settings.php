<?php
declare(strict_types=1);

/**
 * Settings live in the database (entered in Admin › Settings), so no secrets
 * are kept in the code or the public web folder.
 */
const SETTING_DEFAULTS = [
    'site_name' => 'Roam365',
    'site_url' => '',
    'support_email' => 'hello@roam365.co.uk',
    'whatsapp' => '447356071397',
    'mail_from' => 'Roam365 <hello@roam365.co.uk>',
    'esim_access_code' => '',
    'esim_secret_key' => '',
    'stripe_secret_key' => '',
    'stripe_publishable_key' => '',
    'stripe_webhook_secret' => '',
    'usd_to_gbp' => '0.80',
    'demo_mode' => '1',
    'admin_password_hash' => '',
    // Retail price bands (£) by plan size. Keys: gb/days.
    'bands' => '',
];

const DEFAULT_BANDS = [
    'standard' => ['label' => 'Standard', 'prices' => ['1/7' => 2.99, '3/30' => 5.99, '5/30' => 8.99, '10/30' => 13.99, '20/30' => 21.99]],
    'longhaul' => ['label' => 'Long-haul', 'prices' => ['1/7' => 3.49, '3/30' => 6.99, '5/30' => 9.99, '10/30' => 15.99, '20/30' => 24.99]],
    'premium' => ['label' => 'Premium', 'prices' => ['1/7' => 4.99, '3/30' => 9.99, '5/30' => 14.99, '10/30' => 21.99, '20/30' => 34.99]],
];

function setting(string $key, ?string $default = null): ?string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (db()->query('SELECT key, value FROM settings') as $row) {
            $cache[$row['key']] = $row['value'];
        }
    }
    if (array_key_exists($key, $cache) && $cache[$key] !== null && $cache[$key] !== '') {
        return $cache[$key];
    }
    return $default ?? (SETTING_DEFAULTS[$key] ?? null);
}

function setting_set(string $key, ?string $value): void
{
    $st = db()->prepare('INSERT INTO settings(key, value) VALUES(?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value');
    $st->execute([$key, $value]);
}

// Unlimited (day pass) prices in £ by trip length. 0 = not offered in that band.
const UNLIMITED_DAYS = [3, 5, 7, 10, 15, 30];
const DEFAULT_UNLIMITED = [
    'standard' => [3 => 8.99, 5 => 14.99, 7 => 18.99, 10 => 25.99, 15 => 34.99, 30 => 52.99],
    'longhaul' => [3 => 9.99, 5 => 15.99, 7 => 21.99, 10 => 28.99, 15 => 38.99, 30 => 57.99],
    'premium' => [3 => 14.99, 5 => 22.99, 7 => 29.99, 10 => 39.99, 15 => 54.99, 30 => 0],
];

function unlimited_prices(): array
{
    $b = json_decode((string) setting('unlimited_prices', ''), true);
    return is_array($b) && $b ? $b : DEFAULT_UNLIMITED;
}

function bands(): array
{
    $json = setting('bands', '');
    $b = $json ? json_decode($json, true) : null;
    return is_array($b) && $b ? $b : DEFAULT_BANDS;
}

function demo_mode(): bool
{
    return setting('demo_mode', '1') === '1' || setting('esim_access_code', '') === '';
}
