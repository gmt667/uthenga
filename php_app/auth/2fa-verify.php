<?php
/**
 * Uthenga — 2FA Verification Page
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/totp_helper.php';
require_once __DIR__ . '/../includes/security_helper.php';
require_once __DIR__ . '/../includes/account_verification.php';

// If they are already logged in, redirect them out
if (isLoggedIn()) {
    redirect(BASE_URL . 'dashboard.php');
}

// Ensure 2FA verification is actually pending
if (empty($_SESSION['2fa_pending']) || empty($_SESSION['2fa_user_id'])) {
    redirect(BASE_URL . 'login.php');
}

$hasTwoFactorTable = uthenga_table_exists('two_factor_auth');
if (!$hasTwoFactorTable) {
    unset($_SESSION['2fa_pending'], $_SESSION['2fa_user_id'], $_SESSION['2fa_user_role'], $_SESSION['2fa_user_name']);
    redirect(BASE_URL . 'login.php?error=2fa_not_available');
}

$userId = $_SESSION['2fa_user_id'];
$error = '';
$useBackup = isset($_GET['backup']) && $_GET['backup'] === '1';

// Fetch user two-factor configuration
$tfConfig = dbQueryOne('SELECT secret, backup_codes FROM two_factor_auth WHERE user_id = ?', [$userId]);
if (!$tfConfig) {
    // Session is invalid or DB state is corrupted; reset and go back
    unset($_SESSION['2fa_pending'], $_SESSION['2fa_user_id']);
    redirect(BASE_URL . 'login.php?error=2fa_not_configured');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $error = 'Your session has expired. Please try again.';
    } elseif (UthengaAuthThrottle::blocked('2fa:' . $userId)) {
        $error = 'Too many attempts. Please wait ' . UthengaAuthThrottle::WINDOW_MINUTES . ' minutes and try again.';
    } else {
        if ($useBackup) {
            $code = trim($_POST['backup_code'] ?? '');
            $codes = json_decode($tfConfig['backup_codes'] ?? '[]', true) ?: [];
            $foundIndex = -1;

            foreach ($codes as $index => $hashedCode) {
                // Check if it matches hashed code or plaintext fallback
                if (password_verify($code, $hashedCode) || $code === $hashedCode) {
                    $foundIndex = $index;
                    break;
                }
            }

            if ($foundIndex !== -1) {
                // Success! Consume the backup code
                unset($codes[$foundIndex]);
                $codes = array_values($codes);
                dbExecute('UPDATE two_factor_auth SET backup_codes = ? WHERE user_id = ?', [json_encode($codes), $userId]);

                // Log audit action
                dbExecute('INSERT INTO audit_logs (user_id, user_name, user_role, action, details) VALUES (?, ?, ?, ?, ?)',
                    [$userId, $_SESSION['2fa_user_name'], $_SESSION['2fa_user_role'], '2FA Backup Code Used', 'User authenticated using a 2FA backup code.']);

                completeLogin($userId);
            } else {
                UthengaAuthThrottle::fail('2fa:' . $userId);
                $error = 'That backup code is not right, or it has been used.';
            }
        } else {
            $code = trim($_POST['code'] ?? '');
            if (TotpHelper::verifyCode($tfConfig['secret'], $code)) {
                // Success!
                dbExecute('UPDATE two_factor_auth SET last_used_at = NOW() WHERE user_id = ?', [$userId]);

                // Log audit action
                dbExecute('INSERT INTO audit_logs (user_id, user_name, user_role, action, details) VALUES (?, ?, ?, ?, ?)',
                    [$userId, $_SESSION['2fa_user_name'], $_SESSION['2fa_user_role'], '2FA Authenticated', 'Successful two-factor authentication.']);

                completeLogin($userId);
            } else {
                UthengaAuthThrottle::fail('2fa:' . $userId);
                $error = 'That code is not right. Codes change every 30 seconds, so try the newest one.';
            }
        }
    }
}

function completeLogin(string $userId): void {
    // Fetch full user record to restore standard session fields
    $user = dbQueryOne('SELECT * FROM users WHERE id = ?', [$userId]);

    UthengaAuthThrottle::clear('2fa:' . $userId);
    session_regenerate_id(true);
    $_SESSION['user_id']      = $user['id'];
    $_SESSION['user_name']    = $user['name'];
    $_SESSION['user_role']    = $user['role'];
    $_SESSION['user_email']   = $user['email'];
    $_SESSION['user_balance'] = $user['balance'];
    $_SESSION['user_avatar']  = $user['avatar'] ?? '';

    // Clear 2FA pending flag
    unset($_SESSION['2fa_pending'], $_SESSION['2fa_user_id'], $_SESSION['2fa_user_role'], $_SESSION['2fa_user_name']);

    // Register device session & login alerts
    registerDeviceSession($userId);

    // Redirect to dashboard or appropriate page
    $role = $user['role'];
    $redirectUrl = BASE_URL . 'dashboard.php';
    if ($role === ROLE_SUPER_ADMIN) {
        $redirectUrl = BASE_URL . 'admin/super-dashboard.php';
    } elseif (in_array($role, ADMIN_ROLES, true)) {
        $redirectUrl = BASE_URL . 'admin/dashboard.php';
    } elseif (in_array($role, VENDOR_ROLES)) {
        $redirectUrl = BASE_URL . 'vendor/dashboard.php';
    }

    redirect($redirectUrl);
}
$staff = in_array((string) ($_SESSION['2fa_user_role'] ?? ''), ADMIN_ROLES, true);
require_once __DIR__ . '/../includes/auth_shell.php';
uthenga_auth_card($useBackup ? 'Use a backup code' : 'Enter your code', $staff);
uthenga_auth_say($error); ?>
  <p><?= $useBackup ? 'Type one of the backup codes you saved. Each works once.' : 'Open your authenticator app and type the six numbers it shows for Uthenga.' ?></p>
  <form class="ut-auth__form" method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
    <?php if ($useBackup): ?><label class="form-label" for="backup_code">Backup code</label><input class="form-control ut-code" id="backup_code" name="backup_code" autocomplete="off" required autofocus>
    <?php else: ?><label class="form-label" for="code">Code</label><input class="form-control ut-code" id="code" name="code" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" autocomplete="one-time-code" required autofocus><?php endif; ?>
    <button class="btn btn-primary btn-lg" type="submit">Continue</button></form>
  <div class="ut-auth__alt"><?= $useBackup ? '<a href="?backup=0">Use the app instead</a>' : '<a href="?backup=1">I do not have my phone</a>' ?><a href="<?= BASE_URL ?>logout.php">Cancel</a></div>
<?php uthenga_auth_end();
