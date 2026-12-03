<?php
declare(strict_types=1);
/** Admin audit log and retention cleanup template. */
?>
<div class="page-head">
  <h1>Audit Log &amp; Cleanup</h1>
  <p class="muted">Recent visitor and admin actions, plus retention cleanup for expired or deleted photos.</p>
</div>

<section class="card">
  <div class="event-header-bar">
    <div>
      <h2>Retention &amp; Deletion Cleanup</h2>
      <p class="muted">Deletes files past each event's retention days and any pending visitor deletion requests.</p>
    </div>
    <form method="post" action="<?= e(app_url('admin/log.php')) ?>">
      <?= Csrf::field() ?>
      <input type="hidden" name="action" value="cleanup">
      <button type="submit" class="btn btn-secondary"
              data-confirm="Run retention and deletion cleanup now?">
        Run Cleanup Now
      </button>
    </form>
  </div>
</section>

<section class="card">
  <h2>Recent Activity (Last 200)</h2>
  <?php if ($logs === []): ?>
    <p class="muted">No log entries yet.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Time (UTC)</th>
            <th>Actor</th>
            <th>Action</th>
            <th>Event</th>
            <th>Photo ID</th>
            <th>Note</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($logs as $row): ?>
            <tr>
              <td><?= e($row['created_at']) ?></td>
              <td><?= e($row['actor_type']) ?> #<?= (int) $row['actor_id'] ?></td>
              <td><code><?= e($row['action']) ?></code></td>
              <td><?= e($row['event_title'] ?? '—') ?></td>
              <td><?= $row['photo_id'] !== null ? '#' . (int) $row['photo_id'] : '—' ?></td>
              <td><?= e($row['note'] ?? '—') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
