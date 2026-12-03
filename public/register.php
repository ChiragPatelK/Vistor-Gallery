<?php
declare(strict_types=1);

/**
 * Visitor registration page (Step 2a).
 * Preserves ?t=<qr_token> so the visitor returns to the event after registering.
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
$displayName = '';

if (is_post()) {
    Csrf::requireValid();
    $username = input_string($_POST, 'username');
    $displayName = input_string($_POST, 'display_name');
    $password = input_string($_POST, 'password');

    $result = Auth::registerVisitor($pdo, $username, $displayName, $password);
    if ($result['ok']) {
        flash('success', 'Account created! You are now signed in.');
        redirect($token !== '' ? app_url('event.php?t=' . urlencode($token)) : app_url('index.php'));
    }
    $error = $result['error'];
}

$pageTitle = 'Create Account · MemoryWall Live';
require __DIR__ . '/../views/partials/header.php';
require __DIR__ . '/../views/visitor/register.php';
require __DIR__ . '/../views/partials/footer.php';
