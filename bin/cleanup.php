<?php
declare(strict_types=1);

/**
 * CLI retention & pending-deletion cleanup script.
 * Usage: php bin/cleanup.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script can only be run from the command line.\n");
}

require_once __DIR__ . '/../src/bootstrap.php';

$result = Photos::runRetentionCleanup($pdo);
echo 'Cleanup complete. Deleted photos: ' . $result['deleted_photos'] . "\n";
