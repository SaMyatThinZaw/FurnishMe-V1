<?php
// The controller supplies $catalogueText and $isCategory.
?>
<?php foreach (['my', 'en'] as $language): ?>
    <div class="admin-product-field">
        <label for="name_<?= $language ?>"><?= locale_html('language_name_' . $language) ?> · <?= locale_html($isCategory ? 'category_name' : 'product_name') ?></label>
        <input type="text" id="name_<?= $language ?>" name="name_<?= $language ?>"
            value="<?= htmlspecialchars($catalogueText['name_' . $language] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
            aria-describedby="catalogue-name-help">
    </div>
<?php endforeach; ?>
<p class="admin-field-help admin-product-field-wide" id="catalogue-name-help"><?= locale_html('ui_enter_at_least_one_name') ?></p>
<?php foreach (['my', 'en'] as $language): ?>
    <div class="admin-product-field admin-product-field-wide">
        <label for="description_<?= $language ?>"><?= locale_html('language_name_' . $language) ?> · <?= locale_html('description') ?></label>
        <textarea id="description_<?= $language ?>" name="description_<?= $language ?>"<?= $isCategory ? ' maxlength="5000"' : '' ?>><?= htmlspecialchars($catalogueText['description_' . $language] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></textarea>
    </div>
<?php endforeach; ?>
