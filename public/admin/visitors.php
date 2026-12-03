<?php
declare(strict_types=1);

/**
 * Admin visitors list with search and photo counts.
 */

require_once __DIR__ . '/../../src/bootstrap.php';

$admin = Auth::requireAdmin($pdo);
$search = trim(input_string($_GET, 'q'));

$sql = 'SELECT v.id, v.username, v.display_name, v.created_at, v.last_login_at,
               (SELECT COUNT(*) FROM photos p WHERE p.visitor_id = v.id AND p.deleted_at IS NULL) AS photo_count
        FROM visitors v';
$params = [];
if ($search !== '') {
    $sql .= ' WHERE v.username LIKE :q1 OR v.display_name LIKE :q2';
    $params[':q1'] = '%' . $search . '%';
    $params[':q2'] = '%' . $search . '%';
}
$sql .= ' ORDER BY v.created_at DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$visitors = $stmt->fetchAll();

$pageTitle = 'Visitors · MemoryWall Admin';
$activeNav = 'visitors';
require __DIR__ . '/../../views/partials/admin_header.php';
require __DIR__ . '/../../views/admin/visitors.php';
require __DIR__ . '/../../views/partials/admin_footer.php';
