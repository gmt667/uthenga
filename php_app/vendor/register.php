<?php
/**
 * Uthenga - Vendor Registration Page
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/brand_icons.php';
require_once __DIR__ . '/../includes/account_verification.php';
require_once __DIR__ . '/../includes/identity.php';

if (isLoggedIn()) {
    $role = $_SESSION['user_role'] ?? '';
    if ($role === ROLE_SUPER_ADMIN) {
        redirect(BASE_URL . 'admin/super-dashboard.php');
    } elseif (in_array($role, ADMIN_ROLES, true)) {
        redirect(BASE_URL . 'admin/dashboard.php');
    } elseif (in_array($role, VENDOR_ROLES, true)) {
        $current = dbQueryOne('SELECT is_approved FROM users WHERE id = ?', [$_SESSION['user_id']]);
        redirect(($current && !$current['is_approved']) ? BASE_URL . 'vendor/pending.php' : BASE_URL . 'vendor/dashboard.php');
    }
    redirect(BASE_URL . 'dashboard.php');
}

$errors = [];
$old = [];
$categories = ['Hotel', 'Lodge', 'Tour Operator', 'Transport Provider', 'Event Organizer', 'Quick Taxi Provider', 'Other'];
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
            'name'          => trim($_POST['name'] ?? ''),
            'email'         => trim($_POST['email'] ?? ''),
            'phone'         => trim($_POST['phone'] ?? ''),
            'business_name' => trim($_POST['business_name'] ?? ''),
            'category'      => trim($_POST['category'] ?? ''),
            'city'          => trim($_POST['city'] ?? ''),
            'address'       => trim($_POST['address'] ?? ''),
            'description'   => trim($_POST['description'] ?? ''),
        ];
        $password  = (string) ($_POST['password'] ?? '');
        $password2 = (string) ($_POST['password2'] ?? '');

        if ($old['name'] === '') $errors[] = 'Full name is required.';
        if ($old['email'] === '') $errors[] = 'Email address is required.';
        if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
        if ($old['phone'] === '') $errors[] = 'Phone number is required.';
        if (!preg_match('/^[0-9+()\-\s]{7,30}$/', $old['phone'])) $errors[] = 'Please enter a valid phone number.';
        if ($old['business_name'] === '') $errors[] = 'Business name is required.';
        if ($old['category'] === '') $errors[] = 'Business category is required.';
        if (!in_array($old['category'], $categories, true)) $errors[] = 'Please choose a valid business category.';
        if ($password === '') $errors[] = 'Password is required.';
        if (strlen($password) < MIN_PASSWORD_LEN) $errors[] = 'Password must be at least ' . MIN_PASSWORD_LEN . ' characters.';
        if ($password !== $password2) $errors[] = 'Passwords do not match.';

        [$identity, $identityErrors] = uthenga_identity_input($_POST);
        $errors = array_merge($errors, $identityErrors);
        $old += $identity;

        if (empty($errors)) {
            $exists = dbQueryOne('SELECT id FROM users WHERE email = ? OR phone = ?', [strtolower($old['email']), $old['phone']]);
            if ($exists) {
                $errors[] = 'An account with this email or phone already exists.';
            }
        }

        if (empty($errors)) {
            $userId = generateId('U');
            $hashPw = password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
            $email = strtolower($old['email']);
            $hasJoinedDate = uthenga_column_exists('users', 'joined_date');

            if ($hasJoinedDate) {
                dbExecute(
                    'INSERT INTO users (id, name, email, phone, password_hash, role, is_approved, joined_date) VALUES (?, ?, ?, ?, ?, ?, 0, CURDATE())',
                    [$userId, $old['name'], $email, $old['phone'], $hashPw, ROLE_VENDOR]
                );
            } else {
                dbExecute(
                    'INSERT INTO users (id, name, email, phone, password_hash, role, is_approved) VALUES (?, ?, ?, ?, ?, ?, 0)',
                    [$userId, $old['name'], $email, $old['phone'], $hashPw, ROLE_VENDOR]
                );
            }

            try {
                dbExecute(
                    'INSERT INTO vendor_profiles (vendor_id, business_name, phone, address, city, category, description, approval_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [$userId, $old['business_name'], $old['phone'], $old['address'], $old['city'], $old['category'], $old['description'], 'pending']
                );
                uthenga_identity_save($userId, $identity);
            } catch (Throwable $e) {
                error_log('[Uthenga vendor register] vendor_profiles insert failed: ' . $e->getMessage());
            }

            dbExecute(
                'INSERT INTO audit_logs (user_id, user_name, user_role, action, details) VALUES (?, ?, ?, ?, ?)',
                [$userId, $old['name'], ROLE_VENDOR, 'Vendor Registration', "New vendor application submitted for {$old['business_name']}"]
            );

            $welcomeSubject = 'Vendor application received';
            $welcomeHtml = "
            <div style='font-family:sans-serif;max-width:600px;margin:auto;padding:1.5rem;border:1px solid #e2e8f0;border-radius:8px;'>
              <h2 style='color:#06b6d4;'>Vendor Application Received</h2>
              <p>Hello <strong>" . e($old['name']) . "</strong>,</p>
              <p>We have received your vendor application for <strong>" . e($old['business_name']) . "</strong>.</p>
              <table style='width:100%;border-collapse:collapse;margin:1rem 0;'>
                <tr><td style='padding:8px;border-bottom:1px solid #edf2f7;'><strong>Business:</strong></td><td style='padding:8px;border-bottom:1px solid #edf2f7;'>" . e($old['business_name']) . "</td></tr>
                <tr><td style='padding:8px;border-bottom:1px solid #edf2f7;'><strong>Category:</strong></td><td style='padding:8px;border-bottom:1px solid #edf2f7;'>" . e($old['category']) . "</td></tr>
                <tr><td style='padding:8px;border-bottom:1px solid #edf2f7;'><strong>Status:</strong></td><td style='padding:8px;border-bottom:1px solid #edf2f7;'>Pending Verification</td></tr>
              </table>
              <p>Our Admin or Super Admin team will review it and notify you once approved.</p>
            </div>";
            @uthenga_send_mail($email, $welcomeSubject, $welcomeHtml);

            $adminSubject = 'New Vendor Application: ' . $old['business_name'];
            $adminHtml = "
            <div style='font-family:sans-serif;max-width:600px;margin:auto;padding:1.5rem;border:1px solid #e2e8f0;border-radius:8px;'>
              <h2 style='color:#06b6d4;'>New Vendor Application</h2>
              <table style='width:100%;border-collapse:collapse;margin:1rem 0;'>
                <tr><td style='padding:8px;border-bottom:1px solid #edf2f7;'><strong>Name:</strong></td><td style='padding:8px;border-bottom:1px solid #edf2f7;'>" . e($old['name']) . "</td></tr>
                <tr><td style='padding:8px;border-bottom:1px solid #edf2f7;'><strong>Email:</strong></td><td style='padding:8px;border-bottom:1px solid #edf2f7;'>" . e($old['email']) . "</td></tr>
                <tr><td style='padding:8px;border-bottom:1px solid #edf2f7;'><strong>Phone:</strong></td><td style='padding:8px;border-bottom:1px solid #edf2f7;'>" . e($old['phone']) . "</td></tr>
                <tr><td style='padding:8px;border-bottom:1px solid #edf2f7;'><strong>Business:</strong></td><td style='padding:8px;border-bottom:1px solid #edf2f7;'>" . e($old['business_name']) . "</td></tr>
                <tr><td style='padding:8px;border-bottom:1px solid #edf2f7;'><strong>Category:</strong></td><td style='padding:8px;border-bottom:1px solid #edf2f7;'>" . e($old['category']) . "</td></tr>
                <tr><td style='padding:8px;border-bottom:1px solid #edf2f7;'><strong>City:</strong></td><td style='padding:8px;border-bottom:1px solid #edf2f7;'>" . e($old['city']) . "</td></tr>
              </table>
            </div>";
            @uthenga_send_mail(SUPPORT_EMAIL, $adminSubject, $adminHtml);

            UthengaAccountVerification::begin(['id' => $userId]);
            redirect(BASE_URL . 'verify-account.php');
        }
    }
}

$pageTitle = 'List your business';
$activeNav = '';
require_once __DIR__ . '/../includes/header.php';
$field = static function (string $name, string $label, array $attributes = []) use ($old): void {
    $attributes += ['type' => 'text'];
    $rendered = '';
    foreach ($attributes as $key => $value) $rendered .= $value === true ? " {$key}" : ' ' . $key . '="' . e((string) $value) . '"';
    echo '<div><label class="form-label" for="' . $name . '">' . e($label) . '</label><input class="form-control" id="' . $name . '" name="' . $name . '" value="' . e($attributes['type'] === 'password' ? '' : ($old[$name] ?? '')) . '"' . $rendered . '></div>';
};
?>
<section class="ut-auth">
  <div class="ut-auth__card ut-auth__card--wide">
    <h1>List your business</h1>
    <p>Fill this in, confirm your email with a code, and our team reviews your application. You'll get an email as soon as it's approved.</p>
    <?php foreach ($errors as $message): ?><div class="alert alert-error" role="alert"><?= e($message) ?></div><?php endforeach; ?>
    <form class="ut-auth__form" method="post" id="vendor-register-form">
      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
      <h2 class="ut-auth__part">The business</h2>
      <div class="ut-pair">
        <?php $field('business_name', 'Business name', ['required' => true, 'autocomplete' => 'organization']); ?>
        <div><label class="form-label" for="category">What do you offer?</label>
          <select class="form-control" id="category" name="category" required><option value="">Choose one</option><?php foreach ($categories as $category): ?><option <?= ($old['category'] ?? '') === $category ? 'selected' : '' ?>><?= e($category) ?></option><?php endforeach; ?></select></div>
        <?php $field('city', 'Town or city', ['autocomplete' => 'address-level2']); $field('address', 'Address', ['autocomplete' => 'street-address']); ?>
      </div>
      <label class="form-label" for="description">Describe it in a sentence or two</label>
      <textarea class="form-control" id="description" name="description" rows="3"><?= e($old['description'] ?? '') ?></textarea>
      <h2 class="ut-auth__part">You</h2>
      <div class="ut-pair">
        <?php $field('name', 'Full name', ['required' => true, 'autocomplete' => 'name']); $field('phone', 'Phone', ['type' => 'tel', 'required' => true, 'autocomplete' => 'tel']);
        $field('email', 'Email', ['type' => 'email', 'required' => true, 'autocomplete' => 'email']); ?><span></span><?php
        $field('password', 'Password (' . MIN_PASSWORD_LEN . ' characters or more)', ['type' => 'password', 'required' => true, 'minlength' => MIN_PASSWORD_LEN, 'autocomplete' => 'new-password']);
        $field('password2', 'Password again', ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password', 'data-match' => 'password']); ?>
      </div>
      <label class="ut-check"><input type="checkbox" data-show-password="password password2"> Show passwords</label>
      <h2 class="ut-auth__part">Your identity</h2>
      <p>We check who is selling before money can be paid out. Only our review team sees these.</p>
      <?php uthenga_identity_fields($old); ?>
      <button class="btn btn-primary btn-lg" type="submit">Send application</button>
    </form>
    <div class="ut-auth__alt"><a href="<?= BASE_URL ?>login.php">I already have an account</a><a href="<?= BASE_URL ?>register.php">I only want to book</a></div>
  </div>
</section>
<?php $pageFooterScripts = ['assets/js/account.js']; require_once __DIR__ . '/../includes/footer.php'; ?>
