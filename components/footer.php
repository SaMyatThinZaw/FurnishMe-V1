    <!-- footer section start -->
    <?php $footerRole = current_account_role(); ?>
    <footer>
        <section class="footer<?= $footerRole === 'admin' ? '' : ' footer-with-account' ?>">
            <div class="box-container">
                <?php $footerNavigationIndicator = '<span class="footer-navigation-indicator" aria-hidden="true"></span>'; ?>
                <div class="box">
                    <h3><?= locale_html('ui_quick_links') ?></h3>
                    <a href="<?= htmlspecialchars(app_url('index.php'), ENT_QUOTES, 'UTF-8') ?>"><?= $footerNavigationIndicator ?><?= locale_html('home') ?></a>
                    <a href="<?= htmlspecialchars(app_url('shop.php'), ENT_QUOTES, 'UTF-8') ?>"><?= $footerNavigationIndicator ?><?= locale_html('shop') ?></a>
                    <a href="<?= htmlspecialchars(app_url('index.php#categories'), ENT_QUOTES, 'UTF-8') ?>"><?= $footerNavigationIndicator ?><?= locale_html('ui_browse_categories') ?></a>
                </div>

                <div class="box">
                    <h3><?= locale_html('ui_company') ?></h3>
                    <a href="<?= htmlspecialchars(app_url('about.php'), ENT_QUOTES, 'UTF-8') ?>"><?= $footerNavigationIndicator ?><?= locale_html('about') ?></a>
                    <a href="<?= htmlspecialchars(app_url('contact.php'), ENT_QUOTES, 'UTF-8') ?>"><?= $footerNavigationIndicator ?><?= locale_html('ui_contact_us') ?></a>
                </div>

                <?php if ($footerRole !== 'admin'): ?>
                <div class="box">
                    <h3><?= locale_html('ui_your_account') ?></h3>
                    <?php if ($footerRole === 'customer'): ?>
                    <a href="<?= htmlspecialchars(app_url('account.php'), ENT_QUOTES, 'UTF-8') ?>"><?= $footerNavigationIndicator ?><?= locale_html('ui_my_account') ?></a>
                    <a href="<?= htmlspecialchars(app_url('orders.php'), ENT_QUOTES, 'UTF-8') ?>"><?= $footerNavigationIndicator ?><?= locale_html('ui_my_orders') ?></a>
                    <?php else: ?>
                    <a href="<?= htmlspecialchars(app_url('login.php'), ENT_QUOTES, 'UTF-8') ?>"><?= $footerNavigationIndicator ?><?= locale_html('ui_log_in') ?></a>
                    <a class="footer-register-link" href="<?= htmlspecialchars(app_url('register.php'), ENT_QUOTES, 'UTF-8') ?>"><?= $footerNavigationIndicator ?><?= locale_html('ui_create_an_account') ?></a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <div class="box">
                    <h3><?= locale_html('info_title') ?></h3>
                    <?php foreach (['terms', 'privacy', 'delivery', 'payment', 'returns', 'warranty', 'faq'] as $topic): ?>
                        <a href="<?= htmlspecialchars(app_url('information.php#' . $topic), ENT_QUOTES, 'UTF-8') ?>"><?= $footerNavigationIndicator ?><?= locale_html('info_' . $topic) ?></a>
                    <?php endforeach; ?>
                </div>
                <div class="box footer-help">
                    <h3><?= locale_html('ui_need_assistance') ?></h3>
                    <p><?= locale_html('ui_contact_us_with_questions_about_products_or_orders') ?></p>
                    <a href="<?= htmlspecialchars(app_url('contact.php'), ENT_QUOTES, 'UTF-8') ?>" class="btn footer-cta"><?= locale_html('ui_contact_form') ?></a>
                </div>
            </div>
        </section>

        <section class="credit">
            <?= locale_html('footer_developer_credit', ['brand' => 'FurnishMe', 'name' => 'Sa Myat Thin Zaw']) ?>
        </section>
    </footer>
    <!-- footer section end -->
