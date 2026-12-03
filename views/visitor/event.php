<?php
declare(strict_types=1);
/** Visitor Step 1 event landing template. */
$currentStep = 1;
require __DIR__ . '/../partials/steps.php';
?>
<section class="card auth-card">
  <span class="badge badge-status-<?= e($event['status']) ?>"><?= e(ucfirst($event['status'])) ?></span>
  <h1><?= e($event['title']) ?></h1>

  <?php if (!$isOpen): ?>
    <div class="flash flash-info">
      <?php if ($event['status'] === 'closed'): ?>
        This event has ended and is no longer accepting new photos.
      <?php elseif ($event['status'] === 'draft'): ?>
        This event has not started yet. Please check back soon!
      <?php else: ?>
        Photo uploads are currently paused by the event host.
      <?php endif; ?>
    </div>
    <?php if ($visitor !== null): ?>
      <p><a class="btn btn-secondary btn-block" href="<?= e(app_url('my-photos.php?t=' . urlencode($event['qr_token']))) ?>">View my photos at this event</a></p>
    <?php endif; ?>
  <?php else: ?>
    <p class="muted">Join to share your photos on the live screen. Your photos are only shown with your permission.</p>

    <?php if ($visitor !== null): ?>
      <div class="stack-actions">
        <a class="btn btn-primary btn-block" href="<?= e(app_url('upload.php?t=' . urlencode($event['qr_token']))) ?>">
          Continue as <?= e($visitor['display_name']) ?> &rarr;
        </a>
        <a class="btn btn-secondary btn-block" href="<?= e(app_url('my-photos.php?t=' . urlencode($event['qr_token']))) ?>">
          My photos at this event
        </a>
      </div>
    <?php else: ?>
      <div class="stack-actions">
        <a class="btn btn-primary btn-block" href="<?= e(app_url('register.php?t=' . urlencode($event['qr_token']))) ?>">
          Create account to share photos
        </a>
        <a class="btn btn-secondary btn-block" href="<?= e(app_url('login.php?t=' . urlencode($event['qr_token']))) ?>">
          I already have an account (Sign in)
        </a>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</section>
