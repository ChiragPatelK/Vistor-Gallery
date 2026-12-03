<?php
declare(strict_types=1);

/**
 * Visitor logout endpoint (POST + CSRF only).
 */

require_once __DIR__ . '/../src/bootstrap.php';

if (!is_post()) {
    redirect(app_url('index.php'));
}

Csrf::requireValid();
Auth::signOutVisitor();
flash('info', 'You have been signed out.');
redirect(app_url('index.php'));
