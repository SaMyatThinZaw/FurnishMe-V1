<?php
declare(strict_types=1);

// Offline synthetic checks. Run inside a disposable copy/container, never a live site.
require_once __DIR__ . '/../app/product_image.php';
function app_url(string $path): string { return '/' . $path; }
function image_check(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
    echo "PASS $message\n";
}

$root = sys_get_temp_dir() . '/furnishme-opt-test-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
try {
    foreach ([[200, 100, 'png'], [720, 360, 'png'], [1600, 800, 'jpeg'], [1600, 800, 'webp']] as [$w, $h, $format]) {
        $image = imagecreatetruecolor($w, $h);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 30, 90, 160, $format === 'png' ? 64 : 0));
        $source = "$root/source.$format";
        match ($format) { 'png' => imagepng($image, $source), 'jpeg' => imagejpeg($image, $source, 95), 'webp' => imagewebp($image, $source, 95) };
        unset($image);
        $stage = "$root/stage-$w-$format";
        mkdir($stage);
        generate_product_image_variants($source, 'image/' . $format, $w, $h, filesize($source), $stage, PHP_BINARY);
        foreach ([480, 960] as $target) {
            $file = "$stage/$target.webp";
            $info = is_file($file) ? getimagesize($file) : false;
            image_check($w < $target ? $info === false : ($info !== false && $info[0] === $target && $info[1] === $target / 2), "$format $w: $target dimensions and no upscaling");
            if ($info !== false && $format === 'png') {
                $variant = imagecreatefromwebp($file);
                $alpha = (imagecolorat($variant, 1, 1) >> 24) & 0x7f;
                image_check(abs($alpha - 64) <= 2, 'PNG transparency retained');
            }
            if ($info !== false) echo "SIZE $format source=" . filesize($source) . " derivative-$target=" . filesize($file) . "\n";
        }
    }
    // Put a standards-compliant EXIF orientation 6 into a synthetic JPEG.
    $source = "$root/source.jpeg";
    $jpeg = file_get_contents($source);
    $tiff = "II" . pack('vVv', 42, 8, 1) . pack('vvVvvV', 0x112, 3, 1, 6, 0, 0);
    $exif = "Exif\0\0" . $tiff;
    $oriented = "$root/oriented.jpg";
    file_put_contents($oriented, substr($jpeg, 0, 2) . "\xff\xe1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2));
    mkdir("$root/oriented");
    generate_product_image_variants($oriented, 'image/jpeg', 1600, 800, filesize($oriented), "$root/oriented", PHP_BINARY);
    $info = getimagesize("$root/oriented/480.webp");
    image_check($info !== false && $info[0] === 480 && $info[1] === 960 && !is_file("$root/oriented/960.webp"), 'EXIF orientation applied before selecting widths');
    try {
        generate_product_image_variants($oriented, 'image/jpeg', 1600, 800, filesize($oriented), "$root/oriented", '/not/a/php');
        image_check(false, 'unavailable worker rejected');
    } catch (ProductImageRejected $exception) {
        image_check($exception->translationKey === 'image_unavailable', 'unavailable worker rejected');
    }
    $destination = "$root/exclusive";
    file_put_contents($destination, 'untouched');
    $published = [];
    try {
        publish_product_image_file($source, $destination, $published);
        image_check(false, 'existing destination rejected');
    } catch (ProductImageRejected) {
        image_check(file_get_contents($destination) === 'untouched' && $published === [], 'existing destination preserved');
    }
} finally {
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    rmdir($root);
}
