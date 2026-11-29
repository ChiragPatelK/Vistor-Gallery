<?php
declare(strict_types=1);

/**
 * Parses the text of a .env file into an array of KEY => value.
 *
 * Rules:
 * - Blank lines and lines starting with # are ignored.
 * - A line is KEY=value, split at the first equals sign.
 * - Keys must be upper case letters, digits and underscores, starting with a letter.
 * - Spaces around the key and the value are removed.
 * - A value wrapped in matching single or double quotes loses the quotes.
 * - Comments must be on their own line, not after a value.
 */
function parse_env(string $text): array
{
    $values = [];

    foreach (preg_split('/\R/', $text) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }

        $position = strpos($line, '=');
        if ($position === false) {
            continue;
        }

        $key = trim(substr($line, 0, $position));
        $value = trim(substr($line, $position + 1));

        if (preg_match('/^[A-Z][A-Z0-9_]*$/', $key) !== 1) {
            continue;
        }

        $length = strlen($value);
        if ($length >= 2) {
            $first = $value[0];
            if (($first === '"' || $first === "'") && $value[$length - 1] === $first) {
                $value = substr($value, 1, -1);
            }
        }

        $values[$key] = $value;
    }

    return $values;
}

/**
 * Reads and parses a .env file. Throws a clear error if the file is missing.
 */
function load_env_file(string $path): array
{
    if (!is_file($path) || !is_readable($path)) {
        throw new RuntimeException('The .env file was not found. Copy .env.example to .env and fill in every value.');
    }

    $text = file_get_contents($path);
    if ($text === false) {
        throw new RuntimeException('The .env file could not be read.');
    }

    return parse_env($text);
}
