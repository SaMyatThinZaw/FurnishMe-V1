<?php
/**
 * Shared browser favicon and optional decorative backgrounds.
 */
require_once __DIR__ . '/furniture-media.php';
$faviconPath = 'static/brand/furnishme-favicon-64.png';
$faviconUrl = furniture_media_url($faviconPath);
$furnitureBackgroundRules = furniture_background_rules();
?>
<?php if ($faviconUrl !== null): ?>
    <link rel="icon" type="image/png" sizes="64x64" href="<?= htmlspecialchars($faviconUrl, ENT_QUOTES, 'UTF-8') ?>?v=<?= (int) filemtime(__DIR__ . '/../public/' . $faviconPath) ?>">
<?php endif; ?>
<?php if ($furnitureBackgroundRules !== ''): ?>
    <style>:root { <?= $furnitureBackgroundRules ?> }</style>
<?php endif; ?>
