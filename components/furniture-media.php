<?php

/** Resolve a template-owned static image only when it ships with this installation. */
function furniture_media_url(string $path): ?string
{
    validate_app_path($path);
    if (!str_starts_with($path, 'static/') || !is_file(__DIR__ . '/../public/' . $path)) {
        return null;
    }

    return app_url($path);
}

function furniture_background_rules(): string
{
    $photos = [
        'dashboard' => 'sofas/fm-sof-004-pink-beige-sofa.jpg',
        'side-table' => 'side-tables/fm-tbl-004-wood-accent-table.jpg',
        'chair' => 'office-chairs/fm-chr-003-white-office-chair.jpg',
        'wardrobe' => 'wardrobes/fm-wrd-004-wood-open-wardrobe.jpg',
        'desk' => 'desks/fm-dsk-007-wood-writing-desk.jpg',
        'stock' => 'wardrobes/fm-wrd-006-wood-wardrobe-storage.jpg',
        'account' => 'sofas/fm-sof-005-tufted-sofa.jpg',
        'cart' => 'sofas/fm-sof-006-green-upholstered-sofa.jpg',
    ];
    $rules = [];
    foreach ($photos as $name => $path) {
        $url = furniture_media_url('static/catalog/products/' . $path);
        if ($url !== null) {
            $rules[] = '--furniture-photo-' . $name . ':url(' . json_encode($url, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . ');';
        }
    }

    return implode(' ', $rules);
}
