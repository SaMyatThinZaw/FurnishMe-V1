<?php
require_once __DIR__ . '/../app/bootstrap.php';
?>
<!DOCTYPE html>
<html lang="<?= app_locale() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= locale_html('info_title') ?> | FurnishMe</title>
    <?php include __DIR__ . '/../components/css.php'; ?>
</head>
<body class="storefront-page information-page">
    <?php include __DIR__ . '/../components/header.php'; ?>
    <?php include __DIR__ . '/../components/navbar.php'; ?>
    <main class="about-main storefront-main">
        <section class="storefront-page-header">
            <h1 class="storefront-page-title"><?= locale_html('info_title') ?></h1>
        </section>
        <?php foreach (['terms', 'privacy', 'delivery', 'payment', 'returns', 'warranty'] as $topic): ?>
            <section class="about-why" id="<?= htmlspecialchars($topic, ENT_QUOTES, 'UTF-8') ?>">
                <h2><?= locale_html('info_' . $topic) ?></h2>
                <p><?= locale_html('info_' . $topic . '_body') ?></p>
            </section>
        <?php endforeach; ?>
        <section class="about-why" id="faq">
            <h2><?= locale_html('info_faq') ?></h2>
            <?php foreach (['browse', 'order', 'payment', 'view', 'edit', 'cancel', 'return', 'language', 'contact'] as $question): ?>
                <h3><?= locale_html('faq_' . $question . '_q') ?></h3>
                <p><?= locale_html('faq_' . $question . '_a') ?></p>
            <?php endforeach; ?>
            <p><a href="<?= htmlspecialchars(app_url('contact.php'), ENT_QUOTES, 'UTF-8') ?>"><?= locale_html('info_contact') ?></a></p>
        </section>
    </main>
    <?php include __DIR__ . '/../components/footer.php'; ?>
    <?php include __DIR__ . '/../components/js.php'; ?>
</body>
</html>
