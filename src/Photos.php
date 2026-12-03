<?php
declare(strict_types=1);

/**
 * Photo queries and ownership checks.
 */
final class Photos
{
    public static function listForVisitorInEvent(PDO $pdo, int $visitorId, int $eventId): array
    {
        $stmt = $pdo->prepare(
            'SELECT p.id AS photo_id, p.stored_name, p.mime, p.width, p.height, p.created_at,
                    ep.id AS event_photo_id, ep.consent_status, ep.consent_at, ep.withdrawn_at,
                    ep.eligible_at, ep.admin_status
             FROM event_photos ep
             JOIN photos p ON p.id = ep.photo_id
             WHERE ep.event_id = :eid
               AND p.visitor_id = :vid
               AND p.deleted_at IS NULL
             ORDER BY ep.created_at DESC, ep.id DESC'
        );
        $stmt->execute([':eid' => $eventId, ':vid' => $visitorId]);
        return $stmt->fetchAll();
    }

    public static function countVisitorPhotosInEvent(PDO $pdo, int $visitorId, int $eventId): int
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*)
             FROM event_photos ep
             JOIN photos p ON p.id = ep.photo_id
             WHERE ep.event_id = :eid
               AND p.visitor_id = :vid
               AND p.deleted_at IS NULL'
        );
        $stmt->execute([':eid' => $eventId, ':vid' => $visitorId]);
        return (int) $stmt->fetchColumn();
    }

    public static function findOwnedById(PDO $pdo, int $photoId, int $visitorId): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT * FROM photos WHERE id = :pid AND visitor_id = :vid AND deleted_at IS NULL'
        );
        $stmt->execute([':pid' => $photoId, ':vid' => $visitorId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Lists this visitor's earlier photos that are not yet linked to $currentEventId.
     */
    public static function listEarlierForVisitor(PDO $pdo, int $visitorId, int $currentEventId): array
    {
        $stmt = $pdo->prepare(
            'SELECT p.id AS photo_id, p.stored_name, p.created_at
             FROM photos p
             WHERE p.visitor_id = :vid
               AND p.deleted_at IS NULL
               AND p.deletion_requested_at IS NULL
               AND NOT EXISTS (
                   SELECT 1 FROM event_photos ep
                   WHERE ep.photo_id = p.id AND ep.event_id = :eid
               )
             ORDER BY p.created_at DESC, p.id DESC'
        );
        $stmt->execute([':vid' => $visitorId, ':eid' => $currentEventId]);
        return $stmt->fetchAll();
    }

    /**
     * Lists photos for admin moderation, optionally filtered by event_id and search query.
     */
    public static function listForAdmin(PDO $pdo, ?int $eventId = null, string $search = ''): array
    {
        $where = ['p.deleted_at IS NULL'];
        $params = [];

        if ($eventId !== null && $eventId > 0) {
            $where[] = 'ep.event_id = :eid';
            $params[':eid'] = $eventId;
        }
        $search = trim($search);
        if ($search !== '') {
            $where[] = '(v.username LIKE :q1 OR v.display_name LIKE :q2 OR e.title LIKE :q3)';
            $like = '%' . $search . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }

        $sql = 'SELECT ep.id AS event_photo_id, ep.event_id, ep.photo_id, ep.consent_status,
                       ep.admin_status, ep.eligible_at, ep.created_at,
                       e.title AS event_title,
                       v.id AS visitor_id, v.username, v.display_name,
                       p.deletion_requested_at
                FROM event_photos ep
                JOIN events e ON e.id = ep.event_id
                JOIN photos p ON p.id = ep.photo_id
                JOIN visitors v ON v.id = p.visitor_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY ep.created_at DESC, ep.id DESC
                LIMIT 200';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Admin moderation: hide, remove, or restore (visible) an event_photo.
     */
    public static function adminSetStatus(PDO $pdo, int $eventPhotoId, string $status, int $adminId): bool
    {
        if (!in_array($status, ['visible', 'hidden', 'removed'], true)) {
            return false;
        }
        $sel = $pdo->prepare('SELECT event_id, photo_id FROM event_photos WHERE id = :id');
        $sel->execute([':id' => $eventPhotoId]);
        $row = $sel->fetch();
        if (!$row) {
            return false;
        }

        $upd = $pdo->prepare(
            'UPDATE event_photos SET admin_status = :status WHERE id = :id'
        );
        $upd->execute([':status' => $status, ':id' => $eventPhotoId]);

        $action = match ($status) {
            'hidden' => 'admin_hide',
            'removed' => 'admin_remove',
            default => 'admin_restore',
        };
        Logger::logAction($pdo, 'admin', $adminId, $action, (int) $row['event_id'], (int) $row['photo_id']);
        return true;
    }

    /**
     * Visitor deletes their own photo from an event (and globally if no other event references remain).
     */
    public static function visitorDeletePhoto(PDO $pdo, int $photoId, int $eventId, int $visitorId): array
    {
        $photo = self::findOwnedById($pdo, $photoId, $visitorId);
        if ($photo === null) {
            return ['ok' => false, 'error' => 'Photo not found or you do not own it.'];
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE photos SET deletion_requested_at = UTC_TIMESTAMP() WHERE id = :pid')
                ->execute([':pid' => $photoId]);

            $pdo->prepare('DELETE FROM event_photos WHERE event_id = :eid AND photo_id = :pid')
                ->execute([':eid' => $eventId, ':pid' => $photoId]);

            $remStmt = $pdo->prepare('SELECT COUNT(*) FROM event_photos WHERE photo_id = :pid');
            $remStmt->execute([':pid' => $photoId]);
            $remaining = (int) $remStmt->fetchColumn();

            if ($remaining === 0) {
                Storage::deletePhotoFile($photo['stored_name']);
                $pdo->prepare('UPDATE photos SET deleted_at = UTC_TIMESTAMP() WHERE id = :pid')
                    ->execute([':pid' => $photoId]);
            }

            Logger::logAction($pdo, 'visitor', $visitorId, 'visitor_delete', $eventId, $photoId);
            $pdo->commit();
            return ['ok' => true, 'error' => null];
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Purges pending deletion requests and photos past their event retention_days.
     * Returns ['deleted_photos' => int].
     */
    public static function runRetentionCleanup(PDO $pdo): array
    {
        // 1. Delete expired event_photos links based on each event's retention_days
        $pdo->exec(
            'DELETE ep FROM event_photos ep
             JOIN event_settings es ON es.event_id = ep.event_id
             WHERE ep.created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL es.retention_days DAY)'
        );

        // 2. Find photos with deletion_requested_at set OR with no remaining event_photos past default retention
        $candidates = $pdo->query(
            'SELECT p.id, p.stored_name
             FROM photos p
             WHERE p.deleted_at IS NULL
               AND (
                 p.deletion_requested_at IS NOT NULL
                 OR (
                   NOT EXISTS (SELECT 1 FROM event_photos ep WHERE ep.photo_id = p.id)
                   AND p.created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ' . DEFAULT_RETENTION_DAYS . ' DAY)
                 )
               )'
        )->fetchAll();

        $deleted = 0;
        $delLinks = $pdo->prepare('DELETE FROM event_photos WHERE photo_id = :pid');
        $markDeleted = $pdo->prepare('UPDATE photos SET deleted_at = UTC_TIMESTAMP() WHERE id = :pid');

        foreach ($candidates as $row) {
            $pid = (int) $row['id'];
            $delLinks->execute([':pid' => $pid]);
            if (Storage::deletePhotoFile($row['stored_name'])) {
                $markDeleted->execute([':pid' => $pid]);
                $deleted++;
            }
        }

        // 3. Housekeeping for old login_attempts and upload_requests (> 24h)
        $pdo->exec('DELETE FROM login_attempts WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY)');
        $pdo->exec('DELETE FROM upload_requests WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY)');

        return ['deleted_photos' => $deleted];
    }
}
