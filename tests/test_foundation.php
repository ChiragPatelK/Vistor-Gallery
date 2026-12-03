<?php
declare(strict_types=1);

/**
 * Foundation tests: config, DB connection, 10 tables, Storage::probe(), QrCode::svg().
 */

require_once __DIR__ . '/../src/bootstrap.php';

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) {
        throw new RuntimeException($msg);
    }
};

$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$expected = ['visitors', 'admins', 'events', 'event_settings', 'photos', 'event_photos', 'upload_requests', 'photo_action_logs', 'login_attempts'];
foreach ($expected as $t) {
    $assert(in_array($t, $tables, true), "Missing table: $t");
}

$probe = Storage::probe();
$assert($probe['ok'] === true, 'Storage probe failed: ' . ($probe['error'] ?? 'unknown'));

$svg = QrCode::svg('http://localhost/event.php?t=test', 200);
$assert(str_contains($svg, '<svg') && str_contains($svg, '</svg>'), 'QrCode::svg() did not produce valid SVG');
