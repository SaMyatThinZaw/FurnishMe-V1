<!-- navbar start  -->

<?php $navbarRole = current_account_role(); ?>
<div id="navigation-backdrop" class="navigation-backdrop" hidden></div>
<nav id="site-navigation" class="navbar<?= $navbarRole === 'admin' ? ' navbar-admin' : ($navbarRole === null ? ' navbar-guest' : '') ?>" aria-label="<?= locale_html('ui_primary_navigation') ?>" inert>
    <button type="button" id="closer" aria-label="<?= locale_html('ui_close_menu') ?>" aria-controls="site-navigation"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
    <?php if ($navbarRole === 'admin'): ?>
        <div class="navbar-customer-content">
        <span style="padding: 4px 8px; font-size: 12px; line-height: 1.4; color: #5e473e; opacity: .75;"><?= locale_html('ui_administration') ?></span>
        <a class="navbar-admin-link" href="<?= htmlspecialchars(app_url('admin/index.php'), ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-grid-1x2" aria-hidden="true"></i><?= locale_html('ui_dashboard') ?></a>
        <a class="navbar-admin-link" href="<?= htmlspecialchars(app_url('profile.php'), ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-person-gear" aria-hidden="true"></i><?= locale_html('ui_account_settings') ?></a>
        <span style="padding: 4px 8px; font-size: 12px; line-height: 1.4; color: #5e473e; opacity: .75;"><?= locale_html('ui_storefront_preview') ?></span>
        <a class="navbar-admin-link" href="<?= htmlspecialchars(app_url('index.php'), ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-house" aria-hidden="true"></i><?= locale_html('home') ?></a>
        <a class="navbar-admin-link" href="<?= htmlspecialchars(app_url('shop.php'), ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-bag" aria-hidden="true"></i><?= locale_html('shop') ?></a>
        <a class="navbar-admin-link" href="<?= htmlspecialchars(app_url('about.php'), ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-info-circle" aria-hidden="true"></i><?= locale_html('about') ?></a>
        <a class="navbar-admin-link" href="<?= htmlspecialchars(app_url('contact.php'), ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-envelope" aria-hidden="true"></i><?= locale_html('contact') ?></a>
        <form action="<?= htmlspecialchars(app_url('logout.php'), ENT_QUOTES, 'UTF-8') ?>" method="post" class="navbar-logout-form" data-logout-form>
            <?= csrf_field() ?>
            <button type="submit" class="navbar-logout-button"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><?= locale_html('ui_log_out') ?></button>
        </form>
        </div>
    <?php else: ?>
        <div class="navbar-customer-content">
        <?php if ($navbarRole === null): ?>
        <div class="navbar-welcome">
            <h2><?= locale_html('ui_welcome_to_furnishme') ?></h2>
            <p><?= locale_html('ui_your_next_favourite_piece_awaits') ?></p>
            <div class="navbar-welcome-actions">
            <a class="navbar-welcome-action navbar-welcome-primary" href="<?= htmlspecialchars(app_url('register.php'), ENT_QUOTES, 'UTF-8') ?>"><?= locale_html('ui_create_an_account') ?></a>
            <a class="navbar-welcome-action navbar-welcome-secondary" href="<?= htmlspecialchars(app_url('login.php'), ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-box-arrow-in-right" aria-hidden="true"></i><?= locale_html('ui_log_in') ?></a>
            </div>
        </div>
        <?php endif; ?>
        <span style="padding: 4px 8px; font-size: 12px; line-height: 1.4; color: #5e473e; opacity: .75; flex-shrink: 0;"><?= locale_html('ui_storefront') ?></span>
        <a class="navbar-admin-link" href="<?= htmlspecialchars(app_url('index.php'), ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-house" aria-hidden="true"></i><?= locale_html('home') ?></a>
        <a class="navbar-admin-link" href="<?= htmlspecialchars(app_url('shop.php'), ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-bag" aria-hidden="true"></i><?= locale_html('shop') ?></a>
        <a class="navbar-admin-link" href="<?= htmlspecialchars(app_url('about.php'), ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-info-circle" aria-hidden="true"></i><?= locale_html('about') ?></a>
        <a class="navbar-admin-link" href="<?= htmlspecialchars(app_url('contact.php'), ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-envelope" aria-hidden="true"></i><?= locale_html('contact') ?></a>
        <span style="padding: 4px 8px; font-size: 12px; line-height: 1.4; color: #5e473e; opacity: .75; flex-shrink: 0;"><?= locale_html($navbarRole === 'customer' ? 'ui_my_account' : 'ui_account') ?></span>
        <a class="navbar-admin-link" href="<?= htmlspecialchars(app_url('cart.php'), ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-cart" aria-hidden="true"></i><span data-nav-cart-count><?= locale_html('cart_nav_count', ['count' => cart_total_units()]) ?></span></a>
        <?php if ($navbarRole === 'customer'): ?>
            <a class="navbar-admin-link" href="<?= htmlspecialchars(app_url('account.php'), ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-person" aria-hidden="true"></i><?= locale_html('ui_my_account') ?></a>
            <a class="navbar-admin-link" href="<?= htmlspecialchars(app_url('orders.php'), ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-clipboard" aria-hidden="true"></i><?= locale_html('ui_my_orders') ?></a>
            <form action="<?= htmlspecialchars(app_url('logout.php'), ENT_QUOTES, 'UTF-8') ?>" method="post" class="navbar-logout-form" data-logout-form>
                <?= csrf_field() ?>
                <button type="submit" class="navbar-logout-button"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><?= locale_html('ui_log_out') ?></button>
            </form>
        <?php endif; ?>
        </div>
    <?php endif; ?>
</nav>

<!-- navbar end  -->
