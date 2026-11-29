<?php
declare(strict_types=1);

/**
 * The slideshow display (ARCHITECTURE.md section 7, assumptions S1 to S12, F1 to F4).
 *
 * This page never uses the PHP session (it runs unattended on a TV or computer, with no visitor
 * signed in), so it is excluded from start_app_session() in bootstrap.php.
 *
 * It has two jobs:
 *  - A GET request with no query string renders the HTML/CSS/JS gallery.
 *  - A POST request to this same URL (the JS polls itself) is the JSON poll endpoint described in
 *    src/display.php: process_display_poll() decides the playlist, this file only wires the HTTP
 *    request and response to that pure function.
 */

define('SKIP_SESSION', true);

require __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/display.php';

if (is_post()) {
    // Cleanup is opportunistic (R4): it runs at most once an hour, claimed atomically, so many
    // displays polling at once still only run it once. A failure here must never break the poll.
    try {
        run_cleanup($pdo, $rules, false);
    } catch (Throwable $ignored) {
        // Cleanup is best-effort from this endpoint; the admin can also run it on demand.
    }

    $raw = file_get_contents('php://input');
    $body = $raw === false ? null : json_decode($raw, true);
    $request = is_array($body) ? $body : [];

    try {
        $result = process_display_poll($pdo, $config, $request);
    } catch (Throwable $error) {
        json_response(['ok' => false, 'error' => 'Server error.'], 500);
    }

    json_response($result);
}

$settings = slideshow_settings($pdo);
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="dark">
<meta name="robots" content="noindex">
<title>Slideshow · Visitor Photo Slideshow</title>
<link rel="stylesheet" href="assets/css/theme.css">
<link rel="stylesheet" href="assets/css/slideshow.css">
</head>
<body class="slideshow-body">
<div id="stage" class="stage" data-effects="<?= e($settings['effects']) ?>">
  <div class="bg-blur" id="bg-blur"></div>

  <div class="gallery" id="gallery" aria-hidden="true">
    <div class="gcard" data-pos="-2"></div>
    <div class="gcard" data-pos="-1"></div>
    <div class="gcard" data-pos="0"></div>
    <div class="gcard" data-pos="1"></div>
    <div class="gcard" data-pos="2"></div>
  </div>

  <div class="namecard" id="namecard" hidden></div>

  <div class="caption" id="caption" hidden></div>

  <div class="empty-state" id="empty-state" hidden>
    <p class="empty-title">Be the first to share a photo</p>
    <p class="empty-sub">Scan the code with your phone to join the slideshow.</p>
    <img class="empty-qr" src="qr.php" alt="QR code to the upload page">
  </div>

  <div class="corner-qr" id="corner-qr">
    <img src="qr.php" alt="QR code to the upload page">
  </div>

  <button type="button" class="start-overlay" id="start-overlay">
    <span class="start-title">Tap to start the slideshow</span>
    <span class="start-sub">Fullscreen needs one tap or click (a browser rule we can't skip).</span>
  </button>
</div>
<script src="assets/js/slideshow.js" defer></script>
</body>
</html>
