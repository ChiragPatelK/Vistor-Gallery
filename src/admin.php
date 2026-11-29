<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/deletion.php';

/**
 * Admin sign-in, settings and dashboard queries (assumptions A1 to A7).
 * The admin password comes from ADMIN_PASSWORD in .env. The wrong-attempt pause is kept in the settings table.
 */

function admin_is_signed_in(): bool
{
    return ($_SESSION['is_admin'] ?? false) === true;
}

function require_admin(): void
{
    if (!admin_is_signed_in()) {
        redirect('admin-login.php');
    }
}

/**
 * Checks the admin password. After the allowed number of wrong tries in a row, login is paused (A2).
 * Returns ['ok' => bool, 'error' => ?string].
 */
function admin_login(PDO $pdo, string $password, array $config): array
{
    $rules = $config['rules'];

    $pdo->beginTransaction();
    try {
        $left = $pdo->query(
            "SELECT TIMESTAMPDIFF(SECOND, NOW(), STR_TO_DATE(setting_value, '%Y-%m-%d %H:%i:%s')) "
            . "FROM settings WHERE setting_key = 'admin_locked_until' FOR UPDATE"
        )->fetchColumn();
        $secondsLeft = ($left === false || $left === null) ? 0 : (int) $left;
        $attempts = (int) $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'admin_failed_attempts' FOR UPDATE")->fetchColumn();

        if ($secondsLeft > 0) {
            $pdo->commit();
            return ['ok' => false, 'error' => 'Too many wrong tries. Login is paused. Please try again in ' . describe_wait($secondsLeft) . '.'];
        }

        if ($password !== '' && hash_equals($config['admin_password'], $password)) {
            $pdo->exec("UPDATE settings SET setting_value = '0' WHERE setting_key = 'admin_failed_attempts'");
            $pdo->commit();
            session_regenerate_id(true);
            unset($_SESSION['csrf']);
            $_SESSION['is_admin'] = true;
            return ['ok' => true, 'error' => null];
        }

        $attempts++;
        if ($attempts >= (int) $rules['admin_max_failed_attempts']) {
            $pdo->exec("UPDATE settings SET setting_value = '0' WHERE setting_key = 'admin_failed_attempts'");
            $pdo->exec(
                "UPDATE settings SET setting_value = DATE_FORMAT(NOW() + INTERVAL " . (int) $rules['admin_lock_seconds']
                . " SECOND, '%Y-%m-%d %H:%i:%s') WHERE setting_key = 'admin_locked_until'"
            );
            $pdo->commit();
            return ['ok' => false, 'error' => 'Too many wrong tries. Login is paused for ' . describe_wait((int) $rules['admin_lock_seconds']) . '.'];
        }

        $pdo->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'admin_failed_attempts'")->execute([(string) $attempts]);
        $pdo->commit();
        return ['ok' => false, 'error' => 'The password is not right.'];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

function admin_sign_out(): void
{
    unset($_SESSION['is_admin'], $_SESSION['csrf']);
}

/**
 * Validates and saves the four admin settings (S4, R2, F2, A4, A5).
 * Returns ['ok' => bool, 'errors' => string[]].
 */
function save_admin_settings(PDO $pdo, array $input): array
{
    $limits = settings_limits();
    $errors = [];

    $mode = input_string($input, 'slideshow_mode');
    if (!in_array($mode, $limits['slideshow_mode'], true)) {
        $errors[] = 'Choose slideshow mode A, B or C.';
    }

    $still = input_string($input, 'still_seconds');
    if (!ctype_digit($still) || (int) $still < $limits['still_seconds']['min'] || (int) $still > $limits['still_seconds']['max']) {
        $errors[] = 'The still time must be between ' . $limits['still_seconds']['min'] . ' and ' . $limits['still_seconds']['max'] . ' seconds.';
    }

    $days = input_string($input, 'retention_days');
    if (!ctype_digit($days) || (int) $days < $limits['retention_days']['min'] || (int) $days > $limits['retention_days']['max']) {
        $errors[] = 'Retention must be between ' . $limits['retention_days']['min'] . ' and ' . $limits['retention_days']['max'] . ' days.';
    }

    $effects = input_string($input, 'effects_level');
    if (!in_array($effects, $limits['effects_level'], true)) {
        $errors[] = 'Choose the effects level Auto, Full or Light.';
    }

    if ($errors !== []) {
        return ['ok' => false, 'errors' => $errors];
    }

    $update = $pdo->prepare('UPDATE settings SET setting_value = ? WHERE setting_key = ?');
    $update->execute([$mode, 'slideshow_mode']);
    $update->execute([(string) (int) $still, 'still_seconds']);
    $update->execute([(string) (int) $days, 'retention_days']);
    $update->execute([$effects, 'effects_level']);

    return ['ok' => true, 'errors' => []];
}

function set_photo_hidden(PDO $pdo, int $photoId, bool $hidden): bool
{
    $statement = $pdo->prepare('UPDATE photos SET is_hidden = ? WHERE id = ?');
    $statement->execute([$hidden ? 1 : 0, $photoId]);
    return $statement->rowCount() > 0;
}

/**
 * Dashboard counts (A6): visitors, photos, hidden photos and pending file deletions.
 */
function admin_counts(PDO $pdo, int $retentionDays): array
{
    $window = 'uploaded_at > NOW() - INTERVAL ' . $retentionDays . ' DAY';

    return [
        'visitors' => (int) $pdo->query('SELECT COUNT(*) FROM visitors')->fetchColumn(),
        'photos' => (int) $pdo->query("SELECT COUNT(*) FROM photos WHERE $window")->fetchColumn(),
        'hidden' => (int) $pdo->query("SELECT COUNT(*) FROM photos WHERE is_hidden = 1 AND $window")->fetchColumn(),
        'pending_deletions' => (int) $pdo->query("SELECT COUNT(*) FROM pending_file_deletions WHERE reason IN ('deleted_photo', 'abandoned_upload')")->fetchColumn(),
    ];
}

function admin_list_photos(PDO $pdo, int $retentionDays, int $limit = 120): array
{
    $statement = $pdo->query(
        'SELECT p.id, p.file_name, p.is_hidden, v.display_name FROM photos p JOIN visitors v ON v.id = p.visitor_id '
        . 'WHERE p.uploaded_at > NOW() - INTERVAL ' . $retentionDays . ' DAY ORDER BY p.id DESC LIMIT ' . $limit
    );
    return $statement->fetchAll();
}

function admin_list_visitors(PDO $pdo, int $limit = 200): array
{
    $statement = $pdo->query(
        'SELECT v.id, v.display_name, v.created_at, COUNT(p.id) AS photo_count FROM visitors v '
        . 'LEFT JOIN photos p ON p.visitor_id = v.id GROUP BY v.id, v.display_name, v.created_at ORDER BY v.id DESC LIMIT ' . $limit
    );
    return $statement->fetchAll();
}
