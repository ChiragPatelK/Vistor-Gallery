<?php
declare(strict_types=1);

/**
 * Admin login page (separate session key from visitors).
 */

require_once __DIR__ . '/../../src/bootstrap.php';

if (Auth::adminId() !== null) {
    redirect(app_url('admin/index.php'));
}

$error = null;
$username = '';

if (is_post()) {
    Csrf::requireValid();
    $username = input_string($_POST, 'username');
    $password = input_string($_POST, 'password');

    $result = Auth::attemptAdminLogin($pdo, $username, $password);
    if ($result['ok']) {
        flash('success', 'Signed in to admin dashboard.');
        redirect(app_url('admin/index.php'));
    }
    $error = $result['error'];
}

$pageTitle = 'Admin Sign In · MemoryWall Live';
require __DIR__ . '/../../views/partials/header.php';
require __DIR__ . '/../../views/admin/login.php';
require __DIR__ . '/../../views/partials/footer.php';
