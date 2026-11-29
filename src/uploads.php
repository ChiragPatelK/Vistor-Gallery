<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/images.php';

/**
 * Photo uploads (ARCHITECTURE.md section 6.2).
 * Validate on the server, stage the file names, save the resized files, then in one transaction
 * lock the visitor, check the limits, claim the staging rows, take the next completion number
 * and insert the upload and photo rows. An upload is all or nothing (P5).
 */

/**
 * Raised inside the upload transaction when a rule stops the upload. The message is shown to the visitor.
 */
class UploadRejected extends RuntimeException
{
}

/**
 * Turns PHP's $_FILES structure for a multiple file input into a simple list.
 * Empty file slots are skipped. With $requireUploaded, files PHP did not receive through an HTTP upload are refused.
 * Each entry has name, tmp_name, size and error.
 */
function normalize_files(?array $field, bool $requireUploaded): array
{
    if ($field === null || !isset($field['name']) || !is_array($field['name'])) {
        return [];
    }

    $files = [];
    foreach ($field['name'] as $index => $name) {
        $error = (int) ($field['error'][$index] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        $tmpName = (string) ($field['tmp_name'][$index] ?? '');
        if ($requireUploaded && $error === UPLOAD_ERR_OK && !is_uploaded_file($tmpName)) {
            $error = UPLOAD_ERR_CANT_WRITE;
        }

        $files[] = [
            'name' => (string) $name,
            'tmp_name' => $tmpName,
            'size' => (int) ($field['size'][$index] ?? 0),
            'error' => $error,
        ];
    }

    return $files;
}

/**
 * Checks every file on the server (P1, P2, P3). Returns ['errors' => string[], 'mimes' => [index => mime type]].
 * Nothing is saved here. Any error means the whole upload is refused.
 */
function inspect_upload_files(array $files, array $rules): array
{
    $count = count($files);
    $maxFiles = (int) $rules['max_files_per_upload'];
    $maxMegabytes = (int) ($rules['max_file_bytes'] / (1024 * 1024));

    if ($count === 0) {
        return ['errors' => ['Please choose at least one photo.'], 'mimes' => []];
    }
    if ($count > $maxFiles) {
        return ['errors' => ["You can upload at most $maxFiles photos at a time."], 'mimes' => []];
    }

    $errors = [];
    $mimes = [];

    foreach ($files as $index => $file) {
        $label = '"' . mb_substr(basename($file['name']), 0, 40) . '"';
        $code = (int) $file['error'];

        if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
            $errors[] = "$label is larger than the $maxMegabytes MB limit.";
            continue;
        }
        if ($code !== UPLOAD_ERR_OK) {
            $errors[] = "$label could not be uploaded. Please try again.";
            continue;
        }

        $size = is_file($file['tmp_name']) ? (int) filesize($file['tmp_name']) : 0;
        if ($size > (int) $rules['max_file_bytes']) {
            $errors[] = "$label is larger than the $maxMegabytes MB limit.";
            continue;
        }

        $result = inspect_image($file['tmp_name'], $rules['allowed_mime_types']);
        if (!$result['ok']) {
            $errors[] = "$label " . $result['error'];
            continue;
        }

        $mimes[$index] = $result['mime'];
    }

    return ['errors' => $errors, 'mimes' => $mimes];
}

/**
 * Seconds the visitor still has to wait before the next upload (P4). 0 when they can upload now.
 */
function upload_cooldown_remaining(PDO $pdo, int $visitorId, array $rules): int
{
    $statement = $pdo->prepare('SELECT TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) FROM uploads WHERE visitor_id = ?');
    $statement->execute([$visitorId]);
    $elapsed = $statement->fetchColumn();

    if ($elapsed === false || $elapsed === null) {
        return 0;
    }

    return max(0, (int) $rules['upload_cooldown_seconds'] - (int) $elapsed);
}

/**
 * How many of the visitor's photos count toward the 15 photo limit (P3).
 * Hidden photos count. Only expired photos stop counting (deleted photos no longer exist).
 */
function visitor_photo_count(PDO $pdo, int $visitorId, int $retentionDays): int
{
    $statement = $pdo->prepare(
        'SELECT COUNT(*) FROM photos WHERE visitor_id = ? AND uploaded_at > NOW() - INTERVAL ' . $retentionDays . ' DAY'
    );
    $statement->execute([$visitorId]);

    return (int) $statement->fetchColumn();
}

function photo_limit_message(int $existing, int $adding, array $rules): string
{
    $limit = (int) $rules['max_photos_per_visitor'];
    $room = max(0, $limit - $existing);

    return "You can have at most $limit photos at a time. You have $existing and tried to add $adding, so you can add $room more. "
        . 'Delete some photos on the My photos page to make room.';
}

function upload_failure(array $errors): array
{
    return ['ok' => false, 'errors' => array_values($errors), 'count' => 0];
}

/**
 * Removes the files of an upload that did not complete and its staging records.
 * If a file cannot be deleted, its staging row stays so cleanup can remove it later.
 */
function abort_upload(PDO $pdo, array $fileNames): void
{
    $forget = $pdo->prepare("DELETE FROM pending_file_deletions WHERE file_name = ? AND reason = 'upload_staging'");

    foreach ($fileNames as $fileName) {
        $path = photo_path((string) $fileName);
        if ($path !== null && is_file($path) && !@unlink($path)) {
            continue;
        }
        $forget->execute([$fileName]);
    }
}

/**
 * Stores an upload for a visitor. $files comes from normalize_files().
 * Returns ['ok' => bool, 'errors' => string[], 'count' => int].
 */
function store_upload(PDO $pdo, int $visitorId, array $files, bool $consent, array $rules): array
{
    if (!$consent) {
        return upload_failure(['Please tick the consent box before uploading.']);
    }

    $inspection = inspect_upload_files($files, $rules);
    if ($inspection['errors'] !== []) {
        return upload_failure($inspection['errors']);
    }

    $consentedAt = gmdate('Y-m-d H:i:s');
    $count = count($files);
    $days = retention_days($pdo);

    // Quick checks to avoid wasted work. The final checks run again under the lock below.
    $wait = upload_cooldown_remaining($pdo, $visitorId, $rules);
    if ($wait > 0) {
        return upload_failure(['Please wait ' . describe_wait($wait) . ' before uploading again.']);
    }
    $existing = visitor_photo_count($pdo, $visitorId, $days);
    if ($existing + $count > (int) $rules['max_photos_per_visitor']) {
        return upload_failure([photo_limit_message($existing, $count, $rules)]);
    }

    $directory = uploads_dir();
    if (!is_dir($directory) || !is_writable($directory)) {
        return upload_failure(['Photos cannot be saved right now because the uploads folder is not writable.']);
    }

    // Stage the file names, so cleanup can remove stray files if this request crashes (T1).
    $leaseSeconds = (int) $rules['upload_lease_seconds'];
    $fileNames = [];
    $stage = $pdo->prepare("INSERT INTO pending_file_deletions (file_name, reason, delete_after) VALUES (?, 'upload_staging', NOW() + INTERVAL $leaseSeconds SECOND)");
    for ($i = 0; $i < $count; $i++) {
        $fileName = random_photo_filename();
        $stage->execute([$fileName]);
        $fileNames[] = $fileName;
    }

    // Resize and save every file, keeping the lease alive.
    $heartbeat = $pdo->prepare("UPDATE pending_file_deletions SET delete_after = NOW() + INTERVAL $leaseSeconds SECOND WHERE file_name = ? AND reason = 'upload_staging'");
    foreach ($files as $index => $file) {
        $heartbeat->execute([$fileNames[$index]]);

        $result = process_image(
            $file['tmp_name'],
            $directory . '/' . $fileNames[$index],
            $inspection['mimes'][$index],
            (int) $rules['image_max_side_px']
        );

        if (!$result['ok']) {
            abort_upload($pdo, $fileNames);
            $label = '"' . mb_substr(basename($file['name']), 0, 40) . '"';
            return upload_failure(["$label " . $result['error']]);
        }
    }

    $heartbeat->execute([$fileNames[0]]);

    try {
        $pdo->beginTransaction();

        // Lock only this visitor, so two uploads from the same visitor queue up here.
        $lock = $pdo->prepare('SELECT id FROM visitors WHERE id = ? FOR UPDATE');
        $lock->execute([$visitorId]);
        if ($lock->fetchColumn() === false) {
            throw new UploadRejected('Your account was not found. Please sign in again.');
        }

        $wait = upload_cooldown_remaining($pdo, $visitorId, $rules);
        if ($wait > 0) {
            throw new UploadRejected('Please wait ' . describe_wait($wait) . ' before uploading again.');
        }

        $existing = visitor_photo_count($pdo, $visitorId, $days);
        if ($existing + $count > (int) $rules['max_photos_per_visitor']) {
            throw new UploadRejected(photo_limit_message($existing, $count, $rules));
        }

        // Claim the staging rows. If cleanup already took one, this upload must stop (claim or abort).
        $claim = $pdo->prepare("DELETE FROM pending_file_deletions WHERE file_name = ? AND reason = 'upload_staging'");
        foreach ($fileNames as $fileName) {
            $claim->execute([$fileName]);
            if ($claim->rowCount() !== 1) {
                throw new UploadRejected('The upload took too long and was cancelled. Please try again.');
            }
        }

        // Take the next completion number. The row stays locked until the commit, so numbers are handed out in order.
        $updated = $pdo->exec("UPDATE settings SET setting_value = LAST_INSERT_ID(CAST(setting_value AS UNSIGNED) + 1) WHERE setting_key = 'upload_seq'");
        if ($updated === 0) {
            throw new RuntimeException('The settings table has no upload_seq row. Run php bin/install.php.');
        }
        $sequence = (int) $pdo->query('SELECT LAST_INSERT_ID()')->fetchColumn();

        $insertUpload = $pdo->prepare('INSERT INTO uploads (visitor_id, completion_seq, consented_at, photo_count) VALUES (?, ?, ?, ?)');
        $insertUpload->execute([$visitorId, $sequence, $consentedAt, $count]);
        $uploadId = (int) $pdo->lastInsertId();

        $insertPhoto = $pdo->prepare('INSERT INTO photos (visitor_id, upload_id, file_name) VALUES (?, ?, ?)');
        foreach ($fileNames as $fileName) {
            $insertPhoto->execute([$visitorId, $uploadId, $fileName]);
        }

        $pdo->commit();
    } catch (UploadRejected $rejected) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        abort_upload($pdo, $fileNames);
        return upload_failure([$rejected->getMessage()]);
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        abort_upload($pdo, $fileNames);
        throw $error;
    }

    return ['ok' => true, 'errors' => [], 'count' => $count];
}

/**
 * The visitor's own photos that have not expired, newest first, for the My photos page (C4, V12).
 * Each entry has id, file_name, is_hidden and hours_left.
 */
function list_visitor_photos(PDO $pdo, int $visitorId, int $retentionDays): array
{
    $statement = $pdo->prepare(
        'SELECT id, file_name, is_hidden, '
        . 'GREATEST(0, TIMESTAMPDIFF(HOUR, NOW(), DATE_ADD(uploaded_at, INTERVAL ' . $retentionDays . ' DAY))) AS hours_left '
        . 'FROM photos WHERE visitor_id = ? AND uploaded_at > NOW() - INTERVAL ' . $retentionDays . ' DAY '
        . 'ORDER BY uploaded_at DESC, id DESC'
    );
    $statement->execute([$visitorId]);

    return $statement->fetchAll();
}
