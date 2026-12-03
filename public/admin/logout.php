<?php
declare(strict_types=1);

/**
 * Admin logout endpoint (POST + CSRF only).
 */

require_once __DIR__ . '/../../src/bootstrap.php';

if (!is_post()) {
    redirect(app_url('admin/index.php'));
}

Csrf::requireValid();
Auth::signOutAdmin();
flash('info', 'Admin signed out.');
redirect(app_url('admin/login.php'));
