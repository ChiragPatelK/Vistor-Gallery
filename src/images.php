<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

/**
 * Image handling (P1, P2, P7, P8): check the real file type, fix the orientation,
 * resize to about 1920 pixels on the longest side and re-save as a JPEG.
 * Re-saving through GD removes all embedded metadata such as GPS location.
 */

const IMAGE_MAX_PIXELS = 25000000;
const IMAGE_JPEG_QUALITY = 85;

/**
 * The folder where photo files are stored. It is protected by public/uploads/.htaccess.
 */
function uploads_dir(): string
{
    return app_root() . '/public/uploads';
}

/**
 * A new random photo file name. Original file names are never used (P8).
 */
function random_photo_filename(): string
{
    return bin2hex(random_bytes(16)) . '.jpg';
}

function valid_photo_filename(string $fileName): bool
{
    return preg_match('/^[a-f0-9]{32}\.jpg$/', $fileName) === 1;
}

/**
 * Raises PHP's memory limit when it is lower than $minimumBytes, because decoding big photos needs memory.
 */
function raise_memory_limit(int $minimumBytes): void
{
    $value = trim((string) ini_get('memory_limit'));
    if ($value === '' || $value === '-1') {
        return;
    }

    $number = (int) $value;
    $unit = strtolower(substr($value, -1));
    if ($unit === 'g') {
        $number *= 1024 * 1024 * 1024;
    } elseif ($unit === 'm') {
        $number *= 1024 * 1024;
    } elseif ($unit === 'k') {
        $number *= 1024;
    }

    if ($number < $minimumBytes) {
        @ini_set('memory_limit', (string) $minimumBytes);
    }
}

/**
 * Checks that a file really is a JPG, PNG or WebP image by looking at its content, not its name.
 * Returns ['ok' => bool, 'error' => ?string, 'mime' => ?string, 'width' => int, 'height' => int].
 * The error text continues the sentence "<file name> ...".
 */
function inspect_image(string $path, array $allowedMimeTypes): array
{
    $bad = static fn (string $error): array => ['ok' => false, 'error' => $error, 'mime' => null, 'width' => 0, 'height' => 0];

    if (!is_file($path) || !is_readable($path)) {
        return $bad('could not be read.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($path);
    if (!is_string($mime) || !in_array($mime, $allowedMimeTypes, true)) {
        return $bad('is not a JPG, PNG or WebP image.');
    }

    $info = @getimagesize($path);
    if ($info === false || $info[0] < 1 || $info[1] < 1 || ($info['mime'] ?? '') !== $mime) {
        return $bad('is not a valid image.');
    }

    if ($info[0] * $info[1] > IMAGE_MAX_PIXELS) {
        return $bad('has too many pixels. Please use a smaller photo.');
    }

    return ['ok' => true, 'error' => null, 'mime' => $mime, 'width' => (int) $info[0], 'height' => (int) $info[1]];
}

/**
 * Reads the EXIF orientation (1 to 8) from the TIFF block of a JPEG. Returns 1 when there is none.
 */
function exif_orientation_from_tiff(string $tiff): int
{
    if (strlen($tiff) < 8) {
        return 1;
    }

    $order = substr($tiff, 0, 2);
    if ($order === 'II') {
        $short = 'v';
        $long = 'V';
    } elseif ($order === 'MM') {
        $short = 'n';
        $long = 'N';
    } else {
        return 1;
    }

    $offset = unpack($long, substr($tiff, 4, 4))[1];
    if ($offset < 8 || $offset + 2 > strlen($tiff)) {
        return 1;
    }

    $count = unpack($short, substr($tiff, $offset, 2))[1];
    for ($i = 0; $i < $count; $i++) {
        $entry = $offset + 2 + $i * 12;
        if ($entry + 12 > strlen($tiff)) {
            return 1;
        }

        $tag = unpack($short, substr($tiff, $entry, 2))[1];
        if ($tag === 0x0112) {
            $value = unpack($short, substr($tiff, $entry + 8, 2))[1];
            return ($value >= 1 && $value <= 8) ? $value : 1;
        }
    }

    return 1;
}

/**
 * Finds the EXIF orientation of a JPEG file without needing PHP's exif extension.
 */
function jpeg_orientation(string $path): int
{
    $handle = @fopen($path, 'rb');
    if ($handle === false) {
        return 1;
    }

    try {
        if (fread($handle, 2) !== "\xFF\xD8") {
            return 1;
        }

        while (!feof($handle)) {
            $marker = fread($handle, 2);
            if ($marker === false || strlen($marker) < 2 || $marker[0] !== "\xFF") {
                return 1;
            }

            $type = ord($marker[1]);
            if ($type === 0xD9 || $type === 0xDA) {
                return 1;
            }

            $lengthBytes = fread($handle, 2);
            if ($lengthBytes === false || strlen($lengthBytes) < 2) {
                return 1;
            }

            $length = unpack('n', $lengthBytes)[1];
            if ($length < 2) {
                return 1;
            }

            if ($type === 0xE1) {
                $data = fread($handle, $length - 2);
                if ($data !== false && strlen($data) >= 14 && substr($data, 0, 6) === "Exif\0\0") {
                    return exif_orientation_from_tiff(substr($data, 6));
                }
                continue;
            }

            fseek($handle, $length - 2, SEEK_CUR);
        }
    } finally {
        fclose($handle);
    }

    return 1;
}

/**
 * Rotates or flips a GD image so it is shown the right way up, following the EXIF orientation value.
 */
function apply_orientation(GdImage $image, int $orientation): GdImage
{
    switch ($orientation) {
        case 2:
            imageflip($image, IMG_FLIP_HORIZONTAL);
            return $image;
        case 3:
            return imagerotate($image, 180, 0) ?: $image;
        case 4:
            imageflip($image, IMG_FLIP_VERTICAL);
            return $image;
        case 5:
            imageflip($image, IMG_FLIP_HORIZONTAL);
            return imagerotate($image, 90, 0) ?: $image;
        case 6:
            return imagerotate($image, 270, 0) ?: $image;
        case 7:
            imageflip($image, IMG_FLIP_HORIZONTAL);
            return imagerotate($image, 270, 0) ?: $image;
        case 8:
            return imagerotate($image, 90, 0) ?: $image;
        default:
            return $image;
    }
}

/**
 * Decodes the photo at $sourcePath, fixes its orientation, resizes it so the longest side is at most
 * $maxSide pixels and saves it as a JPEG at $destPath. Transparent areas become white.
 * Returns ['ok' => bool, 'error' => ?string, 'width' => int, 'height' => int].
 * The error text continues the sentence "<file name> ...".
 */
function process_image(string $sourcePath, string $destPath, string $mime, int $maxSide): array
{
    $bad = static fn (string $error): array => ['ok' => false, 'error' => $error, 'width' => 0, 'height' => 0];

    raise_memory_limit(256 * 1024 * 1024);

    $image = false;
    if ($mime === 'image/jpeg') {
        $image = @imagecreatefromjpeg($sourcePath);
    } elseif ($mime === 'image/png') {
        $image = @imagecreatefrompng($sourcePath);
    } elseif ($mime === 'image/webp') {
        if (!function_exists('imagecreatefromwebp')) {
            return $bad('is a WebP image, which this server cannot read. Please use JPG or PNG.');
        }
        $image = @imagecreatefromwebp($sourcePath);
    }

    if ($image === false) {
        return $bad('could not be read as an image.');
    }

    if ($mime === 'image/jpeg') {
        $image = apply_orientation($image, jpeg_orientation($sourcePath));
    }

    $width = imagesx($image);
    $height = imagesy($image);
    $longest = max($width, $height);
    $scale = $longest > $maxSide ? $maxSide / $longest : 1.0;
    $newWidth = max(1, (int) round($width * $scale));
    $newHeight = max(1, (int) round($height * $scale));

    $canvas = imagecreatetruecolor($newWidth, $newHeight);
    imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
    imagealphablending($canvas, true);
    imagecopyresampled($canvas, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

    if (!@imagejpeg($canvas, $destPath, IMAGE_JPEG_QUALITY)) {
        return $bad('could not be saved on the server.');
    }

    @chmod($destPath, 0644);

    return ['ok' => true, 'error' => null, 'width' => $newWidth, 'height' => $newHeight];
}
