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
    $pdo->exec(<<<SQL2
CREATE TABLE IF NOT EXISTS affiliates (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  code TEXT UNIQUE NOT NULL,        -- used in links: ?ref=code
  token TEXT UNIQUE NOT NULL,       -- private dashboard link
  name TEXT NOT NULL,
  email TEXT NOT NULL,
  website TEXT,
  audience TEXT,
  status TEXT NOT NULL DEFAULT 'pending', -- pending | active | paused | rejected
  payout_details TEXT,
  notes TEXT,
  created_at TEXT NOT NULL,
  approved_at TEXT
);
CREATE TABLE IF NOT EXISTS aff_clicks (
  affiliate_id INTEGER NOT NULL,
  day TEXT NOT NULL,
  clicks INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY (affiliate_id, day)
);
CREATE TABLE IF NOT EXISTS promo_codes (
  code TEXT PRIMARY KEY COLLATE NOCASE,
  kind TEXT NOT NULL DEFAULT 'costplus', -- costplus: cost + fees + margin% | percent: % off retail
  value REAL NOT NULL DEFAULT 15,
  active INTEGER NOT NULL DEFAULT 1,
  max_uses INTEGER,
  uses INTEGER NOT NULL DEFAULT 0,
  note TEXT,
  created_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS aff_payouts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  affiliate_id INTEGER NOT NULL,
  amount_pence INTEGER NOT NULL,
  note TEXT,
  paid_at TEXT NOT NULL
);
SQL2);
    // Columns added after launch (promo table must exist before its column check).
    $add = [
        'plans' => ['daily' => 'INTEGER NOT NULL DEFAULT 0', 'fup' => 'TEXT'],
        'orders' => ['period_days' => 'INTEGER', 'affiliate_id' => 'INTEGER', 'promo_code' => 'TEXT'],
        'promo_codes' => ['expires_at' => 'TEXT'],
    ];
    foreach ($add as $table => $cols) {
        $have = array_column($pdo->query("PRAGMA table_info($table)")->fetchAll(PDO::FETCH_ASSOC), 'name');
        foreach ($cols as $col => $def) {
            if (!in_array($col, $have, true)) {
                $pdo->exec("ALTER TABLE $table ADD COLUMN $col $def");
            }
        }
    }
    // Launch offer: 10% off until 10 January 2027 (created once; manage in Admin › Codes).
    $pdo->exec("INSERT OR IGNORE INTO promo_codes(code, kind, value, active, note, created_at, expires_at)
        VALUES('LAUNCH10', 'percent', 10, 1, 'Launch offer', datetime('now'), '2027-01-10 23:59:59')");
    // Friends & family: about break-even plus 15% (created once; manage in Admin › Codes).
    $pdo->exec("INSERT OR IGNORE INTO promo_codes(code, kind, value, active, note, created_at)
        VALUES('FAMILY-7Z2S', 'costplus', 15, 1, 'Friends & family: cost + 15%', datetime('now'))");
    // Customer accounts (sign in with a code by email) and top-ups.
    $pdo->exec(<<<SQL3
CREATE TABLE IF NOT EXISTS customers (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  email TEXT NOT NULL UNIQUE COLLATE NOCASE,
  created_at TEXT NOT NULL,
  last_login_at TEXT
);
CREATE TABLE IF NOT EXISTS login_codes (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  email TEXT NOT NULL COLLATE NOCASE,
  code_hash TEXT NOT NULL,
  ip TEXT,
  attempts INTEGER NOT NULL DEFAULT 0,
  used INTEGER NOT NULL DEFAULT 0,
  expires_at INTEGER NOT NULL,
  created_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS login_codes_email ON login_codes(email);
CREATE TABLE IF NOT EXISTS topups (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  token TEXT NOT NULL UNIQUE,
  ref TEXT,
  order_id INTEGER NOT NULL,
  status TEXT NOT NULL,          -- pending_payment | paid | done | failed | refunded
  package_code TEXT NOT NULL,
  name TEXT NOT NULL,
  gb REAL,
  days INTEGER,
  amount_pence INTEGER NOT NULL,
  cost_usd REAL,
  stripe_session TEXT,
  stripe_payment_intent TEXT,
  last_error TEXT,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS topups_order ON topups(order_id);
CREATE TABLE IF NOT EXISTS api_tokens (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  token_hash TEXT NOT NULL UNIQUE,
  email TEXT NOT NULL COLLATE NOCASE,
  device TEXT,
  created_at TEXT NOT NULL,
  last_used_at TEXT
);
CREATE INDEX IF NOT EXISTS orders_email ON orders(email COLLATE NOCASE);
SQL3);
    // Facebook group partner codes: 10% off, one per group so sales can be tracked.
    $pdo->exec("INSERT OR IGNORE INTO promo_codes(code, kind, value, active, note, created_at)
        VALUES('ADEJE10', 'percent', 10, 1, 'FB group: Costa Adeje Tenerife members', datetime('now'))");
    $pdo->exec("INSERT OR IGNORE INTO promo_codes(code, kind, value, active, note, created_at)
        VALUES('TURKEY10', 'percent', 10, 1, 'FB group: Turkey Tips and Advice members', datetime('now'))");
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
