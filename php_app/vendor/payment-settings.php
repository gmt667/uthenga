<?php
/**
 * Where a business is paid. Only the destination is asked for; payment company
 * keys belong to Uthenga. Any change is checked by staff again before money moves.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/account_verification.php';

requireWaitingVendor();
require_once __DIR__ . '/../includes/dashboard_shell.php';

$vendorId = (string) ($_SESSION['user_id'] ?? '');
$message = '';
$err = '';
$account = dbQueryOne('SELECT email, password_hash FROM users WHERE id = ?', [$vendorId]) ?: [];
// The first time there is nothing to steal. After that, a change needs the password.
$needsPassword = !empty($account['password_hash']) && dbCount('SELECT COUNT(*) FROM uthenga_vendor_payment_profiles WHERE vendor_id = ?', [$vendorId]) > 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !validateCsrf()) $err = 'This page has been open a while. Please save again.';
elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = is_string($_POST['my_password'] ?? null) ? $_POST['my_password'] : ''; // as typed
    unset($_POST['my_password']);
    foreach ($_POST as $k => $v) $_POST[$k] = is_string($v) ? mb_substr(trim($v), 0, 120) : '';
    $method = trim((string) ($_POST['settlement_method'] ?? 'bank'));
    if (!in_array($method, ['bank', 'mobile_money'], true)) {
        $err = 'Choose how you want to be paid.';
    } elseif ($method === 'bank' && (trim($_POST['bank_name'] ?? '') === '' || trim($_POST['bank_account_number'] ?? '') === '' || trim($_POST['bank_account_name'] ?? '') === '')) {
        $err = 'Fill in the bank, the account name and the account number.';
    } elseif ($method === 'mobile_money' && (!in_array($_POST['mobile_money_provider'] ?? '', ['airtel', 'mpamba'], true) || !preg_match('/^(?:\+?265|0)?\s?(?:[89]\d{2})(?:\s?\d){6}$/', $_POST['mobile_money_number'] ?? ''))) {
        $err = 'Give the network and a Malawi phone number, such as 0991 234 567.';
    } elseif ($needsPassword && UthengaAuthThrottle::blocked((string) $account['email'])) {
        $err = 'Too many wrong passwords. Wait 15 minutes and try again.';
    } elseif ($needsPassword && !password_verify($password, (string) $account['password_hash'])) {
        UthengaAuthThrottle::fail((string) $account['email']);
        $err = 'That is not your password. We ask for it so that nobody else can send your money somewhere new.';
    } else {
        $existing = dbQueryOne('SELECT * FROM uthenga_vendor_payment_profiles WHERE vendor_id = ?', [$vendorId]);
        $params = [
            $method,
            $method === 'bank' ? trim($_POST['bank_name']) : null,
            $method === 'bank' ? trim($_POST['bank_account_name']) : null,
            $method === 'bank' ? trim($_POST['bank_account_number']) : null,
            $method === 'bank' ? trim($_POST['bank_branch'] ?? '') : null,
            $method === 'mobile_money' ? trim($_POST['mobile_money_provider']) : null,
            $method === 'mobile_money' ? trim($_POST['mobile_money_number']) : null,
        ];
        if ($existing) {
            // Any change to the settlement destination must be re-verified —
            // never let an edited payout destination silently keep an old
            // "verified" status.
            dbExecute("
                UPDATE uthenga_vendor_payment_profiles
                SET settlement_method = ?, bank_name = ?, bank_account_name = ?, bank_account_number = ?, bank_branch = ?,
                    mobile_money_provider = ?, mobile_money_number = ?, verification_status = 'PENDING', verified_by = NULL, verified_at = NULL
                WHERE vendor_id = ?
            ", [...$params, $vendorId]);
        } else {
            dbExecute("
                INSERT INTO uthenga_vendor_payment_profiles
                    (vendor_id, settlement_method, bank_name, bank_account_name, bank_account_number, bank_branch, mobile_money_provider, mobile_money_number, verification_status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'PENDING')
            ", [$vendorId, ...$params]);
        }
        $message = 'Saved. We check new details before the next payout.';
        // Told by email as well, so the owner hears of it even if somebody else did this.
        require_once __DIR__ . '/../includes/tell.php';
        if ($existing) @uthenga_tell($vendorId, 'security', 'Your payout details were changed', 'From now on your money goes to ' . ($method === 'bank' ? trim($_POST['bank_name']) . ', account ending ' . substr(preg_replace('/\D/', '', $_POST['bank_account_number']), -4) : 'the mobile money number ending ' . substr(preg_replace('/\D/', '', $_POST['mobile_money_number']), -3)) . ', after we have rung you to check. If you did not do this, call us now on ' . SUPPORT_PHONE . '.', 'vendor/payment-settings.php');
        logAction('Payout details changed', uthenga_vendor_business_name($vendorId));
    }
}

$profile = dbQueryOne('SELECT * FROM uthenga_vendor_payment_profiles WHERE vendor_id = ?', [$vendorId]) ?: [];
$now = $err !== '' ? $_POST + $profile : $profile;
$is = static fn(string $k, string $v): string => (string) ($now[$k] ?? '') === $v ? 'selected' : '';
$val = static fn(string $k): string => e((string) ($now[$k] ?? ''));
$state = ['PENDING' => 'We are checking these details. Payouts wait until that is done.', 'VERIFIED' => 'Checked. Your payouts go here.', 'REJECTED' => 'We could not confirm these details. Correct them and save again.'][$profile['verification_status'] ?? ''] ?? 'We do not know where to send your money yet.';
renderDashboardChromeStart(['title' => 'Payout details', 'active' => 'vendor/payment-settings.php', 'scripts' => ['assets/js/payout.js']]);
if ($message): ?><div class="alert alert-success" role="status"><?= e($message) ?></div><?php endif;
if ($err): ?><div class="alert alert-error" role="alert"><?= e($err) ?></div><?php endif; ?>
<p><?= e($state) ?></p>
<form method="post" class="ws-form po" id="payout">
  <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
  <div><label class="form-label" for="po-how">Pay me by</label><select class="form-control" id="po-how" name="settlement_method"><option value="bank">Bank account</option><option value="mobile_money" <?= $is('settlement_method', 'mobile_money') ?>>Mobile money</option></select></div>
  <fieldset data-for="bank">
    <div><label class="form-label" for="po-bank">Bank</label><input class="form-control" id="po-bank" name="bank_name" maxlength="120" value="<?= $val('bank_name') ?>"></div>
    <div><label class="form-label" for="po-name">Name on the account</label><input class="form-control" id="po-name" name="bank_account_name" maxlength="120" value="<?= $val('bank_account_name') ?>"></div>
    <div><label class="form-label" for="po-no">Account number</label><input class="form-control" id="po-no" name="bank_account_number" inputmode="numeric" maxlength="40" value="<?= $val('bank_account_number') ?>"></div>
    <div><label class="form-label" for="po-branch">Branch, if you know it</label><input class="form-control" id="po-branch" name="bank_branch" maxlength="120" value="<?= $val('bank_branch') ?>"></div>
  </fieldset>
  <fieldset data-for="mobile_money">
    <div><label class="form-label" for="po-net">Network</label><select class="form-control" id="po-net" name="mobile_money_provider"><option value="airtel">Airtel Money</option><option value="mpamba" <?= $is('mobile_money_provider', 'mpamba') ?>>TNM Mpamba</option></select></div>
    <div><label class="form-label" for="po-phone">Phone number</label><input class="form-control" id="po-phone" type="tel" name="mobile_money_number" maxlength="20" value="<?= $val('mobile_money_number') ?>"></div>
  </fieldset>
  <?php if ($needsPassword): ?><div><label class="form-label" for="po-pass">Your Uthenga password</label><input class="form-control" id="po-pass" type="password" name="my_password" autocomplete="current-password" required><small>So that nobody else can send your money somewhere new.</small></div><?php endif; ?>
  <button class="btn btn-primary">Save payout details</button>
</form>
<?php renderDashboardChromeEnd();
