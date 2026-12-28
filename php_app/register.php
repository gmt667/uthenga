<?php
/**
 * Uthenga - Customer Registration Page
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/brand_icons.php';
require_once __DIR__ . '/includes/account_verification.php';

if (isLoggedIn()) redirect(BASE_URL . 'dashboard.php');

$errors = [];
$old = [];
$refCodeVal = trim($_GET['ref'] ?? ($_POST['referral_code'] ?? ''));
$socialLoginEnabled = (
    (defined('GOOGLE_CLIENT_ID') && GOOGLE_CLIENT_ID !== '' && defined('GOOGLE_CLIENT_SECRET') && GOOGLE_CLIENT_SECRET !== '') ||
    (defined('FACEBOOK_APP_ID') && FACEBOOK_APP_ID !== '' && defined('FACEBOOK_APP_SECRET') && FACEBOOK_APP_SECRET !== '') ||
    (defined('MICROSOFT_CLIENT_ID') && MICROSOFT_CLIENT_ID !== '' && defined('MICROSOFT_CLIENT_SECRET') && MICROSOFT_CLIENT_SECRET !== '')
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security token mismatch. Please refresh and try again.';
    } else {
        $old = [
            'name'  => trim($_POST['name'] ?? ''),
            'email' => trim($_POST['email'] ?? ''),
            'phone' => trim($_POST['phone'] ?? ''),
        ];
        $password     = $_POST['password'] ?? '';
        $password2    = $_POST['password2'] ?? '';
        $referralCode = trim($_POST['referral_code'] ?? '');

        if (empty($old['name'])) $errors[] = 'Full name is required.';
        if (strlen($old['name']) < 2) $errors[] = 'Name must be at least 2 characters.';
        if (empty($old['email'])) $errors[] = 'Email address is required.';
        if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email address.';
        if (empty($old['phone'])) $errors[] = 'Phone number is required.';
        if ($old['phone'] !== '' && !preg_match('/^[0-9+()\-\s]{7,30}$/', $old['phone'])) $errors[] = 'Please enter a valid phone number.';
        if (strlen($password) < MIN_PASSWORD_LEN) $errors[] = 'Password must be at least ' . MIN_PASSWORD_LEN . ' characters.';
        if ($password !== $password2) $errors[] = 'Passwords do not match.';

        if (!empty($referralCode)) {
            $refExists = dbQueryOne('SELECT id FROM referral_codes WHERE code = ? AND is_active = 1', [$referralCode]);
            if (!$refExists) {
                $errors[] = 'Invalid or inactive referral code.';
            }
        }

        if (empty($errors)) {
            $existing = dbQueryOne('SELECT id FROM users WHERE email = ?', [strtolower($old['email'])]);
            $restart = $existing ? uthenga_auth_find_user_by_email($old['email']) : null;
            if ($restart && !uthenga_signup_unfinished($restart)) $restart = null;
            if ($existing && !$restart) $errors[] = 'You already have an account with this email. Sign in to continue.';
        }

        if (empty($errors)) {
            $userId = generateId('U');
            $hashPw = password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
            $hasJoinedDate = uthenga_column_exists('users', 'joined_date');

            if ($restart) {
                // Signed up before but never confirmed. Whoever reads the code we send owns the account.
                $userId = (string) $restart['id'];
                dbExecute('UPDATE users SET name = ?, phone = ?, password_hash = ?, role = ?, is_approved = 1 WHERE id = ?', [$old['name'], $old['phone'], $hashPw, ROLE_CUSTOMER, $userId]);
                unset($_SESSION['verify_code_sent_for']);
            } elseif ($hasJoinedDate) {
                dbExecute(
                    'INSERT INTO users (id, name, email, phone, password_hash, role, is_approved, joined_date) VALUES (?, ?, ?, ?, ?, ?, ?, CURDATE())',
                    [$userId, $old['name'], strtolower($old['email']), $old['phone'], $hashPw, ROLE_CUSTOMER, 1]
                );
            } else {
                dbExecute(
                    'INSERT INTO users (id, name, email, phone, password_hash, role, is_approved) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$userId, $old['name'], strtolower($old['email']), $old['phone'], $hashPw, ROLE_CUSTOMER, 1]
                );
            }

            dbExecute(
                'INSERT INTO audit_logs (user_id, user_name, user_role, action, details) VALUES (?, ?, ?, ?, ?)',
                [$userId, $old['name'], ROLE_CUSTOMER, 'Customer Registration', "New customer account registered: {$old['email']}"]
            );

            if ($referralCode !== '') {
                dbExecute('UPDATE users SET pending_referral_code = ? WHERE id = ?', [$referralCode, $userId]);
            }

            // Notify Administrator
            $adminSubject = 'New User Registration: ' . $old['name'];
            $adminHtml = "
            <div style='font-family:sans-serif;max-width:600px;margin:auto;padding:1.5rem;border:1px solid #e2e8f0;border-radius:8px;'>
              <h2 style='color:#06b6d4;'>New User Registered</h2>
              <p>An administrator notification: A new user has registered on Uthenga Marketplace.</p>
              <table style='width:100%;border-collapse:collapse;margin:1rem 0;'>
                <tr><td style='padding:8px;border-bottom:1px solid #edf2f7;'><strong>Full Name:</strong></td><td style='padding:8px;border-bottom:1px solid #edf2f7;'>" . e($old['name']) . "</td></tr>
                <tr><td style='padding:8px;border-bottom:1px solid #edf2f7;'><strong>Email:</strong></td><td style='padding:8px;border-bottom:1px solid #edf2f7;'>" . e($old['email']) . "</td></tr>
                <tr><td style='padding:8px;border-bottom:1px solid #edf2f7;'><strong>Phone:</strong></td><td style='padding:8px;border-bottom:1px solid #edf2f7;'>" . e($old['phone']) . "</td></tr>
                <tr><td style='padding:8px;border-bottom:1px solid #edf2f7;'><strong>Account Type:</strong></td><td style='padding:8px;border-bottom:1px solid #edf2f7;'>Customer</td></tr>
                <tr><td style='padding:8px;border-bottom:1px solid #edf2f7;'><strong>Registration Date:</strong></td><td style='padding:8px;border-bottom:1px solid #edf2f7;'>" . date('Y-m-d') . "</td></tr>
              </table>
            </div>";
            @uthenga_send_mail(SUPPORT_EMAIL, $adminSubject, $adminHtml);

            UthengaAccountVerification::begin(['id' => $userId], uthenga_safe_redirect_url((string) ($_POST['redirect'] ?? $_GET['redirect'] ?? ''), ''));
            redirect(BASE_URL . 'verify-account.php');
        }
    }
}

$pageTitle = 'Create your account';
$activeNav = '';
require_once __DIR__ . '/includes/header.php';
$redirect = uthenga_safe_redirect_url((string) ($_POST['redirect'] ?? $_GET['redirect'] ?? ''), '');
?>
<section class="ut-auth">
  <div class="ut-auth__card">
    <h1>Create your account</h1>
    <p>One account for buses, taxis, events and stays. We'll send a code to your email to confirm it.</p>
    <?php foreach ($errors as $message): ?><div class="alert alert-error" role="alert"><?= e($message) ?></div><?php endforeach; ?>
<?php if ($socialLoginEnabled): ?>
    <div style="display:grid;gap:0.75rem;margin:1rem 0 1.5rem;">
      <?php if (defined('GOOGLE_CLIENT_ID') && GOOGLE_CLIENT_ID !== '' && defined('GOOGLE_CLIENT_SECRET') && GOOGLE_CLIENT_SECRET !== ''): ?>
      <a href="<?= BASE_URL ?>auth/google.php?role=customer" id="btn-google-register" class="oauth-btn oauth-google">
        <?= uthenga_brand_icon_svg('google') ?>
        <span>Continue with Google</span>
      </a>
      <?php endif; ?>
      <?php if (defined('FACEBOOK_APP_ID') && FACEBOOK_APP_ID !== '' && defined('FACEBOOK_APP_SECRET') && FACEBOOK_APP_SECRET !== ''): ?>
      <a href="<?= BASE_URL ?>auth/facebook.php?role=customer" id="btn-facebook-register" class="oauth-btn oauth-facebook">
        <?= uthenga_brand_icon_svg('facebook') ?>
        <span>Continue with Facebook</span>
      </a>
      <?php endif; ?>
      <?php if (defined('MICROSOFT_CLIENT_ID') && MICROSOFT_CLIENT_ID !== '' && defined('MICROSOFT_CLIENT_SECRET') && MICROSOFT_CLIENT_SECRET !== ''): ?>
      <a href="<?= BASE_URL ?>auth/microsoft.php?role=customer" id="btn-microsoft-register" class="oauth-btn oauth-microsoft">
        <?= uthenga_brand_icon_svg('microsoft') ?>
        <span>Continue with Microsoft</span>
      </a>
      <?php endif; ?>

      <div style="display:flex;align-items:center;gap:0.75rem;margin:0.25rem 0;">
        <div style="flex:1;height:1px;background:var(--clr-border);"></div>
        <span class="text-xs text-muted" style="white-space:nowrap;">or register with email</span>
        <div style="flex:1;height:1px;background:var(--clr-border);"></div>
      </div>
    </div>
    <?php endif; ?>


    <?php if ($errors): ?>
      <div class="alert alert-error">
        <div>
          <?php foreach ($errors as $err): ?>
            <div>&times; <?= e($err) ?></div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    
    <form class="ut-auth__form" method="post" id="register-form">
      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
      <input type="hidden" name="redirect" value="<?= e($redirect) ?>">
      <label class="form-label" for="name">Full name</label>
      <input class="form-control" id="name" name="name" autocomplete="name" required minlength="2" value="<?= e($old['name'] ?? '') ?>">
      <label class="form-label" for="email">Email</label>
      <input class="form-control" type="email" id="email" name="email" autocomplete="email" required value="<?= e($old['email'] ?? '') ?>">
      <label class="form-label" for="phone">Phone</label>
      <input class="form-control" type="tel" id="phone" name="phone" autocomplete="tel" required placeholder="0999 123 456" value="<?= e($old['phone'] ?? '') ?>">
      <label class="form-label" for="password">Password</label>
      <input class="form-control" type="password" id="password" name="password" autocomplete="new-password" required minlength="<?= MIN_PASSWORD_LEN ?>" aria-describedby="password-help">
      <small id="password-help"><?= MIN_PASSWORD_LEN ?> characters or more.</small>
      <label class="form-label" for="password2">Password again</label>
      <input class="form-control" type="password" id="password2" name="password2" autocomplete="new-password" required data-match="password">
      <label class="ut-check"><input type="checkbox" data-show-password="password password2"> Show passwords</label>
      <details class="ut-more" <?= $refCodeVal !== '' ? 'open' : '' ?>><summary>I have a referral code</summary>
        <label class="sr-only" for="referral_code">Referral code</label>
        <input class="form-control" id="referral_code" name="referral_code" value="<?= e($refCodeVal) ?>"></details>
      <button class="btn btn-primary btn-lg" type="submit">Create account</button>
      <small>By creating an account you accept our <a href="<?= BASE_URL ?>terms.php">terms</a> and <a href="<?= BASE_URL ?>privacy.php">privacy policy</a>.</small>
    </form>
    <div class="ut-auth__alt">
      <a href="<?= BASE_URL ?>login.php">I already have an account</a>
      <a href="<?= BASE_URL ?>vendor/register.php">List a business instead</a>
    </div>
  </div>
</section>
<?php $pageFooterScripts = ['assets/js/account.js']; require_once __DIR__ . '/includes/footer.php'; ?>
