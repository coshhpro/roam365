<?php
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    $pdo = new PDO('sqlite:' . STORAGE_DIR . '/roam365.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL; PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 5000;');
    migrate($pdo);
    return $pdo;
}

function migrate(PDO $pdo): void
{
    $pdo->exec(<<<SQL
CREATE TABLE IF NOT EXISTS settings (
  key TEXT PRIMARY KEY,
  value TEXT
);
CREATE TABLE IF NOT EXISTS locations (
  slug TEXT PRIMARY KEY,
  name TEXT NOT NULL,
  codes TEXT NOT NULL,          -- comma-separated ISO codes covered
  flag TEXT,                    -- ISO code used for the flag, or 'region'
  is_region INTEGER NOT NULL DEFAULT 0,
  band TEXT,                    -- standard | longhaul | premium | NULL = automatic
  hidden INTEGER NOT NULL DEFAULT 0,
  popular INTEGER NOT NULL DEFAULT 0,
  sort INTEGER NOT NULL DEFAULT 1000
);
CREATE TABLE IF NOT EXISTS plans (
  package_code TEXT PRIMARY KEY,
  location_slug TEXT NOT NULL,
  name TEXT NOT NULL,
  gb REAL NOT NULL,
  days INTEGER NOT NULL,
  cost_usd REAL NOT NULL,       -- wholesale, USD
  retail_override REAL,         -- £, set by admin
  hidden INTEGER NOT NULL DEFAULT 0,
  speed TEXT,
  networks TEXT,
  topup INTEGER NOT NULL DEFAULT 0,
  updated_at TEXT
);
CREATE INDEX IF NOT EXISTS plans_loc ON plans(location_slug);
CREATE TABLE IF NOT EXISTS orders (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  token TEXT NOT NULL UNIQUE,   -- public reference used in URLs
  ref TEXT NOT NULL UNIQUE,     -- human reference e.g. R365-000123
  status TEXT NOT NULL,         -- pending_payment | paid | ordering | ready | failed | refunded | cancelled
  email TEXT,
  name TEXT,
  package_code TEXT NOT NULL,
  plan_name TEXT NOT NULL,
  location_slug TEXT,
  amount_pence INTEGER NOT NULL,
  cost_usd REAL,
  stripe_session TEXT,
  stripe_payment_intent TEXT,
  esim_order_no TEXT,
  esim_tran_no TEXT,
  iccid TEXT,
  qr_url TEXT,
  activation_code TEXT,
  short_url TEXT,
  esim_status TEXT,
  attempts INTEGER NOT NULL DEFAULT 0,
  last_error TEXT,
  emailed_at TEXT,
  alerted_at TEXT,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS orders_status ON orders(status);
CREATE TABLE IF NOT EXISTS events (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  order_id INTEGER,
  kind TEXT NOT NULL,
  message TEXT,
  created_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS login_attempts (
  ip TEXT NOT NULL,
  at INTEGER NOT NULL
);
SQL);
    // Columns added after launch.
    $add = [
        'plans' => ['daily' => 'INTEGER NOT NULL DEFAULT 0', 'fup' => 'TEXT'],
        'orders' => ['period_days' => 'INTEGER'],
    ];
    foreach ($add as $table => $cols) {
        $have = array_column($pdo->query("PRAGMA table_info($table)")->fetchAll(PDO::FETCH_ASSOC), 'name');
        foreach ($cols as $col => $def) {
            if (!in_array($col, $have, true)) {
                $pdo->exec("ALTER TABLE $table ADD COLUMN $col $def");
            }
        }
    }
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function log_event(?int $orderId, string $kind, string $message = ''): void
{
    $st = db()->prepare('INSERT INTO events(order_id, kind, message, created_at) VALUES(?,?,?,?)');
    $st->execute([$orderId, $kind, mb_substr($message, 0, 2000), now()]);
}
