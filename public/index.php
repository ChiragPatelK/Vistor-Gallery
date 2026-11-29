<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$visitor = current_visitor($pdo);
$days = retention_days($pdo);

page_header('Welcome', $visitor, 'home');
?>
<section class="hero">
  <p class="eyebrow">Event photo slideshow</p>
  <h1>Share your photos on the big screen</h1>
  <p class="lead">Add your photos from your phone and watch them appear on the event display in a few seconds.</p>

<?php if ($visitor === null): ?>
  <div class="actions">
    <a class="btn btn-primary" href="register.php">I'm new</a>
    <a class="btn btn-secondary" href="signin.php">I've been here before</a>
  </div>
<?php else: ?>
  <p class="welcome">Welcome back, <strong><?= e($visitor['display_name']) ?></strong>.</p>
  <div class="actions">
    <a class="btn btn-primary" href="upload.php">Upload photos</a>
    <a class="btn btn-secondary" href="my-photos.php">My photos</a>
  </div>
<?php endif; ?>
</section>

<section class="card">
  <h2 class="card-title">Before you start</h2>
  <?= privacy_notice_html($days) ?>
</section>

<section class="grid-3">
  <div class="card">
    <h3 class="card-title">1. Register</h3>
    <p class="muted">Pick a private sign-in name and a 4-digit PIN. You choose the name that appears on screen.</p>
  </div>
  <div class="card">
    <h3 class="card-title">2. Upload</h3>
    <p class="muted">Choose up to <?= (int) $rules['max_files_per_upload'] ?> photos at a time, up to <?= (int) ($rules['max_file_bytes'] / (1024 * 1024)) ?> MB each.</p>
  </div>
  <div class="card">
    <h3 class="card-title">3. Watch</h3>
    <p class="muted">Your photos join the slideshow. Come back any time with your name and PIN.</p>
  </div>
</section>
<?php
page_footer(['assets/js/app.js']);
