<?php
/** Withdrawal accounts of a business: Airtel Money, TNM Mpamba or a bank, and which one its money goes to. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/account_verification.php';
require_once __DIR__ . '/../includes/payout_accounts.php';
requireWaitingVendor();
require_once __DIR__ . '/../includes/dashboard_shell.php';
$me = (string) ($_SESSION['user_id'] ?? ''); $error = ''; $typed = [];
$login = dbQueryOne('SELECT email, password_hash FROM users WHERE id = ?', [$me]) ?: [];
// The first time there is nothing to steal. After that, every change needs the password.
$asks = static fn(): bool => !empty($login['password_hash']) && payout_accounts($me) !== [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = is_string($_POST['my_password'] ?? null) ? $_POST['my_password'] : ''; unset($_POST['my_password']);
    $in = array_map(static fn($v): string => is_string($v) ? $v : '', $_POST); $do = $in['do'] ?? '';
    try {
        if (!validateCsrf()) throw new RuntimeException('This page has been open a while. Please try again.');
        if ($asks()) {
            if (UthengaAuthThrottle::blocked((string) $login['email'])) throw new RuntimeException('Too many wrong passwords. Wait 15 minutes and try again.');
            if (!password_verify($password, (string) $login['password_hash'])) { UthengaAuthThrottle::fail((string) $login['email']); throw new RuntimeException('That is not your password. We ask for it so that nobody else can send your money somewhere new.'); }
        }
        $had = payout_accounts($me) !== [];
        if ($do === 'add') { $a = payout_account_add($me, $in); $said = 'Saved. We check every new account before money goes to it. We may ring you.'; $title = 'A withdrawal account was added'; $words = payout_account_name($a) . ', ' . payout_account_end($a) . ', was added to your business.'; }
        elseif (!empty($in['use'])) { $a = payout_account_choose($me, (int) $in['use']); $said = 'Your money now goes to ' . payout_account_name($a) . ', ' . payout_account_end($a) . '.'; $title = 'Your money goes to another account now'; $words = 'From now on it goes to ' . payout_account_name($a) . ', ' . payout_account_end($a) . '.'; }
        elseif (!empty($in['drop'])) { $a = payout_account_remove($me, (int) $in['drop']); $said = payout_account_name($a) . ', ' . payout_account_end($a) . ', is off your list.'; $title = 'A withdrawal account was removed'; $words = $said; }
        else throw new RuntimeException('Nothing was changed.');
        logAction('Withdrawal accounts changed', uthenga_vendor_business_name($me) . ': ' . $said);
        // Told by email as well, so the owner hears of it even if somebody else did this.
        require_once __DIR__ . '/../includes/tell.php';
        if ($had) @uthenga_tell($me, 'security', $title, $words . ' If you did not do this, call us now on ' . SUPPORT_PHONE . '.', 'vendor/payment-settings.php');
        $_SESSION['wd_said'] = $said; redirect(BASE_URL . 'vendor/payment-settings.php');
    } catch (RuntimeException $problem) { if ($problem instanceof PDOException) throw $problem; $error = $problem->getMessage(); if ($do === 'add') $typed = $in; }
}
$said = $_SESSION['wd_said'] ?? ''; unset($_SESSION['wd_said']);
renderDashboardChromeStart(['title' => 'Withdrawal accounts', 'active' => 'vendor/payment-settings.php', 'scripts' => ['assets/js/payout.js'], 'pageStyles' => ['assets/css/payout.css?v=' . uthenga_asset_version('assets/css/payout.css')]]);
if ($said !== ''): ?><div class="alert alert-success" role="status"><?= e($said) ?></div><?php endif;
if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<p>What you earn on Uthenga is sent to the account you choose here. To ask for your money, go to <a href="<?= BASE_URL ?>vendor/portal.php?tab=money#payouts">Money</a>.</p>
<?php $payoutOwner = $me; $payoutAction = BASE_URL . 'vendor/payment-settings.php'; $payoutPass = $asks(); require __DIR__ . '/../includes/payout_list.php';
renderDashboardChromeEnd();
