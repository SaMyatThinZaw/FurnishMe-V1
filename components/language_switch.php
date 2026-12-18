<form method="post"<?= isset($localeSwitchAction) ? ' action="' . htmlspecialchars($localeSwitchAction, ENT_QUOTES, 'UTF-8') . '"' : '' ?> class="locale-switch" aria-label="<?= locale_html('language') ?>">
    <?= csrf_field() ?>
    <button type="submit" name="furnishme_locale" value="my" lang="my" aria-pressed="<?= app_locale() === 'my' ? 'true' : 'false' ?>">မြန်မာ</button>
    <button type="submit" name="furnishme_locale" value="en" lang="en" aria-pressed="<?= app_locale() === 'en' ? 'true' : 'false' ?>">English</button>
</form>
