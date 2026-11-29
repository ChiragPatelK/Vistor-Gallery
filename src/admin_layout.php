<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

/**
 * Page layout for the admin pages. It uses the same theme as the visitor pages.
 */
function admin_page_header(string $title, bool $signedIn): void
{
    echo "<!doctype html>\n<html lang=\"en\">\n<head>\n";
    echo '<meta charset="utf-8">' . "\n" . '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n";
    echo '<meta name="color-scheme" content="dark">' . "\n" . '<meta name="robots" content="noindex">' . "\n";
    echo '<title>' . e($title) . ' · Admin</title>' . "\n";
    echo '<link rel="stylesheet" href="assets/css/theme.css">' . "\n" . '<link rel="stylesheet" href="assets/css/admin.css">' . "\n";
    echo "</head>\n<body>\n";
    echo '<header class="site-header"><div class="header-inner">';
    echo '<a class="brand" href="admin.php"><span class="brand-mark" aria-hidden="true"></span>Admin</a>';
    echo '<button class="nav-toggle" type="button" aria-expanded="false" aria-controls="site-nav">Menu</button>';
    echo '<nav class="site-nav" id="site-nav" aria-label="Admin">';
    if ($signedIn) {
        echo '<a href="admin.php">Dashboard</a><a href="slideshow.php" target="_blank" rel="noopener">Open slideshow</a>';
        echo '<form class="nav-form" method="post" action="admin-logout.php">' . csrf_field()
            . '<button class="nav-button" type="submit">Sign out</button></form>';
    }
    echo "</nav></div></header>\n" . '<main class="container wide">' . "\n";

    foreach (take_flashes() as $message) {
        $type = in_array($message['type'] ?? '', ['success', 'error', 'info'], true) ? $message['type'] : 'info';
        echo '<div class="notice notice-' . $type . '" role="status"><span>' . e((string) ($message['text'] ?? '')) . '</span>'
            . '<button type="button" class="notice-close" aria-label="Dismiss">×</button></div>' . "\n";
    }
}
