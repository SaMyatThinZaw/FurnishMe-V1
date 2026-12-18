<?php
require __DIR__ . '/../app/bootstrap.php';

$error_message = '';
require_once __DIR__ . '/../app/password_policy.php';
retire_identifier_cookie();
$saved_username_or_email = '';
$returnTargets = [
    'checkout' => 'checkout.php',
    'cart' => 'cart.php',
    'orders' => 'orders.php',
    'account' => 'account.php',
    'profile' => 'profile.php',
];
$submittedReturn = $_POST['return_to'] ?? $_GET['return_to'] ?? '';
$returnTo = is_string($submittedReturn) && isset($returnTargets[$submittedReturn])
    ? $submittedReturn
    : '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? null;

    if (!is_string($csrf_token) || !csrf_verify($csrf_token)) {
        http_response_code(403);
        $error_message = translate('ui_your_session_expired_or_the_security_token_was_invalid_p');
    } elseif (isset($_POST['login'])) {
        $submitted_username_or_email = $_POST['username_or_email'] ?? null;
        $password = $_POST['password'] ?? null;
        require_abuse_budget('login', is_string($submitted_username_or_email) ? $submitted_username_or_email : '');

        if (!is_string($submitted_username_or_email) || !verification_password_valid($password)) {
            $error_message = translate('ui_invalid_username_email_or_password');
        } else {
            $username_or_email = trim($submitted_username_or_email);

            if ($username_or_email === '' || $password === '') {
                $error_message = translate('ui_invalid_username_email_or_password');
            } elseif (mb_strlen($username_or_email, 'UTF-8') > 190) {
                $error_message = translate('ui_username_or_email_must_be_190_characters_or_fewer');
            } else {
                $matchingAccounts = $pdo->prepare(
                    'SELECT id, username, email, password_hash, role, is_active
                    FROM users
                    WHERE username = :username_value OR email = :email_value
                    ORDER BY id ASC
                    LIMIT 2'
                );
                $matchingAccounts->execute([
                    ':username_value' => $username_or_email,
                    ':email_value' => $username_or_email,
                ]);
                $matches = $matchingAccounts->fetchAll(PDO::FETCH_ASSOC);
                $distinctMatches = [];
                foreach ($matches as $match) {
                    $accountId = (int) ($match['id'] ?? 0);
                    if ($accountId > 0) {
                        $distinctMatches[$accountId] = $match;
                    }
                }

                if (count($distinctMatches) > 1) {
                    $error_message = translate('ui_invalid_username_email_or_password');
                } else {
                    $user = count($distinctMatches) === 1 ? current($distinctMatches) : false;

                    $verified = password_verify($password, $user ? $user['password_hash'] : '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
                    if (!$user || !$verified || (int) $user['is_active'] !== 1 || !in_array($user['role'], ['admin', 'customer'], true)) {
                        $error_message = translate('ui_invalid_username_email_or_password');
                    } else {
                        try {
                            app_session_login($user);
                        } catch (SessionUnavailable $exception) {
                            session_unavailable();
                        }

                        if ($user['role'] === 'admin') {
                            $loginDestination = app_url('admin/index.php');
                        } else {
                            $loginDestination = $returnTo === '' ? 'index.php' : $returnTargets[$returnTo];
                        }
                        header('Location: ' . $loginDestination);
                        exit();
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?= app_locale() ?>">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= locale_html('ui_login') ?></title>
    <?php include(__DIR__ . '/../components/css.php'); ?>
    <link rel="stylesheet" href="<?= htmlspecialchars(app_url('css/auth-controls.css'), ENT_QUOTES, 'UTF-8') ?>?v=<?= (int) filemtime(__DIR__ . '/css/auth-controls.css') ?>">
    <script data-locale-messages="<?= locale_script_messages(['ui_hide_password', 'ui_show_password']) ?>" src="<?= htmlspecialchars(app_url('js/customer-profile.js'), ENT_QUOTES, 'UTF-8') ?>?v=<?= (int) filemtime(__DIR__ . '/js/customer-profile.js') ?>" defer></script>

</head>

<body>

    <?php include(__DIR__ . '/../components/header.php'); ?>
    <?php include(__DIR__ . '/../components/navbar.php'); ?>

    <!-- login form start  -->

    <div class="login-form">
        <form action="login.php" method="post">
            <h3><?= locale_html('ui_welcome_back') ?></h3>
            <p class="auth-subtitle"><?= locale_html('ui_log_in_to_your_furnishme_account') ?></p>
            <?php echo csrf_field(); ?>
            <?php if ($returnTo !== ''): ?>
                <input type="hidden" name="return_to" value="<?= htmlspecialchars($returnTo, ENT_QUOTES, 'UTF-8') ?>">
            <?php endif; ?>

            <!-- Display error message -->
            <?php if (!empty($error_message)) { ?>
                <div class="error-message auth-form-feedback auth-form-feedback-error">
                    <?php echo $error_message; ?>
                </div>
            <?php } ?>

            <div class="auth-form-field">
                <div class="floating-field">
                    <input type="text" id="login-username-or-email" name="username_or_email" class="box" value="<?php echo htmlspecialchars($saved_username_or_email, ENT_QUOTES, 'UTF-8'); ?>" required autocomplete="username" placeholder=" ">
                    <label for="login-username-or-email"><?= locale_html('ui_username_or_email') ?></label>
                </div>
            </div>
            <div class="auth-form-field">
                <div class="password-control floating-field">
                    <input type="password" id="login-password" name="password" class="box" required autocomplete="current-password" placeholder=" ">
                    <label for="login-password"><?= locale_html('ui_password') ?></label>
                    <button type="button" class="password-toggle" aria-controls="login-password" aria-label="<?= locale_html('ui_show_password') ?>" hidden><i class="bi bi-eye" aria-hidden="true"></i></button>
                </div>
            </div>
            <button type="submit" value="Log In" name="login" class="btn"><?= locale_html('ui_log_in') ?></button>
            <p class="auth-switch"><?= locale_html('ui_don_t_have_an_account') ?> <a href="register.php"><?= locale_html('ui_create_an_account') ?></a></p>
        </form>
    </div>

    <!-- login form end  -->

    <?php include(__DIR__ . '/../components/footer.php'); ?>
    <?php include(__DIR__ . '/../components/js.php'); ?>

</body>

</html>
