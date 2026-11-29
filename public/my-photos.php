<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$visitor = require_visitor($pdo);
$days = retention_days($pdo);

if (is_post()) {
    require_csrf();
    $action = input_string($_POST, 'action');

    if ($action === 'delete') {
        $photoId = (int) input_string($_POST, 'photo_id');
        // The visitor id comes from the session, never from the form, so only own photos can be deleted (V12).
        $deleted = $photoId > 0 ? delete_own_photos($pdo, $visitor['id'], [$photoId]) : 0;

        if ($deleted > 0) {
            flash('success', 'The photo was deleted.');
        } else {
            flash('error', 'That photo could not be found.');
        }
    } elseif ($action === 'rename') {
        $result = update_display_name($pdo, $visitor['id'], input_string($_POST, 'display_name'), $rules);

        if ($result['ok']) {
            flash('success', 'Your display name was updated.');
        } else {
            flash('error', (string) $result['error']);
        }
    }

    redirect('my-photos.php');
}

$photos = list_visitor_photos($pdo, $visitor['id'], $days);
$limit = (int) $rules['max_photos_per_visitor'];
$wait = upload_cooldown_remaining($pdo, $visitor['id'], $rules);

page_header('My photos', $visitor, 'photos');
?>
<section>
  <div class="page-title">
    <div>
      <h1>My photos</h1>
      <p class="lead"><?= count($photos) ?> of <?= $limit ?> photos on screen. Photos are removed automatically after <?= $days === 1 ? '1 day' : $days . ' days' ?>.</p>
    </div>
    <a class="btn btn-primary" href="upload.php">Upload more</a>
  </div>

<?php if ($wait > 0): ?>
  <p class="muted">You can upload again in <?= e(describe_wait($wait)) ?>.</p>
<?php endif; ?>

<?php if ($photos === []): ?>
  <div class="card empty">
    <h2 class="card-title">No photos yet</h2>
    <p class="muted">Photos you upload appear here. They are also shown on the event screen.</p>
    <a class="btn btn-primary" href="upload.php">Upload your first photos</a>
  </div>
<?php else: ?>
  <ul class="photo-grid">
<?php foreach ($photos as $photo): ?>
    <li class="photo-card">
      <img src="uploads/<?= e($photo['file_name']) ?>" alt="One of your uploaded photos" loading="lazy">
      <div class="photo-meta">
<?php if ((int) $photo['is_hidden'] === 1): ?>
        <span class="badge badge-warn">Hidden by admin</span>
<?php endif; ?>
        <span class="muted small"><?= (int) $photo['hours_left'] >= 48 ? 'Expires in ' . intdiv((int) $photo['hours_left'], 24) . ' days' : 'Expires in ' . (int) $photo['hours_left'] . ' hours' ?></span>
        <form method="post" action="my-photos.php" data-confirm="Delete this photo? This cannot be undone.">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="photo_id" value="<?= (int) $photo['id'] ?>">
          <button class="btn btn-danger btn-small" type="submit">Delete</button>
        </form>
      </div>
    </li>
<?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>

<section class="card narrow-card">
  <h2 class="card-title">Name shown on screen</h2>
  <p class="muted">This is the only name other people see. Your sign-in name stays private.</p>
  <form class="form inline-form" method="post" action="my-photos.php">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="rename">
    <div class="field">
      <label for="display_name">Display name</label>
      <input id="display_name" name="display_name" type="text" required minlength="<?= (int) $rules['name_min_length'] ?>" maxlength="<?= (int) $rules['name_max_length'] ?>" value="<?= e($visitor['display_name']) ?>">
    </div>
    <button class="btn btn-secondary" type="submit">Save name</button>
  </form>
</section>
<?php
page_footer(['assets/js/app.js']);
