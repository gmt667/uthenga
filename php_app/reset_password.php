<?php
/** Choose a new password from the emailed link. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/auth_shell.php';
require_once __DIR__ . '/includes/predefined_staff.php';
header('Referrer-Policy: no-referrer');

$token = trim((string) ($_GET['token'] ?? ($_POST['token'] ?? '')));
$find = static fn(string $lock = ''): ?array => $token === '' ? null : (dbQueryOne('SELECT r.id, r.user_id, u.email, u.role FROM password_resets r INNER JOIN users u ON u.id = r.user_id WHERE r.reset_token_hash = ? AND r.used_at IS NULL AND r.expires_at > ?' . $lock, [hash('sha256', $token), date('Y-m-d H:i:s')]) ?: null);
$reset = $find();
if ($reset && UthengaPredefinedStaff::has((string) $reset['email'])) $reset = null; // Their password lives in .env.
$staff = ($reset && in_array($reset['role'], ADMIN_ROLES, true)) || UTHENGA_ON_ADMIN_HOST;
$error = '';
$done = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $reset) {
    $password = (string) ($_POST['password'] ?? '');
    if (!validateCsrf()) $error = 'Your session has expired. Please try again.';
    elseif (strlen($password) < MIN_PASSWORD_LEN) $error = 'Use at least ' . MIN_PASSWORD_LEN . ' characters.';
    elseif ($password !== (string) ($_POST['password2'] ?? '')) $error = 'The two passwords are different.';
    else {
        global $pdo;
        $pdo->beginTransaction();
        if ($find(' FOR UPDATE')) {
            dbExecute('UPDATE users SET password_hash = ?, must_change_pw = 0 WHERE id = ?', [password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]), $reset['user_id']]);
            dbExecute('UPDATE password_resets SET used_at = ? WHERE id = ?', [date('Y-m-d H:i:s'), $reset['id']]);
            uthenga_auth_sign_out_others((string) $reset['user_id']);
            $done = true;
        }
        $pdo->commit();
        if ($done) logAction('Password Reset Completed', 'Password reset completed for account: ' . $reset['email']);
    }
}
$signIn = BASE_URL . ($staff ? 'admin/login.php' : 'login.php');
uthenga_auth_card($done ? 'Password changed' : ($reset ? 'Choose a new password' : 'This link has ended'), $staff);
uthenga_auth_say($error);
if ($done): ?>
  <p>Every device has been signed out. Sign in with your new password.</p><a class="btn btn-primary btn-lg" href="<?= e($signIn) ?>">Sign in</a>
<?php elseif ($reset): ?>
  <form class="ut-auth__form" method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><input type="hidden" name="token" value="<?= e($token) ?>">
    <?php uthenga_auth_new_password(); ?><button class="btn btn-primary btn-lg" type="submit">Save password</button></form>
<?php else: ?>
  <p>Links work once and only for a short time. Ask for a new one.</p><a class="btn btn-primary btn-lg" href="<?= BASE_URL . ($staff ? 'admin/forgot-password.php' : 'forgot_password.php') ?>">Send a new link</a>
<?php endif;
uthenga_auth_end();
