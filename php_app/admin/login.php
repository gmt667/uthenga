<?php
/**
 * Uthenga - Admin Login Page
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../includes/account_verification.php';

if (isLoggedIn()) {
    $current = dbQueryOne('SELECT is_approved FROM users WHERE id = ?', [$_SESSION['user_id']]);
    if (($_SESSION['user_role'] ?? '') === ROLE_SUPER_ADMIN) {
        redirect(BASE_URL . 'admin/super-dashboard.php');
    } elseif (in_array($_SESSION['user_role'], ADMIN_ROLES, true)) {
        redirect(BASE_URL . 'admin/dashboard.php');
    } elseif (in_array($_SESSION['user_role'], VENDOR_ROLES, true)) {
        redirect(($current && !$current['is_approved']) ? BASE_URL . 'vendor/pending.php' : BASE_URL . 'vendor/dashboard.php');
    } else {
        redirect(BASE_URL . 'dashboard.php');
    }
}

$error = '';
$success = '';
$isSuperPortal = (string) ($_GET['super'] ?? '') === '1';
$safeRedirect = uthenga_safe_redirect_url((string) ($_GET['redirect'] ?? ''), '');

if (isset($_GET['logout'])) {
    $success = 'You have been logged out successfully.';
}
if (isset($_GET['session_revoked'])) {
    $error = $isSuperPortal
        ? 'Your super admin session has expired. Please sign in again.'
        : 'Your admin session has expired. Please sign in again.';
}
if (isset($_GET['pending'])) {
    $success = 'Your vendor account is pending approval. You will be notified once approved.';
}
if (isset($_GET['suspended'])) {
    $error = 'Your account has been suspended. Please contact support.';
}
if (isset($_GET['oauth_error'])) {
    $error = 'OAuth authentication failed. Please try again or sign in with your admin credentials.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $error = 'Your session has expired. Please try again.';
    } else {
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($email === '' || $password === '') {
            $error = ADMIN_LOGIN_FAILURE_MESSAGE;
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = ADMIN_LOGIN_FAILURE_MESSAGE;
        } elseif (UthengaAuthThrottle::blocked($email)) {
            $error = 'Too many sign-in attempts. Please wait ' . UthengaAuthThrottle::WINDOW_MINUTES . ' minutes.';
        } else {
            $result = authenticateAdmin($email, $password);
            $result['success'] ? UthengaAuthThrottle::clear($email) : UthengaAuthThrottle::fail($email);

            if (!$result['success']) {
                $error = $result['error'] ?? ADMIN_LOGIN_FAILURE_MESSAGE;
            } else {
                $user = $result['user'] ?? [];

                if (($result['via'] ?? '') === 'database' && !empty($user['two_factor_enabled'])) {
                    logAdminAuthAttempt($user, 'Admin 2FA Challenge', 'result=challenge_issued');
                    session_regenerate_id(true);
                    $_SESSION['2fa_pending']   = true;
                    $_SESSION['2fa_user_id']   = $user['id'];
                    $_SESSION['2fa_user_role'] = $user['role'];
                    $_SESSION['2fa_user_name'] = $user['name'];
                    redirect(BASE_URL . 'auth/2fa-verify.php');
                }

                startAdminSession($user);
                require_once __DIR__ . '/../includes/security_helper.php';
                registerDeviceSession((string) $user['id']);

                if (!empty($user['must_change_pw'])) {
                    redirect(BASE_URL . 'change_password.php');
                }

                $redirect = $safeRedirect;
                // All admins (both ROLE_ADMIN and ROLE_SUPER_ADMIN) land on the unified Control Center
                redirect($redirect !== '' ? $redirect : BASE_URL . 'admin/dashboard.php');
            }
        }
    }
}

require_once __DIR__ . '/../includes/auth_shell.php';
uthenga_auth_card($isSuperPortal ? 'Super admin sign in' : 'Staff sign in', true);
uthenga_auth_say($error, $success); ?>
  <form class="ut-auth__form" method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
    <label class="form-label" for="email">Email</label><input class="form-control" type="email" id="email" name="email" autocomplete="username" required autofocus value="<?= e((string) ($_POST['email'] ?? '')) ?>">
    <label class="form-label" for="password">Password</label><input class="form-control" type="password" id="password" name="password" autocomplete="current-password" required>
    <label class="ut-check"><input type="checkbox" data-show-password="password"> Show password</label>
    <button class="btn btn-primary btn-lg" type="submit">Sign in</button></form>
  <div class="ut-auth__alt"><a href="<?= BASE_URL ?>admin/forgot-password.php">I forgot my password</a></div>
<?php uthenga_auth_end();
