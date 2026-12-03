<?php
declare(strict_types=1);

/**
 * Shared helpers: HTML escaping, redirects, session bootstrap, flashes, JSON responses, SQL splitting.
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

function input_string(array $source, string $key): string
{
    $value = $source[$key] ?? '';
    return is_string($value) ? $value : '';
}

function app_url(string $path = ''): string
{
    $base = app_config()['app_url'];
    return $path === '' ? $base : $base . '/' . ltrim($path, '/');
}

function json_response(array $data, int $status = 200): never
{
    try {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    } catch (Throwable $e) {
        $status = 500;
        $json = '{"ok":false,"error":"JSON encoding error."}';
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo $json;
    exit;
}

function send_security_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self'; script-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
}

function start_app_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';

    ini_set('session.use_strict_mode', '1');
    session_name('mw_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $isHttps,
    ]);
    session_start();
}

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

function describe_wait(int $seconds): string
{
    if ($seconds < 60) {
        return 'less than a minute';
    }
    $minutes = (int) ceil($seconds / 60);
    return $minutes === 1 ? '1 minute' : $minutes . ' minutes';
}

function split_sql_statements(string $sql): array
{
    $lines = [];
    foreach (preg_split('/\R/', $sql) as $line) {
        if (str_starts_with(trim($line), '--')) {
            continue;
        }
        $lines[] = $line;
    }

    $clean = implode("\n", $lines);
    $statements = [];
    foreach (preg_split('/;\s*(?:\R|$)/', $clean) as $part) {
        $part = trim($part);
        if ($part !== '') {
            $statements[] = $part;
        }
    }
    return $statements;
}
