<?php
declare(strict_types=1);

/**
 * Admin audit log and manual retention/deletion cleanup trigger.
 */

require_once __DIR__ . '/../../src/bootstrap.php';

$admin = Auth::requireAdmin($pdo);

if (is_post()) {
    Csrf::requireValid();
    if (input_string($_POST, 'action') === 'cleanup') {
        $res = Photos::runRetentionCleanup($pdo);
        Logger::logAction($pdo, 'admin', (int) $admin['id'], 'retention_cleanup', null, null, 'deleted=' . $res['deleted_photos']);
        flash('success', 'Cleanup finished. Removed ' . $res['deleted_photos'] . ' expired or requested photo(s).');
    }
    redirect(app_url('admin/log.php'));
}

$logs = $pdo->query(
    'SELECT l.*, e.title AS event_title
     FROM photo_action_logs l
     LEFT JOIN events e ON e.id = l.event_id
     ORDER BY l.id DESC
     LIMIT 200'
)->fetchAll();

$pageTitle = 'Audit Log · MemoryWall Admin';
$activeNav = 'log';
require __DIR__ . '/../../views/partials/admin_header.php';
require __DIR__ . '/../../views/admin/log.php';
require __DIR__ . '/../../views/partials/admin_footer.php';
