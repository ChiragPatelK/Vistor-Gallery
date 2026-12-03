<?php
declare(strict_types=1);

/**
 * Handles photo upload validation, GD re-encoding (EXIF/GPS strip + resize),
 * private storage, per-visitor limit locking, and request_id idempotency.
 */
final class Uploads
{
    public static function newRequestId(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * Normalizes $_FILES['photos'] into a list of single-file arrays.
     */
    private static function normalizeFiles(array $files): array
    {
        if (!isset($files['name']) || !is_array($files['name'])) {
            return [];
        }
        $list = [];
        foreach ($files['name'] as $i => $name) {
            if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $list[] = [
                'name' => (string) $name,
                'tmp_name' => (string) ($files['tmp_name'][$i] ?? ''),
                'error' => (int) ($files['error'][$i] ?? UPLOAD_ERR_NO_FILE),
                'size' => (int) ($files['size'][$i] ?? 0),
            ];
        }
        return $list;
    }

    /**
     * Validates a single uploaded file and re-encodes it as a clean JPEG in tempDir().
     * Returns ['ok' => bool, 'error' => ?string, 'temp_path' => ?string, 'stored_name' => ?string, 'width' => int, 'height' => int, 'size_bytes' => int].
     */
    private static function processOneFile(array $file): array
    {
        $bad = static fn (string $msg): array => [
            'ok' => false, 'error' => $msg, 'temp_path' => null,
            'stored_name' => null, 'width' => 0, 'height' => 0, 'size_bytes' => 0,
        ];

        $label = $file['name'] !== '' ? $file['name'] : 'Photo';

        if ($file['error'] !== UPLOAD_ERR_OK) {
            return $bad("$label failed to upload (error code {$file['error']}).");
        }
        if ($file['size'] <= 0 || $file['size'] > MAX_FILE_BYTES) {
            return $bad("$label must be under 5 MB.");
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ALLOWED_EXTENSIONS, true)) {
            return $bad("$label must be a JPG, PNG, or WebP file.");
        }

        if (!is_uploaded_file($file['tmp_name']) && !is_file($file['tmp_name'])) {
            return $bad("$label temporary file is missing.");
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        if (!is_string($mime) || !in_array($mime, ALLOWED_MIME_TYPES, true)) {
            return $bad("$label is not a valid JPG, PNG, or WebP image.");
        }

        $info = @getimagesize($file['tmp_name']);
        if ($info === false || empty($info[0]) || empty($info[1])) {
            return $bad("$label could not be read as an image.");
        }
        $srcW = (int) $info[0];
        $srcH = (int) $info[1];
        if ($srcW * $srcH > IMAGE_MAX_PIXELS) {
            return $bad("$label resolution is too large.");
        }

        $srcImg = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($file['tmp_name']),
            'image/png' => @imagecreatefrompng($file['tmp_name']),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file['tmp_name']) : false,
            default => false,
        };
        if (!$srcImg) {
            return $bad("$label could not be decoded.");
        }

        // Fix EXIF orientation for JPEGs before stripping metadata
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($file['tmp_name']);
            $orientation = (int) ($exif['Orientation'] ?? 1);
            $rotated = match ($orientation) {
                3 => imagerotate($srcImg, 180, 0),
                6 => imagerotate($srcImg, -90, 0),
                8 => imagerotate($srcImg, 90, 0),
                default => false,
            };
            if ($rotated !== false) {
                imagedestroy($srcImg);
                $srcImg = $rotated;
                $srcW = imagesx($srcImg);
                $srcH = imagesy($srcImg);
            }
        }

        // Resize proportionally to max IMAGE_MAX_SIDE_PX
        $scale = min(1.0, IMAGE_MAX_SIDE_PX / max($srcW, $srcH));
        $dstW = max(1, (int) round($srcW * $scale));
        $dstH = max(1, (int) round($srcH * $scale));

        $dstImg = imagecreatetruecolor($dstW, $dstH);
        // White background for transparent PNG/WebP
        $white = imagecolorallocate($dstImg, 255, 255, 255);
        imagefill($dstImg, 0, 0, $white);
        imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
        imagedestroy($srcImg);

        Storage::ensureDirs();
        $storedName = bin2hex(random_bytes(16)) . '.jpg';
        $tempPath = Storage::tempDir() . '/' . $storedName;

        $saved = imagejpeg($dstImg, $tempPath, IMAGE_JPEG_QUALITY);
        imagedestroy($dstImg);

        if (!$saved || !is_file($tempPath)) {
            @unlink($tempPath);
            return $bad("Could not save processed copy of $label.");
        }

        return [
            'ok' => true,
            'error' => null,
            'temp_path' => $tempPath,
            'stored_name' => $storedName,
            'width' => $dstW,
            'height' => $dstH,
            'size_bytes' => (int) filesize($tempPath),
        ];
    }

    /**
     * Handles an idempotent multi-photo upload for one visitor into one live event.
     * Returns ['ok' => bool, 'error' => ?string, 'count' => int, 'duplicate' => bool].
     */
    public static function handleBatch(
        PDO $pdo,
        array $event,
        int $visitorId,
        string $requestId,
        bool $consentChecked,
        array $rawFiles
    ): array {
        if (preg_match('/^[a-f0-9]{32}$/', $requestId) !== 1) {
            return ['ok' => false, 'error' => 'Invalid upload request ID. Please reload and try again.', 'count' => 0, 'duplicate' => false];
        }

        // 1. Idempotency check
        $insReq = $pdo->prepare(
            'INSERT IGNORE INTO upload_requests (request_id, visitor_id, event_id, status)
             VALUES (:rid, :vid, :eid, "processing")'
        );
        $insReq->execute([':rid' => $requestId, ':vid' => $visitorId, ':eid' => (int) $event['id']]);

        if ($insReq->rowCount() === 0) {
            $sel = $pdo->prepare('SELECT visitor_id, event_id, status, result_json FROM upload_requests WHERE request_id = :rid');
            $sel->execute([':rid' => $requestId]);
            $prev = $sel->fetch();
            if ($prev && (int) $prev['visitor_id'] === $visitorId && (int) $prev['event_id'] === (int) $event['id']) {
                if ($prev['status'] === 'done' && is_string($prev['result_json'])) {
                    $decoded = json_decode($prev['result_json'], true);
                    if (is_array($decoded)) {
                        $decoded['duplicate'] = true;
                        return $decoded;
                    }
                }
                if ($prev['status'] === 'processing') {
                    return ['ok' => false, 'error' => 'This upload is already being processed.', 'count' => 0, 'duplicate' => true];
                }
            }
            return ['ok' => false, 'error' => 'Upload request already used. Please reload the page.', 'count' => 0, 'duplicate' => true];
        }

        $failRequest = static function (string $error) use ($pdo, $requestId): array {
            $res = ['ok' => false, 'error' => $error, 'count' => 0, 'duplicate' => false];
            $pdo->prepare('UPDATE upload_requests SET status = "failed", result_json = :res WHERE request_id = :rid')
                ->execute([':res' => json_encode($res), ':rid' => $requestId]);
            return $res;
        };

        if ($event['status'] !== 'live' || (int) $event['uploads_enabled'] !== 1) {
            return $failRequest('Uploads are closed for this event.');
        }
        if (!$consentChecked) {
            return $failRequest('Please tick the consent checkbox to allow your photos on the screen.');
        }

        $files = self::normalizeFiles($rawFiles);
        if ($files === []) {
            return $failRequest('Please select at least one photo to upload.');
        }
        if (count($files) > MAX_FILES_PER_UPLOAD) {
            return $failRequest('You can upload at most ' . MAX_FILES_PER_UPLOAD . ' photos at a time.');
        }

        $processed = [];
        $cleanupTemps = static function () use (&$processed): void {
            foreach ($processed as $item) {
                if (!empty($item['temp_path']) && is_file($item['temp_path'])) {
                    @unlink($item['temp_path']);
                }
                if (!empty($item['final_path']) && is_file($item['final_path'])) {
                    @unlink($item['final_path']);
                }
            }
        };

        foreach ($files as $file) {
            $one = self::processOneFile($file);
            if (!$one['ok']) {
                $cleanupTemps();
                return $failRequest($one['error']);
            }
            $processed[] = $one;
        }

        // 2. Transactional DB insert with FOR UPDATE lock on visitor row
        $pdo->beginTransaction();
        try {
            $lockStmt = $pdo->prepare('SELECT id FROM visitors WHERE id = :vid FOR UPDATE');
            $lockStmt->execute([':vid' => $visitorId]);

            $existingCount = Photos::countVisitorPhotosInEvent($pdo, $visitorId, (int) $event['id']);
            $maxAllowed = (int) $event['max_photos_per_visitor'];
            if ($existingCount + count($processed) > $maxAllowed) {
                $pdo->rollBack();
                $cleanupTemps();
                $remaining = max(0, $maxAllowed - $existingCount);
                return $failRequest("You can have at most $maxAllowed photos in this event ($remaining slots left).");
            }

            $insPhoto = $pdo->prepare(
                'INSERT INTO photos (visitor_id, stored_name, mime, width, height, size_bytes)
                 VALUES (:vid, :name, "image/jpeg", :w, :h, :size)'
            );
            $insEp = $pdo->prepare(
                'INSERT INTO event_photos (event_id, photo_id, consent_status, consent_at, eligible_at, admin_status)
                 VALUES (:eid, :pid, "granted", UTC_TIMESTAMP(), UTC_TIMESTAMP(3), "visible")'
            );

            foreach ($processed as &$item) {
                $finalPath = Storage::photoPath($item['stored_name']);
                if (!@rename($item['temp_path'], $finalPath)) {
                    throw new RuntimeException('Failed to move photo into private storage.');
                }
                $item['final_path'] = $finalPath;

                $insPhoto->execute([
                    ':vid' => $visitorId,
                    ':name' => $item['stored_name'],
                    ':w' => $item['width'],
                    ':h' => $item['height'],
                    ':size' => $item['size_bytes'],
                ]);
                $photoId = (int) $pdo->lastInsertId();

                $insEp->execute([
                    ':eid' => (int) $event['id'],
                    ':pid' => $photoId,
                ]);

                Logger::logAction($pdo, 'visitor', $visitorId, 'photo_uploaded', (int) $event['id'], $photoId);
            }
            unset($item);

            $result = ['ok' => true, 'error' => null, 'count' => count($processed), 'duplicate' => false];
            $pdo->prepare('UPDATE upload_requests SET status = "done", result_json = :res WHERE request_id = :rid')
                ->execute([':res' => json_encode($result), ':rid' => $requestId]);

            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            $pdo->rollBack();
            $cleanupTemps();
            Logger::error('Upload transaction failed: ' . $e->getMessage());
            return $failRequest('Could not save your photos. Please try again.');
        }
    }
}
