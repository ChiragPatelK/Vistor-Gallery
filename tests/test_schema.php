<?php
declare(strict_types=1);

/**
 * Tests the installed database schema against a real MySQL or MariaDB server.
 *
 * Before running: create the database, fill in .env and run  php bin/install.php
 * Run with:       php tests/test_schema.php
 *
 * The behaviour tests run inside a transaction that is rolled back,
 * so no test data is left in the database.
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../src/db.php';

try {
    $pdo = db_connect(app_config()['db']);
} catch (Throwable $error) {
    fwrite(STDERR, 'Cannot run the schema tests: ' . $error->getMessage() . "\n");
    exit(2);
}

$expectedColumns = [
    'visitors' => ['id', 'name_key', 'display_name', 'pin_hash', 'failed_pin_attempts', 'locked_until', 'created_at'],
    'uploads' => ['id', 'visitor_id', 'completion_seq', 'consented_at', 'photo_count', 'created_at'],
    'photos' => ['id', 'visitor_id', 'upload_id', 'file_name', 'is_hidden', 'uploaded_at'],
    'displays' => [
        'display_id', 'baseline_seq', 'mode', 'pass_number', 'shuffle_seed', 'turn_visitor_id', 'turn_kind',
        'resume_visitor_id', 'play_seq', 'plan_ver', 'cur_slot', 'cur_ver', 'issued_plan', 'last_seen_at', 'created_at',
    ],
    'display_plays' => ['id', 'display_id', 'photo_id', 'card_visitor_id', 'last_pass_number', 'last_mode', 'confirmed_at'],
    'pending_file_deletions' => ['id', 'file_name', 'reason', 'delete_after', 'attempts', 'last_error', 'created_at'],
    'settings' => ['setting_key', 'setting_value', 'updated_at'],
];

// key = table.index_name, value = 0 for a unique index and 1 for an ordinary index
$expectedIndexes = [
    'visitors.PRIMARY' => 0,
    'visitors.uq_visitors_name_key' => 0,
    'uploads.PRIMARY' => 0,
    'uploads.uq_uploads_completion_seq' => 0,
    'uploads.idx_uploads_visitor_created' => 1,
    'photos.PRIMARY' => 0,
    'photos.uq_photos_file_name' => 0,
    'photos.idx_photos_visitor_uploaded' => 1,
    'photos.idx_photos_uploaded' => 1,
    'photos.idx_photos_upload' => 1,
    'displays.PRIMARY' => 0,
    'displays.idx_displays_last_seen' => 1,
    'displays.idx_displays_turn_visitor' => 1,
    'displays.idx_displays_resume_visitor' => 1,
    'display_plays.PRIMARY' => 0,
    'display_plays.uq_plays_display_photo' => 0,
    'display_plays.uq_plays_display_card' => 0,
    'display_plays.idx_plays_photo' => 1,
    'display_plays.idx_plays_card_visitor' => 1,
    'pending_file_deletions.PRIMARY' => 0,
    'pending_file_deletions.uq_pending_file_name' => 0,
    'pending_file_deletions.idx_pending_delete_after' => 1,
    'settings.PRIMARY' => 0,
];

// constraint name => [table, referenced table, delete rule]
$expectedForeignKeys = [
    'fk_uploads_visitor' => ['uploads', 'visitors', 'CASCADE'],
    'fk_photos_visitor' => ['photos', 'visitors', 'CASCADE'],
    'fk_photos_upload' => ['photos', 'uploads', 'CASCADE'],
    'fk_displays_turn_visitor' => ['displays', 'visitors', 'SET NULL'],
    'fk_displays_resume_visitor' => ['displays', 'visitors', 'SET NULL'],
    'fk_plays_display' => ['display_plays', 'displays', 'CASCADE'],
    'fk_plays_photo' => ['display_plays', 'photos', 'CASCADE'],
    'fk_plays_card_visitor' => ['display_plays', 'visitors', 'CASCADE'],
];

$expectedSettingKeys = [
    'slideshow_mode', 'still_seconds', 'retention_days', 'effects_level',
    'upload_seq', 'last_cleanup_at', 'admin_failed_attempts', 'admin_locked_until',
];

// ---------------------------------------------------------------------------
test_section('Tables');

$tables = [];
foreach ($pdo->query('SELECT TABLE_NAME AS t, ENGINE AS e FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()') as $row) {
    $tables[$row['t']] = $row['e'];
}
foreach (array_keys($expectedColumns) as $table) {
    test_ok(array_key_exists($table, $tables), "table $table exists");
    test_same('InnoDB', $tables[$table] ?? null, "table $table uses InnoDB");
}

// ---------------------------------------------------------------------------
test_section('Columns');

$columns = [];
foreach ($pdo->query('SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()') as $row) {
    $columns[$row['t']][] = $row['c'];
}
foreach ($expectedColumns as $table => $names) {
    $actual = $columns[$table] ?? [];
    test_same([], array_values(array_diff($names, $actual)), "table $table has every expected column");
    test_same([], array_values(array_diff($actual, $names)), "table $table has no unexpected column");
}

// ---------------------------------------------------------------------------
test_section('Indexes');

$indexes = [];
foreach ($pdo->query('SELECT TABLE_NAME AS t, INDEX_NAME AS i, NON_UNIQUE AS n FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()') as $row) {
    $indexes[$row['t'] . '.' . $row['i']] = (int) $row['n'];
}
foreach ($expectedIndexes as $name => $nonUnique) {
    test_same($nonUnique, $indexes[$name] ?? null, "index $name exists" . ($nonUnique === 0 ? ' and is unique' : ''));
}

// ---------------------------------------------------------------------------
test_section('Foreign keys');

$foreignKeys = [];
foreach ($pdo->query('SELECT CONSTRAINT_NAME AS c, TABLE_NAME AS t, REFERENCED_TABLE_NAME AS r, DELETE_RULE AS d FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()') as $row) {
    $foreignKeys[$row['c']] = [$row['t'], $row['r'], $row['d']];
}
foreach ($expectedForeignKeys as $name => $expected) {
    test_same($expected, $foreignKeys[$name] ?? null, "foreign key $name on delete: " . $expected[2]);
}

// ---------------------------------------------------------------------------
test_section('Settings seed and connection');

$settings = [];
foreach ($pdo->query('SELECT setting_key, setting_value FROM settings') as $row) {
    $settings[$row['setting_key']] = $row['setting_value'];
}
foreach ($expectedSettingKeys as $key) {
    test_ok(array_key_exists($key, $settings), "settings has the key $key");
}
test_ok(in_array($settings['slideshow_mode'] ?? '', ['A', 'B', 'C'], true), 'slideshow_mode holds A, B or C');
test_ok(ctype_digit($settings['upload_seq'] ?? ''), 'upload_seq holds a whole number');

test_same('+00:00', $pdo->query('SELECT @@session.time_zone')->fetchColumn(), 'the connection uses UTC');

// ---------------------------------------------------------------------------
test_section('Behaviour: defaults, uniqueness and cascades (rolled back at the end)');

$suffix = bin2hex(random_bytes(4));

$pdo->beginTransaction();
try {
    $insertVisitor = $pdo->prepare('INSERT INTO visitors (name_key, display_name, pin_hash) VALUES (?, ?, ?)');
    $insertVisitor->execute(["schema-test-$suffix", 'Schema Test', 'not-a-real-hash']);
    $visitorId = (int) $pdo->lastInsertId();

    $duplicateRejected = false;
    try {
        $insertVisitor->execute(["schema-test-$suffix", 'Another Name', 'not-a-real-hash']);
    } catch (PDOException $error) {
        $duplicateRejected = ($error->getCode() === '23000');
    }
    test_ok($duplicateRejected, 'a second visitor with the same name_key is rejected');

    $sequence = 9000000000000000000 - random_int(1, 1000000);
    $pdo->prepare('INSERT INTO uploads (visitor_id, completion_seq, consented_at, photo_count) VALUES (?, ?, NOW(), 1)')
        ->execute([$visitorId, $sequence]);
    $uploadId = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO photos (visitor_id, upload_id, file_name) VALUES (?, ?, ?)')
        ->execute([$visitorId, $uploadId, "schematest$suffix.jpg"]);
    $photoId = (int) $pdo->lastInsertId();

    $hidden = $pdo->query("SELECT is_hidden FROM photos WHERE id = $photoId")->fetchColumn();
    test_same(0, (int) $hidden, 'a new photo is not hidden by default');

    $displayId = bin2hex(random_bytes(16));
    $otherDisplayId = bin2hex(random_bytes(16));
    $insertDisplay = $pdo->prepare('INSERT INTO displays (display_id, turn_visitor_id, turn_kind, resume_visitor_id) VALUES (?, ?, ?, ?)');
    $insertDisplay->execute([$displayId, $visitorId, 'priority', $visitorId]);
    $insertDisplay->execute([$otherDisplayId, null, null, null]);

    $display = $pdo->query('SELECT `mode`, pass_number, play_seq, plan_ver FROM displays WHERE display_id = ' . $pdo->quote($otherDisplayId))->fetch();
    test_same('A', $display['mode'], 'a new display starts in mode A');
    test_same(1, (int) $display['pass_number'], 'a new display starts at pass 1');
    test_same(0, (int) $display['play_seq'], 'a new display starts with play_seq 0');
    test_same(1, (int) $display['plan_ver'], 'a new display starts with plan_ver 1');

    $planSaved = true;
    try {
        $pdo->prepare('UPDATE displays SET issued_plan = ? WHERE display_id = ?')
            ->execute(['[{"slot":1,"kind":"photo","id":1}]', $displayId]);
    } catch (PDOException $error) {
        $planSaved = false;
    }
    test_ok($planSaved, 'the issued_plan column accepts JSON');

    $badModeRejected = false;
    try {
        $pdo->exec('UPDATE displays SET `mode` = ' . $pdo->quote('Z') . ' WHERE display_id = ' . $pdo->quote($displayId));
    } catch (PDOException $error) {
        $badModeRejected = true;
    }
    test_ok($badModeRejected, 'an invalid mode is rejected (needs MySQL 8.0.16 or later, or MariaDB 10.2 or later)');

    $insertPlay = $pdo->prepare('INSERT INTO display_plays (display_id, photo_id, card_visitor_id, last_pass_number, last_mode) VALUES (?, ?, ?, 1, ?)');
    $insertPlay->execute([$displayId, $photoId, null, 'A']);
    $insertPlay->execute([$displayId, null, $visitorId, 'B']);
    $insertPlay->execute([$otherDisplayId, $photoId, null, 'A']);

    $duplicatePlayRejected = false;
    try {
        $insertPlay->execute([$displayId, $photoId, null, 'A']);
    } catch (PDOException $error) {
        $duplicatePlayRejected = ($error->getCode() === '23000');
    }
    test_ok($duplicatePlayRejected, 'a second play marker for the same display and photo is rejected');

    $pdo->prepare('DELETE FROM displays WHERE display_id = ?')->execute([$otherDisplayId]);
    $playsLeft = $pdo->query('SELECT COUNT(*) FROM display_plays WHERE display_id = ' . $pdo->quote($otherDisplayId))->fetchColumn();
    test_same(0, (int) $playsLeft, 'deleting a display removes its play markers');
    $photoLeft = $pdo->query("SELECT COUNT(*) FROM photos WHERE id = $photoId")->fetchColumn();
    test_same(1, (int) $photoLeft, 'deleting a display keeps the photo');

    $pdo->prepare('DELETE FROM visitors WHERE id = ?')->execute([$visitorId]);
    $uploadsLeft = $pdo->query("SELECT COUNT(*) FROM uploads WHERE id = $uploadId")->fetchColumn();
    $photosLeft = $pdo->query("SELECT COUNT(*) FROM photos WHERE id = $photoId")->fetchColumn();
    $markersLeft = $pdo->query('SELECT COUNT(*) FROM display_plays WHERE display_id = ' . $pdo->quote($displayId))->fetchColumn();
    test_same(0, (int) $uploadsLeft, 'deleting a visitor removes their uploads');
    test_same(0, (int) $photosLeft, 'deleting a visitor removes their photos');
    test_same(0, (int) $markersLeft, 'deleting a visitor removes the play markers of their photos and name card');

    $turn = $pdo->query('SELECT turn_visitor_id, resume_visitor_id FROM displays WHERE display_id = ' . $pdo->quote($displayId))->fetch();
    test_same(null, $turn['turn_visitor_id'], 'deleting a visitor clears turn_visitor_id on displays');
    test_same(null, $turn['resume_visitor_id'], 'deleting a visitor clears resume_visitor_id on displays');
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

test_finish();
