<?php
declare(strict_types=1);

/**
 * Admin photo moderation grid: filter by event/search, hide/remove/restore photos.
 */

require_once __DIR__ . '/../../src/bootstrap.php';

$admin = Auth::requireAdmin($pdo);

if (is_post()) {
    Csrf::requireValid();
    $epId = (int) ($_POST['event_photo_id'] ?? 0);
    $status = input_string($_POST, 'status');
    $ok = Photos::adminSetStatus($pdo, $epId, $status, (int) $admin['id']);
    flash($ok ? 'success' : 'error', $ok ? "Photo status updated to '$status'." : 'Could not update photo status.');

    $qs = http_build_query(array_filter([
        'event_id' => (int) ($_POST['filter_event_id'] ?? 0) ?: null,
        'q' => input_string($_POST, 'filter_q') ?: null,
    ]));
    redirect(app_url('admin/photos.php' . ($qs !== '' ? '?' . $qs : '')));
}

$filterEventId = (int) ($_GET['event_id'] ?? 0);
$filterQ = input_string($_GET, 'q');
$events = Events::listAll($pdo);
$photos = Photos::listForAdmin($pdo, $filterEventId > 0 ? $filterEventId : null, $filterQ);

$pageTitle = 'Photos · MemoryWall Admin';
$activeNav = 'photos';
require __DIR__ . '/../../views/partials/admin_header.php';
require __DIR__ . '/../../views/admin/photos.php';
require __DIR__ . '/../../views/partials/admin_footer.php';
