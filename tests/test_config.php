<?php
declare(strict_types=1);

/**
 * Tests for config/env.php, config/config.php and src/sql_tools.php.
 * No database is needed. Run with: php tests/test_config.php
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../src/sql_tools.php';

function write_temp_env(string $text): string
{
    $path = tempnam(sys_get_temp_dir(), 'vps_env_');
    file_put_contents($path, $text);
    return $path;
}

function config_from_text(string $text): array
{
    $path = write_temp_env($text);
    try {
        return app_config($path);
    } finally {
        unlink($path);
    }
}

$validEnv = implode("\n", [
    'APP_URL=http://192.168.0.10/visitor-photo-slideshow/public/',
    'APP_KEY=' . str_repeat('ab', 32),
    'DB_HOST=127.0.0.1',
    'DB_PORT=3306',
    'DB_NAME=visitor_photo_slideshow',
    'DB_USER=photo_app',
    'DB_PASS=',
    'ADMIN_PASSWORD=correct-horse-battery',
]) . "\n";

// ---------------------------------------------------------------------------
test_section('parse_env');

$parsed = parse_env(
    "# a comment\r\n\r\nA=1\r\nB = two words \r\nC=\"quoted value\"\r\nD='single'\r\n"
    . "E=a=b=c\r\nlowercase=ignored\r\nNOEQUALS\r\nF=\r\n"
);
test_same('1', $parsed['A'], 'reads a simple KEY=value line');
test_same('two words', $parsed['B'], 'trims spaces around key and value');
test_same('quoted value', $parsed['C'], 'removes double quotes');
test_same('single', $parsed['D'], 'removes single quotes');
test_same('a=b=c', $parsed['E'], 'splits at the first equals sign only');
test_same('', $parsed['F'], 'keeps an empty value');
test_same(['A', 'B', 'C', 'D', 'E', 'F'], array_keys($parsed), 'ignores comments, blank lines, lower case keys and lines without =');

// ---------------------------------------------------------------------------
test_section('app_config with a valid .env');

$config = config_from_text($validEnv);
test_same('http://192.168.0.10/visitor-photo-slideshow/public', $config['app_url'], 'removes the trailing slash from APP_URL');
test_same(str_repeat('ab', 32), $config['app_key'], 'keeps APP_KEY');
test_same(3306, $config['db']['port'], 'DB_PORT becomes an integer');
test_same('', $config['db']['pass'], 'an empty DB_PASS is allowed');
test_same('photo_app', $config['db']['user'], 'keeps DB_USER');
test_same('visitor_photo_slideshow', $config['db']['name'], 'keeps DB_NAME');
test_same('correct-horse-battery', $config['admin_password'], 'keeps ADMIN_PASSWORD');

// ---------------------------------------------------------------------------
test_section('app_config rejects bad files');

test_throws(
    fn () => app_config('/this/path/does/not/exist/.env'),
    '.env file was not found',
    'a missing .env file gives a clear error'
);
test_throws(
    fn () => config_from_text(str_replace("DB_NAME=visitor_photo_slideshow\n", '', $validEnv)),
    'DB_NAME is missing',
    'a missing key is reported by name'
);
test_throws(
    fn () => config_from_text(str_replace('correct-horse-battery', 'replace-with-a-strong-password', $validEnv)),
    'ADMIN_PASSWORD is still a placeholder',
    'a placeholder value is rejected'
);
test_throws(
    fn () => config_from_text(str_replace(str_repeat('ab', 32), 'too-short', $validEnv)),
    'APP_KEY must be',
    'an APP_KEY that is not 64 hex characters is rejected'
);
test_throws(
    fn () => config_from_text(str_replace('DB_PORT=3306', 'DB_PORT=abc', $validEnv)),
    'DB_PORT must be',
    'a DB_PORT that is not a number is rejected'
);
test_throws(
    fn () => config_from_text(str_replace('http://192.168.0.10', 'ftp://192.168.0.10', $validEnv)),
    'APP_URL must start with',
    'an APP_URL that is not http or https is rejected'
);

$examplePath = dirname(__DIR__) . '/.env.example';
$exampleKeys = array_keys(load_env_file($examplePath));
foreach (['APP_URL', 'APP_KEY', 'DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS', 'ADMIN_PASSWORD'] as $key) {
    test_ok(in_array($key, $exampleKeys, true), ".env.example contains $key");
}
test_throws(
    fn () => app_config($examplePath),
    'placeholder',
    '.env.example is rejected, so it still holds placeholders only'
);

// ---------------------------------------------------------------------------
test_section('fixed rules and setting defaults');

$rules = fixed_rules();
test_same(5 * 1024 * 1024, $rules['max_file_bytes'], 'maximum file size is 5 MB (P3)');
test_same(5, $rules['max_files_per_upload'], 'maximum 5 photos per upload (P3)');
test_same(15, $rules['max_photos_per_visitor'], 'maximum 15 photos per visitor (P3)');
test_same(600, $rules['upload_cooldown_seconds'], 'upload cooldown is 10 minutes (P4)');
test_same(5, $rules['pin_max_failed_attempts'], 'PIN pause after 5 wrong tries (V7)');
test_same(600, $rules['pin_lock_seconds'], 'PIN pause lasts 10 minutes (V7)');
test_same(5, $rules['admin_max_failed_attempts'], 'admin pause after 5 wrong tries (A2)');
test_same(600, $rules['admin_lock_seconds'], 'admin pause lasts 10 minutes (A2)');
test_same(1920, $rules['image_max_side_px'], 'photos are resized to about 1920 px (P7)');
test_same(['image/jpeg', 'image/png', 'image/webp'], $rules['allowed_mime_types'], 'allowed types are JPG, PNG and WebP (P1)');
test_same(5, $rules['poll_seconds'], 'the slideshow polls every 5 seconds (S9)');
test_same(8, $rules['lookahead_items'], 'the lookahead is 8 items');
test_ok($rules['upload_lease_seconds'] > $rules['max_execution_seconds'], 'the upload lease is longer than the PHP execution limit');

$defaults = settings_defaults();
test_same('A', $defaults['slideshow_mode'], 'default slideshow mode is A');
test_same('4', $defaults['still_seconds'], 'default still time is 4 seconds (S4)');
test_same('7', $defaults['retention_days'], 'default retention is 7 days (R1)');
test_same('auto', $defaults['effects_level'], 'default effects level is auto (F2)');

$limits = settings_limits();
test_same(['min' => 3, 'max' => 10], $limits['still_seconds'], 'still time range is 3 to 10 seconds (S4)');
test_same(['min' => 1, 'max' => 30], $limits['retention_days'], 'retention range is 1 to 30 days (R2)');

// ---------------------------------------------------------------------------
test_section('split_sql_statements');

$sample = "-- comment one\nCREATE TABLE a (x INT);\n\n-- comment two\nINSERT INTO a VALUES (1);\n";
$parts = split_sql_statements($sample);
test_same(2, count($parts), 'splits two statements and drops comments');
test_same('CREATE TABLE a (x INT)', $parts[0], 'the first statement has no trailing semicolon');
test_same('INSERT INTO a VALUES (1)', $parts[1], 'the second statement is kept whole');

$schemaText = (string) file_get_contents(dirname(__DIR__) . '/sql/schema.sql');
$statements = split_sql_statements($schemaText);
test_same(8, count($statements), 'sql/schema.sql has 8 statements');

$createCount = 0;
foreach ($statements as $statement) {
    if (str_starts_with($statement, 'CREATE TABLE IF NOT EXISTS ')) {
        $createCount++;
    }
}
test_same(7, $createCount, 'seven of them are CREATE TABLE IF NOT EXISTS');
test_ok(str_starts_with($statements[7], 'INSERT IGNORE INTO settings'), 'the last statement seeds the settings table');

foreach (['visitors', 'uploads', 'photos', 'displays', 'display_plays', 'pending_file_deletions', 'settings'] as $table) {
    test_ok(str_contains($schemaText, "CREATE TABLE IF NOT EXISTS $table ("), "sql/schema.sql creates the $table table");
}

test_finish();
