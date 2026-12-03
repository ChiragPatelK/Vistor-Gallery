<?php
declare(strict_types=1);
/** Visitor registration template. */
?>
<section class="card auth-card">
  <h1>Create your account</h1>
  <p class="muted">Choose a username and password so you can manage your photos and reuse them at future events.</p>

  <?php if ($error !== null): ?>
    <div class="flash flash-error" role="alert"><?= e($error) ?></div>
  <?php endif; ?>

  <form method="post" action="<?= e(app_url('register.php')) ?>" class="stack-form">
    <?= Csrf::field() ?>
    <?php if ($token !== ''): ?>
      <input type="hidden" name="t" value="<?= e($token) ?>">
    <?php endif; ?>

    <div class="field">
      <label for="reg-username">Username</label>
      <input id="reg-username" name="username" type="text" required
             minlength="<?= USERNAME_MIN_LENGTH ?>" maxlength="<?= USERNAME_MAX_LENGTH ?>"
             pattern="[A-Za-z0-9_.-]+" autocomplete="username"
             value="<?= e($username) ?>" placeholder="e.g. riya.sharma">
      <small class="hint">3–30 characters: letters, numbers, dots, underscores, or hyphens.</small>
    </div>

    <div class="field">
      <label for="reg-display">Display name</label>
      <input id="reg-display" name="display_name" type="text" required
             minlength="<?= DISPLAY_NAME_MIN_LENGTH ?>" maxlength="<?= DISPLAY_NAME_MAX_LENGTH ?>"
             autocomplete="name" value="<?= e($displayName) ?>" placeholder="e.g. Riya">
      <small class="hint">Shown on the TV screen if the event displays names.</small>
    </div>

    <div class="field">
      <label for="reg-password">Password</label>
      <input id="reg-password" name="password" type="password" required
             minlength="<?= PASSWORD_MIN_LENGTH ?>" autocomplete="new-password">
      <small class="hint">At least <?= PASSWORD_MIN_LENGTH ?> characters.</small>
    </div>

    <button type="submit" class="btn btn-primary btn-block">Create account &amp; continue</button>
  </form>

  <p class="auth-switch">
    Already have an account?
    <a href="<?= e(app_url('login.php' . ($token !== '' ? '?t=' . urlencode($token) : ''))) ?>">Sign in</a>
  </p>
</section>
