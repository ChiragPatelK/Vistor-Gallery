<?php
declare(strict_types=1);

/**
 * Per-event consent management (grant, withdraw, re-consent).
 * Consent in Event A never affects Event B.
 */
final class Consent
{
    public static function withdraw(PDO $pdo, int $eventId, int $photoId, int $visitorId): array
    {
        if (Photos::findOwnedById($pdo, $photoId, $visitorId) === null) {
            return ['ok' => false, 'error' => 'Photo not found or you do not own it.'];
        }

        $stmt = $pdo->prepare(
            'UPDATE event_photos
             SET consent_status = "withdrawn", withdrawn_at = UTC_TIMESTAMP()
             WHERE event_id = :eid AND photo_id = :pid'
        );
        $stmt->execute([':eid' => $eventId, ':pid' => $photoId]);
        if ($stmt->rowCount() === 0) {
            return ['ok' => false, 'error' => 'This photo is not in this event.'];
        }

        Logger::logAction($pdo, 'visitor', $visitorId, 'consent_withdrawn', $eventId, $photoId);
        return ['ok' => true, 'error' => null];
    }

    public static function grant(PDO $pdo, int $eventId, int $photoId, int $visitorId): array
    {
        if (Photos::findOwnedById($pdo, $photoId, $visitorId) === null) {
            return ['ok' => false, 'error' => 'Photo not found or you do not own it.'];
        }

        $stmt = $pdo->prepare(
            'UPDATE event_photos
             SET consent_status = "granted",
                 consent_at = UTC_TIMESTAMP(),
                 withdrawn_at = NULL,
                 eligible_at = UTC_TIMESTAMP(3)
             WHERE event_id = :eid AND photo_id = :pid'
        );
        $stmt->execute([':eid' => $eventId, ':pid' => $photoId]);
        if ($stmt->rowCount() === 0) {
            return ['ok' => false, 'error' => 'This photo is not in this event.'];
        }

        Logger::logAction($pdo, 'visitor', $visitorId, 'consent_granted', $eventId, $photoId);
        return ['ok' => true, 'error' => null];
    }

    /**
     * Reuses a visitor's own earlier photos in a new live event with fresh consent and eligible_at.
     * Strictly verifies ownership of every photo ID.
     */
    public static function reuseInEvent(
        PDO $pdo,
        array $event,
        int $visitorId,
        array $rawPhotoIds,
        bool $consentChecked
    ): array {
        if ($event['status'] !== 'live' || (int) $event['uploads_enabled'] !== 1) {
            return ['ok' => false, 'error' => 'Uploads are closed for this event.', 'count' => 0];
        }
        if (!$consentChecked) {
            return ['ok' => false, 'error' => 'Please tick the consent checkbox to allow your photos on the screen.', 'count' => 0];
        }

        $photoIds = array_values(array_unique(array_filter(array_map('intval', $rawPhotoIds), static fn (int $id): bool => $id > 0)));
        if ($photoIds === []) {
            return ['ok' => false, 'error' => 'Please select at least one photo to reuse.', 'count' => 0];
        }
        if (count($photoIds) > MAX_FILES_PER_UPLOAD) {
            return ['ok' => false, 'error' => 'Please select at most ' . MAX_FILES_PER_UPLOAD . ' photos at a time.', 'count' => 0];
        }

        $eventId = (int) $event['id'];
        $pdo->beginTransaction();
        try {
            $pdo->prepare('SELECT id FROM visitors WHERE id = :vid FOR UPDATE')->execute([':vid' => $visitorId]);

            // Ownership check on every requested photo_id
            $placeholders = implode(',', array_fill(0, count($photoIds), '?'));
            $ownStmt = $pdo->prepare(
                "SELECT id FROM photos
                 WHERE id IN ($placeholders)
                   AND visitor_id = ?
                   AND deleted_at IS NULL
                   AND deletion_requested_at IS NULL"
            );
            $ownStmt->execute(array_merge($photoIds, [$visitorId]));
            $ownedIds = $ownStmt->fetchAll(PDO::FETCH_COLUMN);

            if (count($ownedIds) !== count($photoIds)) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'One or more selected photos were not found or do not belong to you.', 'count' => 0];
            }

            $existingCount = Photos::countVisitorPhotosInEvent($pdo, $visitorId, $eventId);
            $maxAllowed = (int) $event['max_photos_per_visitor'];
            if ($existingCount + count($photoIds) > $maxAllowed) {
                $pdo->rollBack();
                $remaining = max(0, $maxAllowed - $existingCount);
                return ['ok' => false, 'error' => "You can have at most $maxAllowed photos in this event ($remaining slots left).", 'count' => 0];
            }

            $ins = $pdo->prepare(
                'INSERT INTO event_photos (event_id, photo_id, consent_status, consent_at, eligible_at, admin_status)
                 VALUES (:eid, :pid, "granted", UTC_TIMESTAMP(), UTC_TIMESTAMP(3), "visible")'
            );

            foreach ($photoIds as $pid) {
                $ins->execute([':eid' => $eventId, ':pid' => $pid]);
                Logger::logAction($pdo, 'visitor', $visitorId, 'photo_reused', $eventId, $pid);
            }

            $pdo->commit();
            return ['ok' => true, 'error' => null, 'count' => count($photoIds)];
        } catch (Throwable $e) {
            $pdo->rollBack();
            if ($e instanceof PDOException && $e->getCode() === '23000') {
                return ['ok' => false, 'error' => 'One of the selected photos is already in this event.', 'count' => 0];
            }
            throw $e;
        }
    }
}
