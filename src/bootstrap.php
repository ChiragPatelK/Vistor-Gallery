<?php
declare(strict_types=1);

/**
 * Loaded first by every page in public/.
 * It loads the code, checks the configuration, connects to the database and starts the session.
 * After it runs, the page can use $config, $rules and $pdo.
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/visitors.php';
require_once __DIR__ . '/images.php';
require_once __DIR__ . '/deletion.php';
require_once __DIR__ . '/uploads.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/admin.php';
require_once __DIR__ . '/admin_layout.php';
require_once __DIR__ . '/cleanup.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');

try {
    $config = app_config();
    $rules = $config['rules'];
    $pdo = db();
} catch (Throwable $setupError) {
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Setup problem</title></head>';
    echo '<body style="font-family: sans-serif; max-width: 40rem; margin: 3rem auto; padding: 0 1rem;">';
    echo '<h1>Setup problem</h1><p>The app is not set up correctly yet.</p>';
    echo '<pre style="white-space: pre-wrap;">' . e($setupError->getMessage()) . '</pre>';
    echo '<p>See the Setup section of the README.</p></body></html>';
    exit;
}

// The slideshow pages and its poll endpoint define SKIP_SESSION because they never use a session.
if (!defined('SKIP_SESSION')) {
    start_app_session();
}
