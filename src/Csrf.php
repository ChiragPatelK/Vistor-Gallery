<?php
declare(strict_types=1);

/**
 * CSRF token generation and verification for form POSTs and AJAX POSTs.
 */
final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="csrf" value="' . e(self::token()) . '">';
    }

    public static function isValid(): bool
    {
        $sent = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        return is_string($sent) && $sent !== '' && hash_equals(self::token(), $sent);
    }

    public static function requireValid(): void
    {
        if (!self::isValid()) {
            http_response_code(400);
            exit('Invalid or expired security token. Please reload the page and try again.');
        }
    }
}
