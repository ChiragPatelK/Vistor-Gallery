<?php
declare(strict_types=1);
/** Shared header partial for public/visitor pages. */
$pageTitle = $pageTitle ?? 'MemoryWall Live';
$loggedVisitor = isset($pdo) ? Auth::currentVisitor($pdo) : null;
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?></title>
  <link rel="stylesheet" href="<?= e(app_url('assets/css/app.css')) ?>">
</head>
<body>
  <header class="site-header">
    <div class="container header-inner">
      <a class="brand" href="<?= e(app_url('index.php')) ?>">MemoryWall Live</a>
      <nav class="header-nav">
        <?php if ($loggedVisitor !== null): ?>
          <span class="nav-user">Hi, <?= e($loggedVisitor['display_name']) ?></span>
          <form method="post" action="<?= e(app_url('logout.php')) ?>" class="inline-form">
            <?= Csrf::field() ?>
            <button type="submit" class="btn-link">Sign out</button>
          </form>
        <?php else: ?>
          <a href="<?= e(app_url('login.php')) ?>">Sign in</a>
          <a href="<?= e(app_url('register.php')) ?>">Register</a>
          <a href="<?= e(app_url('admin/login.php')) ?>">Admin</a>
        <?php endif; ?>
      </nav>
    </div>
  </header>
  <main class="container page-main">
    <?php require __DIR__ . '/flash.php'; ?>
