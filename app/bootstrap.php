<?php
/**
 * Roam365 – travel eSIM store.
 * Plain PHP 8 + SQLite. No framework, no Composer.
 */
declare(strict_types=1);

define('APP_DIR', __DIR__);
define('STORAGE_DIR', getenv('ROAM_STORAGE') ?: dirname(__DIR__) . '/storage');
define('PUBLIC_DIR', getenv('ROAM_PUBLIC') ?: dirname(__DIR__) . '/public');

if (!is_dir(STORAGE_DIR)) {
    mkdir(STORAGE_DIR, 0750, true);
}
ini_set('log_errors', '1');
ini_set('error_log', STORAGE_DIR . '/php-errors.log');
ini_set('display_errors', '0');
date_default_timezone_set('Europe/London');

require APP_DIR . '/lib/db.php';
require APP_DIR . '/lib/helpers.php';
require APP_DIR . '/lib/settings.php';
require APP_DIR . '/lib/esim.php';
require APP_DIR . '/lib/stripe.php';
require APP_DIR . '/lib/catalog.php';
require APP_DIR . '/lib/orders.php';
require APP_DIR . '/lib/mail.php';
require APP_DIR . '/lib/affiliates.php';
require APP_DIR . '/lib/promo.php';
require APP_DIR . '/lib/account.php';
