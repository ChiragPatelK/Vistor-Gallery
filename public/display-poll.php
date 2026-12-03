<?php
declare(strict_types=1);

/**
 * Read-only JSON polling endpoint for the TV slideshow.
 * Rejects invalid event/key with 403 and no data.
 */

define('SKIP_SESSION', true);
require_once __DIR__ . '/../src/bootstrap.php';

$slug = input_string($_GET, 'event');
$key = input_string($_GET, 'key');
$event = Events::findBySlugAndKey($pdo, $slug, $key);

if ($event === null) {
    json_response(['ok' => false, 'error' => 'Forbidden'], 403);
}

$items = Slideshow::getEligibleItems($pdo, $event);

json_response([
    'event_status' => $event['status'],
    'seconds_per_photo' => (int) $event['seconds_per_photo'],
    'show_names' => (int) $event['show_names'] === 1,
    'server_time' => gmdate('Y-m-d H:i:s'),
    'items' => $items,
]);
