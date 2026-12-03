<?php
declare(strict_types=1);
/** Admin single event detail template (QR code, TV link, settings). */
?>
<div class="page-head">
  <p><a href="<?= e(app_url('admin/events.php')) ?>">&larr; Back to Events</a></p>
  <h1><?= e($event['title']) ?></h1>
  <p class="muted">
    Status: <span class="badge badge-status-<?= e($event['status']) ?>"><?= e(ucfirst($event['status'])) ?></span>
    &middot; Live photos on screen: <strong><?= $liveCount ?></strong>
  </p>
</div>

<?php if ($error !== null): ?>
  <div class="flash flash-error" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<div class="two-col">
  <section class="card qr-panel">
    <h2>Visitor QR Code</h2>
    <p class="muted">Guests scan this code on their phone to join the event.</p>
    <div class="qr-box" aria-label="Event QR Code">
      <?= $qrSvg ?>
    </div>
    <div class="link-copy-row">
      <input type="text" readonly value="<?= e($visitorUrl) ?>" aria-label="Visitor entry link" id="visitor-link">
      <button type="button" class="btn btn-secondary" data-copy-target="visitor-link">Copy link</button>
    </div>
  </section>

  <section class="card">
    <h2>TV Slideshow Display</h2>
    <p class="muted">Open this private link in full screen on the venue TV or projector.</p>
    <p>
      <a href="<?= e($displayUrl) ?>" target="_blank" rel="noopener" class="btn btn-primary btn-block">
        Open slideshow on TV
      </a>
    </p>
    <div class="link-copy-row">
      <input type="text" readonly value="<?= e($displayUrl) ?>" aria-label="TV display link" id="display-link">
      <button type="button" class="btn btn-secondary" data-copy-target="display-link">Copy link</button>
    </div>
  </section>
</div>

<section class="card">
  <h2>Event &amp; Slideshow Settings</h2>
  <form method="post" action="<?= e(app_url('admin/event.php?id=' . (int) $event['id'])) ?>" class="stack-form">
    <?= Csrf::field() ?>
    <input type="hidden" name="id" value="<?= (int) $event['id'] ?>">

    <div class="form-row">
      <div class="field">
        <label for="ev-title">Event title</label>
        <input id="ev-title" name="title" type="text" required maxlength="120" value="<?= e($event['title']) ?>">
      </div>
      <div class="field">
        <label for="ev-status">Status</label>
        <select id="ev-status" name="status">
          <option value="draft" <?= $event['status'] === 'draft' ? 'selected' : '' ?>>Draft</option>
          <option value="live" <?= $event['status'] === 'live' ? 'selected' : '' ?>>Live</option>
          <option value="closed" <?= $event['status'] === 'closed' ? 'selected' : '' ?>>Closed</option>
        </select>
      </div>
    </div>

    <div class="form-row">
      <div class="field">
        <label for="ev-sec">Seconds per photo</label>
        <input id="ev-sec" name="seconds_per_photo" type="number" min="2" max="60" value="<?= (int) $event['seconds_per_photo'] ?>">
      </div>
      <div class="field">
        <label for="ev-max">Max photos per visitor</label>
        <input id="ev-max" name="max_photos_per_visitor" type="number" min="1" max="100" value="<?= (int) $event['max_photos_per_visitor'] ?>">
      </div>
      <div class="field">
        <label for="ev-ret">Retention days</label>
        <input id="ev-ret" name="retention_days" type="number" min="1" max="365" value="<?= (int) $event['retention_days'] ?>">
      </div>
    </div>

    <label class="checkbox-row">
      <input type="checkbox" name="uploads_enabled" value="1" <?= $event['uploads_enabled'] ? 'checked' : '' ?>>
      <span>Allow visitor uploads</span>
    </label>

    <label class="checkbox-row">
      <input type="checkbox" name="show_names" value="1" <?= $event['show_names'] ? 'checked' : '' ?>>
      <span>Show visitor display name on TV screen</span>
    </label>

    <div>
      <button type="submit" class="btn btn-primary">Save Settings</button>
    </div>
  </form>
</section>
