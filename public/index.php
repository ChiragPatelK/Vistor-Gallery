<?php
declare(strict_types=1);

/**
 * Public landing page for MemoryWall Live.
 */

require_once __DIR__ . '/../src/bootstrap.php';

$liveEvents = $pdo->query(
    'SELECT title, qr_token, starts_at
     FROM events
     WHERE status = "live"
     ORDER BY created_at DESC
     LIMIT 10'
)->fetchAll();

$pageTitle = 'MemoryWall Live · Event Photo Wall';
require __DIR__ . '/../views/partials/header.php';
?>

<section class="card hero-card">
  <h1>MemoryWall Live</h1>
  <p class="muted">Share your event photos from your phone and watch them appear live on the big screen.</p>
</section>

<section class="card">
  <h2>Live Events</h2>
  <?php if ($liveEvents === []): ?>
    <div class="empty-state">
      <p>No live events right now.</p>
      <p class="muted">If you are the host, sign in to the <a href="<?= e(app_url('admin/login.php')) ?>">Admin Dashboard</a> to create or start an event.</p>
    </div>
  <?php else: ?>
    <div class="event-list">
      <?php foreach ($liveEvents as $ev): ?>
        <div class="event-list-item">
          <div>
            <strong><?= e($ev['title']) ?></strong>
            <?php if (!empty($ev['starts_at'])): ?>
              <div class="muted small-label"><?= e($ev['starts_at']) ?> UTC</div>
            <?php endif; ?>
          </div>
          <a class="btn btn-primary btn-sm" href="<?= e(app_url('event.php?t=' . urlencode($ev['qr_token']))) ?>">
            Join Event
          </a>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/../views/partials/footer.php'; ?>
