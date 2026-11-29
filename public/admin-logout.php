<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

if (is_post()) {
    require_csrf();
    admin_sign_out();
    flash('success', 'Admin signed out.');
}

redirect('admin-login.php');
