<?php
declare(strict_types=1);
// Offline generator: originals remain untouched; outputs live under static/derivatives.
$root = dirname(__DIR__) . '/public/';
$paths = [glob($root . 'static/catalog/products/*/*.{jpg,jpeg,png,webp}', GLOB_BRACE), glob($root . 'static/homepage/hero/*.{jpg,jpeg,png,webp}', GLOB_BRACE), glob($root . 'static/brand/*.{png,jpg,webp}', GLOB_BRACE)];
foreach (array_merge(...$paths) as $source) {
    $relative = substr($source, strlen($root));
    $info = getimagesize($source);
    if ($info === false) { throw new RuntimeException('Unreadable image: ' . $relative); }
    $img = match ($info[2]) { IMAGETYPE_JPEG => imagecreatefromjpeg($source), IMAGETYPE_PNG => imagecreatefrompng($source), IMAGETYPE_WEBP => imagecreatefromwebp($source), default => false };
    if (!$img) { throw new RuntimeException('Decode failed: ' . $relative); }
    foreach ([480, 960] as $width) {
        if ($info[0] < $width) { continue; }
        $height = max(1, (int) round($info[1] * $width / $info[0]));
        $dest = $root . 'static/derivatives/' . $relative . '.' . $width . '.webp';
        if (!is_dir(dirname($dest)) && !mkdir(dirname($dest), 0755, true) && !is_dir(dirname($dest))) { throw new RuntimeException('Cannot create derivative directory'); }
        $scaled = imagecreatetruecolor($width, $height);
        imagealphablending($scaled, false); imagesavealpha($scaled, true);
        $transparent = imagecolorallocatealpha($scaled, 0, 0, 0, 127); imagefill($scaled, 0, 0, $transparent);
        if (!imagecopyresampled($scaled, $img, 0, 0, 0, 0, $width, $height, $info[0], $info[1]) || !imagewebp($scaled, $dest, 84)) { throw new RuntimeException('Derivative failed: ' . $relative); }
        imagedestroy($scaled);
        echo $relative, "\t", $width, "\t", filesize($dest), "\n";
    }
    imagedestroy($img);
}
