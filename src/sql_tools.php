<?php
declare(strict_types=1);

/**
 * Splits the text of an SQL file into single statements.
 *
 * Lines that start with -- are comments and are dropped.
 * A statement ends with a semicolon at the end of a line.
 * This is enough for sql/schema.sql, which has no triggers, procedures or semicolons inside text.
 */
function split_sql_statements(string $sql): array
{
    $lines = [];
    foreach (preg_split('/\R/', $sql) as $line) {
        if (str_starts_with(trim($line), '--')) {
            continue;
        }
        $lines[] = $line;
    }

    $clean = implode("\n", $lines);
    $statements = [];

    foreach (preg_split('/;\s*(?:\R|$)/', $clean) as $part) {
        $part = trim($part);
        if ($part !== '') {
            $statements[] = $part;
        }
    }

    return $statements;
}
