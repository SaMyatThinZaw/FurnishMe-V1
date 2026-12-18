<?php

// CLI only: this worker receives a validated upload and a private staging directory.
if (PHP_SAPI !== 'cli' || $argc !== 7) exit(2);
require_once __DIR__ . '/product_image.php';
[, $path, $mime, $width, $height, $size, $stage] = $argv;
$width = (int) $width;
$height = (int) $height;
$size = (int) $size;
try {
    if (!decode_product_image_with_gd($path, $mime, $width, $height, $size) || !function_exists('imagewebp')) exit(1);
    $contents = file_get_contents($path);
    if (!is_string($contents) || strlen($contents) !== $size) exit(1);

    // GD cannot retain WebP animation or reliably apply orientation metadata
    // in PNG/WebP. Keep their original URL rather than changing their appearance.
    if (($mime === 'image/webp' && ((substr($contents, 12, 4) === 'VP8X' && (ord($contents[20]) & 2) !== 0) || str_contains($contents, 'EXIF')))
        || ($mime === 'image/png' && str_contains($contents, 'eXIf'))) exit(0);

    $orientation = 1;
    if ($mime === 'image/jpeg' && str_contains($contents, "Exif\0\0")) {
        if (!function_exists('exif_read_data')) exit(0);
        $exif = @exif_read_data($path, 'IFD0', true, false);
        if (!is_array($exif)) exit(0);
        $orientation = (int) ($exif['IFD0']['Orientation'] ?? 1);
        if ($orientation < 1 || $orientation > 8) exit(0);
    }
    unset($contents);
    $image = match ($mime) {
        'image/jpeg' => imagecreatefromjpeg($path),
        'image/png' => imagecreatefrompng($path),
        'image/webp' => imagecreatefromwebp($path),
        default => false,
    };
    if ($image === false) exit(1);
    if (in_array($orientation, [2, 5, 7], true) && !imageflip($image, IMG_FLIP_HORIZONTAL)) exit(1);
    if ($orientation === 4 && !imageflip($image, IMG_FLIP_VERTICAL)) exit(1);
    $angle = match ($orientation) { 3 => 180, 5, 8 => 90, 6, 7 => -90, default => 0 };
    if ($angle !== 0) {
        $rotated = imagerotate($image, $angle, 0);
        if ($rotated === false) exit(1);
        $image = $rotated;
    }
    $width = imagesx($image);
    $height = imagesy($image);
    foreach ([480, 960] as $target) {
        if ($width < $target) continue;
        $targetHeight = max(1, (int) round($height * $target / $width));
        $scaled = imagecreatetruecolor($target, $targetHeight);
        if ($scaled === false) exit(1);
        imagealphablending($scaled, false);
        imagesavealpha($scaled, true);
        imagefill($scaled, 0, 0, imagecolorallocatealpha($scaled, 0, 0, 0, 127));
        if (!imagecopyresampled($scaled, $image, 0, 0, 0, 0, $target, $targetHeight, $width, $height)
            || !imagewebp($scaled, $stage . '/' . $target . '.webp', 84)) exit(1);
        unset($scaled);
    }
    exit(0);
} catch (Throwable $exception) {
    exit(1);
}
