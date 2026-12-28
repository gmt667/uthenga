<?php
/** Take a payment in person: show a code, the customer scans it. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
requireApprovedVendor();
require_once __DIR__ . '/../includes/dashboard_shell.php';
require_once __DIR__ . '/../includes/financial_controls.php';
require_once __DIR__ . '/../includes/payment_engine.php';

$vendorId = (string) $_SESSION['user_id'];
$self = BASE_URL . 'vendor/get-paid.php';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!validateCsrf()) throw new UthengaPaymentRejected('Your session has expired. Please try again.');
        if (isset($_POST['cancel'])) {
            $_SESSION['vendor_notice'] = UthengaScanToPay::cancel((string) $_POST['cancel'], $vendorId) ? ['good', 'Payment cancelled. The code no longer works.'] : ['bad', 'It could not be cancelled: it is paid, or the customer is approving it now.'];
            redirect($self);
        }
        if (isset($_POST['replace_code'])) {
            UthengaScanToPay::replaceCounterCode($vendorId);
            $_SESSION['vendor_notice'] = ['good', 'You have a new counter code. Printed copies of the old one no longer work.'];
            redirect($self . '?counter=1');
        }
        redirect($self . '?r=' . UthengaScanToPay::create($vendorId, (float) str_replace([',', ' '], '', (string) ($_POST['amount'] ?? '')), (string) ($_POST['description'] ?? '')));
    } catch (UthengaPaymentRejected $problem) { $error = $problem->getMessage(); }
}

$request = UthengaScanToPay::find((string) ($_GET['r'] ?? ''));
if ($request && $request['vendor_id'] !== $vendorId) $request = null;
if (isset($_GET['status'])) {
    header('Content-Type: application/json');
    echo json_encode(['state' => $request ? UthengaScanToPay::state($request) : 'missing', 'receipt' => $request['receipt_number'] ?? null, 'scanned' => $request && $request['claimed_by'] !== null]);
    exit;
}
$counter = isset($_GET['counter']);
renderDashboardChromeStart(['title' => $counter ? 'Counter code' : 'Scan to pay', 'active' => 'vendor/get-paid.php', 'scripts' => ['assets/js/qrcode-generator.js'],
    'actions' => $request || $counter ? '<a class="btn btn-secondary btn-sm" href="' . $self . '">New payment</a>' : '<a class="btn btn-secondary btn-sm" href="' . $self . '?counter=1">Counter code to print</a>']);
if ($notice = $_SESSION['vendor_notice'] ?? null) { unset($_SESSION['vendor_notice']); echo '<div class="alert alert-' . ($notice[0] === 'good' ? 'success' : 'error') . '" role="status">' . e($notice[1]) . '</div>'; }
if ($error !== '') echo '<div class="alert alert-error" role="alert">' . e($error) . '</div>';
if (!uthenga_financial_callback_commit_allowed()) echo '<div class="alert alert-info">Online payment is not switched on yet. You can prepare codes, but customers who scan them cannot pay until Uthenga turns it on.</div>';
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';

if ($request): $state = UthengaScanToPay::state($request); $link = UthengaScanToPay::url('r=' . $request['token']); ?>
<div class="qr-stage" data-watch="<?= $state === 'open' ? e($self . '?status=1&r=' . $request['token']) : '' ?>">
  <?php if ($state === 'open'): ?><div class="qr-code" data-qr="<?= e($link) ?>" role="img" aria-label="Payment code"></div><?php endif; ?>
  <div>
    <p class="py-total"><?= formatMWK((float) $request['amount']) ?></p>
    <p><?= e($request['description']) ?></p>
    <p class="qr-state" id="qr-state" role="status"><?= ['open' => 'Waiting for the customer to scan', 'paid' => 'Paid. Receipt ' . e((string) $request['receipt_number']), 'cancelled' => 'Cancelled', 'expired' => 'Expired'][$state] ?></p>
    <?php if ($state === 'open'): ?>
      <p class="cx-none">The customer points their phone camera at the code. Hand over the goods only when this screen says Paid.</p>
      <p><a class="btn btn-secondary btn-sm" href="https://wa.me/?text=<?= rawurlencode('Please pay ' . formatMWK((float) $request['amount']) . ' for ' . $request['description'] . ': ' . $link) ?>" target="_blank" rel="noopener">Send on WhatsApp</a></p>
      <form method="post" data-confirm="Cancel this payment? The code will stop working."><?= $csrf ?><input type="hidden" name="cancel" value="<?= e($request['token']) ?>"><button class="ut-link">Cancel payment</button></form>
    <?php endif; ?>
  </div>
</div>
<script>
(function () {
  var stage = document.querySelector('[data-watch]'), line = document.getElementById('qr-state');
  if (!stage.dataset.watch) return;
  var timer = setInterval(function () {
    if (document.hidden) return;
    fetch(stage.dataset.watch, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
      if (d.state === 'open') { line.textContent = d.scanned ? 'Scanned. Waiting for the customer to approve' : 'Waiting for the customer to scan'; return; }
      clearInterval(timer); location.reload();
    }).catch(function () { line.textContent = 'Connection lost. Checking again…'; });
  }, 4000);
})();
</script>

<?php elseif ($counter): $link = UthengaScanToPay::url('to=' . UthengaScanToPay::counterCode($vendorId)); ?>
<div class="vw-split vw-split--even">
  <div class="qr-poster" id="poster"><p>Scan to pay</p><strong><?= e(uthenga_vendor_business_name($vendorId)) ?></strong><div class="qr-code" data-qr="<?= e($link) ?>" role="img" aria-label="Counter payment code"></div><p>Use your phone camera or the Uthenga website</p><img src="<?= BASE_URL ?>assets/images/favicon.png" alt="Uthenga" width="48" height="48"></div>
  <section>
    <h2>Print it once, use it every day</h2>
    <p>Put this at your till or gate. Customers scan it, type the amount and pay from their own phone. You get a notification, and the payment appears in your list.</p>
    <p><button type="button" class="btn btn-primary" onclick="print()">Print</button></p>
    <form method="post" data-confirm="Replace this code? Every printed copy will stop working."><?= $csrf ?><button class="ut-link" name="replace_code" value="1">Replace this code</button></form>
  </section>
</div>

<?php else: $rows = dbQuery("SELECT r.*, (r.status = 'open' AND r.expires_at <= NOW()) AS is_expired, u.name AS payer FROM payment_requests r LEFT JOIN users u ON u.id = r.paid_by WHERE r.vendor_id = ? AND (r.source = 'vendor' OR r.status = 'paid') ORDER BY r.created_at DESC LIMIT 100", [$vendorId]); ?>
<form method="post" class="ws-form qr-form"><?= $csrf ?>
  <label class="form-label" for="g-amount">Amount in kwacha</label><input class="form-control py-amount" id="g-amount" name="amount" inputmode="decimal" required autofocus value="<?= e((string) ($_POST['amount'] ?? '')) ?>">
  <label class="form-label" for="g-for">What is it for?</label><input class="form-control" id="g-for" name="description" maxlength="200" required placeholder="Two nights, room 4" value="<?= e((string) ($_POST['description'] ?? '')) ?>">
  <button class="btn btn-primary" type="submit">Show the code</button>
</form>
<h2>Payments you have asked for</h2>
<?php if (!$rows): ?><p class="cx-none">None yet. Enter an amount above and let the customer scan the code.</p><?php else: ?>
<div class="ws-scroll"><table class="ws-table"><thead><tr><th>Date</th><th>For</th><th>Paid by</th><th class="num">Amount</th><th>Status</th></tr></thead><tbody>
<?php foreach ($rows as $r): $s = UthengaScanToPay::state($r); ?><tr><td><?= e(uthenga_local_time($r['created_at'], 'j M, H:i')) ?></td><td><a href="<?= $self ?>?r=<?= e($r['token']) ?>"><?= e($r['description']) ?></a></td><td><?= e((string) ($r['payer'] ?? '')) ?></td><td class="num"><?= formatMWK((float) $r['amount']) ?></td><td><span class="tag tag-<?= ['open' => 'unpaid', 'paid' => 'upcoming'][$s] ?? 'closed' ?>"><?= ['open' => 'Waiting', 'paid' => 'Paid', 'cancelled' => 'Cancelled', 'expired' => 'Expired'][$s] ?></span></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; endif;
renderDashboardChromeEnd();
