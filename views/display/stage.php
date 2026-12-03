<?php
declare(strict_types=1);
/** Dark cinematic TV slideshow template. */
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($event['title']) ?> · Live Screen</title>
  <link rel="stylesheet" href="<?= e(app_url('assets/css/app.css')) ?>">
</head>
<body class="tv-body">
  <div id="tv-stage" class="tv-stage"
       data-poll-url="<?= e($pollUrl) ?>"
       data-poll-ms="<?= POLL_INTERVAL_SECONDS * 1000 ?>"
       data-seconds="<?= (int) $event['seconds_per_photo'] ?>">

    <div id="tv-bg" class="tv-bg" aria-hidden="true"></div>

    <div id="tv-photo-wrap" class="tv-photo-wrap hidden">
      <img id="tv-photo" class="tv-photo" src="" alt="Event photo">
    </div>

    <div id="tv-caption" class="tv-caption hidden"></div>

    <div id="tv-corner" class="tv-corner">
      <div class="tv-corner-text">
        <div class="tv-corner-title"><?= e($event['title']) ?></div>
        <div class="tv-corner-sub">Scan to share photos</div>
      </div>
      <div class="tv-corner-qr"><?= $qrSvgSmall ?></div>
    </div>

    <button id="tv-fullscreen-btn" type="button" class="tv-fs-btn" aria-label="Toggle fullscreen">
      Fullscreen
    </button>

    <div id="tv-waiting" class="tv-waiting">
      <div class="tv-waiting-card">
        <h1><?= e($event['title']) ?></h1>
        <div class="tv-waiting-qr"><?= $qrSvgLarge ?></div>
        <p id="tv-waiting-msg" class="tv-waiting-msg">Scan to share your photos on this screen</p>
      </div>
    </div>
  </div>

  <script src="<?= e(app_url('assets/js/slideshow.js')) ?>"></script>
</body>
</html>
