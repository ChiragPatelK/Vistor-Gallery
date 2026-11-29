<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

if (current_visitor($pdo) !== null) {
    redirect('my-photos.php');
}

$error = null;
$signInName = '';

if (is_post()) {
    require_csrf();

    $signInName = input_string($_POST, 'sign_in_name');
    $result = authenticate_visitor($pdo, $signInName, input_string($_POST, 'pin'), $rules);

    if ($result['ok']) {
        sign_in_session($result['visitor_id']);
        $visitor = current_visitor($pdo);
        flash('success', 'Welcome back, ' . ($visitor['display_name'] ?? 'friend') . '!');
        redirect('my-photos.php');
    }

    $error = $result['error'];
}

page_header('Sign in', null, 'signin');
?>
<section class="narrow">
  <h1>Welcome back</h1>
  <p class="lead">Sign in with your name and PIN to see and manage your photos.</p>

<?php if ($error !== null): ?>
  <div class="notice notice-error" role="alert"><span><?= e($error) ?></span></div>
<?php endif; ?>

  <form class="card form" method="post" action="signin.php" autocomplete="off">
    <?= csrf_field() ?>

    <div class="field">
      <label for="sign_in_name">Sign-in name</label>
      <input id="sign_in_name" name="sign_in_name" type="text" required maxlength="<?= (int) $rules['name_max_length'] ?>" value="<?= e($signInName) ?>" autocapitalize="none" autocorrect="off" spellcheck="false">
    </div>

    <div class="field">
      <label for="pin">4-digit PIN</label>
      <input id="pin" name="pin" type="password" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" required autocomplete="current-password">
    </div>

    <button class="btn btn-primary btn-block" type="submit">Sign in</button>
  </form>

  <p class="muted center">New here? <a href="register.php">Create your profile</a></p>
</section>
<?php
page_footer(['assets/js/app.js']);
