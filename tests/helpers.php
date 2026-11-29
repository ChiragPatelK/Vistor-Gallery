<?php
declare(strict_types=1);

/**
 * A tiny test helper for the plain PHP test scripts in this folder.
 * Run a test file with: php tests/test_config.php
 * Each file prints PASS or FAIL lines and exits with code 1 if anything failed.
 */

$GLOBALS['test_passed'] = 0;
$GLOBALS['test_failed'] = 0;

function test_section(string $title): void
{
    echo "\n$title\n";
}

function test_ok(bool $condition, string $message): void
{
    if ($condition) {
        $GLOBALS['test_passed']++;
        echo "  PASS  $message\n";
    } else {
        $GLOBALS['test_failed']++;
        echo "  FAIL  $message\n";
    }
}

function test_same(mixed $expected, mixed $actual, string $message): void
{
    $same = $expected === $actual;
    test_ok($same, $message);
    if (!$same) {
        echo '        expected: ' . var_export($expected, true) . "\n";
        echo '        actual:   ' . var_export($actual, true) . "\n";
    }
}

function test_throws(callable $action, string $expectedText, string $message): void
{
    try {
        $action();
    } catch (Throwable $error) {
        $matches = stripos($error->getMessage(), $expectedText) !== false;
        test_ok($matches, $message);
        if (!$matches) {
            echo '        expected the error to contain: ' . $expectedText . "\n";
            echo '        actual error: ' . $error->getMessage() . "\n";
        }
        return;
    }
    test_ok(false, $message . ' (no error was thrown)');
}

function test_finish(): never
{
    $passed = $GLOBALS['test_passed'];
    $failed = $GLOBALS['test_failed'];
    echo "\n$passed passed, $failed failed\n";
    exit($failed === 0 ? 0 : 1);
}
