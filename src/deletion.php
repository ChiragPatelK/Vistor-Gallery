<?php
declare(strict_types=1);

require_once __DIR__ . '/images.php';

/**
 * Deleting photos (ARCHITECTURE.md section 6.3).
 * Database cascades remove rows but not files, so the file names are first recorded in
 * pending_file_deletions in the same transaction that deletes the photo rows.
 * A PHP crash after the commit therefore cannot leave an untracked file: cleanup retries it.
 */

/**
 * The full path of a stored photo, or null when the file name is not one the app creates.
 */
function photo_path(string $fileName): ?string
{
    if (!valid_photo_filename($fileName)) {
        return null;
    }

    return uploads_dir() . '/' . $fileName;
}

/**
 * Deletes the files named in $fileNames and removes their pending records.
 * A file that is already missing counts as deleted. A failure keeps the record and counts the attempt.
 */
function finish_pending_deletions(PDO $pdo, array $fileNames): void
{
    $done = $pdo->prepare("DELETE FROM pending_file_deletions WHERE file_name = ? AND reason IN ('deleted_photo', 'abandoned_upload')");
    $failed = $pdo->prepare('UPDATE pending_file_deletions SET attempts = attempts + 1, last_error = ? WHERE file_name = ?');

    foreach ($fileNames as $fileName) {
        $fileName = (string) $fileName;
        $path = photo_path($fileName);
        $error = null;

        if ($path === null) {
            $error = 'Unexpected file name.';
        } elseif (is_file($path) && !@unlink($path)) {
            $error = 'The file could not be deleted.';
        }

        if ($error === null) {
            $done->execute([$fileName]);
        } else {
            $failed->execute([$error, $fileName]);
        }
    }
}

/**
 * Deletes some of a visitor's own photos. Only photos that belong to $visitorId are touched (V12).
 * Returns how many photos were deleted.
 */
function delete_own_photos(PDO $pdo, int $visitorId, array $photoIds): int
{
    $photoIds = array_values(array_unique(array_map('intval', $photoIds)));
    if ($photoIds === []) {
        return 0;
    }

    $placeholders = implode(',', array_fill(0, count($photoIds), '?'));
    $fileNames = [];
    $deleted = 0;

    $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare('SELECT id FROM visitors WHERE id = ? FOR UPDATE');
        $lock->execute([$visitorId]);
        $lock->fetchColumn();

        $select = $pdo->prepare("SELECT file_name FROM photos WHERE visitor_id = ? AND id IN ($placeholders)");
        $select->execute(array_merge([$visitorId], $photoIds));
        $fileNames = $select->fetchAll(PDO::FETCH_COLUMN);

        if ($fileNames !== []) {
            $queue = $pdo->prepare(
                "INSERT INTO pending_file_deletions (file_name, reason, delete_after) VALUES (?, 'deleted_photo', NOW()) "
                . "ON DUPLICATE KEY UPDATE reason = 'deleted_photo', delete_after = NOW()"
            );
            foreach ($fileNames as $fileName) {
                $queue->execute([$fileName]);
            }

            $delete = $pdo->prepare("DELETE FROM photos WHERE visitor_id = ? AND id IN ($placeholders)");
            $delete->execute(array_merge([$visitorId], $photoIds));
            $deleted = $delete->rowCount();
        }

        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }

    finish_pending_deletions($pdo, $fileNames);

    return $deleted;
}

/**
 * Deletes photos by id, whoever owns them. Used by the admin, by cleanup and by the slideshow
 * self-healing of broken images. It uses the same pending-deletion outbox as delete_own_photos().
 * Returns how many photos were deleted.
 */
function delete_photos_by_ids(PDO $pdo, array $photoIds): int
{
    $photoIds = array_values(array_unique(array_map('intval', $photoIds)));
    if ($photoIds === []) {
        return 0;
    }

    $placeholders = implode(',', array_fill(0, count($photoIds), '?'));
    $fileNames = [];
    $deleted = 0;

    $pdo->beginTransaction();
    try {
        $select = $pdo->prepare("SELECT file_name FROM photos WHERE id IN ($placeholders) FOR UPDATE");
        $select->execute($photoIds);
        $fileNames = $select->fetchAll(PDO::FETCH_COLUMN);

        if ($fileNames !== []) {
            $queue = $pdo->prepare(
                "INSERT INTO pending_file_deletions (file_name, reason, delete_after) VALUES (?, 'deleted_photo', NOW()) "
                . "ON DUPLICATE KEY UPDATE reason = 'deleted_photo', delete_after = NOW()"
            );
            foreach ($fileNames as $fileName) {
                $queue->execute([$fileName]);
            }

            $delete = $pdo->prepare("DELETE FROM photos WHERE id IN ($placeholders)");
            $delete->execute($photoIds);
            $deleted = $delete->rowCount();
        }

        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }

    finish_pending_deletions($pdo, $fileNames);

    return $deleted;
}

/**
 * Deletes a visitor and all their photos (admin action, C5). The visitor row is deleted and the
 * database cascades to their uploads, photos and play markers. The files are recorded in the outbox first.
 * Returns true when the visitor existed.
 */
function delete_visitor_with_files(PDO $pdo, int $visitorId): bool
{
    $fileNames = [];

    $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare('SELECT id FROM visitors WHERE id = ? FOR UPDATE');
        $lock->execute([$visitorId]);
        if ($lock->fetchColumn() === false) {
            $pdo->commit();
            return false;
        }

        $select = $pdo->prepare('SELECT file_name FROM photos WHERE visitor_id = ?');
        $select->execute([$visitorId]);
        $fileNames = $select->fetchAll(PDO::FETCH_COLUMN);

        $queue = $pdo->prepare(
            "INSERT INTO pending_file_deletions (file_name, reason, delete_after) VALUES (?, 'deleted_photo', NOW()) "
            . "ON DUPLICATE KEY UPDATE reason = 'deleted_photo', delete_after = NOW()"
        );
        foreach ($fileNames as $fileName) {
            $queue->execute([$fileName]);
        }

        $pdo->prepare('DELETE FROM visitors WHERE id = ?')->execute([$visitorId]);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }

    finish_pending_deletions($pdo, $fileNames);

    return true;
}

/**
 * Checks a photo whose image could not be shown on a display (ARCHITECTURE.md section 9).
 * If its file is missing, unreadable or not a valid image, the photo is removed through the deletion routine.
 * Returns true when the photo was removed.
 */
function heal_broken_photo(PDO $pdo, int $photoId): bool
{
    $statement = $pdo->prepare('SELECT file_name FROM photos WHERE id = ?');
    $statement->execute([$photoId]);
    $fileName = $statement->fetchColumn();
    if ($fileName === false) {
        return false;
    }

    $path = photo_path((string) $fileName);
    $broken = $path === null || !is_file($path) || !is_readable($path) || @getimagesize($path) === false;
    if (!$broken) {
        return false;
    }

    return delete_photos_by_ids($pdo, [$photoId]) > 0;
}
