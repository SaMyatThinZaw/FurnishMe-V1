<?php

require_once __DIR__ . '/furniture-media.php';
$headerLogoUrl = furniture_media_url('static/brand/furnishme-logo-walnut.png');
$headerRole = current_account_role();
?>

<!-- header section starts  -->

<header class="header">
    <a href="<?= htmlspecialchars(app_url('index.php'), ENT_QUOTES, 'UTF-8') ?>" class="logo" aria-label="<?= locale_html('ui_furnishme_home') ?>">
<?php if ($headerLogoUrl !== null): ?>
            <img data-image-fallback="brand" src="<?= htmlspecialchars($headerLogoUrl, ENT_QUOTES, 'UTF-8') ?>" srcset="<?= htmlspecialchars(responsive_image_srcset('static/brand/furnishme-logo-walnut.png'), ENT_QUOTES, 'UTF-8') ?>" sizes="220px" alt="FurnishMe" width="2172" height="724">
        <?php else: ?>
            <span class="fm-brand-fallback">FurnishMe</span>
        <?php endif; ?>
    </a>

    <form id="header-search-form" action="<?= htmlspecialchars(app_url('shop.php'), ENT_QUOTES, 'UTF-8') ?>" method="get" class="search-form" aria-label="<?= locale_html('ui_search_products') ?>">
        <input type="search" placeholder="<?= locale_html('ui_search_furniture') ?>" aria-label="<?= locale_html('ui_search_furniture') ?>" id="search-box" name="search" maxlength="100" value="<?= htmlspecialchars(isset($searchTerm) ? $searchTerm : '', ENT_QUOTES, 'UTF-8') ?>">
        <button type="submit" aria-label="<?= locale_html('search') ?>"><i class="bi bi-search" aria-hidden="true"></i><span><?= locale_html('search') ?></span></button>
    </form>

    <div class="icons">
        <?php require __DIR__ . '/language_switch.php'; ?>
        <?php if ($headerRole !== 'admin'): ?>
            <a href="<?= htmlspecialchars(app_url('cart.php'), ENT_QUOTES, 'UTF-8') ?>" id="cart-btn" class="header-cart-link header-link" aria-label="<?= locale_html(cart_total_units() === 1 ? 'cart_link_one' : 'cart_link_many', ['count' => cart_total_units()]) ?>">
                <i class="bi bi-cart3" aria-hidden="true"></i>
                <span class="header-cart-count" aria-hidden="true"><?= cart_total_units() ?></span>
            </a>
        <?php endif; ?>

        <?php if ($headerRole !== null && isset($_SESSION['username'])): ?>
            <?php if ($headerRole === 'admin'): ?>
            <div class="header-user" aria-label="<?= locale_html('ui_current_user') ?>">
                <i class="bi bi-person" aria-hidden="true"></i>

                <span class="header-username">
                    <?= htmlspecialchars($_SESSION['username'], ENT_QUOTES, 'UTF-8') ?>
                </span>

                <span class="header-role">
                    (<?= locale_html('ui_admin') ?>)
                </span>
            </div>
                <a href="<?= htmlspecialchars(app_url('admin/index.php'), ENT_QUOTES, 'UTF-8') ?>" class="header-link header-admin-link" aria-label="<?= locale_html('ui_open_administrator_dashboard') ?>"><?= locale_html('ui_dashboard') ?></a>
            <?php else: ?>
                <a href="<?= htmlspecialchars(app_url('account.php'), ENT_QUOTES, 'UTF-8') ?>" class="header-user header-customer-account" aria-label="<?= locale_html('ui_my_account') ?>" title="<?= locale_html('ui_my_account') ?>">
                    <i class="bi bi-person" aria-hidden="true"></i>
                    <span class="header-username"><?= htmlspecialchars($_SESSION['username'], ENT_QUOTES, 'UTF-8') ?></span>
                </a>
            <?php endif; ?>

            <form action="<?= htmlspecialchars(app_url('logout.php'), ENT_QUOTES, 'UTF-8') ?>" method="post" class="header-logout-form" data-logout-form>
                <?= csrf_field() ?>
                <button type="submit" id="logout-btn" class="header-logout-button" title="<?= locale_html('ui_log_out') ?>" aria-label="<?= locale_html('ui_log_out') ?>"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><span><?= locale_html('ui_log_out') ?></span></button>
            </form>

        <?php else: ?>
            <a href="<?= htmlspecialchars(app_url('login.php'), ENT_QUOTES, 'UTF-8') ?>" id="login-btn" class="header-link header-login-link" aria-label="<?= locale_html('ui_login') ?>"><i class="bi bi-person" aria-hidden="true"></i></a>
            <a href="<?= htmlspecialchars(app_url('register.php'), ENT_QUOTES, 'UTF-8') ?>" class="header-link header-register-link"><?= locale_html('ui_register') ?></a>
        <?php endif; ?>

        <button type="button" id="menu-btn" class="header-icon-button" aria-label="<?= locale_html('ui_open_navigation') ?>" aria-expanded="false" aria-controls="site-navigation"><i class="bi bi-list" aria-hidden="true"></i></button>
    </div>
</header>
<?php require_once __DIR__ . '/logout_confirmation.php'; ?>

<!-- header section ends  -->
