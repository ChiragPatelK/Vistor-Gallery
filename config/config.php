<?php
declare(strict_types=1);

/**
 * Loads .env, validates required configuration, and configures error logging.
 */

require_once __DIR__ . '/constants.php';

function app_root(): string
{
    return dirname(__DIR__);
}

function parse_env(string $text): array
{
    $values = [];
    foreach (preg_split('/\R/', $text) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($line, 0, $pos));
        $val = trim(substr($line, $pos + 1));
        if (preg_match('/^[A-Z][A-Z0-9_]*$/', $key) !== 1) {
            continue;
        }
        $len = strlen($val);
        if ($len >= 2 && (($val[0] === '"' && $val[$len - 1] === '"') || ($val[0] === "'" && $val[$len - 1] === "'"))) {
            $val = substr($val, 1, -1);
        }
        $values[$key] = $val;
    }
    return $values;
}

function is_placeholder_value(string $value): bool
{
    return stripos($value, 'replace-with') === 0 || stripos($value, 'YOUR-COMPUTER-IP') !== false;
}

function is_absolute_path(string $path): bool
{
    if ($path === '') {
        return false;
    }
    if ($path[0] === '/' || $path[0] === '\\') {
        return true;
    }
    return preg_match('/^[A-Za-z]:[\/\\\\]/', $path) === 1;
}

function app_config(): array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $envPath = app_root() . '/.env';
    if (!is_file($envPath) || !is_readable($envPath)) {
        throw new RuntimeException('Missing .env file. Copy .env.example to .env and fill in your settings.');
    }
    $raw = file_get_contents($envPath);
    if ($raw === false) {
        throw new RuntimeException('Could not read .env file.');
    }
    $env = parse_env($raw);

    $required = ['APP_URL', 'APP_KEY', 'DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'ADMIN_USERNAME', 'ADMIN_PASSWORD', 'STORAGE_PATH'];
    $problems = [];
    foreach ($required as $key) {
        $val = $env[$key] ?? '';
        if ($val === '' || is_placeholder_value($val)) {
            $problems[] = "$key is missing or still has a placeholder value.";
        }
    }

    // DB_PASS may legitimately be empty on default XAMPP (root with no password)
    if (!array_key_exists('DB_PASS', $env)) {
        $problems[] = 'DB_PASS key is missing in .env (leave empty if root has no password).';
    } elseif (is_placeholder_value($env['DB_PASS'])) {
        $problems[] = 'DB_PASS still has a placeholder value.';
    }

    $storagePath = rtrim(str_replace('\\', '/', $env['STORAGE_PATH'] ?? ''), '/');
    if ($storagePath !== '' && !is_absolute_path($storagePath)) {
        $problems[] = 'STORAGE_PATH must be an absolute path outside htdocs.';
    }
    $publicReal = str_replace('\\', '/', app_root() . '/public');
    if ($storagePath !== '' && stripos($storagePath . '/', $publicReal . '/') === 0) {
        $problems[] = 'STORAGE_PATH must be outside public/ (outside htdocs).';
    }

    if ($problems !== []) {
        throw new RuntimeException("Configuration error:\n- " . implode("\n- ", $problems));
    }

    // Keep PHP errors out of browser output; log to private storage folder
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    $logDir = $storagePath . '/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0750, true);
    }
    if (is_dir($logDir) && is_writable($logDir)) {
        ini_set('error_log', $logDir . '/php_errors.log');
    }

    $cached = [
        'app_url' => rtrim($env['APP_URL'], '/'),
        'app_key' => $env['APP_KEY'],
        'storage_path' => $storagePath,
        'log_path' => $logDir . '/php_errors.log',
        'db' => [
            'host' => $env['DB_HOST'],
            'port' => (int) $env['DB_PORT'],
            'name' => $env['DB_NAME'],
            'user' => $env['DB_USER'],
            'pass' => $env['DB_PASS'],
        ],
        'admin' => [
            'username' => $env['ADMIN_USERNAME'],
            'password' => $env['ADMIN_PASSWORD'],
        ],
    ];

    return $cached;
}
