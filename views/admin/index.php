<?php
declare(strict_types=1);
/** Admin dashboard overview template. */
?>
<div class="page-head">
  <h1>Dashboard</h1>
  <p class="muted">Signed in as <strong><?= e($admin['username']) ?></strong></p>
</div>

<div class="stat-grid">
  <div class="card stat-card">
    <div class="stat-value"><?= $counts['events'] ?></div>
    <div class="stat-label">Total Events (<?= $counts['live_events'] ?> live)</div>
  </div>
  <div class="card stat-card">
    <div class="stat-value"><?= $counts['visitors'] ?></div>
    <div class="stat-label">Registered Visitors</div>
  </div>
  <div class="card stat-card">
    <div class="stat-value"><?= $counts['photos'] ?></div>
    <div class="stat-label">Active Photos</div>
  </div>
</div>
