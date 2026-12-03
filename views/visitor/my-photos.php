<?php
declare(strict_types=1);
/** Visitor's photos at this event template. */
?>
<section class="card">
  <div class="event-header-bar">
    <div>
      <p class="muted small-label"><?= e($event['title']) ?></p>
      <h1>Your photos at this event</h1>
    </div>
    <?php if ($canUploadMore): ?>
      <a class="btn btn-primary btn-sm" href="<?= e(app_url('upload.php?t=' . urlencode($event['qr_token']))) ?>">+ Add more</a>
    <?php endif; ?>
  </div>

  <?php if ($photos === []): ?>
    <p class="muted">You have not added any photos to this event yet.</p>
    <?php if ($canUploadMore): ?>
      <p><a class="btn btn-primary" href="<?= e(app_url('upload.php?t=' . urlencode($event['qr_token']))) ?>">Upload photos</a></p>
    <?php endif; ?>
  <?php else: ?>
    <div class="photo-grid">
      <?php foreach ($photos as $photo): ?>
        <?php
        $chipText = 'On screen queue';
        $chipClass = 'chip-live';
        if ($photo['admin_status'] === 'removed') {
            $chipText = 'Removed by admin';
            $chipClass = 'chip-removed';
        } elseif ($photo['admin_status'] === 'hidden') {
            $chipText = 'Hidden by admin';
            $chipClass = 'chip-removed';
        } elseif ($photo['consent_status'] === 'withdrawn') {
            $chipText = 'Withdrawn';
            $chipClass = 'chip-withdrawn';
        }
        ?>
        <article class="photo-card">
          <img src="<?= e(app_url('media.php?p=' . (int) $photo['photo_id'])) ?>"
               alt="Uploaded photo" loading="lazy" class="photo-thumb">
          <div class="photo-card-body">
            <span class="chip <?= $chipClass ?>"><?= e($chipText) ?></span>

            <?php if ($photo['admin_status'] === 'visible'): ?>
              <form method="post" action="<?= e(app_url('my-photos.php?t=' . urlencode($event['qr_token']))) ?>">
                <?= Csrf::field() ?>
                <input type="hidden" name="t" value="<?= e($event['qr_token']) ?>">
                <input type="hidden" name="photo_id" value="<?= (int) $photo['photo_id'] ?>">
                <?php if ($photo['consent_status'] === 'granted'): ?>
                  <input type="hidden" name="action" value="withdraw">
                  <button type="submit" class="btn btn-secondary btn-sm btn-block">Withdraw</button>
                <?php else: ?>
                  <input type="hidden" name="action" value="grant">
                  <button type="submit" class="btn btn-primary btn-sm btn-block">Show again</button>
                <?php endif; ?>
              </form>
            <?php endif; ?>

            <form method="post" action="<?= e(app_url('my-photos.php?t=' . urlencode($event['qr_token']))) ?>">
              <?= Csrf::field() ?>
              <input type="hidden" name="t" value="<?= e($event['qr_token']) ?>">
              <input type="hidden" name="photo_id" value="<?= (int) $photo['photo_id'] ?>">
              <input type="hidden" name="action" value="delete">
              <button type="submit" class="btn btn-danger-outline btn-sm btn-block"
                      data-confirm="Delete this photo? It will be removed from the screen.">
                Delete
              </button>
            </form>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
