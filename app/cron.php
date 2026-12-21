<?php
// Background job, run by cPanel cron every 5 minutes:
//   /opt/cpanel/ea-php83/root/usr/bin/php /home/roam365co/roam365_app/app/cron.php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit;
}
putenv('ROAM_PUBLIC=' . dirname(__DIR__, 2) . '/public_html');
require __DIR__ . '/bootstrap.php';
$n = orders_retry_pending();
$msg = date('c') . " checked $n";
if ((string) setting('last_sync', '') < date('Y-m-d H:i:s', time() - 86400) || !db()->query('SELECT COUNT(*) FROM plans WHERE daily = 1')->fetchColumn()) {
    $msg .= ' | ' . catalog_sync();
}
setting_set('last_cron', now());
file_put_contents(STORAGE_DIR . '/cron.log', $msg . PHP_EOL, FILE_APPEND);
