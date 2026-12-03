<?php
declare(strict_types=1);

/**
 * Bootstrap loaded by every public/ entrypoint.
 * Initializes config, PDO connection, security headers, and session.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/Db.php';
require_once __DIR__ . '/Csrf.php';
require_once __DIR__ . '/Storage.php';
require_once __DIR__ . '/Logger.php';
require_once __DIR__ . '/Qr.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/Events.php';
require_once __DIR__ . '/Photos.php';
require_once __DIR__ . '/Consent.php';
require_once __DIR__ . '/Uploads.php';
require_once __DIR__ . '/Slideshow.php';

if (PHP_SAPI !== 'cli') {
    send_security_headers();
}

try {
    $config = app_config();
    $pdo = Db::pdo();
} catch (Throwable $setupError) {
    error_log('App setup error: ' . $setupError->getMessage());
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Setup required</title></head>';
    echo '<body><h1>Setup required</h1><p>The application is not configured yet or cannot reach MySQL.</p>';
    echo '<p>Check your <code>.env</code> file and run <code>php bin/install.php</code>.</p></body></html>';
    exit;
}

if (PHP_SAPI !== 'cli' && !defined('SKIP_SESSION')) {
    start_app_session();
}
