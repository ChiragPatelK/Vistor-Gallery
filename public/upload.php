<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$visitor = require_visitor($pdo);
$days = retention_days($pdo);
$errors = [];

if (is_post()) {
    $wantsJson = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';

    // When the request is bigger than post_max_size, PHP drops $_POST and $_FILES completely.
    $tooBig = empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;

    if ($tooBig) {
        $errors[] = 'That upload was too big for the server. Please choose fewer or smaller photos.';
    } elseif (!csrf_valid()) {
        $errors[] = 'Your session expired. Please reload the page and try again.';
    } else {
        $files = normalize_files($_FILES['photos'] ?? null, true);
        $consent = input_string($_POST, 'consent') === '1';
        $result = store_upload($pdo, $visitor['id'], $files, $consent, $rules);

        if ($result['ok']) {
            $count = $result['count'];
            $message = $count === 1
                ? 'Your photo was uploaded. It will appear on the screen soon.'
                : "Your $count photos were uploaded. They will appear on the screen soon.";

            if ($wantsJson) {
                json_response(['ok' => true, 'message' => $message, 'redirect' => 'my-photos.php']);
            }

            flash('success', $message);
            redirect('my-photos.php');
        }

        $errors = $result['errors'];
    }

    if ($wantsJson) {
        json_response(['ok' => false, 'errors' => $errors], 422);
    }
}

$existing = visitor_photo_count($pdo, $visitor['id'], $days);
$limit = (int) $rules['max_photos_per_visitor'];
$room = max(0, $limit - $existing);
$wait = upload_cooldown_remaining($pdo, $visitor['id'], $rules);
$maxFiles = (int) $rules['max_files_per_upload'];
$maxBytes = (int) $rules['max_file_bytes'];
$maxMegabytes = (int) ($maxBytes / (1024 * 1024));
$canUpload = $wait === 0 && $room > 0;

page_header('Upload photos', $visitor, 'upload');
?>
<section class="narrow">
  <h1>Upload your photos</h1>
  <p class="lead">Choose up to <?= $maxFiles ?> photos (JPG, PNG or WebP, <?= $maxMegabytes ?> MB each).</p>

  <div class="status-row">
    <span class="badge"><?= $existing ?> of <?= $limit ?> photos used</span>
<?php if ($wait > 0): ?>
    <span class="badge badge-warn">You can upload again in <?= e(describe_wait($wait)) ?></span>
<?php endif; ?>
  </div>

  <div id="upload-messages" aria-live="polite">
<?php if ($errors !== []): ?>
    <div class="notice notice-error" role="alert">
      <ul class="plain-list">
<?php foreach ($errors as $error): ?>
        <li><?= e($error) ?></li>
<?php endforeach; ?>
      </ul>
    </div>
<?php endif; ?>
  </div>

<?php if ($room === 0): ?>
  <div class="notice notice-info"><span>You already have <?= $limit ?> photos. Delete some on the <a href="my-photos.php">My photos</a> page to add more.</span></div>
<?php endif; ?>

  <form id="upload-form" class="card form" method="post" action="upload.php" enctype="multipart/form-data"
        data-max-files="<?= $maxFiles ?>" data-max-bytes="<?= $maxBytes ?>" data-room="<?= $room ?>">
    <?= csrf_field() ?>

    <div class="field">
      <label for="photos">Photos</label>
      <input id="photos" name="photos[]" type="file" accept="image/jpeg,image/png,image/webp" multiple required<?= $canUpload ? '' : ' disabled' ?>>
      <p class="hint">You can pick several photos at once.</p>
    </div>

    <ul id="selected-files" class="file-list" aria-label="Selected photos"></ul>

    <fieldset class="consent-box">
      <legend>Privacy and consent</legend>
      <?= privacy_notice_html($days) ?>
      <label class="checkbox">
        <input type="checkbox" name="consent" value="1" required<?= $canUpload ? '' : ' disabled' ?>>
        <span>I agree that my photos are shown publicly on the event screen.</span>
      </label>
    </fieldset>

    <div id="upload-progress" class="progress" hidden>
      <div class="progress-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"></div>
      <p class="progress-text">Uploading…</p>
    </div>

    <button class="btn btn-primary btn-block" type="submit"<?= $canUpload ? '' : ' disabled' ?>>Upload photos</button>
  </form>
</section>
<?php
page_footer(['assets/js/app.js', 'assets/js/upload.js']);
