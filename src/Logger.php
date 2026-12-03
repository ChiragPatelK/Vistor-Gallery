<?php
declare(strict_types=1);

/**
 * Audit logger for photo_action_logs and application error logging.
 */
final class Logger
{
    public static function logAction(
        PDO $pdo,
        string $actorType,
        int $actorId,
        string $action,
        ?int $eventId = null,
        ?int $photoId = null,
        ?string $note = null
    ): void {
        $stmt = $pdo->prepare(
            'INSERT INTO photo_action_logs (actor_type, actor_id, event_id, photo_id, action, note)
             VALUES (:actor_type, :actor_id, :event_id, :photo_id, :action, :note)'
        );
        $stmt->execute([
            ':actor_type' => $actorType,
            ':actor_id' => $actorId,
            ':event_id' => $eventId,
            ':photo_id' => $photoId,
            ':action' => substr($action, 0, 40),
            ':note' => $note !== null ? substr($note, 0, 255) : null,
        ]);
    }

    public static function error(string $message): void
    {
        error_log('[MemoryWall] ' . $message);
    }
}
