<?php
declare(strict_types=1);
/** Visitor login template. */
?>
<section class="card auth-card">
  <h1>Sign in</h1>
  <p class="muted">Sign in with your username and password to upload or manage your photos.</p>

  <?php if ($error !== null): ?>
    <div class="flash flash-error" role="alert"><?= e($error) ?></div>
  <?php endif; ?>

  <form method="post" action="<?= e(app_url('login.php')) ?>" class="stack-form">
    <?= Csrf::field() ?>
    <?php if ($token !== ''): ?>
      <input type="hidden" name="t" value="<?= e($token) ?>">
    <?php endif; ?>

    <div class="field">
      <label for="login-username">Username</label>
      <input id="login-username" name="username" type="text" required
             autocomplete="username" value="<?= e($username) ?>">
    </div>

    <div class="field">
      <label for="login-password">Password</label>
      <input id="login-password" name="password" type="password" required
             autocomplete="current-password">
    </div>

    <button type="submit" class="btn btn-primary btn-block">Sign in</button>
  </form>

  <p class="auth-switch">
    New here?
    <a href="<?= e(app_url('register.php' . ($token !== '' ? '?t=' . urlencode($token) : ''))) ?>">Create an account</a>
  </p>
</section>
