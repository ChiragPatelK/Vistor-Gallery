<?php
declare(strict_types=1);

/**
 * Visitor Step 1: Event landing page reached via QR code (?t=<qr_token>).
 * Validates token and event status; never allows upload without login + consent.
 */

require_once __DIR__ . '/../src/bootstrap.php';

$token = input_string($_GET, 't');
$event = $token !== '' ? Events::findByQrToken($pdo, $token) : null;

if ($event === null) {
    http_response_code(404);
    $pageTitle = 'Event Not Found · MemoryWall Live';
    require __DIR__ . '/../views/partials/header.php';
    ?>
    <section class="card auth-card">
      <h1>Event not found</h1>
      <p class="muted">This QR code or event link is invalid or has expired. Please scan the QR code on the event screen again.</p>
      <p><a class="btn btn-secondary" href="<?= e(app_url('index.php')) ?>">Go to Home</a></p>
    </section>
    <?php
    require __DIR__ . '/../views/partials/footer.php';
    exit;
}

$visitor = Auth::currentVisitor($pdo);
$isOpen = $event['status'] === 'live' && (int) $event['uploads_enabled'] === 1;

$pageTitle = $event['title'] . ' · MemoryWall Live';
require __DIR__ . '/../views/partials/header.php';
require __DIR__ . '/../views/visitor/event.php';
require __DIR__ . '/../views/partials/footer.php';
