<?php
declare(strict_types=1);
/** Visitor Step 3 upload template (Tab A: Upload new, Tab B: My earlier photos). */
$currentStep = 3;
require __DIR__ . '/../partials/steps.php';
?>
<section class="card">
  <div class="event-header-bar">
    <div>
      <p class="muted small-label">Event</p>
      <h1><?= e($event['title']) ?></h1>
    </div>
    <a class="btn btn-secondary btn-sm" href="<?= e(app_url('my-photos.php?t=' . urlencode($event['qr_token']))) ?>">
      My photos (<?= $existingCount ?>/<?= $maxAllowed ?>)
    </a>
  </div>

  <div class="tab-bar" role="tablist">
    <button type="button" class="tab-btn <?= $activeTab === 'tab-upload' ? 'active' : '' ?>" role="tab" aria-selected="<?= $activeTab === 'tab-upload' ? 'true' : 'false' ?>" data-tab="tab-upload">Upload new</button>
    <button type="button" class="tab-btn <?= $activeTab === 'tab-reuse' ? 'active' : '' ?>" role="tab" aria-selected="<?= $activeTab === 'tab-reuse' ? 'true' : 'false' ?>" data-tab="tab-reuse">My earlier photos (<?= count($earlierPhotos) ?>)</button>
  </div>

  <?php if ($error !== null): ?>
    <div class="flash flash-error" role="alert"><?= e($error) ?></div>
  <?php endif; ?>

  <div id="upload-error" class="flash flash-error hidden" role="alert"></div>

  <div id="tab-upload" class="tab-panel <?= $activeTab === 'tab-upload' ? 'active' : '' ?>">
    <?php if ($remainingSlots <= 0): ?>
      <div class="flash flash-info">
        You have reached the limit of <?= $maxAllowed ?> photos for this event. You can manage your photos on the
        <a href="<?= e(app_url('my-photos.php?t=' . urlencode($event['qr_token']))) ?>">My photos</a> page.
      </div>
    <?php else: ?>
      <form id="upload-form" method="post" action="<?= e(app_url('upload.php?t=' . urlencode($event['qr_token']))) ?>"
            enctype="multipart/form-data"
            data-max-files="<?= min(MAX_FILES_PER_UPLOAD, $remainingSlots) ?>"
            data-max-bytes="<?= MAX_FILE_BYTES ?>">
        <?= Csrf::field() ?>
        <input type="hidden" name="t" value="<?= e($event['qr_token']) ?>">
        <input type="hidden" name="request_id" value="<?= e($requestId) ?>">

        <div id="drop-zone" class="drop-zone">
          <input id="photo-input" name="photos[]" type="file" accept="image/jpeg,image/png,image/webp" multiple class="file-input-hidden">
          <label for="photo-input" class="drop-zone-label">
            <strong>Tap to choose photos or drag &amp; drop here</strong>
            <span class="muted">JPG, PNG, or WebP &middot; Up to <?= min(MAX_FILES_PER_UPLOAD, $remainingSlots) ?> photos, max 5 MB each</span>
          </label>
        </div>

        <div id="preview-grid" class="preview-grid" aria-live="polite"></div>

        <label class="consent-box">
          <input type="checkbox" name="consent" id="upload-consent" value="1" required>
          <span>I allow my photos to be shown on the screen at <strong><?= e($event['title']) ?></strong>.</span>
        </label>

        <div id="upload-progress-wrap" class="progress-wrap hidden">
          <div class="progress-track"><div id="upload-progress-bar" class="progress-bar"></div></div>
          <p id="upload-progress-text" class="muted">Uploading...</p>
        </div>

        <div class="sticky-action-bar">
          <button type="submit" id="upload-submit" class="btn btn-primary btn-block">Upload photos</button>
        </div>
      </form>
    <?php endif; ?>
  </div>

  <div id="tab-reuse" class="tab-panel <?= $activeTab === 'tab-reuse' ? 'active' : '' ?>">
    <?php if ($remainingSlots <= 0): ?>
      <div class="flash flash-info">
        You have reached the limit of <?= $maxAllowed ?> photos for this event.
      </div>
    <?php elseif ($earlierPhotos === []): ?>
      <p class="muted">You don't have any earlier photos from other events yet. Upload new photos in the first tab!</p>
    <?php else: ?>
      <p class="muted">Tap photos you uploaded at earlier events to show them here. Fresh consent is required for this event.</p>
      <form method="post" action="<?= e(app_url('upload.php?t=' . urlencode($event['qr_token']))) ?>">
        <?= Csrf::field() ?>
        <input type="hidden" name="t" value="<?= e($event['qr_token']) ?>">
        <input type="hidden" name="action" value="reuse">

        <div class="reuse-grid">
          <?php foreach ($earlierPhotos as $ep): ?>
            <label class="reuse-card">
              <input type="checkbox" name="photo_ids[]" value="<?= (int) $ep['photo_id'] ?>">
              <img src="<?= e(app_url('media.php?p=' . (int) $ep['photo_id'])) ?>" alt="Earlier photo" loading="lazy">
            </label>
          <?php endforeach; ?>
        </div>

        <label class="consent-box">
          <input type="checkbox" name="consent" value="1" required>
          <span>I allow my selected photos to be shown on the screen at <strong><?= e($event['title']) ?></strong>.</span>
        </label>

        <div class="sticky-action-bar">
          <button type="submit" class="btn btn-primary btn-block">Show again here</button>
        </div>
      </form>
    <?php endif; ?>
  </div>
</section>

<script src="<?= e(app_url('assets/js/upload.js')) ?>"></script>
