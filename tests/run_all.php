<?php
declare(strict_types=1);

/**
 * Plain PHP CLI test runner for MemoryWall Live (v2).
 * Usage: php tests/run_all.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

$files = glob(__DIR__ . '/test_*.php');
sort($files);

$passed = 0;
$failed = 0;

foreach ($files as $file) {
    $name = basename($file);
    echo "Running $name...\n";
    try {
        require $file;
        echo "  [PASS] $name\n";
        $passed++;
    } catch (Throwable $e) {
        echo "  [FAIL] $name: " . $e->getMessage() . "\n";
        $failed++;
    }
}

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
