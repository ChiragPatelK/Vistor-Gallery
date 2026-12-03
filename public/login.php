<?php
declare(strict_types=1);

/**
 * Visitor login page (Step 2b).
 * Preserves ?t=<qr_token> so the visitor returns to the event after signing in.
 */

require_once __DIR__ . '/../src/bootstrap.php';

$token = input_string($_GET, 't');
if ($token === '' && is_post()) {
    $token = input_string($_POST, 't');
}
$token = preg_match('/^[a-f0-9]{32}$/', $token) === 1 ? $token : '';

if (Auth::visitorId() !== null) {
    redirect($token !== '' ? app_url('event.php?t=' . urlencode($token)) : app_url('index.php'));
}

$error = null;
$username = '';

if (is_post()) {
    Csrf::requireValid();
    $username = input_string($_POST, 'username');
    $password = input_string($_POST, 'password');

    $result = Auth::attemptVisitorLogin($pdo, $username, $password);
    if ($result['ok']) {
        flash('success', 'Welcome back!');
        redirect($token !== '' ? app_url('event.php?t=' . urlencode($token)) : app_url('index.php'));
    }
    $error = $result['error'];
}

$pageTitle = 'Sign In · MemoryWall Live';
require __DIR__ . '/../views/partials/header.php';
require __DIR__ . '/../views/visitor/login.php';
require __DIR__ . '/../views/partials/footer.php';
