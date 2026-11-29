<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

/**
 * The shared page layout used by every visitor page: header, navigation, notices and footer.
 * The styles live in public/assets/css/theme.css.
 */

function nav_link(string $href, string $label, string $key, string $active): string
{
    $attributes = $key === $active ? ' class="active" aria-current="page"' : '';
    return '<a href="' . e($href) . '"' . $attributes . '>' . e($label) . '</a>';
}

/**
 * Prints the top of the page. $visitor is the signed-in visitor or null.
 * $active names the current page in the navigation: home, register, signin, upload or photos.
 */
function page_header(string $title, ?array $visitor, string $active = ''): void
{
    echo "<!doctype html>\n";
    echo '<html lang="en">' . "\n";
    echo "<head>\n";
    echo '<meta charset="utf-8">' . "\n";
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n";
    echo '<meta name="color-scheme" content="dark">' . "\n";
    echo '<title>' . e($title) . ' · Visitor Photo Slideshow</title>' . "\n";
    echo '<link rel="stylesheet" href="assets/css/theme.css">' . "\n";
    echo "</head>\n<body>\n";

    echo '<header class="site-header"><div class="header-inner">';
    echo '<a class="brand" href="index.php"><span class="brand-mark" aria-hidden="true"></span>Photo Slideshow</a>';
    echo '<button class="nav-toggle" type="button" aria-expanded="false" aria-controls="site-nav">Menu</button>';
    echo '<nav class="site-nav" id="site-nav" aria-label="Main">';

    if ($visitor === null) {
        echo nav_link('register.php', 'Register', 'register', $active);
        echo nav_link('signin.php', 'Sign in', 'signin', $active);
    } else {
        echo nav_link('upload.php', 'Upload', 'upload', $active);
        echo nav_link('my-photos.php', 'My photos', 'photos', $active);
        echo '<form class="nav-form" method="post" action="signout.php">' . csrf_field()
            . '<button class="nav-button" type="submit">Sign out</button></form>';
    }

    echo "</nav></div></header>\n";
    echo '<main class="container">' . "\n";

    foreach (take_flashes() as $message) {
        $type = in_array($message['type'] ?? '', ['success', 'error', 'info'], true) ? $message['type'] : 'info';
        echo '<div class="notice notice-' . $type . '" role="status"><span>' . e((string) ($message['text'] ?? '')) . '</span>'
            . '<button type="button" class="notice-close" aria-label="Dismiss">×</button></div>' . "\n";
    }
}

/**
 * Prints the bottom of the page and the script tags. $scripts are paths such as assets/js/app.js.
 */
function page_footer(array $scripts = []): void
{
    echo "</main>\n";
    echo '<footer class="site-footer"><p>Photos are shown publicly on the event display and deleted automatically after the retention period.</p></footer>' . "\n";

    foreach ($scripts as $script) {
        echo '<script src="' . e($script) . '" defer></script>' . "\n";
    }

    echo "</body>\n</html>\n";
}

/**
 * The privacy notice shown before registering and before uploading (C2).
 * $retentionDays is the current retention period from the settings.
 */
function privacy_notice_html(int $retentionDays): string
{
    $days = $retentionDays === 1 ? '1 day' : $retentionDays . ' days';

    return '<ul class="check-list">'
        . '<li>Photos you upload are shown publicly on the event screen.</li>'
        . '<li>Only your display name is shown. Your sign-in name and PIN stay private.</li>'
        . '<li>Photos are deleted automatically ' . e($days) . ' after you upload them. You can delete your own photos at any time.</li>'
        . '<li>Only upload photos you are happy to show and have the right to share.</li>'
        . '</ul>';
}
