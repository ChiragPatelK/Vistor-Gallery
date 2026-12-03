<?php
declare(strict_types=1);
/** Admin login form template. */
?>
<section class="card auth-card">
  <h1>Admin Sign In</h1>
  <p class="muted">Sign in with your administrator credentials.</p>

  <?php if ($error !== null): ?>
    <div class="flash flash-error" role="alert"><?= e($error) ?></div>
  <?php endif; ?>

  <form method="post" action="<?= e(app_url('admin/login.php')) ?>" class="stack-form">
    <?= Csrf::field() ?>

    <div class="field">
      <label for="admin-username">Admin username</label>
      <input id="admin-username" name="username" type="text" required
             autocomplete="username" value="<?= e($username) ?>">
    </div>

    <div class="field">
      <label for="admin-password">Password</label>
      <input id="admin-password" name="password" type="password" required
             autocomplete="current-password">
    </div>

    <button type="submit" class="btn btn-primary btn-block">Sign in to Admin</button>
  </form>
</section>
