<?php
declare(strict_types=1);

/**
 * Installs the database schema from sql/schema.sql.
 *
 * Run it from the project folder:  php bin/install.php
 * It is safe to run more than once. The database named in .env must already exist.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "This script can only be run from the command line.\n";
    exit(1);
}

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/sql_tools.php';

try {
    $config = app_config();
    $pdo = db_connect($config['db']);

    $schemaPath = dirname(__DIR__) . '/sql/schema.sql';
    $sql = file_get_contents($schemaPath);
    if ($sql === false) {
        throw new RuntimeException("Could not read $schemaPath");
    }

    $statements = split_sql_statements($sql);
    foreach ($statements as $statement) {
        $pdo->exec($statement);
    }

    echo 'Schema installed: ' . count($statements) . " statements ran.\n";
    echo "Tables in database '" . $config['db']['name'] . "':\n";
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
        echo "  - $table\n";
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Install failed: ' . $error->getMessage() . "\n");
    exit(1);
}
