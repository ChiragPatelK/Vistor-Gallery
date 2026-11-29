<?php
declare(strict_types=1);

/**
 * Tests for the slideshow display protocol (src/display.php): signed tokens, the playlist
 * built by process_display_poll(), mode A ordering, the acknowledgement timing rule, hidden and
 * expired photos being excluded, and mode B's name card.
 *
 * Unlike tests/test_schema.php this does not run inside one rolled-back transaction, because
 * process_display_poll() opens its own transaction and PDO cannot nest transactions. Instead it
 * creates its own visitors, uploads and photos with a random suffix, and removes everything it
 * added (including the display and display_plays rows and any settings it changed) at the end,
 * even if an assertion fails in between.
 *
 * Before running: create the database, fill in .env, run  php bin/install.php
 * Run with: php tests/test_display.php
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/settings.php';
require_once __DIR__ . '/../src/display.php';

try {
    $pdo = db_connect(app_config()['db']);
} catch (Throwable $error) {
    fwrite(STDERR, 'Cannot run the tests: ' . $error->getMessage() . "\n");
    exit(2);
}

$config = app_config();
$appKey = $config['app_key'];
$suffix = bin2hex(random_bytes(4));
$visitorIds = [];
$displayIds = [];
$originalSettings = [];

/**
 * Remembers a setting's current value the first time it is touched, so it can be restored.
 */
function remember_and_set(PDO $pdo, array &$originalSettings, string $key, string $value): void
{
    if (!array_key_exists($key, $originalSettings)) {
        $originalSettings[$key] = get_setting($pdo, $key, settings_defaults()[$key]);
    }
    $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) "
        . "ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")->execute([$key, $value]);
}

function make_visitor(PDO $pdo, array &$visitorIds, string $nameKey, string $displayName): int
{
    $pdo->prepare('INSERT INTO visitors (name_key, display_name, pin_hash, created_at) VALUES (?, ?, ?, NOW())')
        ->execute([$nameKey, $displayName, password_hash('1234', PASSWORD_DEFAULT)]);
    $id = (int) $pdo->lastInsertId();
    $visitorIds[] = $id;
    return $id;
}

function make_photo(PDO $pdo, int $visitorId, string $fileName): int
{
    $seq = (int) $pdo->query('SELECT COALESCE(MAX(completion_seq), 0) FROM uploads')->fetchColumn() + 1;
    $pdo->prepare('INSERT INTO uploads (visitor_id, completion_seq, consented_at, photo_count, created_at) VALUES (?, ?, NOW(), 1, NOW())')
        ->execute([$visitorId, $seq]);
    $uploadId = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO photos (visitor_id, upload_id, file_name, is_hidden, uploaded_at) VALUES (?, ?, ?, 0, NOW())')
        ->execute([$visitorId, $uploadId, $fileName]);
    return (int) $pdo->lastInsertId();
}

function new_display_id(array &$displayIds): string
{
    $id = bin2hex(random_bytes(16));
    $displayIds[] = $id;
    return $id;
}

try {
    // -----------------------------------------------------------------
    // Signed tokens
    // -----------------------------------------------------------------
    test_section('issue_token and verify_token');

    // 'e' is a non-whole number: JSON (and so a round trip through issue/verify_token) does not
    // keep the difference between a whole float and an int, only between a whole and a fractional one.
    $payload = ['d' => 'display-one', 'k' => 'p', 'i' => 42, 'p' => 1, 'm' => 'A', 't' => 'n', 's' => 1, 'v' => 1, 'e' => 100.5, 'h' => 4];
    $token = issue_token($appKey, $payload);
    $verified = verify_token($appKey, $token, 'display-one');
    test_same($payload, $verified, 'a token round-trips through issue and verify');

    test_same(null, verify_token($appKey, $token, 'display-two'), 'a token for another display is rejected');
    test_same(null, verify_token('a-different-app-key', $token, 'display-one'), 'a token signed with a different key is rejected');

    $tampered = substr($token, 0, -1) . (substr($token, -1) === 'a' ? 'b' : 'a');
    test_same(null, verify_token($appKey, $tampered, 'display-one'), 'a tampered token is rejected');
    test_same(null, verify_token($appKey, 'not.a.real.token', 'display-one'), 'a malformed token is rejected');
    test_same(null, verify_token($appKey, str_repeat('a', 800), 'display-one'), 'an overlong token is rejected');

    test_section('token_version_ok');
    test_ok(token_version_ok(['s' => 5, 'v' => 3], 5, 3, 9), 'the slot on screen must match its own version, not the current plan version');
    test_ok(!token_version_ok(['s' => 5, 'v' => 2], 5, 3, 9), 'the slot on screen is rejected if its version does not match');
    test_ok(token_version_ok(['s' => 7, 'v' => 9], 5, 3, 9), 'a slot that is not on screen must match the current plan version');
    test_ok(!token_version_ok(['s' => 7, 'v' => 3], 5, 3, 9), 'a slot that is not on screen is rejected if it does not match the plan version');

    // -----------------------------------------------------------------
    // process_display_poll: mode A ordering and an empty playlist
    // -----------------------------------------------------------------
    test_section('process_display_poll: an invalid display id');
    $badResult = process_display_poll($pdo, $config, ['display_id' => 'not-32-hex-characters']);
    test_same(false, $badResult['ok'], 'a display id that is not 32 hex characters is refused');

    test_section('process_display_poll: an empty playlist');
    $emptyDisplay = new_display_id($displayIds);
    $emptyResult = process_display_poll($pdo, $config, ['display_id' => $emptyDisplay]);
    test_ok($emptyResult['ok'], 'the poll succeeds with no photos at all');
    test_ok($emptyResult['empty'], 'empty is true with no visible photos');
    test_same([], $emptyResult['items'], 'no items are returned with no visible photos');

    test_section('process_display_poll: mode A, two visitors, still_seconds set to its minimum for the test');
    remember_and_set($pdo, $originalSettings, 'slideshow_mode', 'A');
    remember_and_set($pdo, $originalSettings, 'still_seconds', (string) settings_limits()['still_seconds']['min']);

    $alice = make_visitor($pdo, $visitorIds, "alice_$suffix", 'Alice');
    $bob = make_visitor($pdo, $visitorIds, "bob_$suffix", 'Bob');
    $alicePhoto = make_photo($pdo, $alice, "alice_$suffix.jpg");
    $bobPhoto = make_photo($pdo, $bob, "bob_$suffix.jpg");

    $displayA = new_display_id($displayIds);
    $first = process_display_poll($pdo, $config, ['display_id' => $displayA]);
    test_ok($first['ok'], 'the poll succeeds once photos exist');
    test_ok(!$first['empty'], 'empty is false once photos exist');
    test_same(2, count($first['items']), 'both photos are in the playlist');
    test_same('Alice', $first['items'][0]['name'], "Alice's photo comes first (uploaded first)");
    test_same('Bob', $first['items'][1]['name'], "Bob's photo comes second");
    test_same('uploads/' . "alice_$suffix.jpg", $first['items'][0]['url'], "the first item's url points at Alice's file");

    test_section('process_display_poll: an acknowledgement sent too early is held, not accepted');
    $tokenAlice = $first['items'][0]['token'];
    $early = process_display_poll($pdo, $config, [
        'display_id' => $displayA,
        'acks' => [['token' => $tokenAlice, 'outcome' => 'played', 'shown_ms' => 50]],
    ]);
    test_same([$tokenAlice], $early['held'], 'acking a photo well before its still time is over is held');
    test_same([], $early['ack'], 'a held acknowledgement is not accepted');

    test_section('process_display_poll: the same acknowledgement after the still time has passed');
    $stillMs = settings_limits()['still_seconds']['min'] * 1000;
    usleep(($stillMs + 200) * 1000); // wait a little past the still time set above
    $acked = process_display_poll($pdo, $config, [
        'display_id' => $displayA,
        'acks' => [['token' => $tokenAlice, 'outcome' => 'played', 'shown_ms' => $stillMs + 200]],
    ]);
    test_same([$tokenAlice], $acked['ack'], 'the acknowledgement is accepted once enough time has passed');
    test_same(1, count($acked['items']), "only Bob's photo is left to play");
    test_same('Bob', $acked['items'][0]['name'], "Bob's photo is next");

    test_section('process_display_poll: hidden and expired photos are excluded');
    $hiddenPhoto = make_photo($pdo, $alice, "alice_hidden_$suffix.jpg");
    $pdo->prepare('UPDATE photos SET is_hidden = 1 WHERE id = ?')->execute([$hiddenPhoto]);
    $expiredPhoto = make_photo($pdo, $bob, "bob_expired_$suffix.jpg");
    $pdo->prepare('UPDATE photos SET uploaded_at = NOW() - INTERVAL 30 DAY WHERE id = ?')->execute([$expiredPhoto]);

    $displayB = new_display_id($displayIds);
    $filtered = process_display_poll($pdo, $config, ['display_id' => $displayB]);
    $names = array_column($filtered['items'], 'name');
    $urls = array_column($filtered['items'], 'url');
    test_ok(!in_array('uploads/' . "alice_hidden_$suffix.jpg", $urls, true), 'a hidden photo is left out of the playlist');
    test_ok(!in_array('uploads/' . "bob_expired_$suffix.jpg", $urls, true), 'a photo past the retention period is left out of the playlist');
    test_same(2, count($filtered['items']), "only Alice's and Bob's visible photos remain");

    test_section('process_display_poll: mode B shows a name card first');
    remember_and_set($pdo, $originalSettings, 'slideshow_mode', 'B');
    $displayC = new_display_id($displayIds);
    $modeB = process_display_poll($pdo, $config, ['display_id' => $displayC]);
    test_same('B', $modeB['mode'], 'the response reports mode B');
    test_ok(count($modeB['items']) > 0, 'mode B still returns items');
    test_same('card', $modeB['items'][0]['kind'], "the first item is a visitor's name card, not a photo");
    test_ok(in_array($modeB['items'][0]['name'], ['Alice', 'Bob'], true), "the name card names one of the visitors");
} finally {
    // -----------------------------------------------------------------
    // Cleanup: remove everything this test added, settings included.
    // -----------------------------------------------------------------
    foreach ($visitorIds as $id) {
        $pdo->prepare('DELETE FROM photos WHERE visitor_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM uploads WHERE visitor_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM visitors WHERE id = ?')->execute([$id]);
    }
    foreach ($displayIds as $id) {
        $pdo->prepare('DELETE FROM display_plays WHERE display_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM displays WHERE display_id = ?')->execute([$id]);
    }
    foreach ($originalSettings as $key => $value) {
        $pdo->prepare('UPDATE settings SET setting_value = ? WHERE setting_key = ?')->execute([$value, $key]);
    }
}

test_finish();
