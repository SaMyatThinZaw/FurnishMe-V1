<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../components/furniture-media.php';
?>
<!DOCTYPE html>
<html lang="<?= app_locale() ?>">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= locale_html('about') ?> | FurnishMe</title>
    <?php include(__DIR__ . '/../components/css.php'); ?>

</head>

<body class="about-page storefront-page">
    <?php include(__DIR__ . '/../components/header.php'); ?>

    <?php include(__DIR__ . '/../components/navbar.php'); ?>

    <main class="about-main storefront-main">
        <section class="storefront-page-header" aria-labelledby="about-page-title">
            <h1 class="storefront-page-title" id="about-page-title"><?= locale_html('ui_about_furnishme') ?></h1>
        </section>

        <section class="about-intro" aria-labelledby="about-intro-title">
            <div class="about-media">
                <?php $aboutPhoto = furniture_media_url('static/catalog/products/desks/fm-dsk-001-white-workstation-desk.jpg'); ?>
                <?php if ($aboutPhoto !== null): ?>
                    <img src="<?= htmlspecialchars($aboutPhoto, ENT_QUOTES, 'UTF-8') ?>" alt="<?= locale_html('about_workstation_alt') ?>">
                <?php else: ?>
                    <span class="furniture-photo-placeholder" aria-hidden="true"></span>
                <?php endif; ?>
            </div>

            <div class="about-copy">
                <p class="about-eyebrow"><?= locale_html('ui_welcome_to_furnishme') ?></p>
                <h2 id="about-intro-title"><?= locale_html('ui_furniture_for_the_way_you_live_and_work') ?></h2>
                <p><?= locale_html('ui_discover_furniture_for_your_home_and_workspace_furnishme') ?></p>

                <section class="about-purpose" aria-labelledby="about-purpose-title">
                    <h3 id="about-purpose-title"><?= locale_html('ui_our_purpose') ?></h3>
                    <p><?= locale_html('ui_making_furniture_shopping_simple_clear_and_convenient') ?></p>
                </section>

                <div class="about-actions">
                    <a href="<?= htmlspecialchars(app_url('shop.php'), ENT_QUOTES, 'UTF-8') ?>" class="about-primary-action"><?= locale_html('ui_browse_furniture') ?></a>
                    <a href="<?= htmlspecialchars(app_url('contact.php'), ENT_QUOTES, 'UTF-8') ?>" class="about-secondary-action"><?= locale_html('ui_contact_us') ?></a>
                </div>
            </div>
        </section>

        <section class="about-why" aria-labelledby="about-why-title">
            <h2 id="about-why-title"><?= locale_html('ui_why_furnishme') ?></h2>
            <div class="about-why-list">
                <div class="about-why-item">
                    <i class="bi bi-house-door" aria-hidden="true"></i>
                    <h3><?= locale_html('ui_furniture_for_every_space') ?></h3>
                    <p><?= locale_html('ui_explore_furniture_for_home_and_office') ?></p>
                </div>
                <div class="about-why-item">
                    <i class="bi bi-tag" aria-hidden="true"></i>
                    <h3><?= locale_html('ui_clear_product_information') ?></h3>
                    <p><?= locale_html('ui_view_product_details_prices_and_availability') ?></p>
                </div>
                <div class="about-why-item">
                    <i class="bi bi-bag" aria-hidden="true"></i>
                    <h3><?= locale_html('ui_convenient_ordering') ?></h3>
                    <p><?= locale_html('ui_order_with_cash_on_delivery_and_track_your_order_status') ?></p>
                </div>
            </div>
        </section>

        <section class="about-why about-identity" aria-labelledby="identity-title">
            <h2 id="identity-title"><?= locale_html('info_tagline') ?></h2>
            <?php foreach (['vision', 'mission'] as $section): ?>
                <h3><span lang="en"><?= htmlspecialchars(translate('info_' . $section, [], 'en'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                    <span lang="my"><?= htmlspecialchars(translate('info_' . $section, [], 'my'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span></h3>
                <p lang="en"><?= htmlspecialchars(translate('info_' . $section . '_body', [], 'en'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
                <p lang="my"><?= htmlspecialchars(translate('info_' . $section . '_body', [], 'my'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
            <?php endforeach; ?>
            <h3><span lang="en"><?= htmlspecialchars(translate('info_values', [], 'en'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                <span lang="my"><?= htmlspecialchars(translate('info_values', [], 'my'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span></h3>
            <div class="about-why-list about-values-list">
                <?php foreach (['comfort' => 'bi-patch-check', 'trust' => 'bi-shield-check', 'afford' => 'bi-wallet2', 'care' => 'bi-heart', 'practical' => 'bi-tools', 'improve' => 'bi-arrow-repeat'] as $value => $icon): ?>
                    <div class="about-why-item">
                        <i class="bi <?= $icon ?>" aria-hidden="true"></i>
                        <h3><span lang="en"><?= htmlspecialchars(translate('value_' . $value, [], 'en'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                            <span lang="my"><?= htmlspecialchars(translate('value_' . $value, [], 'my'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span></h3>
                        <p lang="en"><?= htmlspecialchars(translate('value_' . $value . '_body', [], 'en'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
                        <p lang="my"><?= htmlspecialchars(translate('value_' . $value . '_body', [], 'my'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <?php $businessInformationTitle = translate('ui_get_in_touch'); include __DIR__ . '/../components/business_information.php'; ?>
    </main>

    <?php include(__DIR__ . '/../components/footer.php'); ?>
    <?php include(__DIR__ . '/../components/js.php'); ?>

</body>

</html>
