<?php
declare(strict_types=1);

/**
 * Private file storage manager (outside htdocs).
 * Manages photos/, temp/, and startup write-and-delete writability probes.
 */
final class Storage
{
    public static function basePath(): string
    {
        return app_config()['storage_path'];
    }

    public static function photosDir(): string
    {
        return self::basePath() . '/photos';
    }

    public static function tempDir(): string
    {
        return self::basePath() . '/temp';
    }

    public static function ensureDirs(): void
    {
        foreach ([self::basePath(), self::photosDir(), self::tempDir()] as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
        }
    }

    /**
     * Verifies private storage exists and is writable with a real write-and-delete probe.
     * Returns ['ok' => bool, 'error' => ?string].
     */
    public static function probe(): array
    {
        self::ensureDirs();

        foreach (['photos' => self::photosDir(), 'temp' => self::tempDir()] as $label => $dir) {
            if (!is_dir($dir) || !is_writable($dir)) {
                return ['ok' => false, 'error' => "Private storage subfolder '$label' is missing or not writable ($dir)."];
            }
            $probeFile = $dir . '/.probe_' . bin2hex(random_bytes(6));
            $written = @file_put_contents($probeFile, 'ok');
            if ($written === false) {
                return ['ok' => false, 'error' => "Could not write test file in '$label' ($dir)."];
            }
            if (!@unlink($probeFile)) {
                return ['ok' => false, 'error' => "Could not delete test file in '$label' ($dir)."];
            }
        }

        return ['ok' => true, 'error' => null];
    }

    public static function photoPath(string $storedName): string
    {
        return self::photosDir() . '/' . basename($storedName);
    }

    public static function deletePhotoFile(string $storedName): bool
    {
        $path = self::photoPath($storedName);
        if (!is_file($path)) {
            return true;
        }
        return @unlink($path);
    }
}
