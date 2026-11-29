<?php
declare(strict_types=1);

/**
 * Small helpers shared by every page: output escaping, redirects, the session,
 * flash messages and CSRF protection.
 */

/**
 * Escapes text for safe output inside HTML.
 */
function e(?string $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $location): never
{
    header('Location: ' . $location);
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/**
 * Reads a text field from $_POST or $_GET style arrays. Anything that is not a string becomes ''.
 */
function input_string(array $source, string $key): string
{
    $value = $source[$key] ?? '';
    return is_string($value) ? $value : '';
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Turns a number of seconds into a friendly wait time such as "3 minutes".
 */
function describe_wait(int $seconds): string
{
    if ($seconds < 60) {
        return 'less than a minute';
    }

    $minutes = (int) ceil($seconds / 60);
    return $minutes === 1 ? '1 minute' : $minutes . ' minutes';
}

/**
 * Starts the PHP session with safe cookie settings.
 */
function start_app_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    session_name('vps_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

/**
 * Queues a message that is shown once on the next page. Type: success, error or info.
 */
function flash(string $type, string $text): void
{
    $_SESSION['flash'][] = ['type' => $type, 'text' => $text];
}

function take_flashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($messages) ? $messages : [];
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(): bool
{
    $sent = $_POST['csrf'] ?? '';
    return is_string($sent) && $sent !== '' && hash_equals(csrf_token(), $sent);
}

/**
 * Stops the request with a short message when the CSRF token is missing or wrong.
 */
function require_csrf(): void
{
    if (!csrf_valid()) {
        http_response_code(400);
        exit('Your session expired. Please go back, reload the page and try again.');
    }
}
