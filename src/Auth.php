<?php
declare(strict_types=1);

/**
 * Authentication, separate visitor/admin sessions, and login throttling.
 */
final class Auth
{
    public static function clientIp(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
    }

    public static function visitorId(): ?int
    {
        $id = $_SESSION['visitor_id'] ?? null;
        return is_int($id) ? $id : null;
    }

    public static function adminId(): ?int
    {
        $id = $_SESSION['admin_id'] ?? null;
        return is_int($id) ? $id : null;
    }

    public static function currentVisitor(PDO $pdo): ?array
    {
        $id = self::visitorId();
        if ($id === null) {
            return null;
        }
        $stmt = $pdo->prepare('SELECT id, username, display_name, created_at, last_login_at FROM visitors WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        if (!$row) {
            unset($_SESSION['visitor_id']);
            return null;
        }
        return $row;
    }

    public static function currentAdmin(PDO $pdo): ?array
    {
        $id = self::adminId();
        if ($id === null) {
            return null;
        }
        $stmt = $pdo->prepare('SELECT id, username, created_at FROM admins WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        if (!$row) {
            unset($_SESSION['admin_id']);
            return null;
        }
        return $row;
    }

    public static function requireVisitor(PDO $pdo, string $redirectQuery = ''): array
    {
        $visitor = self::currentVisitor($pdo);
        if ($visitor === null) {
            $target = app_url('login.php') . ($redirectQuery !== '' ? '?' . $redirectQuery : '');
            redirect($target);
        }
        return $visitor;
    }

    public static function requireAdmin(PDO $pdo): array
    {
        $admin = self::currentAdmin($pdo);
        if ($admin === null) {
            redirect(app_url('admin/login.php'));
        }
        return $admin;
    }

    public static function signInVisitor(int $visitorId): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        unset($_SESSION['csrf']);
        $_SESSION['visitor_id'] = $visitorId;
    }

    public static function signOutVisitor(): void
    {
        unset($_SESSION['visitor_id'], $_SESSION['csrf']);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function signInAdmin(int $adminId): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        unset($_SESSION['csrf']);
        $_SESSION['admin_id'] = $adminId;
    }

    public static function signOutAdmin(): void
    {
        unset($_SESSION['admin_id'], $_SESSION['csrf']);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function isThrottled(PDO $pdo, string $scope, string $username, string $ip): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE scope = :scope
               AND (username = :username OR ip = :ip)
               AND created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL :window SECOND)'
        );
        $stmt->execute([
            ':scope' => $scope,
            ':username' => $username,
            ':ip' => $ip,
            ':window' => LOGIN_LOCK_SECONDS,
        ]);
        return (int) $stmt->fetchColumn() >= LOGIN_MAX_ATTEMPTS;
    }

    private static function recordFailedAttempt(PDO $pdo, string $scope, string $username, string $ip): void
    {
        $stmt = $pdo->prepare(
            'INSERT INTO login_attempts (scope, username, ip) VALUES (:scope, :username, :ip)'
        );
        $stmt->execute([
            ':scope' => $scope,
            ':username' => substr($username, 0, 30),
            ':ip' => $ip,
        ]);
    }

    private static function clearAttempts(PDO $pdo, string $scope, string $username, string $ip): void
    {
        $stmt = $pdo->prepare(
            'DELETE FROM login_attempts WHERE scope = :scope AND (username = :username OR ip = :ip)'
        );
        $stmt->execute([
            ':scope' => $scope,
            ':username' => $username,
            ':ip' => $ip,
        ]);
    }

    /**
     * Registers a new visitor.
     * Returns ['ok' => bool, 'error' => ?string, 'visitor_id' => ?int].
     */
    public static function registerVisitor(PDO $pdo, string $username, string $displayName, string $password): array
    {
        $username = strtolower(trim($username));
        $displayName = trim(preg_replace('/\s+/', ' ', $displayName) ?? '');

        if (strlen($username) < USERNAME_MIN_LENGTH || strlen($username) > USERNAME_MAX_LENGTH) {
            return ['ok' => false, 'error' => 'Username must be between ' . USERNAME_MIN_LENGTH . ' and ' . USERNAME_MAX_LENGTH . ' characters.', 'visitor_id' => null];
        }
        if (preg_match('/^[a-z0-9_.-]+$/', $username) !== 1) {
            return ['ok' => false, 'error' => 'Username may only contain letters, numbers, dots, underscores, and hyphens.', 'visitor_id' => null];
        }
        if (mb_strlen($displayName) < DISPLAY_NAME_MIN_LENGTH || mb_strlen($displayName) > DISPLAY_NAME_MAX_LENGTH) {
            return ['ok' => false, 'error' => 'Display name must be between ' . DISPLAY_NAME_MIN_LENGTH . ' and ' . DISPLAY_NAME_MAX_LENGTH . ' characters.', 'visitor_id' => null];
        }
        if (strlen($password) < PASSWORD_MIN_LENGTH) {
            return ['ok' => false, 'error' => 'Password must be at least ' . PASSWORD_MIN_LENGTH . ' characters.', 'visitor_id' => null];
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO visitors (username, display_name, password_hash, last_login_at)
                 VALUES (:username, :display_name, :password_hash, UTC_TIMESTAMP())'
            );
            $stmt->execute([
                ':username' => $username,
                ':display_name' => $displayName,
                ':password_hash' => $hash,
            ]);
            $visitorId = (int) $pdo->lastInsertId();
            self::signInVisitor($visitorId);
            return ['ok' => true, 'error' => null, 'visitor_id' => $visitorId];
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                return ['ok' => false, 'error' => 'That username is already taken. Please choose another or log in.', 'visitor_id' => null];
            }
            throw $e;
        }
    }

    /**
     * Authenticates a visitor with username + password and throttle protection.
     * Returns ['ok' => bool, 'error' => ?string].
     */
    public static function attemptVisitorLogin(PDO $pdo, string $username, string $password): array
    {
        $username = strtolower(trim($username));
        $ip = self::clientIp();

        if ($username === '' || $password === '') {
            return ['ok' => false, 'error' => 'Please enter both username and password.'];
        }

        if (self::isThrottled($pdo, 'visitor', $username, $ip)) {
            return ['ok' => false, 'error' => 'Too many failed login attempts. Please wait ' . describe_wait(LOGIN_LOCK_SECONDS) . ' and try again.'];
        }

        $stmt = $pdo->prepare('SELECT id, password_hash FROM visitors WHERE username = :username');
        $stmt->execute([':username' => $username]);
        $row = $stmt->fetch();

        if (!$row || !password_verify($password, $row['password_hash'])) {
            self::recordFailedAttempt($pdo, 'visitor', $username, $ip);
            return ['ok' => false, 'error' => 'Invalid username or password.'];
        }

        self::clearAttempts($pdo, 'visitor', $username, $ip);
        $pdo->prepare('UPDATE visitors SET last_login_at = UTC_TIMESTAMP() WHERE id = :id')->execute([':id' => (int) $row['id']]);
        self::signInVisitor((int) $row['id']);

        return ['ok' => true, 'error' => null];
    }

    /**
     * Authenticates an admin with username + password and throttle protection.
     * Returns ['ok' => bool, 'error' => ?string].
     */
    public static function attemptAdminLogin(PDO $pdo, string $username, string $password): array
    {
        $username = trim($username);
        $ip = self::clientIp();

        if ($username === '' || $password === '') {
            return ['ok' => false, 'error' => 'Please enter both username and password.'];
        }

        if (self::isThrottled($pdo, 'admin', $username, $ip)) {
            return ['ok' => false, 'error' => 'Too many failed admin login attempts. Please wait ' . describe_wait(LOGIN_LOCK_SECONDS) . '.'];
        }

        $stmt = $pdo->prepare('SELECT id, password_hash FROM admins WHERE username = :username');
        $stmt->execute([':username' => $username]);
        $row = $stmt->fetch();

        if (!$row || !password_verify($password, $row['password_hash'])) {
            self::recordFailedAttempt($pdo, 'admin', $username, $ip);
            return ['ok' => false, 'error' => 'Invalid admin username or password.'];
        }

        self::clearAttempts($pdo, 'admin', $username, $ip);
        self::signInAdmin((int) $row['id']);

        return ['ok' => true, 'error' => null];
    }
}
