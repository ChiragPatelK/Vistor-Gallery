<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

if (current_visitor($pdo) !== null) {
    redirect('upload.php');
}

$errors = [];
$values = ['sign_in_name' => '', 'display_name' => ''];

if (is_post()) {
    require_csrf();

    $values['sign_in_name'] = input_string($_POST, 'sign_in_name');
    $values['display_name'] = input_string($_POST, 'display_name');

    $result = register_visitor($pdo, $_POST, $rules);
    if ($result['ok']) {
        sign_in_session($result['visitor_id']);
        flash('success', 'Welcome! Your profile is ready. Now choose the photos you want to share.');
        redirect('upload.php');
    }

    $errors = $result['errors'];
}

$days = retention_days($pdo);

page_header('Register', null, 'register');
?>
<section class="narrow">
  <h1>Create your profile</h1>
  <p class="lead">Your sign-in name and PIN let you come back later and see your own photos.</p>

<?php if ($errors !== []): ?>
  <div class="notice notice-error" role="alert">
    <ul class="plain-list">
<?php foreach ($errors as $error): ?>
      <li><?= e($error) ?></li>
<?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

  <form class="card form" method="post" action="register.php" autocomplete="off">
    <?= csrf_field() ?>

    <div class="field">
      <label for="sign_in_name">Sign-in name (private)</label>
      <input id="sign_in_name" name="sign_in_name" type="text" required minlength="<?= (int) $rules['name_min_length'] ?>" maxlength="<?= (int) $rules['name_max_length'] ?>" value="<?= e($values['sign_in_name']) ?>" autocapitalize="none" autocorrect="off" spellcheck="false">
      <p class="hint">Nobody else sees this. Capital letters and extra spaces do not matter. It must be unique.</p>
    </div>

    <div class="field">
      <label for="display_name">Name shown on screen</label>
      <input id="display_name" name="display_name" type="text" maxlength="<?= (int) $rules['name_max_length'] ?>" value="<?= e($values['display_name']) ?>">
      <p class="hint">This is what everyone sees. Use a nickname if you prefer. Leave it empty to use your sign-in name.</p>
    </div>

    <div class="field-row">
      <div class="field">
        <label for="pin">4-digit PIN</label>
        <input id="pin" name="pin" type="password" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" required autocomplete="new-password">
      </div>
      <div class="field">
        <label for="pin_confirm">Repeat PIN</label>
        <input id="pin_confirm" name="pin_confirm" type="password" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" required autocomplete="new-password">
      </div>
    </div>
    <p class="hint">Remember your PIN. There is no PIN reset.</p>

    <button class="btn btn-primary btn-block" type="submit">Create profile</button>
  </form>

  <details class="card">
    <summary>How your photos are used</summary>
    <?= privacy_notice_html($days) ?>
  </details>

  <p class="muted center">Already registered? <a href="signin.php">Sign in</a></p>
</section>
<?php
page_footer(['assets/js/app.js']);
