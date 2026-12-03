<?php
declare(strict_types=1);

/**
 * Database connection helper (PDO, MySQL InnoDB, UTC +00:00, real prepared statements).
 */
final class Db
{
    private static ?PDO $pdo = null;

    public static function connect(array $db): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $db['host'],
            (int) $db['port'],
            $db['name']
        );

        try {
            $pdo = new PDO($dsn, $db['user'], $db['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            throw new RuntimeException('Database connection failed. Check DB settings in .env and ensure MySQL is running.');
        }

        $pdo->exec("SET time_zone = '+00:00'");
        $pdo->exec(
            "SET SESSION sql_mode = IF(@@SESSION.sql_mode = '', 'STRICT_ALL_TABLES', "
            . "CONCAT(@@SESSION.sql_mode, ',STRICT_ALL_TABLES'))"
        );

        return $pdo;
    }

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            self::$pdo = self::connect(app_config()['db']);
        }
        return self::$pdo;
    }
}
