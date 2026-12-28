<?php
/** Shown after signing in with a temporary password. Nothing else opens until it is replaced. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/auth_shell.php';
if (!isLoggedIn()) redirect(BASE_URL . 'login.php');
$user = dbQueryOne('SELECT * FROM users WHERE id = ?', [$_SESSION['user_id']]);
$staff = in_array((string) ($user['role'] ?? ''), ADMIN_ROLES, true);
if (!$user || empty($user['must_change_pw'])) redirect(BASE_URL . ($staff ? 'admin/dashboard.php' : 'index.php'));

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new = (string) ($_POST['password'] ?? '');
    $name = trim((string) ($_POST['name'] ?? $user['name']));
    $email = strtolower(trim((string) ($_POST['email'] ?? $user['email'])));
    $phone = trim((string) ($_POST['phone'] ?? $user['phone']));
    if (!validateCsrf()) $error = 'Your session has expired. Please try again.';
    elseif (!password_verify((string) ($_POST['current'] ?? ''), (string) $user['password_hash'])) $error = 'Your temporary password is not right.';
    elseif (strlen($new) < MIN_PASSWORD_LEN) $error = 'Use at least ' . MIN_PASSWORD_LEN . ' characters.';
    elseif ($new !== (string) ($_POST['password2'] ?? '')) $error = 'The two new passwords are different.';
    elseif (password_verify($new, (string) $user['password_hash'])) $error = 'Choose a different password from the temporary one.';
    elseif ($staff && ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^[0-9+()\-\s]{7,30}$/', $phone))) $error = 'Enter your name, a working email address and your phone number.';
    elseif ($staff && dbQueryOne('SELECT id FROM users WHERE email = ? AND id <> ?', [$email, $user['id']])) $error = 'That email address belongs to another account.';
    else {
        dbExecute('UPDATE users SET password_hash = ?, must_change_pw = 0 WHERE id = ?', [password_hash($new, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]), $user['id']]);
        if ($staff) {
            dbExecute('UPDATE users SET name = ?, email = ?, phone = ? WHERE id = ?', [$name, $email, $phone, $user['id']]);
            $_SESSION['user_name'] = $name;
            $_SESSION['user_email'] = $email;
        }
        uthenga_auth_sign_out_others((string) $user['id']);
        logAction('Password Changed', 'User completed the required password change.');
        redirect(BASE_URL . ($staff ? 'admin/dashboard.php' : 'dashboard.php'));
    }
}
$old = static fn(string $k): string => e((string) ($_POST[$k] ?? $user[$k] ?? ''));
uthenga_auth_card('Choose your own password', $staff);
uthenga_auth_say($error); ?>
  <p>You signed in with a temporary password. Replace it to carry on.</p>
  <form class="ut-auth__form" method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
    <?php if ($staff): ?><label class="form-label" for="name">Your name</label><input class="form-control" id="name" name="name" autocomplete="name" required value="<?= $old('name') ?>">
    <label class="form-label" for="email">Email</label><input class="form-control" type="email" id="email" name="email" autocomplete="email" required value="<?= $old('email') ?>">
    <label class="form-label" for="phone">Phone</label><input class="form-control" type="tel" id="phone" name="phone" autocomplete="tel" required value="<?= $old('phone') ?>"><?php endif; ?>
    <label class="form-label" for="current">Temporary password</label><input class="form-control" type="password" id="current" name="current" autocomplete="current-password" required>
    <?php uthenga_auth_new_password(); ?><button class="btn btn-primary btn-lg" type="submit">Save and continue</button></form>
  <div class="ut-auth__alt"><a href="<?= BASE_URL ?>logout.php">Sign out</a></div>
<?php uthenga_auth_end();
