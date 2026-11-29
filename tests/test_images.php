<?php
declare(strict_types=1);

/**
 * Tests for src/images.php. Needs the gd and fileinfo extensions. No database is needed.
 * Run with: php tests/test_images.php
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../src/images.php';

if (!extension_loaded('gd') || !extension_loaded('fileinfo')) {
    fwrite(STDERR, "These tests need the gd and fileinfo PHP extensions.\n");
    exit(2);
}

$rules = fixed_rules();
$allowed = $rules['allowed_mime_types'];
$directory = sys_get_temp_dir() . '/vps_image_tests_' . bin2hex(random_bytes(4));
mkdir($directory);

function make_jpeg(string $path, int $width, int $height): void
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, imagecolorallocate($image, 200, 60, 60));
    imagejpeg($image, $path, 90);
}

/**
 * Adds an EXIF block with an orientation value to JPEG bytes, right after the start marker.
 */
function jpeg_with_orientation(string $jpegBytes, int $orientation): string
{
    $tiff = 'MM' . pack('n', 42) . pack('N', 8)
        . pack('n', 1)
        . pack('n', 0x0112) . pack('n', 3) . pack('N', 1) . pack('n', $orientation) . pack('n', 0)
        . pack('N', 0);
    $payload = "Exif\0\0" . $tiff . 'GPS-LOOKALIKE-MARKER';
    $segment = "\xFF\xE1" . pack('n', strlen($payload) + 2) . $payload;

    return substr($jpegBytes, 0, 2) . $segment . substr($jpegBytes, 2);
}

try {
    // -----------------------------------------------------------------------
    test_section('inspect_image (P1, P2)');

    $jpeg = "$directory/photo.jpg";
    make_jpeg($jpeg, 40, 30);
    $result = inspect_image($jpeg, $allowed);
    test_ok($result['ok'], 'a real JPEG is accepted');
    test_same('image/jpeg', $result['mime'], 'the JPEG type is detected from the content');
    test_same(40, $result['width'], 'the width is read');

    $png = "$directory/photo.png";
    imagepng(imagecreatetruecolor(20, 20), $png);
    test_same('image/png', inspect_image($png, $allowed)['mime'], 'a real PNG is accepted');

    $text = "$directory/fake.jpg";
    file_put_contents($text, 'this is not an image at all');
    $result = inspect_image($text, $allowed);
    test_ok(!$result['ok'], 'a text file named .jpg is rejected');

    $php = "$directory/shell.php.jpg";
    file_put_contents($php, '<?php echo "hello";');
    test_ok(!inspect_image($php, $allowed)['ok'], 'PHP code with an image name is rejected');

    $gif = "$directory/photo.gif";
    imagegif(imagecreatetruecolor(10, 10), $gif);
    test_ok(!inspect_image($gif, $allowed)['ok'], 'a GIF is rejected because only JPG, PNG and WebP are allowed');

    test_ok(!inspect_image("$directory/missing.jpg", $allowed)['ok'], 'a missing file is rejected');
    test_same(25000000, IMAGE_MAX_PIXELS, 'the pixel limit is 25 million');

    // -----------------------------------------------------------------------
    test_section('file names (P8)');

    $name = random_photo_filename();
    test_ok(valid_photo_filename($name), 'random file names have the expected form');
    test_ok($name !== random_photo_filename(), 'random file names differ');
    test_ok(!valid_photo_filename('../etc/passwd'), 'path tricks are not valid file names');
    test_ok(!valid_photo_filename('photo.php'), 'a .php name is not a valid file name');
    test_ok(!valid_photo_filename(str_repeat('a', 32) . '.png'), 'only .jpg names are valid');

    // -----------------------------------------------------------------------
    test_section('process_image: resizing (P7)');

    $big = "$directory/big.jpg";
    make_jpeg($big, 3000, 1500);
    $out = "$directory/big-out.jpg";
    $result = process_image($big, $out, 'image/jpeg', 1920);
    test_ok($result['ok'], 'a large photo is processed');
    test_same(1920, $result['width'], 'the longest side becomes 1920');
    test_same(960, $result['height'], 'the other side keeps the proportions');
    $size = getimagesize($out);
    test_same([1920, 960], [$size[0], $size[1]], 'the saved file really has the new size');

    $small = "$directory/small.jpg";
    make_jpeg($small, 400, 200);
    $result = process_image($small, "$directory/small-out.jpg", 'image/jpeg', 1920);
    test_same([400, 200], [$result['width'], $result['height']], 'a small photo is not enlarged');

    $tall = "$directory/tall.jpg";
    make_jpeg($tall, 1000, 4000);
    $result = process_image($tall, "$directory/tall-out.jpg", 'image/jpeg', 1920);
    test_same([480, 1920], [$result['width'], $result['height']], 'a tall photo is limited on its longest side');

    // -----------------------------------------------------------------------
    test_section('process_image: orientation and metadata (P7)');

    $bytes = (string) file_get_contents($small);
    $oriented = "$directory/oriented.jpg";
    file_put_contents($oriented, jpeg_with_orientation($bytes, 6));
    test_same(6, jpeg_orientation($oriented), 'the EXIF orientation is read from the file');
    test_same(1, jpeg_orientation($small), 'a JPEG without EXIF has orientation 1');

    $result = process_image($oriented, "$directory/oriented-out.jpg", 'image/jpeg', 1920);
    test_same([200, 400], [$result['width'], $result['height']], 'orientation 6 turns a 400x200 photo into 200x400');

    $flat = "$directory/oriented-180.jpg";
    file_put_contents($flat, jpeg_with_orientation($bytes, 3));
    $result = process_image($flat, "$directory/oriented-180-out.jpg", 'image/jpeg', 1920);
    test_same([400, 200], [$result['width'], $result['height']], 'orientation 3 keeps the size');

    $saved = (string) file_get_contents("$directory/oriented-out.jpg");
    test_ok(strpos($saved, 'GPS-LOOKALIKE-MARKER') === false, 'embedded metadata is removed from the saved file');
    test_ok(strpos($saved, 'Exif') === false, 'the EXIF block is removed from the saved file');

    // -----------------------------------------------------------------------
    test_section('process_image: PNG with transparency');

    $transparent = imagecreatetruecolor(30, 30);
    imagealphablending($transparent, false);
    imagesavealpha($transparent, true);
    imagefill($transparent, 0, 0, imagecolorallocatealpha($transparent, 0, 0, 0, 127));
    $transparentPath = "$directory/transparent.png";
    imagepng($transparent, $transparentPath);

    $result = process_image($transparentPath, "$directory/transparent-out.jpg", 'image/png', 1920);
    test_ok($result['ok'], 'a transparent PNG is converted');
    $converted = imagecreatefromjpeg("$directory/transparent-out.jpg");
    $color = imagecolorsforindex($converted, imagecolorat($converted, 15, 15));
    test_ok($color['red'] > 240 && $color['green'] > 240 && $color['blue'] > 240, 'transparent areas become white');

    $broken = "$directory/broken.jpg";
    file_put_contents($broken, "\xFF\xD8\xFF\xE0 broken data");
    $result = process_image($broken, "$directory/broken-out.jpg", 'image/jpeg', 1920);
    test_ok(!$result['ok'], 'a damaged image is refused without crashing');
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($directory);
}

test_finish();
