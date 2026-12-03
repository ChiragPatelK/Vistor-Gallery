<?php
declare(strict_types=1);
/** Shared admin layout header with left sidebar. */
$pageTitle = $pageTitle ?? 'Admin · MemoryWall Live';
$activeNav = $activeNav ?? 'dashboard';
$storageProbe = Storage::probe();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?></title>
  <link rel="stylesheet" href="<?= e(app_url('assets/css/app.css')) ?>">
</head>
<body class="admin-body">
  <div class="admin-shell">
    <aside class="admin-sidebar" aria-label="Admin navigation">
      <div class="admin-brand">MemoryWall Admin</div>
      <nav class="admin-nav">
        <a href="<?= e(app_url('admin/index.php')) ?>" class="<?= $activeNav === 'dashboard' ? 'active' : '' ?>">Dashboard</a>
        <a href="<?= e(app_url('admin/events.php')) ?>" class="<?= $activeNav === 'events' ? 'active' : '' ?>">Events</a>
        <a href="<?= e(app_url('admin/photos.php')) ?>" class="<?= $activeNav === 'photos' ? 'active' : '' ?>">Photos</a>
        <a href="<?= e(app_url('admin/visitors.php')) ?>" class="<?= $activeNav === 'visitors' ? 'active' : '' ?>">Visitors</a>
        <a href="<?= e(app_url('admin/log.php')) ?>" class="<?= $activeNav === 'log' ? 'active' : '' ?>">Audit Log</a>
      </nav>
      <div class="admin-sidebar-footer">
        <form method="post" action="<?= e(app_url('admin/logout.php')) ?>">
          <?= Csrf::field() ?>
          <button type="submit" class="btn btn-secondary btn-block">Sign out</button>
        </form>
      </div>
    </aside>
    <main class="admin-main">
      <?php if (!$storageProbe['ok']): ?>
        <div class="flash flash-error" role="alert">
          <strong>Private Storage Warning:</strong> <?= e($storageProbe['error']) ?>
        </div>
      <?php endif; ?>
      <?php require __DIR__ . '/flash.php'; ?>
