<?php
declare(strict_types=1);

/**
 * Installs sql/schema.sql, seeds the initial admin from .env,
 * optionally seeds demo data (--demo), and probes private storage.
 *
 * Usage:
 *   php bin/install.php
 *   php bin/install.php --demo
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script can only be run from the command line.\n");
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/Db.php';
require_once __DIR__ . '/../src/Storage.php';

try {
    $config = app_config();
    $pdo = Db::connect($config['db']);

    $schemaSql = file_get_contents(dirname(__DIR__) . '/sql/schema.sql');
    if ($schemaSql === false) {
        throw new RuntimeException('Could not read sql/schema.sql');
    }

    $statements = split_sql_statements($schemaSql);
    foreach ($statements as $statement) {
        $pdo->exec($statement);
    }
    echo 'Schema installed: ' . count($statements) . " statements ran.\n";

    // Seed initial admin from .env if not already present
    $adminUser = $config['admin']['username'];
    $adminHash = password_hash($config['admin']['password'], PASSWORD_DEFAULT);
    $stmt = $pdo->prepare('INSERT IGNORE INTO admins (username, password_hash) VALUES (:u, :p)');
    $stmt->execute([':u' => $adminUser, ':p' => $adminHash]);
    echo $stmt->rowCount() > 0
        ? "Admin account '$adminUser' created from .env.\n"
        : "Admin account '$adminUser' already exists (kept existing password).\n";

    if (in_array('--demo', $argv ?? [], true)) {
        $demoSql = file_get_contents(dirname(__DIR__) . '/sql/seed_demo.sql');
        if ($demoSql !== false) {
            foreach (split_sql_statements($demoSql) as $statement) {
                $pdo->exec($statement);
            }
            echo "Demo seed data installed.\n";
        }
    }

    $probe = Storage::probe();
    if ($probe['ok']) {
        echo 'Private storage OK: ' . Storage::basePath() . "\n";
    } else {
        fwrite(STDERR, 'Storage warning: ' . $probe['error'] . "\n");
        exit(1);
    }

    echo "Tables in '" . $config['db']['name'] . "':\n";
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
        echo "  - $table\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Install failed: ' . $e->getMessage() . "\n");
    exit(1);
}
