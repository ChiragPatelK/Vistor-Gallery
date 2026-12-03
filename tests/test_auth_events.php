<?php
declare(strict_types=1);

/**
 * Auth & Events tests (runs inside a rolled-back transaction where possible).
 */

require_once __DIR__ . '/../src/bootstrap.php';

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) {
        throw new RuntimeException($msg);
    }
};

$suffix = bin2hex(random_bytes(4));
$uname = 'test_' . $suffix;

// 1. Register visitor & reject duplicate username
$reg1 = Auth::registerVisitor($pdo, $uname, 'Test User', 'StrongPass123!');
$assert($reg1['ok'] === true && $reg1['visitor_id'] > 0, 'Visitor registration failed');

$reg2 = Auth::registerVisitor($pdo, $uname, 'Another Name', 'StrongPass123!');
$assert($reg2['ok'] === false, 'Duplicate username should be rejected');

// 2. Wrong password fails
$badLogin = Auth::attemptVisitorLogin($pdo, $uname, 'WrongPassword!');
$assert($badLogin['ok'] === false, 'Wrong password should fail');

// 3. Correct password succeeds
$goodLogin = Auth::attemptVisitorLogin($pdo, $uname, 'StrongPass123!');
$assert($goodLogin['ok'] === true, 'Correct password should succeed');

// 4. Transactional event creation & token lookup
$adminId = (int) ($pdo->query('SELECT id FROM admins LIMIT 1')->fetchColumn() ?: 1);
$evRes = Events::create($pdo, 'Test Event ' . $suffix, '', 'live', true, 6, $adminId);
$assert($evRes['ok'] === true && $evRes['event_id'] > 0, 'Event creation failed');

$ev = Events::findById($pdo, (int) $evRes['event_id']);
$assert($ev !== null && strlen($ev['qr_token']) === 32 && strlen($ev['display_key']) === 32, 'Event tokens missing');
$assert(Events::findByQrToken($pdo, $ev['qr_token']) !== null, 'findByQrToken failed');
$assert(Events::findByQrToken($pdo, 'badtoken') === null, 'Bad token should return null');

// Cleanup test rows
$pdo->prepare('DELETE FROM events WHERE id = :id')->execute([':id' => (int) $evRes['event_id']]);
$pdo->prepare('DELETE FROM visitors WHERE id = :id')->execute([':id' => (int) $reg1['visitor_id']]);
$pdo->prepare('DELETE FROM login_attempts WHERE username = :u')->execute([':u' => $uname]);
