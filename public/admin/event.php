<?php
declare(strict_types=1);

/**
 * Admin single event management: QR code, TV display link, live counter, and settings.
 */

require_once __DIR__ . '/../../src/bootstrap.php';

$admin = Auth::requireAdmin($pdo);
$eventId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$event = $eventId > 0 ? Events::findById($pdo, $eventId) : null;

if ($event === null) {
    flash('error', 'Event not found.');
    redirect(app_url('admin/events.php'));
}

$error = null;
if (is_post()) {
    Csrf::requireValid();
    $result = Events::update($pdo, $eventId, $_POST, (int) $admin['id']);
    if ($result['ok']) {
        flash('success', 'Event settings saved.');
        redirect(app_url('admin/event.php?id=' . $eventId));
    }
    $error = $result['error'];
}

$liveCount = Events::countLivePhotos($pdo, $eventId);
$visitorUrl = app_url('event.php?t=' . $event['qr_token']);
$displayUrl = app_url('display.php?event=' . urlencode($event['slug']) . '&key=' . $event['display_key']);
$qrSvg = QrCode::svg($visitorUrl, 240);

$pageTitle = $event['title'] . ' · MemoryWall Admin';
$activeNav = 'events';
require __DIR__ . '/../../views/partials/admin_header.php';
require __DIR__ . '/../../views/admin/event.php';
require __DIR__ . '/../../views/partials/admin_footer.php';
