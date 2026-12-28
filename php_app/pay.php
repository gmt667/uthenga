<?php
/**
 * Where every Uthenga payment QR code leads.
 *   ?r=   one payment request made by a business
 *   ?to=  a business's counter code; the customer types the amount
 *   ?type=&id=  the customer's own unpaid booking or shop order
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/restoration_helpers.php';
require_once __DIR__ . '/includes/financial_controls.php';
require_once __DIR__ . '/includes/payment_engine.php';

header('Referrer-Policy: same-origin');
$customerId = isLoggedIn() && hasRole([ROLE_CUSTOMER]) ? (string) $_SESSION['user_id'] : '';
$token = trim((string) ($_GET['r'] ?? ''));
$code = strtoupper(trim((string) ($_GET['to'] ?? '')));
$type = trim((string) ($_GET['type'] ?? ''));
$orderId = trim((string) ($_GET['id'] ?? ''));
$problem = '';
$formError = '';
$bill = null; // ['payee', 'for', 'amount', 'service', 'id']
$counter = null;

if ($token !== '') {
    $request = UthengaScanToPay::find($token);
    $state = $request ? UthengaScanToPay::state($request) : '';
    $vendor = $request ? UthengaScanToPay::vendor((string) $request['vendor_id']) : null;
    if ($request && $customerId !== '' && (string) $request['vendor_id'] === $customerId) $problem = 'This is your own payment code. Show it to your customer to scan.';
    elseif (!$request || !$vendor) $problem = 'This payment code is not valid. Ask the business to show it again.';
    elseif ($state === 'paid') $problem = $customerId !== '' && $request['paid_by'] === $customerId ? 'You have paid this. Your receipt is ' . $request['receipt_number'] . '.' : 'This has already been paid.';
    elseif ($state !== 'open') $problem = $state === 'cancelled' ? 'The business cancelled this payment.' : 'This code has expired. Ask the business for a new one.';
    else $bill = ['payee' => $vendor['name'], 'for' => $request['description'], 'amount' => (float) $request['amount'], 'service' => 'request', 'id' => $token];
} elseif ($code !== '') {
    $counter = UthengaScanToPay::vendorByCounterCode($code);
    if (!$counter) $problem = 'This payment code no longer works. Ask the business for their current one.';
    elseif ($customerId !== '' && (string) $counter['id'] === $customerId) $problem = 'This is your own counter code. Print it and let customers scan it.';
    elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $customerId !== '') {
        try {
            if (!validateCsrf()) throw new UthengaPaymentRejected('Your session has expired. Please try again.');
            $new = UthengaScanToPay::create((string) $counter['id'], (float) str_replace([',', ' '], '', (string) ($_POST['amount'] ?? '')), (string) ($_POST['description'] ?? ''), 'counter', $customerId);
            redirect(BASE_URL . 'pay.php?r=' . $new);
        } catch (UthengaPaymentRejected $error) { $formError = $error->getMessage(); }
    }
} elseif ($type !== '' && $orderId !== '') {
    if ($customerId !== '') {
        try {
            $payable = UthengaPaymentEngine::resolvePayable($customerId, $type, $orderId);
            $booking = $type === 'shop' ? null : dbQueryOne('SELECT b.listing_title, l.vendor_name FROM bookings b LEFT JOIN listings l ON l.id = b.listing_id WHERE b.id = ?', [$orderId]);
            $bill = ['payee' => $booking ? ((string) $booking['vendor_name'] ?: 'Uthenga') : 'Uthenga Shop', 'for' => $booking ? (string) $booking['listing_title'] : 'Order ' . $orderId, 'amount' => $payable['amount'], 'service' => $type, 'id' => $orderId];
        } catch (UthengaPaymentRejected $error) { $problem = $error->getMessage(); }
    }
} else {
    redirect(BASE_URL . 'scan.php');
}

$here = BASE_URL . 'pay.php?' . http_build_query(array_filter(['r' => $token, 'to' => $code, 'type' => $type, 'id' => $orderId]));
$available = uthenga_financial_callback_commit_allowed();
$pageTitle = 'Pay';
$pageStyles = ['assets/css/workspace.css'];
require __DIR__ . '/includes/header.php';
?>
<section class="py-page"><div class="py-slip">
  <?php if ($problem !== ''): ?>
    <h1>Nothing to pay</h1><p><?= e($problem) ?></p>
    <p><a class="btn btn-secondary" href="<?= BASE_URL ?><?= $customerId !== '' ? 'dashboard.php' : 'index.php' ?>"><?= $customerId !== '' ? 'Go to my trips' : 'Go to Uthenga' ?></a></p>
  <?php elseif ($counter): ?>
    <h1>Pay <?= e($counter['name']) ?></h1>
    <p>Check that this is the business you are standing in<?= $counter['city'] ? ' (' . e($counter['city']) . ')' : '' ?> before you pay.</p>
    <?php if ($formError !== ''): ?><div class="alert alert-error" role="alert"><?= e($formError) ?></div><?php endif; ?>
    <?php if ($customerId !== ''): ?>
      <form method="post" class="ws-form">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
        <label class="form-label" for="p-amount">Amount in kwacha</label><input class="form-control py-amount" id="p-amount" name="amount" inputmode="decimal" required autofocus value="<?= e((string) ($_POST['amount'] ?? '')) ?>">
        <label class="form-label" for="p-for">What for?</label><input class="form-control" id="p-for" name="description" maxlength="200" required placeholder="Lunch for two" value="<?= e((string) ($_POST['description'] ?? '')) ?>">
        <button class="btn btn-primary" type="submit">Continue</button>
      </form>
    <?php endif; ?>
  <?php elseif ($bill): ?>
    <h1>Pay <?= e($bill['payee']) ?></h1>
    <p class="py-total"><?= formatMWK($bill['amount']) ?></p>
    <p><?= e($bill['for']) ?></p>
    <?php if ($customerId !== ''): ?>
      <?php if ($available): ?>
        <button type="button" class="btn btn-primary" id="py-go">Pay <?= formatMWK($bill['amount']) ?></button>
        <p class="cx-none">Pay with Airtel Money, TNM Mpamba or your bank. You approve it on your own phone.</p>
      <?php else: ?>
        <div class="alert alert-info">Online payment is not switched on yet, so you cannot pay this here today. You have not been charged.</div>
      <?php endif; ?>
    <?php endif; ?>
  <?php endif; ?>
  <?php if ($customerId === '' && $problem === ''): ?>
    <?php if (isLoggedIn()): ?><p>Staff accounts cannot pay here. Use your own account.</p>
    <?php else: ?><p><a class="btn btn-primary" href="<?= BASE_URL ?>login.php?redirect=<?= rawurlencode($here) ?>">Sign in to pay</a></p><p>New here? <a href="<?= BASE_URL ?>register.php?redirect=<?= rawurlencode($here) ?>">Create an account</a>. It takes a minute.</p><?php endif; ?>
  <?php endif; ?>
</div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
<?php if ($bill && $customerId !== '' && $available): ?>
<script>
document.getElementById('py-go').addEventListener('click', function () {
  UthengaPay.initiate(<?= json_encode(['title' => $bill['for'], 'sub' => $bill['payee'], 'amount' => $bill['amount'], 'serviceType' => $bill['service'], 'bookingId' => $bill['id']], JSON_HEX_TAG | JSON_HEX_AMP) ?>);
});
</script>
<?php endif; ?>
