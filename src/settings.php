<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

/**
 * Reads one value from the settings table, or returns $default when the key is missing.
 */
function get_setting(PDO $pdo, string $key, string $default): string
{
    $statement = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
    $statement->execute([$key]);
    $value = $statement->fetchColumn();

    return $value === false ? $default : (string) $value;
}

/**
 * The retention period in days (R1, R2). Always a whole number inside the allowed range.
 */
function retention_days(PDO $pdo): int
{
    $limits = settings_limits()['retention_days'];
    $days = (int) get_setting($pdo, 'retention_days', settings_defaults()['retention_days']);

    return max($limits['min'], min($limits['max'], $days));
}
