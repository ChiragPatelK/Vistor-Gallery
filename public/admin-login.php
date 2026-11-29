<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

if (admin_is_signed_in()) {
    redirect('admin.php');
}

$error = null;

if (is_post()) {
    require_csrf();
    $result = admin_login($pdo, input_string($_POST, 'password'), $config);
    if ($result['ok']) {
        flash('success', 'Signed in as admin.');
        redirect('admin.php');
    }
    $error = $result['error'];
}

admin_page_header('Admin sign in', false);
?>
<section class="narrow">
  <h1>Admin sign in</h1>
<?php if ($error !== null): ?>
  <div class="notice notice-error" role="alert"><span><?= e($error) ?></span></div>
<?php endif; ?>
  <form class="card form" method="post" action="admin-login.php" autocomplete="off">
    <?= csrf_field() ?>
    <div class="field">
      <label for="password">Password</label>
      <input id="password" name="password" type="password" required autocomplete="current-password">
    </div>
    <button class="btn btn-primary btn-block" type="submit">Sign in</button>
  </form>
</section>
<?php
page_footer(['assets/js/app.js']);
