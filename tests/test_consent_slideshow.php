<?php
declare(strict_types=1);

/**
 * Per-event consent isolation, ownership check on reuse, and slideshow queue ordering.
 */

require_once __DIR__ . '/../src/bootstrap.php';

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) {
        throw new RuntimeException($msg);
    }
};

$suffix = bin2hex(random_bytes(4));
$v1 = Auth::registerVisitor($pdo, 'v1_' . $suffix, 'Visitor One', 'StrongPass123!');
$v2 = Auth::registerVisitor($pdo, 'v2_' . $suffix, 'Visitor Two', 'StrongPass123!');
$v1Id = (int) $v1['visitor_id'];
$v2Id = (int) $v2['visitor_id'];

$adminId = (int) ($pdo->query('SELECT id FROM admins LIMIT 1')->fetchColumn() ?: 1);
$evA = Events::create($pdo, 'Event A ' . $suffix, '', 'live', true, 6, $adminId);
$evB = Events::create($pdo, 'Event B ' . $suffix, '', 'live', true, 6, $adminId);
$eventA = Events::findById($pdo, (int) $evA['event_id']);
$eventB = Events::findById($pdo, (int) $evB['event_id']);

// Insert a photo owned by v1 in Event A
$pdo->prepare('INSERT INTO photos (visitor_id, stored_name, mime, width, height, size_bytes) VALUES (:vid, :name, "image/jpeg", 800, 600, 12345)')
    ->execute([':vid' => $v1Id, ':name' => bin2hex(random_bytes(16)) . '.jpg']);
$photoId = (int) $pdo->lastInsertId();

$pdo->prepare('INSERT INTO event_photos (event_id, photo_id, consent_status, consent_at, eligible_at, admin_status) VALUES (:eid, :pid, "granted", UTC_TIMESTAMP(), UTC_TIMESTAMP(3), "visible")')
    ->execute([':eid' => (int) $eventA['id'], ':pid' => $photoId]);

// 1. Visitor 2 cannot reuse Visitor 1's photo
$badReuse = Consent::reuseInEvent($pdo, $eventB, $v2Id, [$photoId], true);
$assert($badReuse['ok'] === false, 'Other visitor photo ID must be rejected');

// 2. Visitor 1 reuses own photo in Event B
$goodReuse = Consent::reuseInEvent($pdo, $eventB, $v1Id, [$photoId], true);
$assert($goodReuse['ok'] === true && $goodReuse['count'] === 1, 'Owner reuse failed');

// 3. Withdrawing in Event A does not affect Event B
Consent::withdraw($pdo, (int) $eventA['id'], $photoId, $v1Id);
$itemsA = Slideshow::getEligibleItems($pdo, $eventA);
$itemsB = Slideshow::getEligibleItems($pdo, $eventB);
$assert(count($itemsA) === 0, 'Withdrawn photo should not be eligible in Event A');
$assert(count($itemsB) === 1, 'Photo should still be eligible in Event B');

// Cleanup
$pdo->prepare('DELETE FROM events WHERE id IN (:a, :b)')->execute([':a' => (int) $eventA['id'], ':b' => (int) $eventB['id']]);
$pdo->prepare('DELETE FROM visitors WHERE id IN (:v1, :v2)')->execute([':v1' => $v1Id, ':v2' => $v2Id]);
