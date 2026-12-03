<?php
declare(strict_types=1);

/**
 * Admin events list & create event page.
 */

require_once __DIR__ . '/../../src/bootstrap.php';

$admin = Auth::requireAdmin($pdo);
$error = null;

if (is_post()) {
    Csrf::requireValid();
    $title = input_string($_POST, 'title');
    $startsAt = input_string($_POST, 'starts_at');
    $status = input_string($_POST, 'status');
    $uploadsEnabled = isset($_POST['uploads_enabled']);
    $secondsPerPhoto = (int) ($_POST['seconds_per_photo'] ?? DEFAULT_SECONDS_PER_PHOTO);

    $result = Events::create($pdo, $title, $startsAt, $status, $uploadsEnabled, $secondsPerPhoto, (int) $admin['id']);
    if ($result['ok']) {
        flash('success', 'Event created.');
        redirect(app_url('admin/event.php?id=' . $result['event_id']));
    }
    $error = $result['error'];
}

$events = Events::listAll($pdo);

$pageTitle = 'Events · MemoryWall Admin';
$activeNav = 'events';
require __DIR__ . '/../../views/partials/admin_header.php';
require __DIR__ . '/../../views/admin/events.php';
require __DIR__ . '/../../views/partials/admin_footer.php';
