<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';

/**
 * Absolute path of the project folder (the folder that holds config/, src/ and public/).
 */
function app_root(): string
{
    return dirname(__DIR__);
}

/**
 * The fixed rules from ASSUMPTIONS.md and ARCHITECTURE.md.
 * These are not admin settings and are not stored in the database.
 */
function fixed_rules(): array
{
    return [
        // Visitors (V6, V7)
        'name_min_length' => 2,
        'name_max_length' => 30,
        'pin_length' => 4,
        'pin_max_failed_attempts' => 5,
        'pin_lock_seconds' => 600,

        // Uploads (P1, P3, P4, P7)
        'max_file_bytes' => 5 * 1024 * 1024,
        'max_files_per_upload' => 5,
        'max_photos_per_visitor' => 15,
        'upload_cooldown_seconds' => 600,
        'allowed_mime_types' => ['image/jpeg', 'image/png', 'image/webp'],
        'image_max_side_px' => 1920,
        'upload_lease_seconds' => 300,
        'max_execution_seconds' => 120,

        // Admin login (A2)
        'admin_max_failed_attempts' => 5,
        'admin_lock_seconds' => 600,

        // Slideshow protocol (S9, ARCHITECTURE.md section 7)
        'poll_seconds' => 5,
        'glide_seconds' => 1.0,
        'timing_tolerance_seconds' => 0.25,
        'lookahead_items' => 8,

        // Cleanup (R4, V10)
        'cleanup_interval_seconds' => 3600,
        'empty_profile_grace_seconds' => 3600,
        'display_idle_seconds' => 3600,
        'pending_deletion_batch_size' => 50,
    ];
}

/**
 * Starting values for the admin-editable settings. They match the seed in sql/schema.sql.
 * Values are strings because the settings table stores strings.
 */
function settings_defaults(): array
{
    return [
        'slideshow_mode' => 'A',
        'still_seconds' => '4',
        'retention_days' => '7',
        'effects_level' => 'auto',
    ];
}

/**
 * Allowed values for the admin-editable settings (S4, R2, F2).
 */
function settings_limits(): array
{
    return [
        'slideshow_mode' => ['A', 'B', 'C'],
        'still_seconds' => ['min' => 3, 'max' => 10],
        'retention_days' => ['min' => 1, 'max' => 30],
        'effects_level' => ['auto', 'full', 'light'],
    ];
}

/**
 * True when a .env value is still the placeholder text from .env.example.
 */
function is_placeholder(string $value): bool
{
    return stripos($value, 'replace-with') === 0 || stripos($value, 'YOUR-COMPUTER-IP') !== false;
}

/**
 * Reads a .env file, checks every value and returns the configuration array.
 * Throws a RuntimeException that lists every problem found.
 */
function build_config(string $envPath): array
{
    $env = load_env_file($envPath);

    $required = ['APP_URL', 'APP_KEY', 'DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS', 'ADMIN_PASSWORD'];
    $problems = [];

    foreach ($required as $key) {
        if (!array_key_exists($key, $env)) {
            $problems[] = "$key is missing.";
        }
    }
    if ($problems !== []) {
        throw new RuntimeException("The .env file is incomplete:\n- " . implode("\n- ", $problems));
    }

    $flagged = [];
    foreach ($required as $key) {
        if (is_placeholder($env[$key])) {
            $problems[] = "$key is still a placeholder. Replace it with a real value.";
            $flagged[$key] = true;
        }
    }

    if (!isset($flagged['APP_URL']) && preg_match('#^https?://[^\s/]+#i', $env['APP_URL']) !== 1) {
        $problems[] = 'APP_URL must start with http:// or https:// followed by an address.';
    }
    if (!isset($flagged['APP_KEY']) && preg_match('/^[0-9a-f]{64}$/', $env['APP_KEY']) !== 1) {
        $problems[] = 'APP_KEY must be exactly 64 lowercase hexadecimal characters.';
    }
    if ($env['DB_HOST'] === '') {
        $problems[] = 'DB_HOST must not be empty.';
    }
    if (!ctype_digit($env['DB_PORT']) || (int) $env['DB_PORT'] < 1 || (int) $env['DB_PORT'] > 65535) {
        $problems[] = 'DB_PORT must be a number between 1 and 65535.';
    }
    if (preg_match('/^[A-Za-z0-9_]+$/', $env['DB_NAME']) !== 1) {
        $problems[] = 'DB_NAME may only contain letters, digits and underscores.';
    }
    if ($env['DB_USER'] === '') {
        $problems[] = 'DB_USER must not be empty.';
    }
    if ($env['ADMIN_PASSWORD'] === '') {
        $problems[] = 'ADMIN_PASSWORD must not be empty.';
    }

    if ($problems !== []) {
        throw new RuntimeException("The .env file has problems:\n- " . implode("\n- ", $problems));
    }

    return [
        'app_url' => rtrim($env['APP_URL'], '/'),
        'app_key' => $env['APP_KEY'],
        'db' => [
            'host' => $env['DB_HOST'],
            'port' => (int) $env['DB_PORT'],
            'name' => $env['DB_NAME'],
            'user' => $env['DB_USER'],
            'pass' => $env['DB_PASS'],
        ],
        'admin_password' => $env['ADMIN_PASSWORD'],
        'rules' => fixed_rules(),
        'defaults' => settings_defaults(),
        'limits' => settings_limits(),
    ];
}

/**
 * Returns the application configuration.
 * Without an argument it reads the project's .env file once and keeps the result.
 * With a path it reads that file instead and does not cache (used by the tests).
 */
function app_config(?string $envPath = null): array
{
    static $cached = null;

    if ($envPath !== null) {
        return build_config($envPath);
    }

    if ($cached === null) {
        $cached = build_config(app_root() . '/.env');
    }

    return $cached;
}
