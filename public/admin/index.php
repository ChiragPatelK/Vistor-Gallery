<?php
declare(strict_types=1);

/**
 * Admin dashboard overview (protected by Auth::requireAdmin).
 */

require_once __DIR__ . '/../../src/bootstrap.php';

$admin = Auth::requireAdmin($pdo);

$counts = [
    'events' => (int) $pdo->query('SELECT COUNT(*) FROM events')->fetchColumn(),
    'live_events' => (int) $pdo->query("SELECT COUNT(*) FROM events WHERE status = 'live'")->fetchColumn(),
    'visitors' => (int) $pdo->query('SELECT COUNT(*) FROM visitors')->fetchColumn(),
    'photos' => (int) $pdo->query('SELECT COUNT(*) FROM photos WHERE deleted_at IS NULL')->fetchColumn(),
];

$pageTitle = 'Dashboard · MemoryWall Admin';
$activeNav = 'dashboard';
require __DIR__ . '/../../views/partials/admin_header.php';
require __DIR__ . '/../../views/admin/index.php';
require __DIR__ . '/../../views/partials/admin_footer.php';
