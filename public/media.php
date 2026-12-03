<?php
declare(strict_types=1);

/**
 * Private photo delivery endpoint.
 * Serves a photo only if:
 *   1) ?ep=<id>&key=<display_key> is an eligible photo for a live event display, OR
 *   2) ?p=<photo_id> belongs to the logged-in visitor OR an admin is logged in.
 */

require_once __DIR__ . '/../src/bootstrap.php';

$epId = (int) ($_GET['ep'] ?? 0);
$displayKey = input_string($_GET, 'key');
$photoId = (int) ($_GET['p'] ?? 0);

$row = null;

if ($epId > 0 && preg_match('/^[a-f0-9]{32}$/', $displayKey) === 1) {
    $stmt = $pdo->prepare(
        'SELECT p.stored_name, p.mime
         FROM event_photos ep
         JOIN events e ON e.id = ep.event_id
         JOIN photos p ON p.id = ep.photo_id
         WHERE ep.id = :ep_id
           AND e.display_key = :dkey
           AND e.status = "live"
           AND ep.consent_status = "granted"
           AND ep.admin_status = "visible"
           AND p.deleted_at IS NULL
           AND p.deletion_requested_at IS NULL'
    );
    $stmt->execute([':ep_id' => $epId, ':dkey' => $displayKey]);
    $row = $stmt->fetch() ?: null;
} elseif ($photoId > 0) {
    $isAdmin = Auth::adminId() !== null;
    $visitorId = Auth::visitorId();

    if ($isAdmin) {
        $stmt = $pdo->prepare('SELECT stored_name, mime FROM photos WHERE id = :pid AND deleted_at IS NULL');
        $stmt->execute([':pid' => $photoId]);
        $row = $stmt->fetch() ?: null;
    } elseif ($visitorId !== null) {
        $stmt = $pdo->prepare('SELECT stored_name, mime FROM photos WHERE id = :pid AND visitor_id = :vid AND deleted_at IS NULL');
        $stmt->execute([':pid' => $photoId, ':vid' => $visitorId]);
        $row = $stmt->fetch() ?: null;
    }
}

if ($row === null) {
    http_response_code(403);
    exit('Forbidden');
}

$path = Storage::photoPath($row['stored_name']);
if (!is_file($path) || !is_readable($path)) {
    http_response_code(404);
    exit('Not found');
}

header('Content-Type: ' . $row['mime']);
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
readfile($path);
exit;
