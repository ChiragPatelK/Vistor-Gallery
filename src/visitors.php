<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

/**
 * Visitor accounts: unique sign-in name plus a 4-digit PIN (V1 to V12).
 * The sign-in name is private. Only the display name is ever shown to other people.
 */

/**
 * Trims a name and turns runs of spaces into one space.
 */
function clean_name(string $name): string
{
    $collapsed = preg_replace('/\s+/u', ' ', trim($name));
    return $collapsed ?? '';
}

/**
 * The value stored in visitors.name_key: lower case, trimmed and single-spaced (V2).
 */
function name_key(string $signInName): string
{
    return mb_strtolower(clean_name($signInName), 'UTF-8');
}

/**
 * Checks a cleaned sign-in name or display name. Returns an error message, or null when it is fine (V6).
 */
function validate_person_name(string $cleanName, string $label, array $rules): ?string
{
    $length = mb_strlen($cleanName, 'UTF-8');
    if ($length < $rules['name_min_length'] || $length > $rules['name_max_length']) {
        return $label . ' must be between ' . $rules['name_min_length'] . ' and ' . $rules['name_max_length'] . ' characters.';
    }

    if (preg_match('/^[\p{L}\p{N}][\p{L}\p{N} .\'’-]*$/u', $cleanName) !== 1) {
        return $label . ' may only contain letters, numbers, spaces, dots, apostrophes and hyphens, and must start with a letter or number.';
    }

    return null;
}

function is_valid_pin(string $pin, array $rules): bool
{
    return strlen($pin) === $rules['pin_length'] && ctype_digit($pin);
}

/**
 * Creates a visitor. $input needs sign_in_name, display_name, pin and pin_confirm.
 * Returns ['ok' => bool, 'errors' => string[], 'visitor_id' => ?int].
 */
function register_visitor(PDO $pdo, array $input, array $rules): array
{
    $signInName = clean_name(input_string($input, 'sign_in_name'));
    $displayName = clean_name(input_string($input, 'display_name'));
    $pin = input_string($input, 'pin');
    $pinConfirm = input_string($input, 'pin_confirm');

    if ($displayName === '') {
        $displayName = $signInName;
    }

    $errors = [];

    $error = validate_person_name($signInName, 'The sign-in name', $rules);
    if ($error !== null) {
        $errors[] = $error;
    }

    $error = validate_person_name($displayName, 'The display name', $rules);
    if ($error !== null) {
        $errors[] = $error;
    }

    if (!is_valid_pin($pin, $rules)) {
        $errors[] = 'The PIN must be exactly ' . $rules['pin_length'] . ' digits.';
    } elseif ($pin !== $pinConfirm) {
        $errors[] = 'The two PINs do not match.';
    }

    if ($errors !== []) {
        return ['ok' => false, 'errors' => $errors, 'visitor_id' => null];
    }

    try {
        $statement = $pdo->prepare('INSERT INTO visitors (name_key, display_name, pin_hash) VALUES (?, ?, ?)');
        $statement->execute([name_key($signInName), $displayName, password_hash($pin, PASSWORD_DEFAULT)]);
    } catch (PDOException $error) {
        if ($error->getCode() === '23000') {
            return [
                'ok' => false,
                'errors' => ['That sign-in name is already taken. Please choose another one.'],
                'visitor_id' => null,
            ];
        }
        throw $error;
    }

    return ['ok' => true, 'errors' => [], 'visitor_id' => (int) $pdo->lastInsertId()];
}

/**
 * Checks a sign-in name and PIN (V7).
 * After the allowed number of wrong tries in a row, sign-in for that name is paused.
 * Returns ['ok' => bool, 'error' => ?string, 'visitor_id' => ?int].
 * The message never says whether the name or the PIN was wrong.
 */
function authenticate_visitor(PDO $pdo, string $signInName, string $pin, array $rules): array
{
    $notRight = ['ok' => false, 'error' => 'The name or PIN is not right.', 'visitor_id' => null];
    $key = name_key($signInName);

    if ($key === '' || !is_valid_pin($pin, $rules)) {
        return $notRight;
    }

    $pdo->beginTransaction();
    try {
        $statement = $pdo->prepare(
            'SELECT id, pin_hash, failed_pin_attempts, '
            . '(locked_until IS NOT NULL AND locked_until > NOW()) AS is_locked, '
            . 'TIMESTAMPDIFF(SECOND, NOW(), locked_until) AS seconds_left '
            . 'FROM visitors WHERE name_key = ? FOR UPDATE'
        );
        $statement->execute([$key]);
        $row = $statement->fetch();

        if ($row === false) {
            $pdo->commit();
            return $notRight;
        }

        $visitorId = (int) $row['id'];

        if ((int) $row['is_locked'] === 1) {
            $pdo->commit();
            return [
                'ok' => false,
                'error' => 'Too many wrong tries. Sign-in is paused. Please try again in '
                    . describe_wait(max(0, (int) $row['seconds_left'])) . '.',
                'visitor_id' => null,
            ];
        }

        if (password_verify($pin, (string) $row['pin_hash'])) {
            $pdo->prepare('UPDATE visitors SET failed_pin_attempts = 0, locked_until = NULL WHERE id = ?')
                ->execute([$visitorId]);
            $pdo->commit();
            return ['ok' => true, 'error' => null, 'visitor_id' => $visitorId];
        }

        $attempts = (int) $row['failed_pin_attempts'] + 1;
        if ($attempts >= $rules['pin_max_failed_attempts']) {
            $lockSeconds = (int) $rules['pin_lock_seconds'];
            $pdo->prepare('UPDATE visitors SET failed_pin_attempts = 0, locked_until = NOW() + INTERVAL ' . $lockSeconds . ' SECOND WHERE id = ?')
                ->execute([$visitorId]);
            $pdo->commit();
            return [
                'ok' => false,
                'error' => 'Too many wrong tries. Sign-in is paused for ' . describe_wait($lockSeconds) . '.',
                'visitor_id' => null,
            ];
        }

        $pdo->prepare('UPDATE visitors SET failed_pin_attempts = ? WHERE id = ?')->execute([$attempts, $visitorId]);
        $pdo->commit();
        return $notRight;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

/**
 * Starts the signed-in session. Call it only after a correct PIN or a new registration (V8).
 */
function sign_in_session(int $visitorId): void
{
    session_regenerate_id(true);
    unset($_SESSION['csrf']);
    $_SESSION['visitor_id'] = $visitorId;
}

function sign_out_session(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $cookie = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 3600,
            'path' => $cookie['path'],
            'domain' => $cookie['domain'],
            'secure' => $cookie['secure'],
            'httponly' => $cookie['httponly'],
            'samesite' => $cookie['samesite'] ?? 'Lax',
        ]);
    }

    session_destroy();
}

/**
 * The signed-in visitor, or null. Only the id and the display name are returned.
 * The private sign-in name is never loaded here.
 */
function current_visitor(PDO $pdo): ?array
{
    $id = $_SESSION['visitor_id'] ?? null;
    if (!is_int($id)) {
        return null;
    }

    $statement = $pdo->prepare('SELECT id, display_name FROM visitors WHERE id = ?');
    $statement->execute([$id]);
    $row = $statement->fetch();

    if ($row === false) {
        unset($_SESSION['visitor_id']);
        return null;
    }

    return ['id' => (int) $row['id'], 'display_name' => (string) $row['display_name']];
}

/**
 * For pages that need a signed-in visitor. Sends everyone else to the sign-in page.
 */
function require_visitor(PDO $pdo): array
{
    $visitor = current_visitor($pdo);
    if ($visitor === null) {
        flash('info', 'Please sign in first.');
        redirect('signin.php');
    }

    return $visitor;
}

/**
 * Changes a visitor's display name. Visitors can only change their own (V11).
 * Returns ['ok' => bool, 'error' => ?string, 'display_name' => ?string].
 */
function update_display_name(PDO $pdo, int $visitorId, string $newName, array $rules): array
{
    $clean = clean_name($newName);
    $error = validate_person_name($clean, 'The display name', $rules);
    if ($error !== null) {
        return ['ok' => false, 'error' => $error, 'display_name' => null];
    }

    $pdo->prepare('UPDATE visitors SET display_name = ? WHERE id = ?')->execute([$clean, $visitorId]);

    return ['ok' => true, 'error' => null, 'display_name' => $clean];
}
