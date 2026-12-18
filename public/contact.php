<?php
require_once __DIR__ . '/../app/bootstrap.php';

$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$formValues = [
    'name' => '',
    'email' => '',
    'phone' => '',
    'subject' => '',
    'message' => '',
];
$formErrors = [];
$formError = '';
$successMessage = '';
$contactAvailable = false;
$contactAvailabilityError = false;

if ($requestMethod === 'GET' && isset($_SESSION['user_id']) && filter_var($_SESSION['user_id'], FILTER_VALIDATE_INT) !== false) {
    try {
        $accountStatement = $pdo->prepare('SELECT username, email FROM users WHERE id = :user_id LIMIT 1');
        $accountStatement->execute(['user_id' => (int) $_SESSION['user_id']]);
        $account = $accountStatement->fetch(PDO::FETCH_ASSOC);
        if ($account !== false) {
            $formValues['name'] = trim((string) ($account['username'] ?? ''));
            $formValues['email'] = trim((string) ($account['email'] ?? ''));
        }
    } catch (PDOException $exception) {
        error_log('Contact account defaults could not be loaded.');
    }
}

try {
    $contactAvailable = contact_table_available($pdo);
} catch (PDOException $exception) {
    error_log('Contact storage availability check failed.');
    $contactAvailabilityError = true;
}

if ($requestMethod === 'POST') {
    require_abuse_budget('contact');
    foreach (array_keys($formValues) as $field) {
        $postedValue = $_POST[$field] ?? '';
        if (is_array($postedValue)) {
            $formValues[$field] = '';
            $formErrors[$field] = translate('ui_this_field_is_invalid');
            continue;
        }

        $formValues[$field] = trim((string) $postedValue);
    }

    $honeypotValue = array_key_exists('contact_company', $_POST) ? $_POST['contact_company'] : '';
    if (!is_string($honeypotValue) || trim($honeypotValue) !== '') {
        $formError = translate('ui_your_message_could_not_be_submitted');
    }

    $csrfToken = $_POST['csrf_token'] ?? null;
    if (!is_string($csrfToken) || !csrf_verify($csrfToken)) {
        $formError = translate('ui_your_message_could_not_be_submitted_please_refresh_and_t');
        http_response_code(403);
    }

    if ($formError === '') {
        if (contact_submission_cooldown_remaining() > 0) {
            $formError = translate('ui_please_wait_a_moment_before_sending_another_message');
        }
    }

    if ($formError === '') {
        if (!$contactAvailable) {
            $formError = $contactAvailabilityError
                ? translate('ui_message_submission_is_temporarily_unavailable_please_try')
                : translate('contact_inbox_pending');
        }
    }

    if ($formError === '') {
        if ($formValues['name'] === '') {
            $formErrors['name'] = translate('ui_please_enter_your_name');
        } elseif (mb_strlen($formValues['name']) > 100) {
            $formErrors['name'] = translate('ui_name_must_be_100_characters_or_fewer');
        }

        if ($formValues['email'] === '') {
            $formErrors['email'] = translate('ui_please_enter_your_email_address');
        } elseif (mb_strlen($formValues['email']) > 190) {
            $formErrors['email'] = translate('ui_email_must_be_190_characters_or_fewer');
        } elseif (!filter_var($formValues['email'], FILTER_VALIDATE_EMAIL)) {
            $formErrors['email'] = translate('ui_please_enter_a_valid_email_address');
        }

        if ($formValues['subject'] === '') {
            $formErrors['subject'] = translate('ui_please_enter_a_subject');
        } elseif (mb_strlen($formValues['subject']) > 180) {
            $formErrors['subject'] = translate('ui_subject_must_be_180_characters_or_fewer');
        }

        if ($formValues['message'] === '') {
            $formErrors['message'] = translate('ui_please_write_your_message');
        } elseif (mb_strlen($formValues['message']) < 5) {
            $formErrors['message'] = translate('ui_message_must_be_at_least_5_characters_long');
        } elseif (mb_strlen($formValues['message']) > 5000) {
            $formErrors['message'] = translate('ui_message_must_be_5_000_characters_or_fewer');
        }

        if (($formValues['phone'] !== '') && mb_strlen($formValues['phone']) > 32) {
            $formErrors['phone'] = translate('ui_phone_number_must_be_32_characters_or_fewer');
        }
    }

    if ($formError === '' && $formErrors === []) {
        $payload = [
            'name' => $formValues['name'],
            'email' => $formValues['email'],
            'phone' => $formValues['phone'],
            'subject' => $formValues['subject'],
            'message' => $formValues['message'],
        ];

        try {
            if (contact_insert_message($pdo, $payload)) {
                $_SESSION['contact_success_message'] = 'Your message has been received.';
                $_SESSION['contact_message_cooldown_until'] = time() + 30;
                header('Location: ' . app_url('contact.php') . '?status=sent');
                exit;
            }
        } catch (PDOException $exception) {
            error_log('Contact message submission failed.');
        }

        $formError = translate('ui_we_could_not_save_your_message_right_now_please_try_agai');
    }
}

if (isset($_GET['status']) && $_GET['status'] === 'sent') {
    $successMessage = ($_SESSION['contact_success_message'] ?? '') === 'Your message has been received.'
        ? translate('contact_received') : '';
    unset($_SESSION['contact_success_message']);
}

?>
<!DOCTYPE html>
<html lang="<?= app_locale() ?>">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= locale_html('contact') ?></title>
    <?php include(__DIR__ . '/../components/css.php'); ?>
</head>

<body class="contact-page storefront-page">

    <?php include(__DIR__ . '/../components/header.php'); ?>


    <?php include(__DIR__ . '/../components/navbar.php'); ?>


    <main class="contact-main storefront-main">
        <section class="storefront-page-header" aria-labelledby="contact-page-title">
            <h1 class="storefront-page-title" id="contact-page-title"><?= locale_html('ui_get_in_touch') ?></h1>
            <p class="storefront-page-description"><?= locale_html('ui_send_us_a_message_about_products_or_orders') ?></p>
        </section>

        <div class="contact">
            <form method="post" action="contact.php" class="contact-form" aria-labelledby="contact-page-title" novalidate>
                <?php if ($formError !== ''): ?>
                    <p class="contact-form-errors"><?= htmlspecialchars($formError, ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
                <?php if ($successMessage !== ''): ?>
                    <p class="contact-success"><?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
                <?php if (!$contactAvailable): ?>
                    <p class="contact-form-errors"><?= $contactAvailabilityError ? translate('ui_message_submission_is_temporarily_unavailable_please_try') : translate('contact_inbox_pending') ?></p>
                <?php endif; ?>

                <?= csrf_field() ?>
                <div class="contact-honeypot" aria-hidden="true">
                    <label for="contact_company"><?= locale_html('ui_leave_this_blank') ?></label>
                    <input id="contact_company" name="contact_company" type="text" tabindex="-1" autocomplete="off">
                </div>

                <?php if (current_account_role() !== null): ?>
                    <p class="contact-identity-note"><?= locale_html('ui_you_can_use_different_contact_details_for_this_message_y') ?></p>
                <?php endif; ?>

                <div class="contact-form-grid">
                    <div class="contact-field">
                        <label for="contact_name"><?= locale_html('ui_name') ?></label>
                        <input id="contact_name" type="text" name="name" value="<?= htmlspecialchars($formValues['name'], ENT_QUOTES, 'UTF-8') ?>" maxlength="100" autocomplete="name" aria-invalid="<?= isset($formErrors['name']) ? 'true' : 'false' ?>"<?= isset($formErrors['name']) ? ' aria-describedby="contact_name_error"' : '' ?>>
                        <?php if (isset($formErrors['name'])): ?><span class="contact-field-error" id="contact_name_error"><?= htmlspecialchars($formErrors['name'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                    </div>

                    <div class="contact-field">
                        <label for="contact_email"><?= locale_html('ui_email') ?></label>
                        <input id="contact_email" type="email" name="email" value="<?= htmlspecialchars($formValues['email'], ENT_QUOTES, 'UTF-8') ?>" maxlength="190" autocomplete="email" aria-invalid="<?= isset($formErrors['email']) ? 'true' : 'false' ?>"<?= isset($formErrors['email']) ? ' aria-describedby="contact_email_error"' : '' ?>>
                        <?php if (isset($formErrors['email'])): ?><span class="contact-field-error" id="contact_email_error"><?= htmlspecialchars($formErrors['email'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                    </div>

                    <div class="contact-field">
                        <label for="contact_phone"><?= locale_html('ui_phone_number') ?> <span><?= locale_html('ui_optional') ?></span></label>
                        <input id="contact_phone" type="tel" name="phone" value="<?= htmlspecialchars($formValues['phone'], ENT_QUOTES, 'UTF-8') ?>" maxlength="32" autocomplete="tel" aria-invalid="<?= isset($formErrors['phone']) ? 'true' : 'false' ?>"<?= isset($formErrors['phone']) ? ' aria-describedby="contact_phone_error"' : '' ?>>
                        <?php if (isset($formErrors['phone'])): ?><span class="contact-field-error" id="contact_phone_error"><?= htmlspecialchars($formErrors['phone'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                    </div>

                    <div class="contact-field">
                        <label for="contact_subject"><?= locale_html('ui_subject') ?></label>
                        <input id="contact_subject" type="text" name="subject" value="<?= htmlspecialchars($formValues['subject'], ENT_QUOTES, 'UTF-8') ?>" maxlength="180" autocomplete="off" aria-invalid="<?= isset($formErrors['subject']) ? 'true' : 'false' ?>"<?= isset($formErrors['subject']) ? ' aria-describedby="contact_subject_error"' : '' ?>>
                        <?php if (isset($formErrors['subject'])): ?><span class="contact-field-error" id="contact_subject_error"><?= htmlspecialchars($formErrors['subject'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                    </div>

                    <div class="contact-field contact-field-wide">
                        <label for="contact_message"><?= locale_html('contact_message_label') ?></label>
                        <textarea id="contact_message" name="message" rows="5" maxlength="5000" aria-invalid="<?= isset($formErrors['message']) ? 'true' : 'false' ?>"<?= isset($formErrors['message']) ? ' aria-describedby="contact_message_error"' : '' ?>><?= htmlspecialchars($formValues['message'], ENT_QUOTES, 'UTF-8') ?></textarea>
                        <?php if (isset($formErrors['message'])): ?><span class="contact-field-error" id="contact_message_error"><?= htmlspecialchars($formErrors['message'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                    </div>
                </div>

                <button type="submit" class="contact-submit" <?= !$contactAvailable ? 'disabled' : '' ?>><?= locale_html('ui_send_message') ?></button>
            </form>

            <div class="contact-support">
                <?php $businessInformationTitle = translate('contact_support'); include __DIR__ . '/../components/business_information.php'; ?>
                <figure class="contact-location">
                    <div class="contact-location-preview">
                        <iframe class="contact-location-frame" src="https://maps.google.com/maps?q=Yangon%2C%20Myanmar&amp;z=11&amp;output=embed" title="<?= locale_html('contact_map_title') ?>" loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe>
                    </div>
                </figure>
            </div>
        </div>

        <aside class="contact-help" aria-labelledby="contact-help-title">
            <h2 id="contact-help-title"><?= locale_html('ui_how_can_we_help') ?></h2>
            <div class="contact-help-topics">
                <div class="contact-help-topic">
                    <h3><?= locale_html('ui_product_questions') ?></h3>
                    <p><?= locale_html('ui_ask_about_furniture_details_and_availability') ?></p>
                </div>
                <div class="contact-help-topic">
                    <h3><?= locale_html('ui_ordering') ?></h3>
                    <p><?= locale_html('ui_questions_about_ordering_and_cash_on_delivery') ?></p>
                </div>
                <div class="contact-help-topic">
                    <h3><?= locale_html('ui_existing_orders') ?></h3>
                    <?php $ordersLink = '<a href="' . htmlspecialchars(app_url('orders.php'), ENT_QUOTES, 'UTF-8') . '">' . locale_html('ui_my_orders') . '</a>'; ?>
                    <p><?= str_replace('{orders}', $ordersLink, locale_html('contact_order_guidance')) ?></p>
                </div>
            </div>
        </aside>

    </main>

    <?php include(__DIR__ . '/../components/footer.php'); ?>

    <?php include(__DIR__ . '/../components/js.php'); ?>

</body>

</html>
