<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

/**
 * Opens a PDO connection to MySQL.
 *
 * - Errors throw exceptions.
 * - Real prepared statements are used (no emulation).
 * - The session time zone is UTC, so CURRENT_TIMESTAMP and NOW() store UTC (T5).
 * - Strict mode is switched on, so bad data is rejected instead of silently changed.
 *
 * $db is the 'db' part of the configuration: host, port, name, user and pass.
 */
function db_connect(array $db): PDO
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
    } catch (PDOException $error) {
        throw new RuntimeException(
            'Could not connect to the database (' . $error->getMessage() . '). '
            . 'Check DB_HOST, DB_PORT, DB_NAME, DB_USER and DB_PASS in .env, '
            . 'and make sure MySQL is running and the database exists.',
            0,
            $error
        );
    }

    $pdo->exec("SET time_zone = '+00:00'");
    $pdo->exec(
        "SET SESSION sql_mode = IF(@@SESSION.sql_mode = '', 'STRICT_ALL_TABLES', "
        . "CONCAT(@@SESSION.sql_mode, ',STRICT_ALL_TABLES'))"
    );

    return $pdo;
}

/**
 * Returns the shared connection for the current request, opening it on first use.
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $pdo = db_connect(app_config()['db']);
    }

    return $pdo;
}
