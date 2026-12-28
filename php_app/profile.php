<?php
/**
 * Uthenga — User Profile Page
 * Allows users to update their name and change their password
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/totp_helper.php';
require_once __DIR__ . '/includes/malawi_locations.php';

requireLogin();
if (hasRole(ADMIN_ROLES)) redirect(BASE_URL . 'admin/profile.php');
require_once __DIR__ . '/includes/account_verification.php';
require_once __DIR__ . '/includes/dashboard_shell.php';

$userId  = $_SESSION['user_id'];
$user    = dbQueryOne('SELECT * FROM users WHERE id = ?', [$userId]);
$hasDeviceSessionsTable = uthenga_table_exists('device_sessions');
$hasTwoFactorTable      = uthenga_table_exists('two_factor_auth');
$hasTwoFactorColumn     = is_array($user) && array_key_exists('two_factor_enabled', $user);
$canManageTwoFactor     = $hasTwoFactorTable && $hasTwoFactorColumn;

$profileSuccess = '';
$profileError   = '';
$pwSuccess      = '';
$pwError        = '';

// ─── Update Profile ───────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    if (!validateCsrf()) {
        $profileError = 'Security error. Please refresh.';
    } else {
        $name   = trim((string)($_POST['name'] ?? ''));
        $email  = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone  = trim((string)($_POST['phone'] ?? ''));

        if (strlen($name) < 2) {
            $profileError = 'Name must be at least 2 characters.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $profileError = 'Please enter a valid email address.';
        } elseif ($phone === '') {
            $profileError = 'Please enter a phone number.';
        } elseif (!preg_match('/^[0-9+()\-\s]{7,30}$/', $phone)) {
            $profileError = 'Please enter a valid phone number.';
        } else {
            $existingEmail = dbQueryOne(
                'SELECT id FROM users WHERE LOWER(email) = ? AND id <> ? LIMIT 1',
                [$email, $userId]
            );
            $existingPhone = dbQueryOne(
                'SELECT id FROM users WHERE phone = ? AND phone IS NOT NULL AND phone <> "" AND id <> ? LIMIT 1',
                [$phone, $userId]
            );

            if ($existingEmail) {
                $profileError = 'Another account already uses that email address.';
            } elseif ($existingPhone) {
                $profileError = 'Another account already uses that phone number.';
            } else {
                // A new phone number has not been proved yet.
                dbExecute('UPDATE users SET name = ?, phone_verified_at = IF(phone <=> ?, phone_verified_at, NULL), phone = ? WHERE id = ?', [$name, $phone, $phone, $userId]);
                $_SESSION['user_name'] = $name;
                logAction('Profile Updated', 'User updated their name or phone number.');
                $profileSuccess = 'Saved.';
                // The address on an account can reset its password, so a new one
                // counts only once a code sent there comes back.
                if ($email !== strtolower((string) $user['email'])) {
                    $profileSuccess = '';
                    if (!password_verify((string) ($_POST['confirm_with_password'] ?? ''), (string) $user['password_hash'])) {
                        $profileError = 'To change your email address, enter your current password as well.';
                    } else {
                        $sent = UthengaAccountVerification::send(array_merge($user, ['email' => $email, 'name' => $name]));
                        if ($sent['sent'] || isset($sent['dev_code'])) {
                            $_SESSION['pending_email'] = $email;
                            $profileSuccess = 'We sent a code to ' . $email . '. Enter it below to finish.' . (isset($sent['dev_code']) ? ' (Development code: ' . $sent['dev_code'] . ')' : '');
                        } else $profileError = $sent['message'];
                    }
                }
                $user = dbQueryOne('SELECT * FROM users WHERE id = ?', [$userId]);
            }
        }
    }
}

// ─── Confirm a new email address ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_email']) && !empty($_SESSION['pending_email'])) {
    $pendingEmail = (string) $_SESSION['pending_email'];
    if (!validateCsrf()) {
        $profileError = 'Security error. Please refresh.';
    } elseif (isset($_POST['forget'])) {
        unset($_SESSION['pending_email']);
    } else {
        $result = UthengaAccountVerification::verify($user, (string) ($_POST['code'] ?? ''));
        if (!$result['verified']) {
            $profileError = $result['message'];
        } elseif (dbQueryOne('SELECT id FROM users WHERE LOWER(email) = ? AND id <> ?', [$pendingEmail, $userId])) {
            $profileError = 'Another account already uses that email address.';
        } else {
            $oldEmail = (string) $user['email'];
            dbExecute('UPDATE users SET email = ?, email_verified_at = NOW() WHERE id = ?', [$pendingEmail, $userId]);
            unset($_SESSION['pending_email']);
            $_SESSION['user_email'] = $pendingEmail;
            logAction('Email Changed', 'User confirmed a new email address.');
            uthenga_send_mail($oldEmail, 'Your Uthenga email address was changed', '<p>The email address on your Uthenga account was changed. If this was not you, contact ' . e(SUPPORT_EMAIL) . ' straight away.</p>');
            $user = dbQueryOne('SELECT * FROM users WHERE id = ?', [$userId]);
            $profileSuccess = 'Your new email address is confirmed.';
        }
    }
}

// ─── Change Password ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    if (!validateCsrf()) {
        $pwError = 'Security error. Please refresh.';
    } else {
        $current = $_POST['current_password']  ?? '';
        $new     = $_POST['new_password']       ?? '';
        $confirm = $_POST['confirm_password']   ?? '';

        if (empty($current) || empty($new) || empty($confirm)) {
            $pwError = 'All password fields are required.';
        } elseif (!password_verify($current, $user['password_hash'])) {
            $pwError = 'Current password is incorrect.';
        } elseif (strlen($new) < MIN_PASSWORD_LEN) {
            $pwError = 'New password must be at least ' . MIN_PASSWORD_LEN . ' characters.';
        } elseif ($new !== $confirm) {
            $pwError = 'New passwords do not match.';
        } elseif ($new === $current) {
            $pwError = 'New password must differ from current.';
        } else {
            $hash = password_hash($new, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
            dbExecute('UPDATE users SET password_hash = ?, must_change_pw = 0 WHERE id = ?', [$hash, $userId]);
            logAction('Password Changed', 'User voluntarily changed their password.');
            // Whoever knew the old password should not stay signed in elsewhere.
            if ($hasDeviceSessionsTable) dbExecute('DELETE FROM device_sessions WHERE user_id = ? AND session_token <> ?', [$userId, (string) ($_SESSION['device_session_token'] ?? '')]);
            $pwSuccess = 'Password changed. Other devices have been signed out.';
        }
    }
}

$securitySuccess = '';
$securityError   = '';

// ─── Enable 2FA ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['enable_2fa'])) {
    if (!$canManageTwoFactor) {
        $securityError = 'Two-Factor Authentication is not available on this installation yet.';
    } elseif (!validateCsrf()) {
        $securityError = 'Security error. Please refresh.';
    } else {
        $code = trim($_POST['code'] ?? '');
        $draftSecret = $_SESSION['2fa_draft_secret'] ?? '';

        if (empty($draftSecret)) {
            $securityError = '2FA session expired. Please refresh the page.';
        } elseif (empty($code)) {
            $securityError = 'Please enter the 6-digit code.';
        } elseif (!TotpHelper::verifyCode($draftSecret, $code)) {
            $securityError = 'Invalid verification code. Please try again.';
        } else {
            // Generate backup codes
            $rawBackupCodes = [];
            $hashedBackupCodes = [];
            for ($i = 0; $i < 8; $i++) {
                $bCode = strtoupper(bin2hex(random_bytes(4)));
                $rawBackupCodes[] = $bCode;
                $hashedBackupCodes[] = password_hash($bCode, PASSWORD_BCRYPT);
            }

            dbExecute("
                INSERT INTO two_factor_auth (user_id, secret, backup_codes, enabled_at)
                VALUES (?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE secret = VALUES(secret), backup_codes = VALUES(backup_codes), enabled_at = NOW()
            ", [$userId, $draftSecret, json_encode($hashedBackupCodes)]);

            dbExecute('UPDATE users SET two_factor_enabled = 1 WHERE id = ?', [$userId]);
            logAction('2FA Enabled', 'User enabled Two-Factor Authentication.');

            $_SESSION['2fa_backup_codes_show'] = $rawBackupCodes;
            $securitySuccess = 'Two-Factor Authentication has been enabled! Write down your backup codes below.';
            unset($_SESSION['2fa_draft_secret']);
            
            // Refresh user variable
            $user = dbQueryOne('SELECT * FROM users WHERE id = ?', [$userId]);
        }
    }
}

// ─── Disable 2FA ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['disable_2fa'])) {
    if (!$canManageTwoFactor) {
        $securityError = 'Two-Factor Authentication is not available on this installation yet.';
    } elseif (!validateCsrf()) {
        $securityError = 'Security error. Please refresh.';
    } else {
        $password = $_POST['password'] ?? '';
        if (empty($password)) {
            $securityError = 'Please enter your password to disable 2FA.';
        } elseif (!password_verify($password, $user['password_hash'])) {
            $securityError = 'Incorrect password. Cannot disable 2FA.';
        } else {
            dbExecute('DELETE FROM two_factor_auth WHERE user_id = ?', [$userId]);
            dbExecute('UPDATE users SET two_factor_enabled = 0 WHERE id = ?', [$userId]);
            logAction('2FA Disabled', 'User disabled Two-Factor Authentication.');
            $securitySuccess = 'Two-Factor Authentication has been disabled.';
            
            // Refresh user variable
            $user = dbQueryOne('SELECT * FROM users WHERE id = ?', [$userId]);
        }
    }
}

// ─── Revoke Device Session ───────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['revoke_session'])) {
    if (!$hasDeviceSessionsTable) {
        $securityError = 'Device session tracking is not available on this server yet.';
    } elseif (!validateCsrf()) {
        $securityError = 'Security error. Please refresh.';
    } else {
        $deviceId = (string) ($_POST['device_id'] ?? '');
        if ($deviceId !== '') {
            dbExecute('DELETE FROM device_sessions WHERE user_id = ? AND id = ?', [$userId, $deviceId]);
            logAction('Device Session Revoked', 'User terminated a device session.');
            $securitySuccess = 'That device has been signed out.';
        }
    }
}

// ─── Update Preferences ──────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_preferences'])) {
    if (!validateCsrf()) {
        $securityError = 'Security error. Please refresh.';
    } else {
        $emailNotify  = isset($_POST['email_notify']) ? 1 : 0;
        $smsNotify    = isset($_POST['sms_notify']) ? 1 : 0;
        $pushNotify   = isset($_POST['push_notify']) ? 1 : 0;
        $alertEmail   = isset($_POST['login_alert_email']) ? 1 : 0;

        dbExecute("
            UPDATE users 
            SET email_notify = ?, sms_notify = ?, push_notify = ?, login_alert_email = ?
            WHERE id = ?
        ", [$emailNotify, $smsNotify, $pushNotify, $alertEmail, $userId]);

        logAction('Preferences Updated', 'User updated notification and security preferences.');
        $securitySuccess = 'Saved.';
        
        // Refresh user variable
        $user = dbQueryOne('SELECT * FROM users WHERE id = ?', [$userId]);
    }
}

// Generate draft secret if 2FA setup is needed
if (empty($user['two_factor_enabled']) && empty($_SESSION['2fa_draft_secret'])) {
    if (!$canManageTwoFactor) {
        unset($_SESSION['2fa_draft_secret']);
    } elseif (empty($_SESSION['2fa_draft_secret'])) {
        $_SESSION['2fa_draft_secret'] = TotpHelper::generateSecret();
    }
}

$activeSessions = $hasDeviceSessionsTable ? dbQuery(
    'SELECT *, (session_token = ?) AS is_current FROM device_sessions WHERE user_id = ? ORDER BY is_current DESC, last_active_at DESC LIMIT 20',
    [$_SESSION['device_session_token'] ?? '', $userId]
) : [];
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
$say = static function (string $good, string $bad): void {
    if ($good !== '') echo '<div class="alert alert-success" role="status">' . e($good) . '</div>';
    if ($bad !== '') echo '<div class="alert alert-error" role="alert">' . e($bad) . '</div>';
};
renderDashboardChromeStart(['title' => 'Account', 'active' => 'profile.php', 'scripts' => ['assets/js/qrcode-generator.js']]);
$inWebsite = !hasRole(VENDOR_ROLES);
?>
<div class="<?= $inWebsite ? 'ut-wrap cx-page' : '' ?>">
<?php if ($inWebsite): ?><h1>Account</h1><?php endif; ?>
<div class="vw-split vw-split--even">
  <div>
    <section>
      <h2>Your details</h2>
      <?php $say($profileSuccess, $profileError); ?>
      <?php if (!empty($_SESSION['pending_email'])): ?>
        <form method="post" class="ws-form ac-code"><?= $csrf ?><input type="hidden" name="confirm_email" value="1">
          <label class="form-label" for="email-code">Code sent to <?= e($_SESSION['pending_email']) ?></label>
          <input class="form-control ut-code" id="email-code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6">
          <div><button class="btn btn-primary">Confirm new address</button> <button class="ut-link" name="forget" value="1">Keep the old one</button></div>
        </form>
      <?php endif; ?>
      <form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="update_profile" value="1">
        <label class="form-label" for="a-name">Name</label><input class="form-control" id="a-name" name="name" required minlength="2" autocomplete="name" value="<?= e($user['name']) ?>">
        <label class="form-label" for="a-phone">Phone</label><input class="form-control" id="a-phone" type="tel" name="phone" required autocomplete="tel" value="<?= e((string) $user['phone']) ?>">
        <label class="form-label" for="a-email">Email</label><input class="form-control" id="a-email" type="email" name="email" required autocomplete="email" value="<?= e($user['email']) ?>" data-current="<?= e($user['email']) ?>">
        <div id="a-proof" hidden><label class="form-label" for="a-pass">Current password, to change your email</label><input class="form-control" id="a-pass" type="password" name="confirm_with_password" autocomplete="current-password"></div>
        <button class="btn btn-primary">Save details</button>
      </form>
    </section>
    <section>
      <h2>Messages from us</h2>
      <?php $say(isset($_POST['update_preferences']) ? $securitySuccess : '', isset($_POST['update_preferences']) ? $securityError : ''); ?>
      <form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="update_preferences" value="1">
        <?php foreach (['email_notify' => 'Email me about my bookings', 'sms_notify' => 'Text me about my bookings', 'push_notify' => 'Show notices on the website', 'login_alert_email' => 'Email me when someone signs in on a new device'] as $key => $label): ?>
          <label class="ut-check"><input type="checkbox" name="<?= $key ?>" value="1" <?= !empty($user[$key]) ? 'checked' : '' ?>><?= e($label) ?></label>
        <?php endforeach; ?>
        <button class="btn btn-secondary">Save choices</button>
      </form>
    </section>
    <?php if ($inWebsite): ?><section><h2>Points</h2><p><?= (int) $user['loyalty_points'] > 0 ? 'You have ' . number_format((int) $user['loyalty_points']) . ' points.' : 'You have no points yet.' ?> <a href="<?= BASE_URL ?>referral.php">Invite a friend</a> and you both get 500.</p></section><?php endif; ?>
  </div>
  <div>
    <section>
      <h2>Password</h2>
      <?php $say($pwSuccess, $pwError); ?>
      <form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="change_password" value="1">
        <label class="form-label" for="p-old">Current password</label><input class="form-control" id="p-old" type="password" name="current_password" autocomplete="current-password" required>
        <label class="form-label" for="p-new">New password, at least <?= MIN_PASSWORD_LEN ?> characters</label><input class="form-control" id="p-new" type="password" name="new_password" autocomplete="new-password" minlength="<?= MIN_PASSWORD_LEN ?>" required>
        <label class="form-label" for="p-again">New password again</label><input class="form-control" id="p-again" type="password" name="confirm_password" autocomplete="new-password" required>
        <button class="btn btn-secondary">Change password</button>
      </form>
    </section>
    <?php if ($canManageTwoFactor): ?><section>
      <h2>Sign-in code</h2>
      <?php $say(isset($_POST['enable_2fa']) || isset($_POST['disable_2fa']) ? $securitySuccess : '', isset($_POST['enable_2fa']) || isset($_POST['disable_2fa']) ? $securityError : ''); ?>
      <?php if (!empty($_SESSION['2fa_backup_codes_show'])): ?>
        <p>Write these down now. Each works once if you lose your phone, and we will not show them again.</p>
        <ul class="ac-backup"><?php foreach ($_SESSION['2fa_backup_codes_show'] as $backup): ?><li><?= e($backup) ?></li><?php endforeach; ?></ul>
        <?php unset($_SESSION['2fa_backup_codes_show']); endif; ?>
      <?php if (!empty($user['two_factor_enabled'])): ?>
        <p>On. You need a code from your authenticator app each time you sign in.</p>
        <form method="post" class="ws-form" data-confirm="Turn this off? Your password alone will then be enough to sign in."><?= $csrf ?><input type="hidden" name="disable_2fa" value="1">
          <label class="form-label" for="tf-pass">Current password</label><input class="form-control" id="tf-pass" type="password" name="password" autocomplete="current-password" required><button class="btn btn-secondary">Turn off</button></form>
      <?php else: ?>
        <details class="ac-2fa" <?= isset($_POST['enable_2fa']) ? 'open' : '' ?>><summary>Ask for a code from my phone when I sign in</summary>
          <p>Scan this with Google Authenticator or a similar app, then type the code it shows.</p>
          <div class="qr-code ac-qr" data-qr="<?= e(TotpHelper::otpauthUrl($user['email'], $_SESSION['2fa_draft_secret'] ?? '')) ?>" role="img" aria-label="Setup code"></div>
          <p>No camera? Type this key: <strong><?= e(implode(' ', str_split((string) ($_SESSION['2fa_draft_secret'] ?? ''), 4))) ?></strong></p>
          <form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="enable_2fa" value="1"><label class="form-label" for="tf-code">Six-digit code</label><input class="form-control" id="tf-code" name="code" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" required><button class="btn btn-primary">Turn on</button></form>
        </details>
      <?php endif; ?>
    </section><?php endif; ?>
    <?php if ($activeSessions): ?><section>
      <h2>Where you are signed in</h2>
      <?php $say(isset($_POST['revoke_session']) ? $securitySuccess : '', isset($_POST['revoke_session']) ? $securityError : ''); ?>
      <ul class="vw-latest"><?php foreach ($activeSessions as $device): ?><li><div><strong><?= e(trim(($device['browser'] ?? '') . ' on ' . ($device['os'] ?? ''), ' on') ?: 'Device') ?></strong><span class="cx-none"> <?= e(uthenga_local_time((string) $device['last_active_at'], 'j M, H:i')) ?></span></div>
        <?php if ($device['is_current']): ?><span>This device</span><?php else: ?><form method="post"><?= $csrf ?><input type="hidden" name="revoke_session" value="1"><input type="hidden" name="device_id" value="<?= e((string) $device['id']) ?>"><button class="ut-link">Sign out</button></form><?php endif; ?></li><?php endforeach; ?></ul>
    </section><?php endif; ?>
  </div>
</div></div>
<script>
(function () {
  var email = document.getElementById('a-email'), proof = document.getElementById('a-proof');
  function show() { var changed = email.value.trim().toLowerCase() !== email.dataset.current.toLowerCase(); proof.hidden = !changed; document.getElementById('a-pass').required = changed; }
  email.addEventListener('input', show); show();
})();
</script>
<?php renderDashboardChromeEnd();
