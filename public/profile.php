<?php
$deferLocalePreference = true;
require __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/password_policy.php';
retire_identifier_cookie();

$currentAccount = current_session_account();

if ($currentAccount['status'] === 'error') {
    authorization_unavailable();
}

if ($currentAccount['status'] !== 'active') {
    if (session_has_authentication_state($_SESSION)) {
        clear_session_authentication();
    }
    header('Location: ' . app_url('login.php?return_to=profile'));
    exit;
}

$_SESSION['role'] = $currentAccount['role'];
locale_area($currentAccount['role'] === 'admin' ? 'admin' : 'customer');
handle_locale_preference();
$userId = (int) $currentAccount['id'];
$successMessage = '';
$errorMessage = '';
$username = '';
$email = '';
$memberSince = null;
$memberSinceLabel = translate('ui_unavailable');
$attemptedUsername = '';

try {
    $userStatement = $pdo->prepare(
        'SELECT username, email, is_active, created_at
         FROM users
         WHERE id = :user_id
         LIMIT 1'
    );
    $userStatement->execute(['user_id' => $userId]);
    $user = $userStatement->fetch(PDO::FETCH_ASSOC);
    if ($user === false) {
        $errorMessage = translate('ui_your_account_could_not_be_loaded');
    } else {
        $username = (string) ($user['username'] ?? '');
        $email = (string) ($user['email'] ?? '');
        $memberSince = $user['created_at'] ?? null;
        $createdAtValue = trim((string) ($memberSince ?? ''));
        if ($createdAtValue !== '') {
            try {
                $memberSinceDate = new DateTimeImmutable((string) $memberSince);
                $memberSinceLabel = $memberSinceDate->format(app_locale() === 'my' ? 'd-m-Y' : 'F j, Y');
            } catch (Exception $exception) {
                $memberSinceLabel = translate('ui_unavailable');
            }
        }
    }
} catch (PDOException $exception) {
    $errorMessage = translate('ui_your_profile_could_not_be_loaded_at_this_time');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? null;
    if (!is_string($csrfToken) || !csrf_verify($csrfToken)) {
        http_response_code(403);
        $errorMessage = translate('ui_your_session_expired_or_the_security_token_was_invalid_p');
    } else {
        require_abuse_budget('profile', (string) $userId);
        $submittedUsername = $_POST['username'] ?? null;
        $currentPassword = $_POST['current_password'] ?? null;

        if (!is_string($submittedUsername) || !verification_password_valid($currentPassword)) {
            $errorMessage = translate('ui_please_provide_a_valid_username_and_current_password');
        } else {
            $attemptedUsername = trim($submittedUsername);
            $newUsername = $attemptedUsername;
            if ($newUsername === '') {
                $errorMessage = translate('ui_please_enter_a_username');
            } elseif (mb_strlen($newUsername, 'UTF-8') > 100) {
                $errorMessage = translate('ui_username_must_be_100_characters_or_fewer');
            } else {
                $userLookup = $pdo->prepare(
                    'SELECT id, username, email, password_hash, is_active
                     FROM users
                     WHERE id = :user_id
                     LIMIT 1'
                );
                $userLookup->execute(['user_id' => $userId]);
                $currentUser = $userLookup->fetch(PDO::FETCH_ASSOC);

                if ($currentUser === false) {
                    $errorMessage = translate('ui_your_account_could_not_be_found');
                } elseif ((int) ($currentUser['is_active'] ?? 0) !== 1) {
                    $errorMessage = translate('ui_this_account_is_inactive_and_cannot_be_updated');
                } elseif (!password_verify($currentPassword, (string) ($currentUser['password_hash'] ?? ''))) {
                    $errorMessage = translate('ui_the_current_password_is_incorrect');
                } else {
                    $normalizedUsername = $newUsername;
                    if ($normalizedUsername === (string) ($currentUser['username'] ?? '')) {
                        $successMessage = translate('ui_your_username_is_already_up_to_date');
                        $username = $normalizedUsername;
                    } else {
                        $identityLockName = account_identity_lock_name($pdo);
                        $identityLockAcquired = $identityLockName !== null &&
                            account_identity_lock_acquire($pdo, $identityLockName, 10);

                        if (!$identityLockAcquired) {
                            $errorMessage = translate('ui_your_username_could_not_be_saved_right_now_please_try_ag');
                        } else {
                            try {
                                $lockedLookup = $pdo->prepare(
                                    'SELECT id, username, email, is_active
                                     FROM users
                                     WHERE id = :user_id
                                     LIMIT 1'
                                );
                                $lockedLookup->execute(['user_id' => $userId]);
                                $lockedUser = $lockedLookup->fetch(PDO::FETCH_ASSOC);

                                if ($lockedUser === false) {
                                    $errorMessage = translate('ui_your_account_could_not_be_found');
                                } elseif ((int) ($lockedUser['is_active'] ?? 0) !== 1) {
                                    $errorMessage = translate('ui_this_account_is_inactive_and_cannot_be_updated');
                                } else {
                                    $duplicateCheck = $pdo->prepare(
                                        'SELECT id FROM users
                                         WHERE id != :user_id
                                             AND (username = :username_check OR email = :username_check_again)
                                         LIMIT 1'
                                    );
                                    $duplicateCheck->execute([
                                        ':user_id' => $userId,
                                        ':username_check' => $normalizedUsername,
                                        ':username_check_again' => $normalizedUsername,
                                    ]);
                                    if ($duplicateCheck->fetch() !== false) {
                                        $errorMessage = translate('ui_that_username_is_already_in_use_please_choose_a_differen');
                                    } else {
                                        $updateStatement = $pdo->prepare(
                                            'UPDATE users SET username = :username, updated_at = CURRENT_TIMESTAMP WHERE id = :user_id AND is_active = 1'
                                        );
                                        $updateStatement->execute([
                                            'username' => $normalizedUsername,
                                            'user_id' => $userId,
                                        ]);

                                        if ($updateStatement->rowCount() === 0) {
                                            $errorMessage = translate('ui_this_username_could_not_be_saved_please_try_again');
                                        } else {
                                            // The UPDATE is committed. A later session failure must not invite another write.
                                            $_SESSION['username'] = $normalizedUsername;
                                            try {
                                                app_session_persist();
                                            } catch (SessionUnavailable $exception) {
                                                session_unavailable(translate('display_account_saved_session_unconfirmed'));
                                            }

                                            $username = (string) $normalizedUsername;
                                            $email = (string) ($currentUser['email'] ?? '');
                                            $successMessage = translate('ui_your_username_was_updated_successfully');
                                        }
                                    }
                                }
                            } catch (PDOException $exception) {
                                $errorInfo = $exception->errorInfo;
                                if ($exception->getCode() === '23000' && isset($errorInfo[1]) && (int) $errorInfo[1] === 1062) {
                                    $errorMessage = translate('ui_that_username_is_already_in_use_please_choose_a_differen');
                                } else {
                                    $errorMessage = translate('ui_your_username_could_not_be_updated_please_try_again');
                                }
                            } finally {
                                if (!account_identity_lock_release($pdo, $identityLockName)) {
                                    error_log('FurnishMe profile identity lock release could not be confirmed; any completed update remains committed.');
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}

if ($attemptedUsername !== '' && $errorMessage !== '') {
    $username = $attemptedUsername;
} elseif ($username === '' && isset($user)) {
    $username = (string) ($user['username'] ?? '');
}

if ($currentAccount['role'] === 'admin'):
    $adminActiveSection = 'account';
?>
<!DOCTYPE html>
<html lang="<?= app_locale() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= locale_html('ui_account_settings') ?> | FurnishMe</title>
    <?php require_once __DIR__ . '/../components/favicon.php'; ?>
    <link rel="stylesheet" href="<?= htmlspecialchars(shared_stylesheet_url(), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="css/admin.css?v=<?= (int) filemtime(__DIR__ . '/css/admin.css'); ?>">
</head>
<body class="admin-body">
    <div class="admin-shell">
        <?php require __DIR__ . '/../components/admin_sidebar.php'; ?>

        <main class="admin-main admin-account-settings">
            <header class="admin-dash-header admin-page-hero admin-account-header">
                <div class="admin-page-hero-copy">
                    <p class="admin-eyebrow">FurnishMe <?= locale_html('ui_admin') ?></p>
                    <h1><?= locale_html('ui_account_settings') ?></h1>
                    <a class="admin-dashboard-link" href="<?= htmlspecialchars(app_url('admin/index.php'), ENT_QUOTES, 'UTF-8') ?>"><?= locale_html('ui_dashboard') ?></a>
                </div>
            </header>

            <div class="admin-account-grid">
                <section class="admin-panel admin-account-card" aria-labelledby="admin-account-title">
                    <h2 id="admin-account-title"><?= locale_html('ui_change_username') ?></h2>
                    <p class="admin-account-intro"><?= locale_html('ui_update_the_username_used_to_sign_in') ?></p>

                    <?php if ($errorMessage !== ''): ?>
                        <p class="admin-message admin-message-error" role="alert"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p>
                    <?php endif; ?>
                    <?php if ($successMessage !== ''): ?>
                        <p class="admin-message admin-message-success" role="status"><?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8') ?></p>
                    <?php endif; ?>

                    <form class="admin-account-form" action="profile.php" method="post" novalidate>
                        <?= csrf_field(); ?>
                        <div class="admin-account-field">
                            <label for="profile-username"><?= locale_html('ui_username') ?></label>
                            <input id="profile-username" type="text" name="username" maxlength="100" value="<?= htmlspecialchars($username, ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>

                        <div class="admin-account-field">
                            <label for="current-password"><?= locale_html('ui_current_password') ?></label>
                            <input id="current-password" type="password" name="current_password" autocomplete="current-password" aria-describedby="admin-account-password-help" required>
                            <p class="admin-account-help" id="admin-account-password-help"><?= locale_html('ui_required_to_confirm_username_changes') ?></p>
                        </div>

                        <div class="admin-account-actions">
                            <button type="submit" class="admin-btn admin-btn-primary"><?= locale_html('ui_save_username') ?></button>
                        </div>
                    </form>
                </section>

                <section class="admin-panel admin-account-card admin-account-info" aria-labelledby="admin-account-info-title">
                    <h2 id="admin-account-info-title"><?= locale_html('ui_account_information') ?></h2>
                    <dl class="admin-account-info-list">
                        <div class="admin-account-info-row">
                            <dt><?= locale_html('ui_account_role') ?></dt>
                            <dd><span class="admin-account-role"><?= locale_html('ui_administrator') ?></span></dd>
                        </div>
                        <div class="admin-account-info-row">
                            <dt><?= locale_html('ui_email') ?></dt>
                            <dd><?= htmlspecialchars($email !== '' ? $email : translate('ui_unavailable'), ENT_QUOTES, 'UTF-8') ?></dd>
                        </div>
                        <div class="admin-account-info-row">
                            <dt><?= locale_html('ui_member_since') ?></dt>
                            <dd><?= htmlspecialchars($memberSinceLabel, ENT_QUOTES, 'UTF-8') ?></dd>
                        </div>
                    </dl>
                    <p class="admin-account-help admin-account-info-note"><?= locale_html('ui_account_information_is_display_only') ?></p>
                </section>
            </div>
        </main>
    </div>
</body>
</html>
<?php else: ?>
<!DOCTYPE html>
<html lang="<?= app_locale() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= locale_html('ui_my_profile') ?> | FurnishMe</title>
    <?php include __DIR__ . '/../components/css.php'; ?>
    <link rel="stylesheet" href="<?= htmlspecialchars(app_url('css/customer-profile.css'), ENT_QUOTES, 'UTF-8') ?>?v=<?= (int) filemtime(__DIR__ . '/css/customer-profile.css') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(app_url('css/auth-controls.css'), ENT_QUOTES, 'UTF-8') ?>?v=<?= (int) filemtime(__DIR__ . '/css/auth-controls.css') ?>">
    <script data-locale-messages="<?= locale_script_messages(['ui_hide_password', 'ui_show_password']) ?>" src="<?= htmlspecialchars(app_url('js/customer-profile.js'), ENT_QUOTES, 'UTF-8') ?>?v=<?= (int) filemtime(__DIR__ . '/js/customer-profile.js') ?>" defer></script>
</head>
<body class="storefront-page customer-profile-page">
    <?php include __DIR__ . '/../components/header.php'; ?>
    <?php include __DIR__ . '/../components/navbar.php'; ?>

    <main class="storefront-main customer-profile-main">
        <section class="storefront-page-header" aria-labelledby="profile-title">
            <div class="storefront-page-heading-row">
                <div><h1 class="storefront-page-title" id="profile-title"><?= locale_html('ui_my_profile') ?></h1><p class="storefront-page-description"><?= locale_html('ui_manage_your_profile_information') ?></p></div>
                <a class="customer-profile-back" href="<?= htmlspecialchars(app_url('account.php'), ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i><?= locale_html('ui_back_to_account') ?></a>
            </div>
        </section>

        <?php if ($errorMessage !== ''): ?>
            <p class="commerce-message commerce-message-error" role="alert"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
        <?php if ($successMessage !== ''): ?>
            <p class="commerce-message commerce-message-success" role="status"><?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <div class="customer-profile-layout">
            <section class="customer-profile-panel customer-profile-edit" aria-labelledby="profile-edit-title">
                <h2 id="profile-edit-title"><i class="bi bi-pencil-square" aria-hidden="true"></i><?= locale_html('ui_edit_username') ?></h2>
                <form class="customer-profile-form" action="profile.php" method="post" novalidate>
                    <?= csrf_field(); ?>
                    <div class="customer-profile-field">
                        <div class="floating-field">
                            <input id="profile-username" type="text" name="username" autocomplete="username" maxlength="100" value="<?= htmlspecialchars($username, ENT_QUOTES, 'UTF-8') ?>" required placeholder=" ">
                            <label for="profile-username"><?= locale_html('ui_username') ?></label>
                        </div>
                    </div>
                    <div class="customer-profile-field">
                        <div class="password-control floating-field">
                            <input id="current-password" type="password" name="current_password" autocomplete="current-password" aria-describedby="customer-profile-password-help" required placeholder=" ">
                            <label for="current-password"><?= locale_html('ui_current_password') ?></label>
                            <button type="button" class="password-toggle" aria-controls="current-password" aria-label="<?= locale_html('ui_show_password') ?>" hidden><i class="bi bi-eye" aria-hidden="true"></i></button>
                        </div>
                        <p class="customer-profile-help" id="customer-profile-password-help"><?= locale_html('ui_required_to_confirm_your_identity') ?></p>
                    </div>
                    <button type="submit" class="customer-profile-save"><?= locale_html('ui_save_username') ?></button>
                </form>
            </section>
            <section class="customer-profile-panel customer-profile-info" aria-labelledby="profile-info-title">
                <h2 id="profile-info-title"><i class="bi bi-person-circle" aria-hidden="true"></i><?= locale_html('ui_account_information') ?></h2>
                <dl>
                    <div><dt><?= locale_html('ui_email_address') ?></dt><dd><?= htmlspecialchars($email !== '' ? $email : translate('ui_unavailable'), ENT_QUOTES, 'UTF-8') ?></dd></div>
                    <div><dt><?= locale_html('ui_member_since') ?></dt><dd><?= htmlspecialchars($memberSinceLabel, ENT_QUOTES, 'UTF-8') ?></dd></div>
                </dl>
                <p class="customer-profile-help"><?= locale_html('ui_these_account_details_are_read_only') ?></p>
            </section>
        </div>
    </main>

    <?php include __DIR__ . '/../components/footer.php'; ?>
    <?php include __DIR__ . '/../components/js.php'; ?>
</body>
</html>
<?php endif; ?>
