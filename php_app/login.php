<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/restoration_helpers.php';
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/security_helper.php';
require_once __DIR__ . '/includes/brand_icons.php';
require_once __DIR__ . '/includes/account_verification.php';

$pageTitle = 'Sign In';
$activeNav = '';
$error = '';
$success = '';
$redirect = uthenga_safe_redirect_url((string)($_GET['redirect'] ?? ''), '');
$socialLoginEnabled = (
    (defined('GOOGLE_CLIENT_ID') && GOOGLE_CLIENT_ID !== '' && defined('GOOGLE_CLIENT_SECRET') && GOOGLE_CLIENT_SECRET !== '') ||
    (defined('FACEBOOK_APP_ID') && FACEBOOK_APP_ID !== '' && defined('FACEBOOK_APP_SECRET') && FACEBOOK_APP_SECRET !== '') ||
    (defined('MICROSOFT_CLIENT_ID') && MICROSOFT_CLIENT_ID !== '' && defined('MICROSOFT_CLIENT_SECRET') && MICROSOFT_CLIENT_SECRET !== '')
);

if (isLoggedIn()) {
    redirectByRole(currentRole());
}

if (isset($_GET['logout'])) {
    $success = 'You have been logged out successfully.';
}
if (isset($_GET['session_revoked'])) {
    $error = 'Your session has expired or was revoked. Please sign in again.';
}
if (isset($_GET['registered'])) {
    $success = 'Account created successfully! Please sign in with your credentials.';
}
if (isset($_GET['reset'])) {
    $success = 'Password updated successfully! Please sign in with your new password.';
}
if (isset($_GET['oauth_error'])) {
    $errCode = (string)$_GET['oauth_error'];
    if ($errCode === 'access_denied') {
        $error = 'Social login was cancelled or denied.';
    } elseif ($errCode === 'use_password') {
        $error = 'You already have an Uthenga account with that email. Sign in with your password.';
    } elseif ($errCode === 'extension_missing') {
        $error = 'Server cURL extension is missing. Please contact support.';
    } else {
        $error = 'Social sign-in could not be completed (' . e($errCode) . '). Please try again or sign in with your email.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $error = 'Security token mismatch or session expired. Please refresh and try again.';
    } else {
        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $redirect = uthenga_safe_redirect_url((string)($_POST['redirect'] ?? ''), '');

        try {
            if ($email === '' && $password === '') {
                throw new RuntimeException('Please enter your email address and password.');
            }
            if ($email === '') {
                throw new RuntimeException('Please enter your email address.');
            }
            if ($password === '') {
                throw new RuntimeException('Please enter your password.');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Please enter a valid email address (e.g. name@domain.com).');
            }

            if (UthengaAuthThrottle::blocked($email)) {
                throw new RuntimeException('Too many sign-in attempts. Please wait ' . UthengaAuthThrottle::WINDOW_MINUTES . ' minutes, or reset your password.');
            }

            // One message for every failure, so this form cannot be used to find
            // out who has an account or which accounts are administrators.
            $user = uthenga_auth_find_user_by_email($email);
            $valid = password_verify($password, (string) ($user['password_hash'] ?? '') ?: '$2y$12$bE4roOIHsRiYzvmMToZxSuWo88ltmhd1ldCNf4njF93YSU41nLyCO');
            // Staff have their own door. Only someone who already knows the right password is told so.
            require_once __DIR__ . '/includes/predefined_staff.php';
            $staff = UthengaPredefinedStaff::all()[strtolower($email)] ?? null;
            $staffRole = $staff ? (hash_equals(hash('sha256', $staff['password']), hash('sha256', $password)) ? $staff['role'] : '') : ($user && $valid && in_array($user['role'], ADMIN_ROLES, true) ? $user['role'] : '');
            if ($staffRole !== '') {
                $staffDoor = 'admin/' . ($staffRole === ROLE_SUPER_ADMIN ? 'super-login.php' : 'login.php');
                throw new RuntimeException('This is a staff account. This page is for customers and businesses, so sign in on the staff page.');
            }
            if (!$user || !$valid || in_array($user['role'], ADMIN_ROLES, true)) {
                UthengaAuthThrottle::fail($email);
                throw new RuntimeException('That email and password do not match. Check them and try again, or reset your password.');
            }
            UthengaAuthThrottle::clear($email);

            $isVendorAccount = in_array($user['role'], VENDOR_ROLES, true);
            $suspended = strtolower((string) ($user['account_status'] ?? 'active')) === 'suspended'
                || (!$isVendorAccount && empty($user['is_approved']));
            if ($suspended) {
                throw new RuntimeException('Your account has been suspended. Please contact ' . SUPPORT_EMAIL . '.');
            }

            if (UthengaAccountVerification::isRequired($user)) {
                UthengaAccountVerification::begin($user, $redirect);
                redirect(BASE_URL . 'verify-account.php');
            }

            if (!empty($user['two_factor_enabled'])) {
                session_regenerate_id(true);
                $_SESSION['2fa_pending'] = true;
                $_SESSION['2fa_user_id'] = (string) $user['id'];
                $_SESSION['2fa_user_role'] = $user['role'];
                $_SESSION['2fa_user_name'] = $user['name'];
                redirect(BASE_URL . 'auth/2fa-verify.php');
            }

            if ($isVendorAccount && empty($user['is_approved'])) {
                uthenga_auth_login_user($user);
                redirect(BASE_URL . 'vendor/pending.php');
            }

            uthenga_auth_login_user($user);
            logAction('User Login', 'Successful login for ' . $user['email']);

            if (!empty($user['must_change_pw'])) {
                redirect(BASE_URL . 'change_password.php');
            }

            if ($redirect !== '') {
                redirect($redirect);
            }

            redirectByRole((string)$user['role']);
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

require_once __DIR__ . '/includes/header.php';
$registerQuery = $redirect !== '' ? '?redirect=' . rawurlencode($redirect) : '';
?>
<section class="ut-auth">
  <div class="ut-auth__card">
    <h1>Sign in</h1>
    <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?><?php if (!empty($staffDoor)): ?> <a href="<?= BASE_URL . $staffDoor ?>">Go to the staff page</a><?php endif; ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success" role="status"><?= e($success) ?></div><?php endif; ?>
<?php if ($socialLoginEnabled): ?>
        <div style="display:grid;gap:0.75rem;margin-top:1.25rem;margin-bottom:1rem;">
          <?php if (defined('GOOGLE_CLIENT_ID') && GOOGLE_CLIENT_ID !== '' && defined('GOOGLE_CLIENT_SECRET') && GOOGLE_CLIENT_SECRET !== ''): ?>
            <a href="<?= BASE_URL ?>auth/google.php?role=customer" class="oauth-btn oauth-google" id="btn-google-login">
              <?= uthenga_brand_icon_svg('google') ?>
              <span>Continue with Google</span>
            </a>
          <?php endif; ?>
          <?php if (defined('FACEBOOK_APP_ID') && FACEBOOK_APP_ID !== '' && defined('FACEBOOK_APP_SECRET') && FACEBOOK_APP_SECRET !== ''): ?>
            <a href="<?= BASE_URL ?>auth/facebook.php?role=customer" class="oauth-btn oauth-facebook" id="btn-facebook-login">
              <?= uthenga_brand_icon_svg('facebook') ?>
              <span>Continue with Facebook</span>
            </a>
          <?php endif; ?>
          <?php if (defined('MICROSOFT_CLIENT_ID') && MICROSOFT_CLIENT_ID !== '' && defined('MICROSOFT_CLIENT_SECRET') && MICROSOFT_CLIENT_SECRET !== ''): ?>
            <a href="<?= BASE_URL ?>auth/microsoft.php?role=customer" class="oauth-btn oauth-microsoft" id="btn-microsoft-login">
              <?= uthenga_brand_icon_svg('microsoft') ?>
              <span>Continue with Microsoft</span>
            </a>
          <?php endif; ?>
          <div style="display:flex;align-items:center;gap:0.75rem;margin:0.25rem 0 0.5rem;">
            <div style="flex:1;height:1px;background:var(--clr-border);"></div>
            <span class="text-xs text-muted" style="white-space:nowrap;">or sign in with email</span>
            <div style="flex:1;height:1px;background:var(--clr-border);"></div>
          </div>
        </div>
        <?php endif; ?>
        
    <form class="ut-auth__form" method="post" action="<?= BASE_URL ?>login.php" id="login-form">
      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
      <input type="hidden" name="redirect" value="<?= e($redirect) ?>">
      <label class="form-label" for="email">Email</label>
      <input class="form-control" type="email" id="email" name="email" autocomplete="email" required value="<?= e($_POST['email'] ?? '') ?>">
      <label class="form-label" for="password">Password</label>
      <input class="form-control" type="password" id="password" name="password" autocomplete="current-password" required>
      <label class="ut-check"><input type="checkbox" data-show-password="password"> Show password</label>
      <button class="btn btn-primary btn-lg" type="submit">Sign in</button>
    </form>
    <div class="ut-auth__alt">
      <a href="<?= BASE_URL ?>forgot_password.php">I forgot my password</a>
      <a href="<?= BASE_URL ?>register.php<?= e($registerQuery) ?>">Create an account</a>
    </div>
  </div>
</section>
<?php $pageFooterScripts = ['assets/js/account.js']; require_once __DIR__ . '/includes/footer.php'; ?>
