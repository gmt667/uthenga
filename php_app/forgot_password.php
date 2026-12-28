<?php
/** Ask for a link to choose a new password. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/account_verification.php';
require_once __DIR__ . '/includes/auth_shell.php';
if (isLoggedIn()) redirect(BASE_URL . 'dashboard.php');

$error = '';
$link = '';
$sent = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    if (!validateCsrf()) $error = 'Your session has expired. Please try again.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Enter your email address, like name@example.com.';
    elseif (UthengaAuthThrottle::blocked('reset:' . $email)) $error = 'We have already sent several links. Please wait ' . UthengaAuthThrottle::WINDOW_MINUTES . ' minutes, and check your spam folder.';
    else {
        UthengaAuthThrottle::fail('reset:' . $email);
        // The answer is the same whether or not the account exists.
        $sent = true;
        $user = dbQueryOne('SELECT id, email, role FROM users WHERE email = ?', [$email]);
        if ($user && !in_array($user['role'], ADMIN_ROLES, true)) $link = uthenga_auth_send_reset($user);
    }
}
uthenga_auth_card($sent ? 'Check your email' : 'Forgot your password?');
uthenga_auth_say($error);
if ($sent): ?>
  <p>If <?= e($email) ?> has an account, a link to choose a new password is on its way. It works for <?= (int) PASSWORD_RESET_TTL_MINUTES ?> minutes.</p>
  <?php if ($link !== '' && APP_ENV === 'development'): ?><div class="alert alert-info">Test server only: <a href="<?= e($link) ?>">open the link</a></div><?php endif; ?>
<?php else: ?>
  <p>Enter your email and we will send you a link to choose a new one.</p>
  <form class="ut-auth__form" method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
    <label class="form-label" for="email">Email</label><input class="form-control" type="email" id="email" name="email" autocomplete="email" required value="<?= e((string) ($_POST['email'] ?? '')) ?>">
    <button class="btn btn-primary btn-lg" type="submit">Send the link</button></form>
<?php endif; ?>
  <div class="ut-auth__alt"><a href="<?= BASE_URL ?>login.php">Back to sign in</a></div>
<?php uthenga_auth_end();
