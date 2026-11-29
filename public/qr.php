<?php
declare(strict_types=1);

/**
 * Serves the QR code that points visitors to the site (ARCHITECTURE.md section 3, assumption C7).
 * The address comes from APP_URL in .env. The image is made on the server and no outside service is used.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../src/qrcode.php';

try {
    $config = app_config();
    $svg = QrCode::svg($config['app_url'] . '/index.php');
} catch (Throwable $error) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'The QR code could not be created: ' . $error->getMessage();
    exit;
}

header('Content-Type: image/svg+xml; charset=utf-8');
header('Cache-Control: public, max-age=300');
header('X-Content-Type-Options: nosniff');
echo $svg;
