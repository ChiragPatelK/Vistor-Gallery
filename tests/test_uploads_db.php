<?php
declare(strict_types=1);

/**
 * Integration tests for registration, sign-in, uploads, limits, ownership and deletion.
 * They use a real MySQL or MariaDB database and write real files to public/uploads.
 *
 * Before running: create the database, fill in .env, run  php bin/install.php
 * Needs the gd and fileinfo PHP extensions.
 * Run with: php tests/test_uploads_db.php
 *
 * The test visitors and their photo files are removed at the end.
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/settings.php';
require_once __DIR__ . '/../src/visitors.php';
require_once __DIR__ . '/../src/images.php';
require_once __DIR__ . '/../src/deletion.php';
require_once __DIR__ . '/../src/uploads.php';

if (!extension_loaded('gd') || !extension_loaded('fileinfo')) {
    fwrite(STDERR, "These tests need the gd and fileinfo PHP extensions.\n");
    exit(2);
}

try {
    $pdo = db_connect(app_config()['db']);
} catch (Throwable $error) {
    fwrite(STDERR, 'Cannot run the tests: ' . $error->getMessage() . "\n");
    exit(2);
}

$rules = fixed_rules();
$suffix = bin2hex(random_bytes(3));
$tempDirectory = sys_get_temp_dir() . '/vps_upload_tests_' . $suffix;
mkdir($tempDirectory);
$visitorIds = [];

function temp_jpeg(string $directory, string $name, int $width = 60, int $height = 40): array
{
    $path = $directory . '/' . $name;
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, imagecolorallocate($image, 30, 120, 200));
    imagejpeg($image, $path, 90);

    return ['name' => $name, 'tmp_name' => $path, 'size' => (int) filesize($path), 'error' => UPLOAD_ERR_OK];
}

function temp_text_file(string $directory, string $name): array
{
    $path = $directory . '/' . $name;
    file_put_contents($path, 'not an image');

    return ['name' => $name, 'tmp_name' => $path, 'size' => (int) filesize($path), 'error' => UPLOAD_ERR_OK];
}

function value(PDO $pdo, string $sql, array $params = []): mixed
{
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    return $statement->fetchColumn();
}

function register_test_visitor(PDO $pdo, array $rules, string $name, string $pin = '1234'): int
{
    global $visitorIds;
    $result = register_visitor($pdo, ['sign_in_name' => $name, 'display_name' => 'Tester', 'pin' => $pin, 'pin_confirm' => $pin], $rules);
    if (!$result['ok']) {
        throw new RuntimeException('Test visitor could not be created: ' . implode(' ', $result['errors']));
    }
    $visitorIds[] = $result['visitor_id'];

    return $result['visitor_id'];
}

function uploads_listing(): array
{
    return glob(uploads_dir() . '/*.jpg') ?: [];
}

function move_cooldown_back(PDO $pdo, int $visitorId): void
{
    $pdo->prepare('UPDATE uploads SET created_at = created_at - INTERVAL 11 MINUTE WHERE visitor_id = ?')->execute([$visitorId]);
}

try {
    // -----------------------------------------------------------------------
    test_section('Registration (V1 to V6)');

    $nameA = "Test  User $suffix";
    $idA = register_test_visitor($pdo, $rules, $nameA);
    test_ok($idA > 0, 'a visitor can register');

    $hash = (string) value($pdo, 'SELECT pin_hash FROM visitors WHERE id = ?', [$idA]);
    test_ok($hash !== '1234' && password_verify('1234', $hash), 'the PIN is stored hashed');
    test_same('Tester', value($pdo, 'SELECT display_name FROM visitors WHERE id = ?', [$idA]), 'the display name is stored separately');
    test_same(name_key($nameA), value($pdo, 'SELECT name_key FROM visitors WHERE id = ?', [$idA]), 'the sign-in name is stored as a normalised key');

    $duplicate = register_visitor($pdo, ['sign_in_name' => "  TEST user  $suffix ", 'display_name' => 'Other', 'pin' => '4321', 'pin_confirm' => '4321'], $rules);
    test_ok(!$duplicate['ok'], 'the same name with other capitals and spaces is refused');
    test_ok(str_contains(implode(' ', $duplicate['errors']), 'already taken'), 'the refusal says the name is taken');

    $badPin = register_visitor($pdo, ['sign_in_name' => "Pin Test $suffix", 'display_name' => '', 'pin' => 'abcd', 'pin_confirm' => 'abcd'], $rules);
    test_ok(!$badPin['ok'], 'a PIN that is not 4 digits is refused');
    $mismatch = register_visitor($pdo, ['sign_in_name' => "Pin Test $suffix", 'display_name' => '', 'pin' => '1111', 'pin_confirm' => '2222'], $rules);
    test_ok(!$mismatch['ok'], 'two different PINs are refused');

    $current = update_display_name($pdo, $idA, '  New   Nick ', $rules);
    test_ok($current['ok'] && $current['display_name'] === 'New Nick', 'a visitor can change their display name');
    test_same('New Nick', value($pdo, 'SELECT display_name FROM visitors WHERE id = ?', [$idA]), 'the new display name is saved');
    test_ok(!update_display_name($pdo, $idA, '<script>', $rules)['ok'], 'an invalid display name is refused');

    // -----------------------------------------------------------------------
    test_section('Sign-in and lockout (V7)');

    $result = authenticate_visitor($pdo, strtoupper($nameA), '1234', $rules);
    test_ok($result['ok'] && $result['visitor_id'] === $idA, 'sign-in works with other capitals');

    for ($i = 1; $i <= 4; $i++) {
        $result = authenticate_visitor($pdo, $nameA, '9999', $rules);
        test_ok(!$result['ok'] && !str_contains((string) $result['error'], 'paused'), "wrong try $i is refused without a pause");
    }
    $result = authenticate_visitor($pdo, $nameA, '9999', $rules);
    test_ok(!$result['ok'] && str_contains((string) $result['error'], 'paused'), 'the fifth wrong try starts the pause');

    $result = authenticate_visitor($pdo, $nameA, '1234', $rules);
    test_ok(!$result['ok'] && str_contains((string) $result['error'], 'paused'), 'the correct PIN is refused during the pause');

    $pdo->prepare('UPDATE visitors SET locked_until = NOW() - INTERVAL 1 MINUTE WHERE id = ?')->execute([$idA]);
    $result = authenticate_visitor($pdo, $nameA, '1234', $rules);
    test_ok($result['ok'], 'sign-in works again after the pause');
    test_same(0, (int) value($pdo, 'SELECT failed_pin_attempts FROM visitors WHERE id = ?', [$idA]), 'a correct PIN resets the wrong-try counter');

    $unknown = authenticate_visitor($pdo, "Nobody $suffix", '1234', $rules);
    $wrong = authenticate_visitor($pdo, $nameA, '0000', $rules);
    test_same($unknown['error'], $wrong['error'], 'an unknown name and a wrong PIN give the same message');

    // -----------------------------------------------------------------------
    test_section('Uploads (P1 to P5, T1)');

    $filesBefore = count(uploads_listing());
    $seqBefore = (int) get_setting($pdo, 'upload_seq', '0');

    $upload = store_upload($pdo, $idA, [temp_jpeg($tempDirectory, 'a1.jpg'), temp_jpeg($tempDirectory, 'a2.jpg')], true, $rules);
    test_ok($upload['ok'] && $upload['count'] === 2, 'two photos are uploaded');
    test_same(2, (int) value($pdo, 'SELECT COUNT(*) FROM photos WHERE visitor_id = ?', [$idA]), 'two photo rows exist');
    test_same($filesBefore + 2, count(uploads_listing()), 'two files exist in the uploads folder');
    test_same(1, (int) value($pdo, 'SELECT COUNT(*) FROM uploads WHERE visitor_id = ?', [$idA]), 'one upload row exists');
    test_ok((int) value($pdo, 'SELECT completion_seq FROM uploads WHERE visitor_id = ?', [$idA]) > $seqBefore, 'the upload got the next completion number');
    test_ok(value($pdo, 'SELECT consented_at FROM uploads WHERE visitor_id = ?', [$idA]) !== null, 'the consent time is recorded');
    test_same(0, (int) value($pdo, "SELECT COUNT(*) FROM pending_file_deletions WHERE reason = 'upload_staging' AND file_name IN (SELECT file_name FROM photos WHERE visitor_id = ?)", [$idA]), 'staging rows are gone after a completed upload');

    $names = $pdo->prepare('SELECT file_name FROM photos WHERE visitor_id = ? ORDER BY id');
    $names->execute([$idA]);
    $storedNames = $names->fetchAll(PDO::FETCH_COLUMN);
    test_ok(valid_photo_filename($storedNames[0]) && is_file(uploads_dir() . '/' . $storedNames[0]), 'files have random names and exist on disk');

    $again = store_upload($pdo, $idA, [temp_jpeg($tempDirectory, 'a3.jpg')], true, $rules);
    test_ok(!$again['ok'] && str_contains($again['errors'][0], 'Please wait'), 'a second upload right away is refused (10 minute cooldown)');
    test_same(2, (int) value($pdo, 'SELECT COUNT(*) FROM photos WHERE visitor_id = ?', [$idA]), 'the refused upload added nothing');

    move_cooldown_back($pdo, $idA);
    $later = store_upload($pdo, $idA, [temp_jpeg($tempDirectory, 'a4.jpg')], true, $rules);
    test_ok($later['ok'], 'an upload is accepted after the cooldown');

    // -----------------------------------------------------------------------
    test_section('All or nothing, consent and limits (P3, P5, C1)');

    move_cooldown_back($pdo, $idA);
    $filesNow = uploads_listing();
    $mixed = store_upload($pdo, $idA, [temp_jpeg($tempDirectory, 'b1.jpg'), temp_text_file($tempDirectory, 'b2.jpg')], true, $rules);
    test_ok(!$mixed['ok'], 'an upload with one invalid file is refused');
    test_same(count($filesNow), count(uploads_listing()), 'no files were saved by the refused upload');
    test_same(3, (int) value($pdo, 'SELECT COUNT(*) FROM photos WHERE visitor_id = ?', [$idA]), 'no rows were added by the refused upload');

    $noConsent = store_upload($pdo, $idA, [temp_jpeg($tempDirectory, 'c1.jpg')], false, $rules);
    test_ok(!$noConsent['ok'] && str_contains($noConsent['errors'][0], 'consent'), 'an upload without consent is refused');

    $tooMany = [];
    for ($i = 1; $i <= 6; $i++) {
        $tooMany[] = temp_jpeg($tempDirectory, "many$i.jpg");
    }
    $result = store_upload($pdo, $idA, $tooMany, true, $rules);
    test_ok(!$result['ok'] && str_contains($result['errors'][0], 'at most 5'), 'more than 5 photos in one upload are refused');

    $empty = store_upload($pdo, $idA, [], true, $rules);
    test_ok(!$empty['ok'], 'an upload with no photos is refused');

    $oversize = temp_jpeg($tempDirectory, 'huge.jpg');
    $oversize['error'] = UPLOAD_ERR_INI_SIZE;
    $result = store_upload($pdo, $idA, [$oversize], true, $rules);
    test_ok(!$result['ok'] && str_contains($result['errors'][0], 'larger than'), 'a file over the server size limit is refused');

    // The 15 photo limit, with hidden photos counting (P3)
    $idB = register_test_visitor($pdo, $rules, "Cap User $suffix");
    $fakeSequence = 9000000000000000000 - random_int(1, 1000000);
    $pdo->prepare('INSERT INTO uploads (visitor_id, completion_seq, consented_at, photo_count) VALUES (?, ?, NOW(), 5)')->execute([$idB, $fakeSequence]);
    $fakeUploadId = (int) $pdo->lastInsertId();
    $insertFake = $pdo->prepare('INSERT INTO photos (visitor_id, upload_id, file_name, is_hidden) VALUES (?, ?, ?, ?)');
    for ($i = 0; $i < 14; $i++) {
        $insertFake->execute([$idB, $fakeUploadId, bin2hex(random_bytes(16)) . '.jpg', $i < 3 ? 1 : 0]);
    }
    move_cooldown_back($pdo, $idB);

    test_same(14, visitor_photo_count($pdo, $idB, retention_days($pdo)), 'hidden photos count toward the 15 photo limit');

    $result = store_upload($pdo, $idB, [temp_jpeg($tempDirectory, 'd1.jpg'), temp_jpeg($tempDirectory, 'd2.jpg')], true, $rules);
    test_ok(!$result['ok'] && str_contains($result['errors'][0], 'at most 15'), 'going over 15 photos is refused');
    test_same(14, (int) value($pdo, 'SELECT COUNT(*) FROM photos WHERE visitor_id = ?', [$idB]), 'the refused upload added nothing');

    $result = store_upload($pdo, $idB, [temp_jpeg($tempDirectory, 'd3.jpg')], true, $rules);
    test_ok($result['ok'], 'one more photo is accepted up to exactly 15');
    test_same(15, visitor_photo_count($pdo, $idB, retention_days($pdo)), 'the visitor now has 15 photos');

    move_cooldown_back($pdo, $idB);
    $result = store_upload($pdo, $idB, [temp_jpeg($tempDirectory, 'd4.jpg')], true, $rules);
    test_ok(!$result['ok'] && str_contains($result['errors'][0], 'at most 15'), 'a 16th photo is refused');

    // -----------------------------------------------------------------------
    test_section('Ownership and deletion (C4, V12, section 6.3)');

    $otherPhotoId = (int) value($pdo, 'SELECT id FROM photos WHERE visitor_id = ? ORDER BY id LIMIT 1', [$idB]);
    $deleted = delete_own_photos($pdo, $idA, [$otherPhotoId]);
    test_same(0, $deleted, 'a visitor cannot delete another visitor\'s photo');
    test_same(1, (int) value($pdo, 'SELECT COUNT(*) FROM photos WHERE id = ?', [$otherPhotoId]), 'the other visitor\'s photo is still there');

    $own = $pdo->prepare('SELECT id, file_name FROM photos WHERE visitor_id = ? ORDER BY id LIMIT 1');
    $own->execute([$idA]);
    $ownPhoto = $own->fetch();
    $ownPath = uploads_dir() . '/' . $ownPhoto['file_name'];
    test_ok(is_file($ownPath), 'the file exists before deleting');

    $deleted = delete_own_photos($pdo, $idA, [(int) $ownPhoto['id']]);
    test_same(1, $deleted, 'a visitor can delete their own photo');
    test_ok(!is_file($ownPath), 'the file is removed from the uploads folder');
    test_same(0, (int) value($pdo, 'SELECT COUNT(*) FROM photos WHERE id = ?', [(int) $ownPhoto['id']]), 'the photo row is removed');
    test_same(0, (int) value($pdo, 'SELECT COUNT(*) FROM pending_file_deletions WHERE file_name = ?', [$ownPhoto['file_name']]), 'the pending deletion record is cleared after the file is gone');

    $listed = list_visitor_photos($pdo, $idA, retention_days($pdo));
    test_same(2, count($listed), 'the My photos list shows only the remaining own photos');

    // A file that is already missing still lets the deletion finish
    $second = $pdo->prepare('SELECT id, file_name FROM photos WHERE visitor_id = ? ORDER BY id LIMIT 1');
    $second->execute([$idA]);
    $secondPhoto = $second->fetch();
    unlink(uploads_dir() . '/' . $secondPhoto['file_name']);
    test_same(1, delete_own_photos($pdo, $idA, [(int) $secondPhoto['id']]), 'deleting a photo whose file is already missing still works');
    test_same(0, (int) value($pdo, 'SELECT COUNT(*) FROM pending_file_deletions WHERE file_name = ?', [$secondPhoto['file_name']]), 'no pending record is left for the missing file');
} finally {
    // Remove the test visitors (their uploads and photo rows go with them) and their files.
    if ($visitorIds !== []) {
        $placeholders = implode(',', array_fill(0, count($visitorIds), '?'));
        $select = $pdo->prepare("SELECT file_name FROM photos WHERE visitor_id IN ($placeholders)");
        $select->execute($visitorIds);
        foreach ($select->fetchAll(PDO::FETCH_COLUMN) as $fileName) {
            $path = photo_path((string) $fileName);
            if ($path !== null && is_file($path)) {
                @unlink($path);
            }
            $pdo->prepare('DELETE FROM pending_file_deletions WHERE file_name = ?')->execute([$fileName]);
        }
        $pdo->prepare("DELETE FROM visitors WHERE id IN ($placeholders)")->execute($visitorIds);
    }

    foreach (glob($tempDirectory . '/*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($tempDirectory);
}

test_finish();
