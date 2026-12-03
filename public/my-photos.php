<?php
declare(strict_types=1);

/**
 * Visitor's photos at this event: view status chips and withdraw / re-grant consent.
 */

require_once __DIR__ . '/../src/bootstrap.php';

$token = input_string($_GET, 't');
if ($token === '' && is_post()) {
    $token = input_string($_POST, 't');
}

$event = $token !== '' ? Events::findByQrToken($pdo, $token) : null;
if ($event === null) {
    http_response_code(404);
    $pageTitle = 'Event Not Found · MemoryWall Live';
    require __DIR__ . '/../views/partials/header.php';
    echo '<section class="card auth-card"><h1>Event not found</h1><p class="muted">Please scan the event QR code again.</p><p><a class="btn btn-secondary" href="' . e(app_url('index.php')) . '">Go to Home</a></p></section>';
    require __DIR__ . '/../views/partials/footer.php';
    exit;
}

$visitor = Auth::requireVisitor($pdo, 't=' . urlencode($event['qr_token']));

if (is_post()) {
    Csrf::requireValid();
    $action = input_string($_POST, 'action');
    $photoId = (int) ($_POST['photo_id'] ?? 0);

    if ($action === 'withdraw') {
        $res = Consent::withdraw($pdo, (int) $event['id'], $photoId, (int) $visitor['id']);
        flash($res['ok'] ? 'info' : 'error', $res['ok'] ? 'Photo withdrawn from the screen.' : $res['error']);
    } elseif ($action === 'grant') {
        $res = Consent::grant($pdo, (int) $event['id'], $photoId, (int) $visitor['id']);
        flash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'Photo added back to the screen queue.' : $res['error']);
    } elseif ($action === 'delete') {
        $res = Photos::visitorDeletePhoto($pdo, $photoId, (int) $event['id'], (int) $visitor['id']);
        flash($res['ok'] ? 'info' : 'error', $res['ok'] ? 'Photo deleted.' : $res['error']);
    }

    redirect(app_url('my-photos.php?t=' . urlencode($event['qr_token'])));
}

$photos = Photos::listForVisitorInEvent($pdo, (int) $visitor['id'], (int) $event['id']);
$canUploadMore = $event['status'] === 'live' && (int) $event['uploads_enabled'] === 1;

$pageTitle = 'Your Photos · ' . $event['title'];
require __DIR__ . '/../views/partials/header.php';
require __DIR__ . '/../views/visitor/my-photos.php';
require __DIR__ . '/../views/partials/footer.php';
