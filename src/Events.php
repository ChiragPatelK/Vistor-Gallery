<?php
declare(strict_types=1);

/**
 * Events CRUD, transactional creation with settings, and token/key lookups.
 */
final class Events
{
    public static function listAll(PDO $pdo): array
    {
        $sql = 'SELECT e.*, es.seconds_per_photo, es.show_names, es.max_photos_per_visitor, es.retention_days,
                       (SELECT COUNT(*) FROM event_photos ep
                        JOIN photos p ON p.id = ep.photo_id
                        WHERE ep.event_id = e.id AND ep.consent_status = "granted"
                          AND ep.admin_status = "visible" AND p.deleted_at IS NULL) AS live_photo_count
                FROM events e
                JOIN event_settings es ON es.event_id = e.id
                ORDER BY e.created_at DESC, e.id DESC';
        return $pdo->query($sql)->fetchAll();
    }

    public static function findById(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT e.*, es.seconds_per_photo, es.show_names, es.max_photos_per_visitor, es.retention_days
             FROM events e
             JOIN event_settings es ON es.event_id = e.id
             WHERE e.id = :id'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function findByQrToken(PDO $pdo, string $token): ?array
    {
        if (preg_match('/^[a-f0-9]{32}$/', $token) !== 1) {
            return null;
        }
        $stmt = $pdo->prepare(
            'SELECT e.*, es.seconds_per_photo, es.show_names, es.max_photos_per_visitor, es.retention_days
             FROM events e
             JOIN event_settings es ON es.event_id = e.id
             WHERE e.qr_token = :token'
        );
        $stmt->execute([':token' => $token]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function findBySlugAndKey(PDO $pdo, string $slug, string $key): ?array
    {
        if ($slug === '' || preg_match('/^[a-f0-9]{32}$/', $key) !== 1) {
            return null;
        }
        $stmt = $pdo->prepare(
            'SELECT e.*, es.seconds_per_photo, es.show_names, es.max_photos_per_visitor, es.retention_days
             FROM events e
             JOIN event_settings es ON es.event_id = e.id
             WHERE e.slug = :slug AND e.display_key = :key'
        );
        $stmt->execute([':slug' => $slug, ':key' => $key]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function countLivePhotos(PDO $pdo, int $eventId): int
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*)
             FROM event_photos ep
             JOIN photos p ON p.id = ep.photo_id
             WHERE ep.event_id = :eid
               AND ep.consent_status = "granted"
               AND ep.admin_status = "visible"
               AND p.deleted_at IS NULL'
        );
        $stmt->execute([':eid' => $eventId]);
        return (int) $stmt->fetchColumn();
    }

    private static function makeUniqueSlug(PDO $pdo, string $title): string
    {
        $base = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $title) ?? '', '-'));
        if ($base === '') {
            $base = 'event';
        }
        $base = substr($base, 0, 100);
        $slug = $base;
        $stmt = $pdo->prepare('SELECT 1 FROM events WHERE slug = :slug');
        $stmt->execute([':slug' => $slug]);
        if ($stmt->fetchColumn()) {
            $slug = $base . '-' . bin2hex(random_bytes(3));
        }
        return $slug;
    }

    /**
     * Creates an event and its event_settings row in ONE transaction.
     * Returns ['ok' => bool, 'error' => ?string, 'event_id' => ?int].
     */
    public static function create(
        PDO $pdo,
        string $title,
        string $startsAt,
        string $status,
        bool $uploadsEnabled,
        int $secondsPerPhoto,
        int $adminId
    ): array {
        $title = trim($title);
        if (mb_strlen($title) < 2 || mb_strlen($title) > 120) {
            return ['ok' => false, 'error' => 'Event title must be between 2 and 120 characters.', 'event_id' => null];
        }
        if (!in_array($status, ['draft', 'live', 'closed'], true)) {
            $status = 'draft';
        }
        $secondsPerPhoto = max(2, min(60, $secondsPerPhoto));
        $startsAtVal = $startsAt !== '' ? date('Y-m-d H:i:s', strtotime($startsAt)) : null;

        $slug = self::makeUniqueSlug($pdo, $title);
        $qrToken = bin2hex(random_bytes(16));
        $displayKey = bin2hex(random_bytes(16));

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO events (title, slug, qr_token, display_key, status, uploads_enabled, starts_at)
                 VALUES (:title, :slug, :qr_token, :display_key, :status, :uploads_enabled, :starts_at)'
            );
            $stmt->execute([
                ':title' => $title,
                ':slug' => $slug,
                ':qr_token' => $qrToken,
                ':display_key' => $displayKey,
                ':status' => $status,
                ':uploads_enabled' => $uploadsEnabled ? 1 : 0,
                ':starts_at' => $startsAtVal,
            ]);
            $eventId = (int) $pdo->lastInsertId();

            $pdo->prepare(
                'INSERT INTO event_settings (event_id, seconds_per_photo, show_names, max_photos_per_visitor, retention_days)
                 VALUES (:eid, :sec, 1, :max_p, :ret)'
            )->execute([
                ':eid' => $eventId,
                ':sec' => $secondsPerPhoto,
                ':max_p' => DEFAULT_MAX_PHOTOS_PER_VISITOR,
                ':ret' => DEFAULT_RETENTION_DAYS,
            ]);

            Logger::logAction($pdo, 'admin', $adminId, 'event_created', $eventId, null, $title);
            $pdo->commit();

            return ['ok' => true, 'error' => null, 'event_id' => $eventId];
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function update(PDO $pdo, int $eventId, array $input, int $adminId): array
    {
        $title = trim((string) ($input['title'] ?? ''));
        if (mb_strlen($title) < 2 || mb_strlen($title) > 120) {
            return ['ok' => false, 'error' => 'Event title must be between 2 and 120 characters.'];
        }
        $status = in_array($input['status'] ?? '', ['draft', 'live', 'closed'], true) ? $input['status'] : 'draft';
        $uploadsEnabled = !empty($input['uploads_enabled']) ? 1 : 0;
        $secondsPerPhoto = max(2, min(60, (int) ($input['seconds_per_photo'] ?? DEFAULT_SECONDS_PER_PHOTO)));
        $showNames = !empty($input['show_names']) ? 1 : 0;
        $maxPhotos = max(1, min(100, (int) ($input['max_photos_per_visitor'] ?? DEFAULT_MAX_PHOTOS_PER_VISITOR)));
        $retentionDays = max(1, min(365, (int) ($input['retention_days'] ?? DEFAULT_RETENTION_DAYS)));

        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'UPDATE events SET title = :title, status = :status, uploads_enabled = :uploads WHERE id = :id'
            )->execute([
                ':title' => $title,
                ':status' => $status,
                ':uploads' => $uploadsEnabled,
                ':id' => $eventId,
            ]);

            $pdo->prepare(
                'UPDATE event_settings
                 SET seconds_per_photo = :sec, show_names = :names, max_photos_per_visitor = :max_p, retention_days = :ret
                 WHERE event_id = :eid'
            )->execute([
                ':sec' => $secondsPerPhoto,
                ':names' => $showNames,
                ':max_p' => $maxPhotos,
                ':ret' => $retentionDays,
                ':eid' => $eventId,
            ]);

            Logger::logAction($pdo, 'admin', $adminId, 'event_updated', $eventId, null, "status=$status");
            $pdo->commit();
            return ['ok' => true, 'error' => null];
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
