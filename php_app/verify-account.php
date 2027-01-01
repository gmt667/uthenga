<?php
/**
 * Confirm a new customer or vendor account with a one-time code.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/account_verification.php';

if (isLoggedIn()) redirectByRole(currentRole());

$user = UthengaAccountVerification::pendingUser();
if (!$user) redirect(BASE_URL . 'login.php');

// The page asks now and then whether the message came back.
if (isset($_GET['arrived'])) {
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode(['problem' => UthengaAccountVerification::undelivered($user)]);
    exit;
}

$canChange = uthenga_signup_unfinished($user);
$error = '';
$typed = '';
$notice = '';
$devCode = '';

$finish = static function (array $user): never {
    $target = (string) ($_SESSION['verify_redirect'] ?? '');
    $isVendor = in_array($user['role'], VENDOR_ROLES, true);
    uthenga_auth_login_user($user);
    logAction('Account Verified', 'Confirmed by one-time code.');
    if ($isVendor && empty($user['is_approved'])) {
        require_once __DIR__ . '/includes/papers.php';
        try { uthenga_business_try_open((string) $user['id']); } catch (Throwable $e) { error_log('[Papers] ' . $e->getMessage()); }
    }
    if ($isVendor && empty($user['is_approved'])) redirect(BASE_URL . 'vendor/portal.php');
    if ($target !== '') redirect($target);
    redirectByRole((string) $user['role']);
};

if (!UthengaAccountVerification::isRequired($user)) $finish($user);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $error = 'This page was open for a while. Please try again.';
    } elseif (($_POST['step'] ?? '') === 'resend') {
        $result = UthengaAccountVerification::send($user, (string) ($_POST['channel'] ?? 'email'));
        $result['sent'] ? $notice = $result['message'] : $error = $result['message'];
        $devCode = $result['dev_code'] ?? '';
    } elseif (($_POST['step'] ?? '') === 'email') {
        $typed = trim((string) ($_POST['email'] ?? ''));
        if (strcasecmp($typed, (string) $user['email']) === 0) $error = 'That is the address we already used. Enter a different one.';
        else $error = UthengaAccountVerification::changeEmail($user, $typed);
        if ($error === '') {
            $user = UthengaAccountVerification::pendingUser() ?? $user;
            $typed = '';
            $result = UthengaAccountVerification::send($user, 'email', true);
            $result['sent'] ? $notice = $result['message'] : $error = $result['message'];
            $devCode = $result['dev_code'] ?? '';
        }
    } else {
        $result = UthengaAccountVerification::verify($user, (string) ($_POST['code'] ?? ''));
        if ($result['verified']) $finish(UthengaAccountVerification::pendingUser() ?? $user);
        $error = $result['message'];
    }
} elseif (empty($_SESSION['verify_code_sent_for']) || $_SESSION['verify_code_sent_for'] !== $user['id']) {
    $_SESSION['verify_code_sent_for'] = $user['id'];
    $result = UthengaAccountVerification::send($user);
    $result['sent'] || $result['wait'] === 0 ? null : $notice = '';
    if (!$result['sent']) $error = $result['message'];
    $devCode = $result['dev_code'] ?? '';
}

if ($error === '' && $notice === '') $error = UthengaAccountVerification::undelivered($user);
$pageTitle = 'Confirm your account';
$activeNav = '';
require_once __DIR__ . '/includes/header.php';
?>
<section class="ut-auth">
  <div class="ut-auth__card">
    <h1>Enter your code</h1>
    <p>We sent a <?= UthengaAccountVerification::CODE_LENGTH ?>-digit code to <strong><?= e($canChange ? (string) $user['email'] : UthengaAccountVerification::mask($user)) ?></strong>. It works for <?= UthengaAccountVerification::TTL_MINUTES ?> minutes.</p>
    <p><strong>Not in your inbox? Look in Spam or Junk.</strong> Open it there and choose "Not spam". Still nothing? Call <a style="white-space:nowrap" href="tel:<?= e(preg_replace('/[^\d+]/', '', SUPPORT_PHONE)) ?>"><?= e(SUPPORT_PHONE) ?></a> and we will confirm you by phone.</p>
    <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <div class="alert alert-error" role="alert" data-undelivered hidden></div>
    <?php if ($notice): ?><div class="alert alert-success" role="status"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($devCode !== ''): ?><div class="alert alert-info">Development only: the code is <strong><?= e($devCode) ?></strong></div><?php endif; ?>

    <form method="post" class="ut-auth__form">
      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
      <label class="form-label" for="code">Code</label>
      <input class="form-control ut-code" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]*" maxlength="7" required autofocus>
      <button class="btn btn-primary btn-lg" type="submit">Confirm account</button>
    </form>

    <div class="ut-auth__alt">
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="step" value="resend">
        <button class="ut-link" name="channel" value="email" type="submit">Send a new code</button>
        <?php if (UthengaAccountVerification::smsAvailable() && trim((string) $user['phone']) !== ''): ?>
          <button class="ut-link" name="channel" value="sms" type="submit">Text it to me instead</button>
        <?php endif; ?>
      </form>
      <a href="<?= BASE_URL ?>logout.php">Use a different account</a>
    </div>
    <?php if ($canChange): ?>
    <details class="ut-auth__fix" data-fix-email<?= $typed !== '' || str_contains($error, 'below') ? ' open' : '' ?>>
      <summary>Wrong email address?</summary>
      <form method="post" class="ut-auth__form">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="step" value="email">
        <label class="form-label" for="new-email">Correct email address</label>
        <input class="form-control" id="new-email" name="email" type="email" autocomplete="email" maxlength="180" value="<?= e($typed !== '' ? $typed : (string) $user['email']) ?>" required>
        <button class="btn btn-secondary" type="submit">Change it and send a new code</button>
      </form>
    </details>
    <?php endif; ?>
  </div>
</section>
<?php $pageFooterScripts = ['assets/js/account.js']; require_once __DIR__ . '/includes/footer.php'; ?>
