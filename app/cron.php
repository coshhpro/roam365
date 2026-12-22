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
topups_retry_pending();
// Privacy: sign-in codes (and their IP addresses) are kept no longer than 24 hours.
db()->prepare('DELETE FROM login_codes WHERE created_at < ?')->execute([time() - 86400]);
db()->prepare('DELETE FROM login_attempts WHERE at < ?')->execute([time() - 86400]);
$msg = date('c') . " checked $n";
if ((string) setting('last_sync', '') < date('Y-m-d H:i:s', time() - 86400) || !db()->query('SELECT COUNT(*) FROM plans WHERE daily = 1')->fetchColumn()) {
    $msg .= ' | ' . catalog_sync();
}
// Daily database backup (kept 30 days) in storage/backups.
$bdir = STORAGE_DIR . '/backups';
$bfile = $bdir . '/roam365-' . date('Y-m-d') . '.sqlite';
if (!is_file($bfile)) {
    if (!is_dir($bdir)) {
        mkdir($bdir, 0750, true);
    }
    try {
        db()->exec('VACUUM INTO ' . db()->quote($bfile));
        chmod($bfile, 0640);
        $msg .= ' | backup ' . basename($bfile) . ' (' . round(filesize($bfile) / 1024) . ' KB)';
        setting_set('last_backup', now());
    } catch (Throwable $ex) {
        $msg .= ' | BACKUP FAILED: ' . $ex->getMessage();
    }
    foreach (glob($bdir . '/roam365-*.sqlite') ?: [] as $old) {
        if (filemtime($old) < time() - 30 * 86400) {
            unlink($old);
        }
    }
}
setting_set('last_cron', now());
file_put_contents(STORAGE_DIR . '/cron.log', $msg . PHP_EOL, FILE_APPEND);
