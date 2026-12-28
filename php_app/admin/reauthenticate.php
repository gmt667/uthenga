<?php
/** Short-lived, session-bound reauthentication for high-risk admin actions. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/totp_helper.php';
require_once __DIR__ . '/../includes/account_verification.php';

requireAdmin();
$categories = ['admin_access', 'finance', 'settlements', 'security'];
$category = strtolower(trim((string) ($_GET['category'] ?? $_POST['category'] ?? '')));
if (!in_array($category, $categories, true)) sendFriendlyError('This confirmation request is not available.', 400);
$returnTo = uthenga_safe_redirect_url((string) ($_GET['return'] ?? $_POST['return'] ?? ''), BASE_URL . 'admin/dashboard.php');
$error = '';
$accountForForm = adminCurrentAccount();
$requiresTwoFactor = !empty($accountForForm['two_factor_enabled']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $error = 'Your session has expired. Please try again.';
    } elseif (UthengaAuthThrottle::blocked('again:' . $_SESSION['user_id'])) {
        $error = 'Too many wrong passwords. Please wait ' . UthengaAuthThrottle::WINDOW_MINUTES . ' minutes.';
    } else {
        $account = adminCurrentAccount();
        $password = (string) ($_POST['password'] ?? '');
        $code = trim((string) ($_POST['code'] ?? ''));
        $twoFactorRequired = !empty($account['two_factor_enabled']);
        $twoFactorValid = !$twoFactorRequired;
        if ($twoFactorRequired && uthenga_table_exists('two_factor_auth')) {
            $config = dbQueryOne('SELECT secret FROM two_factor_auth WHERE user_id = ?', [$account['id']]);
            $twoFactorValid = $config && TotpHelper::verifyCode((string) $config['secret'], $code);
        }
        $stored = $account ? dbQueryOne('SELECT password_hash FROM users WHERE id = ?', [$account['id']]) : null;
        if (!$account || !$stored || !password_verify($password, (string) ($stored['password_hash'] ?? '')) || !$twoFactorValid) {
            UthengaAuthThrottle::fail('again:' . $_SESSION['user_id']);
            adminLogAuthorizationDenied('reauthentication_failed');
            $error = 'That is not right. Please try again.';
        } else {
            UthengaAuthThrottle::clear('again:' . $_SESSION['user_id']);
            $_SESSION['admin_reauth'][$category] = time();
            logAction('Admin Reauthenticated', 'category=' . $category);
            $redo = $_SESSION['admin_redo'] ?? null;
            unset($_SESSION['admin_redo']);
            if (!$redo || $redo['category'] !== $category || $redo['at'] < time() - 600) redirect($returnTo);
            // Carry on with the change they had started.
            $fields = '';
            $add = static function (string $name, mixed $value) use (&$add, &$fields): void {
                if (is_array($value)) { foreach ($value as $k => $v) $add($name . '[' . $k . ']', $v); return; }
                $fields .= '<input type="hidden" name="' . e($name) . '" value="' . e((string) $value) . '">';
            };
            foreach ($redo['post'] as $k => $v) $add((string) $k, $v);
            require_once __DIR__ . '/../includes/auth_shell.php';
            uthenga_auth_card('Thank you', true);
            echo '<p>Finishing what you started.</p><form method="post" id="redo" class="ut-auth__form" action="', e($redo['to']), '">', $fields, '<button class="btn btn-primary btn-lg">Carry on</button></form><script>document.getElementById("redo").submit()</script>';
            uthenga_auth_end();
            exit;
        }
    }
}
require_once __DIR__ . '/../includes/auth_shell.php';
uthenga_auth_card('Enter your password again', true);
uthenga_auth_say($error); ?>
  <p>This change is important, so we check it is really you.</p>
  <form class="ut-auth__form" method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><input type="hidden" name="category" value="<?= e($category) ?>"><input type="hidden" name="return" value="<?= e($returnTo) ?>">
    <label class="form-label" for="password">Password</label><input class="form-control" type="password" id="password" name="password" autocomplete="current-password" required autofocus>
    <?php if ($requiresTwoFactor): ?><label class="form-label" for="code">Code from your app</label><input class="form-control ut-code" id="code" name="code" inputmode="numeric" maxlength="6" autocomplete="one-time-code" required><?php endif; ?>
    <button class="btn btn-primary btn-lg" type="submit">Continue</button></form>
  <div class="ut-auth__alt"><a href="<?= BASE_URL ?>admin/dashboard.php">Cancel</a></div>
<?php uthenga_auth_end();
