<?php
declare(strict_types=1);

require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/deletion.php';

/**
 * Cleanup (ARCHITECTURE.md section 6.4, assumptions R1 to R5 and V10).
 * It runs when the slideshow polls, at most once an hour, and the admin can run it on demand.
 */

/**
 * Runs the cleanup. Without $force it only runs if the last run was more than the interval ago,
 * and the run is claimed with one atomic update so only one request does it.
 * Returns ['ran' => bool, ...counts].
 */
function run_cleanup(PDO $pdo, array $rules, bool $force = false): array
{
    if ($force) {
        $pdo->exec("UPDATE settings SET setting_value = NOW() WHERE setting_key = 'last_cleanup_at'");
    } else {
        $claim = $pdo->prepare(
            "UPDATE settings SET setting_value = NOW() WHERE setting_key = 'last_cleanup_at' "
            . "AND STR_TO_DATE(setting_value, '%Y-%m-%d %H:%i:%s') <= NOW() - INTERVAL " . (int) $rules['cleanup_interval_seconds'] . ' SECOND'
        );
        $claim->execute();
        if ($claim->rowCount() !== 1) {
            return ['ran' => false];
        }
    }

    $grace = (int) $rules['empty_profile_grace_seconds'];
    $batch = (int) $rules['pending_deletion_batch_size'];
    $days = retention_days($pdo);
    $stats = [
        'ran' => true,
        'expired_photos' => 0,
        'empty_uploads' => 0,
        'empty_visitors' => 0,
        'staging_claimed' => 0,
        'files_processed' => 0,
        'idle_displays' => 0,
    ];

    // 1. Photos older than the retention period (R1 to R3).
    for ($round = 0; $round < 50; $round++) {
        $select = $pdo->query('SELECT id FROM photos WHERE uploaded_at <= NOW() - INTERVAL ' . $days . ' DAY LIMIT 200');
        $ids = $select->fetchAll(PDO::FETCH_COLUMN);
        if ($ids === []) {
            break;
        }
        $stats['expired_photos'] += delete_photos_by_ids($pdo, $ids);
    }

    // 2. Upload rows that have no photos left, once they are older than the grace period.
    $stats['empty_uploads'] = (int) $pdo->exec(
        'DELETE FROM uploads WHERE created_at < NOW() - INTERVAL ' . $grace . ' SECOND '
        . 'AND NOT EXISTS (SELECT 1 FROM photos WHERE photos.upload_id = uploads.id)'
    );

    // 3. Visitors with no photos, once their profile is older than the grace period (V10).
    $stats['empty_visitors'] = (int) $pdo->exec(
        'DELETE FROM visitors WHERE created_at < NOW() - INTERVAL ' . $grace . ' SECOND '
        . 'AND NOT EXISTS (SELECT 1 FROM photos WHERE photos.visitor_id = visitors.id)'
    );

    // 4a. Staging rows whose lease ran out: claim them with one atomic update (claim or abort).
    $expired = $pdo->query("SELECT id FROM pending_file_deletions WHERE reason = 'upload_staging' AND delete_after <= NOW() ORDER BY id LIMIT " . $batch);
    $claim = $pdo->prepare("UPDATE pending_file_deletions SET reason = 'abandoned_upload', delete_after = NOW() WHERE id = ? AND reason = 'upload_staging' AND delete_after <= NOW()");
    foreach ($expired->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $claim->execute([$id]);
        $stats['staging_claimed'] += $claim->rowCount();
    }

    // 4b. Files that are ready to be deleted. A file that a photo row still uses is never touched.
    $ready = $pdo->query(
        "SELECT file_name FROM pending_file_deletions WHERE reason IN ('deleted_photo', 'abandoned_upload') "
        . 'AND delete_after <= NOW() ORDER BY id LIMIT ' . $batch
    );
    $inUse = $pdo->prepare('SELECT COUNT(*) FROM photos WHERE file_name = ?');
    $forget = $pdo->prepare("DELETE FROM pending_file_deletions WHERE file_name = ? AND reason IN ('deleted_photo', 'abandoned_upload')");
    $toDelete = [];
    foreach ($ready->fetchAll(PDO::FETCH_COLUMN) as $fileName) {
        $inUse->execute([$fileName]);
        if ((int) $inUse->fetchColumn() > 0) {
            $forget->execute([$fileName]);
            continue;
        }
        $toDelete[] = $fileName;
    }
    finish_pending_deletions($pdo, $toDelete);
    $stats['files_processed'] = count($toDelete);

    // 5. Slideshow displays that have been idle for a long time.
    $stats['idle_displays'] = (int) $pdo->exec(
        'DELETE FROM displays WHERE last_seen_at < NOW() - INTERVAL ' . (int) $rules['display_idle_seconds'] . ' SECOND'
    );

    return $stats;
}

/**
 * Runs the cleanup if it is due. Errors are logged and never reach the slideshow.
 */
function maybe_run_cleanup(PDO $pdo, array $rules): void
{
    try {
        run_cleanup($pdo, $rules, false);
    } catch (Throwable $error) {
        error_log('Cleanup failed: ' . $error->getMessage());
    }
}
