<?php
declare(strict_types=1);

/**
 * Visitor Step 3: Upload new photos (Tab A) to an event.
 * Supports both standard POST and XHR/AJAX POST for progress display.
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
$isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';

if ($event['status'] !== 'live' || (int) $event['uploads_enabled'] !== 1) {
    if ($isAjax) {
        json_response(['ok' => false, 'error' => 'Uploads are closed for this event.'], 403);
    }
    redirect(app_url('event.php?t=' . urlencode($event['qr_token'])));
}

$existingCount = Photos::countVisitorPhotosInEvent($pdo, (int) $visitor['id'], (int) $event['id']);
$maxAllowed = (int) $event['max_photos_per_visitor'];
$remainingSlots = max(0, $maxAllowed - $existingCount);
$error = null;

if (is_post()) {
    Csrf::requireValid();
    $action = input_string($_POST, 'action');
    $redirectUrl = app_url('my-photos.php?t=' . urlencode($event['qr_token']));

    if ($action === 'reuse') {
        $photoIds = is_array($_POST['photo_ids'] ?? null) ? $_POST['photo_ids'] : [];
        $consentChecked = isset($_POST['consent']) && $_POST['consent'] === '1';
        $res = Consent::reuseInEvent($pdo, $event, (int) $visitor['id'], $photoIds, $consentChecked);
        if ($res['ok']) {
            $msg = $res['count'] === 1
                ? '1 earlier photo added to the screen queue!'
                : $res['count'] . ' earlier photos added to the screen queue!';
            flash('success', $msg);
            redirect($redirectUrl);
        }
        $error = $res['error'];
        $activeTab = 'tab-reuse';
    } else {
        $requestId = input_string($_POST, 'request_id');
        $consentChecked = isset($_POST['consent']) && $_POST['consent'] === '1';
        $files = $_FILES['photos'] ?? [];

        $result = Uploads::handleBatch($pdo, $event, (int) $visitor['id'], $requestId, $consentChecked, is_array($files) ? $files : []);

        if ($result['ok']) {
            $msg = $result['count'] === 1
                ? '1 photo uploaded and added to the screen queue!'
                : $result['count'] . ' photos uploaded and added to the screen queue!';
            flash('success', $msg);
            if ($isAjax) {
                json_response(['ok' => true, 'redirect' => $redirectUrl, 'count' => $result['count']]);
            }
            redirect($redirectUrl);
        }

        $error = $result['error'];
        if ($isAjax) {
            json_response(['ok' => false, 'error' => $error], 422);
        }
    }
}

$activeTab = $activeTab ?? 'tab-upload';
$earlierPhotos = Photos::listEarlierForVisitor($pdo, (int) $visitor['id'], (int) $event['id']);
$requestId = Uploads::newRequestId();
$pageTitle = 'Share Photos · ' . $event['title'];
require __DIR__ . '/../views/partials/header.php';
require __DIR__ . '/../views/visitor/upload.php';
require __DIR__ . '/../views/partials/footer.php';
