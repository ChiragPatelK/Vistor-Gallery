<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

require_admin();

if (is_post()) {
    require_csrf();
    $action = input_string($_POST, 'action');
    $photoId = (int) input_string($_POST, 'photo_id');
    $visitorId = (int) input_string($_POST, 'visitor_id');

    if ($action === 'hide' || $action === 'show') {
        $changed = $photoId > 0 && set_photo_hidden($pdo, $photoId, $action === 'hide');
        flash($changed ? 'success' : 'error', $changed ? ($action === 'hide' ? 'The photo is hidden from the screen.' : 'The photo is visible again.') : 'That photo could not be found.');
    } elseif ($action === 'delete_photo') {
        $deleted = $photoId > 0 ? delete_photos_by_ids($pdo, [$photoId]) : 0;
        flash($deleted > 0 ? 'success' : 'error', $deleted > 0 ? 'The photo was deleted.' : 'That photo could not be found.');
    } elseif ($action === 'delete_visitor') {
        $deleted = $visitorId > 0 && delete_visitor_with_files($pdo, $visitorId);
        flash($deleted ? 'success' : 'error', $deleted ? 'The visitor and all their photos were deleted.' : 'That visitor could not be found.');
    } elseif ($action === 'save_settings') {
        $result = save_admin_settings($pdo, $_POST);
        flash($result['ok'] ? 'success' : 'error', $result['ok'] ? 'Settings saved. The screen follows within a few seconds.' : implode(' ', $result['errors']));
    } elseif ($action === 'cleanup') {
        $stats = run_cleanup($pdo, $rules, true);
        flash('success', 'Cleanup finished: ' . $stats['expired_photos'] . ' expired photos, ' . $stats['empty_visitors'] . ' empty profiles, '
            . $stats['files_processed'] . ' files processed.');
    }

    redirect('admin.php');
}

$days = retention_days($pdo);
$counts = admin_counts($pdo, $days);
$photos = admin_list_photos($pdo, $days);
$visitors = admin_list_visitors($pdo);
$mode = get_setting($pdo, 'slideshow_mode', 'A');
$still = (int) get_setting($pdo, 'still_seconds', '4');
$effects = get_setting($pdo, 'effects_level', 'auto');
$limits = settings_limits();

admin_page_header('Dashboard', true);
?>
<h1>Dashboard</h1>

<section class="stats">
  <div class="card stat"><span class="stat-number"><?= $counts['visitors'] ?></span><span class="muted">Visitors</span></div>
  <div class="card stat"><span class="stat-number"><?= $counts['photos'] ?></span><span class="muted">Photos</span></div>
  <div class="card stat"><span class="stat-number"><?= $counts['hidden'] ?></span><span class="muted">Hidden photos</span></div>
  <div class="card stat"><span class="stat-number"><?= $counts['pending_deletions'] ?></span><span class="muted">Pending file deletions</span></div>
</section>

<section class="card">
  <h2 class="card-title">Slideshow settings</h2>
  <form class="form settings-form" method="post" action="admin.php">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_settings">
    <div class="field">
      <label for="slideshow_mode">Mode</label>
      <select id="slideshow_mode" name="slideshow_mode">
        <option value="A"<?= $mode === 'A' ? ' selected' : '' ?>>A. Continuous, oldest to newest</option>
        <option value="B"<?= $mode === 'B' ? ' selected' : '' ?>>B. Visitor by visitor</option>
        <option value="C"<?= $mode === 'C' ? ' selected' : '' ?>>C. Mixed with names</option>
      </select>
    </div>
    <div class="field">
      <label for="still_seconds">Seconds each photo stays still (<?= $limits['still_seconds']['min'] ?> to <?= $limits['still_seconds']['max'] ?>)</label>
      <input id="still_seconds" name="still_seconds" type="number" min="<?= $limits['still_seconds']['min'] ?>" max="<?= $limits['still_seconds']['max'] ?>" value="<?= $still ?>" required>
    </div>
    <div class="field">
      <label for="retention_days">Delete photos after (<?= $limits['retention_days']['min'] ?> to <?= $limits['retention_days']['max'] ?> days)</label>
      <input id="retention_days" name="retention_days" type="number" min="<?= $limits['retention_days']['min'] ?>" max="<?= $limits['retention_days']['max'] ?>" value="<?= $days ?>" required>
    </div>
    <div class="field">
      <label for="effects_level">Effects level</label>
      <select id="effects_level" name="effects_level">
        <option value="auto"<?= $effects === 'auto' ? ' selected' : '' ?>>Auto (steps down if the screen is slow)</option>
        <option value="full"<?= $effects === 'full' ? ' selected' : '' ?>>Full (blur and soft background)</option>
        <option value="light"<?= $effects === 'light' ? ' selected' : '' ?>>Light (no blur)</option>
      </select>
    </div>
    <button class="btn btn-primary" type="submit">Save settings</button>
  </form>
</section>

<section class="card">
  <h2 class="card-title">Cleanup</h2>
  <p class="muted">Deletes expired photos, empty profiles and files waiting for deletion. It also runs automatically about once an hour while a slideshow is open.</p>
  <form method="post" action="admin.php">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="cleanup">
    <button class="btn btn-secondary" type="submit">Run cleanup now</button>
  </form>
</section>

<section>
  <h2>Photos (<?= count($photos) ?> newest)</h2>
<?php if ($photos === []): ?>
  <div class="card empty"><p class="muted">No photos yet.</p></div>
<?php else: ?>
  <ul class="photo-grid">
<?php foreach ($photos as $photo): ?>
    <li class="photo-card">
      <img src="uploads/<?= e($photo['file_name']) ?>" alt="Photo by <?= e($photo['display_name']) ?>" loading="lazy">
      <div class="photo-meta">
        <span class="small"><?= e($photo['display_name']) ?></span>
<?php if ((int) $photo['is_hidden'] === 1): ?>
        <span class="badge badge-warn">Hidden</span>
<?php endif; ?>
        <div class="row-actions">
          <form method="post" action="admin.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= (int) $photo['is_hidden'] === 1 ? 'show' : 'hide' ?>">
            <input type="hidden" name="photo_id" value="<?= (int) $photo['id'] ?>">
            <button class="btn btn-secondary btn-small" type="submit"><?= (int) $photo['is_hidden'] === 1 ? 'Show' : 'Hide' ?></button>
          </form>
          <form method="post" action="admin.php" data-confirm="Delete this photo for good?">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete_photo">
            <input type="hidden" name="photo_id" value="<?= (int) $photo['id'] ?>">
            <button class="btn btn-danger btn-small" type="submit">Delete</button>
          </form>
        </div>
      </div>
    </li>
<?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>

<section>
  <h2>Visitors</h2>
  <div class="card table-wrap">
    <table class="table">
      <thead><tr><th>Display name</th><th>Photos</th><th>Registered</th><th></th></tr></thead>
      <tbody>
<?php foreach ($visitors as $visitor): ?>
        <tr>
          <td><?= e($visitor['display_name']) ?></td>
          <td><?= (int) $visitor['photo_count'] ?></td>
          <td class="muted small"><?= e((string) $visitor['created_at']) ?> UTC</td>
          <td>
            <form method="post" action="admin.php" data-confirm="Delete this visitor and all their photos?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete_visitor">
              <input type="hidden" name="visitor_id" value="<?= (int) $visitor['id'] ?>">
              <button class="btn btn-danger btn-small" type="submit">Delete visitor</button>
            </form>
          </td>
        </tr>
<?php endforeach; ?>
<?php if ($visitors === []): ?>
        <tr><td colspan="4" class="muted">No visitors yet.</td></tr>
<?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
<?php
page_footer(['assets/js/app.js']);
