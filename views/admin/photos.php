<?php
declare(strict_types=1);
/** Admin photo moderation grid template. */
?>
<div class="page-head">
  <h1>Photo Moderation</h1>
  <p class="muted">Hide, remove, or restore photos across events. Removed/hidden photos leave the TV screen at the next poll.</p>
</div>

<section class="card">
  <form method="get" action="<?= e(app_url('admin/photos.php')) ?>" class="filter-bar">
    <select name="event_id" aria-label="Filter by event">
      <option value="0">All events</option>
      <?php foreach ($events as $ev): ?>
        <option value="<?= (int) $ev['id'] ?>" <?= $filterEventId === (int) $ev['id'] ? 'selected' : '' ?>>
          <?= e($ev['title']) ?>
        </option>
      <?php endforeach; ?>
    </select>
    <input type="search" name="q" value="<?= e($filterQ) ?>" placeholder="Search visitor or event..." aria-label="Search photos">
    <button type="submit" class="btn btn-primary btn-sm">Filter</button>
    <?php if ($filterEventId > 0 || $filterQ !== ''): ?>
      <a href="<?= e(app_url('admin/photos.php')) ?>" class="btn btn-secondary btn-sm">Reset</a>
    <?php endif; ?>
  </form>
</section>

<?php if ($photos === []): ?>
  <section class="card"><p class="muted">No photos match the current filter.</p></section>
<?php else: ?>
  <div class="photo-grid">
    <?php foreach ($photos as $p): ?>
      <?php
      $statusClass = $p['admin_status'] === 'visible' ? 'chip-live' : 'chip-removed';
      ?>
      <article class="photo-card">
        <img src="<?= e(app_url('media.php?p=' . (int) $p['photo_id'])) ?>" alt="Visitor photo" loading="lazy" class="photo-thumb">
        <div class="photo-card-body">
          <div>
            <strong><?= e($p['display_name']) ?></strong> <span class="muted">(@<?= e($p['username']) ?>)</span><br>
            <small class="muted"><?= e($p['event_title']) ?></small>
          </div>
          <div>
            <span class="chip <?= $statusClass ?>"><?= e(ucfirst($p['admin_status'])) ?></span>
            <?php if ($p['consent_status'] === 'withdrawn'): ?>
              <span class="chip chip-withdrawn">Withdrawn</span>
            <?php endif; ?>
          </div>

          <div class="admin-photo-actions">
            <?php if ($p['admin_status'] !== 'visible'): ?>
              <form method="post" action="<?= e(app_url('admin/photos.php')) ?>">
                <?= Csrf::field() ?>
                <input type="hidden" name="event_photo_id" value="<?= (int) $p['event_photo_id'] ?>">
                <input type="hidden" name="status" value="visible">
                <input type="hidden" name="filter_event_id" value="<?= $filterEventId ?>">
                <input type="hidden" name="filter_q" value="<?= e($filterQ) ?>">
                <button type="submit" class="btn btn-primary btn-sm">Restore</button>
              </form>
            <?php endif; ?>

            <?php if ($p['admin_status'] !== 'hidden'): ?>
              <form method="post" action="<?= e(app_url('admin/photos.php')) ?>">
                <?= Csrf::field() ?>
                <input type="hidden" name="event_photo_id" value="<?= (int) $p['event_photo_id'] ?>">
                <input type="hidden" name="status" value="hidden">
                <input type="hidden" name="filter_event_id" value="<?= $filterEventId ?>">
                <input type="hidden" name="filter_q" value="<?= e($filterQ) ?>">
                <button type="submit" class="btn btn-secondary btn-sm">Hide</button>
              </form>
            <?php endif; ?>

            <?php if ($p['admin_status'] !== 'removed'): ?>
              <form method="post" action="<?= e(app_url('admin/photos.php')) ?>">
                <?= Csrf::field() ?>
                <input type="hidden" name="event_photo_id" value="<?= (int) $p['event_photo_id'] ?>">
                <input type="hidden" name="status" value="removed">
                <input type="hidden" name="filter_event_id" value="<?= $filterEventId ?>">
                <input type="hidden" name="filter_q" value="<?= e($filterQ) ?>">
                <button type="submit" class="btn btn-danger-outline btn-sm"
                        data-confirm="Remove this photo from the event?">Remove</button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
