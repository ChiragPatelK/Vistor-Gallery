<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

if (!is_post()) {
    redirect('index.php');
}

require_csrf();
sign_out_session();

// The old session is gone, so start a fresh one only to show the goodbye message.
start_app_session();
flash('success', 'You are signed out.');
redirect('index.php');
