<?php
// CLI: php tools/sync.php  (syncs the catalogue)
require __DIR__ . '/../app/bootstrap.php';
echo catalog_sync(), PHP_EOL;
