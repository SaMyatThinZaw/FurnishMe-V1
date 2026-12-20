<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../components/furniture-media.php';

$categoryIcons = [
    'sofas' => 'categories/icon-1.png',
    'desks' => 'categories/icon-2.png',
    'side-tables' => 'categories/icon-3.png',
    'office-chairs' => 'categories/icon-4.png',
    'wardrobes' => 'categories/icon-5.png',
];

$categoryCardClasses = [
    'desks' => 'category-card--desks',
    'office-chairs' => 'category-card--office-chairs',
    'side-tables' => 'category-card--side-tables',
    'sofas' => 'category-card--sofas',
    'wardrobes' => 'category-card--wardrobes',
];

$homeCatalogError = null;
$categories = [];
try {
    $categoriesStatement = $pdo->query(
        'SELECT id, ' . catalogue_text_sql('name') . ' AS name, slug FROM categories WHERE is_active = 1 ORDER BY name ASC, id ASC'
    );
    $categories = $categoriesStatement->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $exception) {
    error_log('Home catalogue categories could not be loaded (' . get_class($exception) . ').');
    $homeCatalogError = translate('hero_catalogue_unavailable');
}

$featuredProducts = [];
try {
    $productNameSql = catalogue_text_sql('products.name');
    $categoryNameSql = catalogue_text_sql('categories.name');
    $featuredProductsStatement = $pdo->prepare(
        "SELECT products.id, {$productNameSql} AS name, products.slug, products.price,
            products.stock_quantity, products.image_path,
            {$categoryNameSql} AS category_name, categories.slug AS category_slug
        FROM products
        JOIN categories ON categories.id = products.category_id
        WHERE products.is_active = 1
            AND categories.is_active = 1
            AND products.is_featured = 1
        ORDER BY products.id DESC
        LIMIT 5"
    );
    $featuredProductsStatement->execute();
    $featuredProducts = $featuredProductsStatement->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $exception) {
    error_log('Featured catalogue products could not be loaded (' . get_class($exception) . ').');
    $homeCatalogError = translate('hero_catalogue_unavailable');
}

// Slugs match the existing catalogue; names use the active category records.
$heroCategoryNames = array_column($categories, 'name', 'slug');
$heroSlides = [
    [
        'slug' => 'sofas',
        'image' => 'sofas.webp',
        'width' => 1440,
        'height' => 1080,
        'position' => '50% 63%',
    ],
    [
        'slug' => 'desks',
        'image' => 'desks.webp',
        'width' => 1440,
        'height' => 1080,
        'position' => '50% 78%',
    ],
    [
        'slug' => 'office-chairs',
        'image' => 'office-chairs.webp',
        'width' => 1440,
        'height' => 1080,
        'position' => '35% 62%',
    ],
    [
        'slug' => 'side-tables',
        'image' => 'side-tables.webp',
        'width' => 1440,
        'height' => 1080,
        'position' => '50% 72%',
    ],
    [
        'slug' => 'wardrobes',
        'image' => 'wardrobes.webp',
        'width' => 1440,
        'height' => 1080,
        'position' => '52% 50%',
    ],
];

$canShop = current_account_role() !== 'admin';

$renderProductCard = function (array $product) use ($canShop): void {
    $productUrl = app_url('product.php') . '?slug=' . rawurlencode((string) $product['slug']);
    $priceKyat = decimal_to_kyat($product['price'], PRODUCT_PRICE_MAX_KYAT);
    $rawImagePath = isset($product['image_path']) && is_string($product['image_path']) ? $product['image_path'] : null;
    $imageUrl = resolve_product_image_path($rawImagePath);
    $stockQuantity = (int) ($product['stock_quantity'] ?? 0);
    $categoryName = isset($product['category_name']) && is_string($product['category_name']) ? $product['category_name'] : null;
    ?>
    <div class="box">
        <div class="icons">
            <?php if ($canShop): ?>
            <form method="post" action="<?= htmlspecialchars(app_url('cart.php'), ENT_QUOTES, 'UTF-8') ?>" class="product-card-cart-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add">
                <input type="hidden" name="product_id" value="<?= (int) ($product['id'] ?? 0) ?>">
                <input type="hidden" name="add_token" value="<?= cart_add_token((int) $product['id']) ?>">
                <input type="hidden" name="quantity" value="1">
                <button type="submit" aria-label="<?= locale_html('add_product', ['name' => (string) ($product['name'] ?? translate('product_name'))]) ?>" title="<?= locale_html('ui_add_to_cart') ?>"<?= $stockQuantity < 1 ? ' disabled' : '' ?>><i class="bi bi-cart3" aria-hidden="true"></i></button>
            </form>
            <?php endif; ?>
            <a href="<?= htmlspecialchars($productUrl, ENT_QUOTES, 'UTF-8') ?>" class="ri-eye-line" aria-label="<?= locale_html('view_named_product', ['name' => (string) ($product['name'] ?? translate('product_name'))]) ?>" title="<?= locale_html('ui_view_product') ?>"></a>
        </div>
        <div class="image">
            <a href="<?= htmlspecialchars($productUrl, ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= locale_html('view_named_product', ['name' => (string) ($product['name'] ?? translate('product_name'))]) ?>">
                <?php if ($imageUrl !== null): ?>
                    <img data-image-fallback="product" data-image-message="<?= locale_html('ui_product_image_unavailable') ?>" src="<?= htmlspecialchars($imageUrl, ENT_QUOTES, 'UTF-8') ?>" srcset="<?= htmlspecialchars(responsive_image_srcset($imageUrl), ENT_QUOTES, 'UTF-8') ?>" sizes="(max-width: 600px) 90vw, (max-width: 1000px) 45vw, 25vw" loading="lazy" decoding="async" alt="<?= htmlspecialchars((string) ($product['name'] ?? translate('product_image_alt')), ENT_QUOTES, 'UTF-8') ?>">
                <?php else: ?>
                    <div class="no-image" role="img" aria-label="<?= locale_html('ui_no_image_available') ?>"><?= locale_html('ui_no_image_available') ?></div>
                <?php endif; ?>
            </a>
        </div>
        <div class="content">
            <?php if ($categoryName !== null && $categoryName !== ''): ?>
                <p class="product-category-label"><?= htmlspecialchars($categoryName, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>
            <div class="price"><?= htmlspecialchars(localized_kyat($priceKyat), ENT_QUOTES, 'UTF-8') ?></div>
            <h3><a href="<?= htmlspecialchars($productUrl, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string) ($product['name'] ?? translate('product_untitled')), ENT_QUOTES, 'UTF-8') ?></a></h3>
            <p class="product-stock-status<?= $stockQuantity === 0 ? ' out-of-stock' : '' ?>"><?= $stockQuantity === 0 ? locale_html('storefront_out_of_stock') : locale_html('storefront_in_stock') ?></p>
        </div>
    </div>
    <?php
};
?>
<!DOCTYPE html>
<html lang="<?= app_locale() ?>">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= locale_html('home') ?> | FurnishMe</title>
    <?php include(__DIR__ . '/../components/css.php'); ?>
</head>

<body>

    <?php include(__DIR__ . '/../components/header.php'); ?>
    <?php include(__DIR__ . '/../components/navbar.php'); ?>

    <main>
    <section class="home home-hero" data-home-hero role="region" aria-roledescription="<?= locale_html('hero_carousel') ?>" aria-label="<?= locale_html('ui_furniture_collections') ?>">
        <div class="slides-container" id="home-hero-slides" aria-live="off">
            <?php foreach ($heroSlides as $slideIndex => $heroSlide): ?>
                <?php
                $heroKey = 'hero_' . str_replace('-', '_', $heroSlide['slug']) . '_';
                $heroHeadline = locale_html($heroKey . 'headline');
                if (app_locale() === 'my') {
                    // The wrapper keeps an exact translated phrase together without
                    // changing the rest of the heading.
                    $comfortPhrase = 'သက်တောင့်သက်သာ';
                    $heroHeadline = str_replace(
                        $comfortPhrase,
                        '<span class="home-hero-phrase">' . $comfortPhrase . '</span>',
                        $heroHeadline
                    );
                    // The current Side Tables translation uses different wording.
                    // It keeps normal wrapping with the dedicated Myanmar size rule.
                    if ($heroSlide['slug'] === 'side-tables') {
                        $heroHeadline = str_replace('အသေးစိတ်လေးတွေက', '<span class="home-hero-phrase">အသေးစိတ်လေးတွေက</span>', $heroHeadline);
                    }
                }
                $heroCategoryName = $heroCategoryNames[$heroSlide['slug']] ?? translate($heroKey . 'name');
                $heroCategoryAvailable = isset($heroCategoryNames[$heroSlide['slug']]);
                $heroCategoryUrl = $heroCategoryAvailable
                    ? app_url('shop.php') . '?category=' . rawurlencode($heroSlide['slug'])
                    : app_url('shop.php#shop-products');
                ?>
            <div id="home-hero-slide-<?= $slideIndex + 1 ?>" class="slide home-hero-slide--<?= htmlspecialchars($heroSlide['slug'], ENT_QUOTES, 'UTF-8') ?><?= $slideIndex === 0 ? ' active' : '' ?>" role="group" aria-roledescription="<?= locale_html('hero_slide') ?>" aria-label="<?= locale_html('hero_slide_position', ['position' => $slideIndex + 1, 'total' => count($heroSlides), 'category' => $heroCategoryName]) ?>" aria-hidden="<?= $slideIndex === 0 ? 'false' : 'true' ?>"<?= $slideIndex === 0 ? '' : ' inert' ?> style="--hero-image-position: <?= htmlspecialchars($heroSlide['position'], ENT_QUOTES, 'UTF-8') ?>">
                <div class="content home-hero-content">
                    <span><?= locale_html('ui_furnishme_collection') ?></span>
                    <h1><?= nl2br($heroHeadline, false) ?></h1>
                    <p><?= locale_html($heroKey . 'description') ?></p>
                    <div class="home-actions">
                        <a href="<?= htmlspecialchars($heroCategoryUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn home-primary-action">
                            <?= $heroCategoryAvailable ? locale_html('hero_explore_category', ['category' => $heroCategoryName]) : locale_html('hero_explore_furniture') ?>
                            <i class="bi bi-arrow-right" aria-hidden="true"></i>
                        </a>
                        <a href="#categories" class="btn home-secondary-link"><?= locale_html('ui_browse_categories') ?></a>
                    </div>
                </div>
                <div class="image home-hero-image">
                    <?php $heroPhoto = furniture_media_url('static/homepage/hero/' . $heroSlide['image']); ?>
                    <?php if ($heroPhoto !== null): ?>
                        <img data-image-fallback="hero" src="<?= htmlspecialchars($heroPhoto, ENT_QUOTES, 'UTF-8') ?>" srcset="<?= htmlspecialchars(responsive_image_srcset('static/homepage/hero/' . $heroSlide['image']), ENT_QUOTES, 'UTF-8') ?>" sizes="100vw" alt="<?= locale_html($heroKey . 'alt') ?>" width="<?= $heroSlide['width'] ?>" height="<?= $heroSlide['height'] ?>" loading="<?= $slideIndex === 0 ? 'eager' : 'lazy' ?>" fetchpriority="<?= $slideIndex === 0 ? 'high' : 'low' ?>" decoding="async">
                    <?php else: ?>
                        <span class="furniture-photo-placeholder" aria-hidden="true"></span>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="home-hero-controls" role="group" aria-label="<?= locale_html('ui_slideshow_controls') ?>" hidden>
            <button type="button" class="home-hero-control home-hero-rotation" data-hero-rotation aria-label="<?= locale_html('ui_pause_slideshow') ?>" aria-controls="home-hero-slides" title="<?= locale_html('ui_pause_slideshow') ?>"><i class="bi bi-pause-fill" aria-hidden="true"></i></button>
            <button type="button" class="home-hero-control" data-hero-previous aria-label="<?= locale_html('ui_previous_slide') ?>" aria-controls="home-hero-slides" title="<?= locale_html('ui_previous_slide') ?>"><i class="ri-arrow-left-s-line" aria-hidden="true"></i></button>
            <div class="home-hero-pagination" role="group" aria-label="<?= locale_html('ui_choose_a_slide') ?>">
                <?php foreach ($heroSlides as $slideIndex => $heroSlide): ?>
                <button type="button" class="home-hero-dot" data-hero-dot="<?= $slideIndex ?>" aria-label="<?= locale_html('hero_go_to_slide', ['position' => $slideIndex + 1, 'category' => $heroCategoryNames[$heroSlide['slug']] ?? translate('hero_' . str_replace('-', '_', $heroSlide['slug']) . '_name')]) ?>" aria-controls="home-hero-slide-<?= $slideIndex + 1 ?>"<?= $slideIndex === 0 ? ' aria-current="true"' : '' ?>><span aria-hidden="true"></span></button>
                <?php endforeach; ?>
            </div>
            <button type="button" class="home-hero-control" data-hero-next aria-label="<?= locale_html('ui_next_slide') ?>" aria-controls="home-hero-slides" title="<?= locale_html('ui_next_slide') ?>"><i class="ri-arrow-right-s-line" aria-hidden="true"></i></button>
        </div>
        <p class="home-hero-status" data-hero-status role="status" aria-live="polite" aria-atomic="true"></p>
    </section>

    <section class="home-introduction" aria-labelledby="home-introduction-title">
        <div class="home-introduction-inner">
            <div class="home-introduction-copy">
                <p class="home-introduction-eyebrow"><?= locale_html('ui_get_to_know_furnishme') ?></p>
                <h2 id="home-introduction-title"><?= locale_html('ui_welcome_to_furnishme') ?></h2>
                <p><?= locale_html('ui_discover_sofas_desks_chairs_tables_and_storage_in_one_pl') ?></p>

                <div class="home-introduction-purpose">
                    <h3><?= locale_html('ui_our_purpose') ?></h3>
                    <p><?= locale_html('ui_making_furniture_discovery_and_ordering_simple_clear_and') ?></p>
                </div>

                <p class="home-introduction-detail"><?= locale_html('ui_product_pages_bring_together_descriptions_prices_categor') ?></p>

                <div class="home-introduction-actions">
                    <a href="<?= htmlspecialchars(app_url('about.php'), ENT_QUOTES, 'UTF-8') ?>" class="btn home-introduction-primary-action"><?= locale_html('ui_about_furnishme') ?></a>
                    <a href="<?= htmlspecialchars(app_url('contact.php'), ENT_QUOTES, 'UTF-8') ?>" class="home-introduction-secondary-link"><?= locale_html('ui_contact_us') ?></a>
                </div>
            </div>

            <div class="home-introduction-media">
                <?php $introPhoto = furniture_media_url('static/catalog/products/office-chairs/fm-chr-005-mesh-office-chair-desk.jpg'); ?>
                <?php if ($introPhoto !== null): ?>
                    <img src="<?= htmlspecialchars($introPhoto, ENT_QUOTES, 'UTF-8') ?>" alt="<?= locale_html('home_workstation_alt') ?>">
                <?php else: ?>
                    <span class="furniture-photo-placeholder" aria-hidden="true"></span>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section id="categories" class="category home-categories">
        <div class="home-category-intro">
            <span class="home-category-eyebrow"><?= locale_html('ui_explore_the_collection') ?></span>
            <h2 class="title">
                <span><?= locale_html('ui_shop_by_category') ?></span>
            </h2>
            <p class="home-category-description"><?= locale_html('ui_discover_furniture_for_living_working_and_every_space_in') ?></p>
        </div>

        <div class="box-container">
            <?php if ($homeCatalogError !== null): ?>
                <p class="shop-empty-state"><?= locale_html('ui_categories_are_currently_unavailable') ?></p>
            <?php elseif ($categories === []): ?>
                <p class="shop-empty-state"><?= locale_html('ui_no_categories_have_been_added_yet') ?></p>
            <?php else: ?>
                <?php foreach ($categories as $category): ?>
                    <?php
                    $categorySlug = (string) ($category['slug'] ?? '');
                    $categoryUrl = app_url('shop.php') . '?category=' . rawurlencode($categorySlug);
                    $categoryCardClass = $categoryCardClasses[$categorySlug] ?? '';
                    ?>
                    <a href="<?= htmlspecialchars($categoryUrl, ENT_QUOTES, 'UTF-8') ?>" class="box category-card<?= $categoryCardClass !== '' ? ' ' . htmlspecialchars($categoryCardClass, ENT_QUOTES, 'UTF-8') : '' ?>">
                        <span class="category-card-icon" aria-hidden="true">
                            <?php $categoryIcon = furniture_media_url('static/' . ($categoryIcons[$categorySlug] ?? 'categories/icon-1.png')); ?>
                            <?php if ($categoryIcon !== null): ?>
                                <img src="<?= htmlspecialchars($categoryIcon, ENT_QUOTES, 'UTF-8') ?>" alt="">
                            <?php else: ?>
                                <i class="bi bi-grid" aria-hidden="true"></i>
                            <?php endif; ?>
                        </span>
                        <h3><?= htmlspecialchars((string) ($category['name'] ?? translate('category_unnamed')), ENT_QUOTES, 'UTF-8') ?></h3>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($homeCatalogError === null && $featuredProducts !== []): ?>
        <section class="products home-products home-featured-products">
            <h2 class="title">
                <span><?= locale_html('ui_featured_products') ?></span>
            </h2>
            <div class="box-container">
                <?php foreach ($featuredProducts as $product): ?>
                    <?php $renderProductCard($product); ?>
                <?php endforeach; ?>
            </div>
        </section>
    <?php elseif ($homeCatalogError === null): ?>
        <section class="products home-products home-featured-products">
            <h2 class="title">
                <span><?= locale_html('ui_featured_products') ?></span>
            </h2>
            <p class="shop-empty-state"><?= locale_html('ui_featured_products_are_not_available_right_now') ?></p>
        </section>
    <?php endif; ?>

    <section class="home-ordering-guide" aria-labelledby="home-ordering-guide-title">
        <div class="home-ordering-guide-inner">
            <h2 id="home-ordering-guide-title"><?= locale_html('ui_how_furnishme_works') ?></h2>
            <p><?= locale_html('ui_from_finding_a_piece_you_like_to_placing_your_order_here') ?></p>

            <div class="home-ordering-steps">
                <article class="home-ordering-step">
                    <span class="home-ordering-step-number" aria-hidden="true">01</span>
                    <h3><?= locale_html('ui_browse_and_choose') ?></h3>
                    <p><?= locale_html('ui_explore_furniture_categories_review_product_details_and') ?></p>
                </article>

                <article class="home-ordering-step">
                    <span class="home-ordering-step-number" aria-hidden="true">02</span>
                    <h3><?= locale_html('ui_sign_in_and_order') ?></h3>
                    <p><?= locale_html('ui_add_available_items_to_your_cart_then_sign_in_and_enter') ?></p>
                </article>

                <article class="home-ordering-step">
                    <span class="home-ordering-step-number" aria-hidden="true">03</span>
                    <h3><?= locale_html('ui_pay_on_delivery') ?></h3>
                    <p><?= locale_html('ui_payment_is_collected_on_delivery_you_can_check_your_orde') ?></p>
                </article>
            </div>
        </div>
    </section>

    <?php if ($homeCatalogError !== null): ?>
        <section class="products">
            <h1 class="title"><span><?= locale_html('hero_catalogue') ?></span></h1>
            <p class="shop-empty-state"><?= htmlspecialchars($homeCatalogError, ENT_QUOTES, 'UTF-8') ?></p>
        </section>
    <?php endif; ?>

    </main>

    <?php include(__DIR__ . '/../components/footer.php'); ?>
    <?php include(__DIR__ . '/../components/js.php'); ?>
    <script data-locale-messages="<?= locale_script_messages(['ui_this_collection_image_is_unavailable_please_try_another', 'ui_pause_slideshow', 'ui_play_slideshow']) ?>" src="<?= htmlspecialchars(app_url('js/home-hero-slider.js'), ENT_QUOTES, 'UTF-8') ?>?v=<?= filemtime(__DIR__ . '/js/home-hero-slider.js') ?>" defer></script>

</body>

</html>
