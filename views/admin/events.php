<?php
declare(strict_types=1);
/** Admin events list and creation form template. */
?>
<div class="page-head">
  <h1>Events</h1>
  <p class="muted">Create events, manage their status, and open QR codes or TV slideshows.</p>
</div>

<?php if ($error !== null): ?>
  <div class="flash flash-error" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<section class="card">
  <h2>Create New Event</h2>
  <form method="post" action="<?= e(app_url('admin/events.php')) ?>" class="stack-form">
    <?= Csrf::field() ?>
    <div class="form-row">
      <div class="field">
        <label for="ev-title">Event title</label>
        <input id="ev-title" name="title" type="text" required maxlength="120" placeholder="e.g. College Tech Fest 2026">
      </div>
      <div class="field">
        <label for="ev-date">Date (optional)</label>
        <input id="ev-date" name="starts_at" type="datetime-local">
      </div>
    </div>

    <div class="form-row">
      <div class="field">
        <label for="ev-status">Status</label>
        <select id="ev-status" name="status">
          <option value="live" selected>Live (open now)</option>
          <option value="draft">Draft (hidden)</option>
          <option value="closed">Closed</option>
        </select>
      </div>
      <div class="field">
        <label for="ev-sec">Seconds per photo</label>
        <input id="ev-sec" name="seconds_per_photo" type="number" min="2" max="60" value="<?= DEFAULT_SECONDS_PER_PHOTO ?>">
      </div>
    </div>

    <label class="checkbox-row">
      <input type="checkbox" name="uploads_enabled" value="1" checked>
      <span>Allow visitor uploads</span>
    </label>

    <div>
      <button type="submit" class="btn btn-primary">Create Event</button>
    </div>
  </form>
</section>

<section class="card">
  <h2>All Events</h2>
  <?php if ($events === []): ?>
    <p class="muted">No events yet. Create your first event above.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Title</th>
            <th>Status</th>
            <th>Uploads</th>
            <th>Live Photos</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($events as $ev): ?>
            <tr>
              <td><strong><?= e($ev['title']) ?></strong></td>
              <td><span class="badge badge-status-<?= e($ev['status']) ?>"><?= e(ucfirst($ev['status'])) ?></span></td>
              <td><?= $ev['uploads_enabled'] ? 'On' : 'Off' ?></td>
              <td><?= (int) $ev['live_photo_count'] ?></td>
              <td>
                <a class="btn btn-secondary btn-sm" href="<?= e(app_url('admin/event.php?id=' . (int) $ev['id'])) ?>">Manage &amp; QR</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
