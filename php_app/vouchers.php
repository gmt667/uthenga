<?php
/**
 * Gift vouchers: balance check only.
 *
 * Buying is closed. The old form created an active voucher without taking any
 * money, for anyone, signed in or not. It can return once a voucher is issued
 * by a verified payment and can be spent at checkout.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/auth_check.php';
requireCustomer();
require_once __DIR__ . '/includes/dashboard_shell.php';

$voucher = null;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tries = array_filter((array) ($_SESSION['voucher_checks'] ?? []), static fn($at): bool => $at > time() - 900);
    if (!validateCsrf()) $error = 'Your session has expired. Please try again.';
    elseif (count($tries) >= 10) $error = 'You have checked several codes. Please wait 15 minutes.';
    else {
        $_SESSION['voucher_checks'] = [...$tries, time()];
        $voucher = dbQueryOne('SELECT voucher_code, balance_mwk, status, valid_to FROM gift_vouchers WHERE voucher_code = ?', [strtoupper(trim((string) ($_POST['voucher_code'] ?? '')))]) ?: null;
        if (!$voucher) $error = 'We do not know that code. Check it and try again.';
    }
}
renderDashboardChromeStart(['title' => 'Gift vouchers']);
?>
<div class="ut-wrap cx-page">
  <h1>Gift vouchers</h1>
  <p class="cx-lede">New vouchers are not on sale at the moment. If you already have one, you can check what is left on it.</p>
  <?php if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <form method="post" class="ws-form qr-form">
    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
    <label class="form-label" for="v-code">Voucher code</label><input class="form-control" id="v-code" name="voucher_code" placeholder="GV-XXXX-XXXX" required autocapitalize="characters">
    <button class="btn btn-primary">Check balance</button>
  </form>
  <?php if ($voucher): ?><p class="py-total"><?= formatMWK((float) $voucher['balance_mwk']) ?></p><p>left on <?= e($voucher['voucher_code']) ?>. <?= $voucher['status'] === 'active' ? 'Valid until ' . e(date('j F Y', strtotime((string) $voucher['valid_to']))) . '.' : 'This voucher is no longer active.' ?></p><?php endif; ?>
</div>
<?php renderDashboardChromeEnd();
