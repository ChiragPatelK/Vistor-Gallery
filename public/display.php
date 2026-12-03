<?php
declare(strict_types=1);

/**
 * TV slideshow display page (?event=<slug>&key=<display_key>).
 * Read-only; rejects invalid event or display_key with 403.
 */

define('SKIP_SESSION', true);
require_once __DIR__ . '/../src/bootstrap.php';

$slug = input_string($_GET, 'event');
$key = input_string($_GET, 'key');
$event = Events::findBySlugAndKey($pdo, $slug, $key);

if ($event === null) {
    http_response_code(403);
    exit('Forbidden: invalid event or display key.');
}

$visitorUrl = app_url('event.php?t=' . $event['qr_token']);
$pollUrl = app_url('display-poll.php?event=' . urlencode($event['slug']) . '&key=' . urlencode($event['display_key']));
$qrSvgLarge = QrCode::svg($visitorUrl, 240);
$qrSvgSmall = QrCode::svg($visitorUrl, 84);

require __DIR__ . '/../views/display/stage.php';
