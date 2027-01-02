<?php
/** One receipt, for the person who paid or for staff who may see payments. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/auth_check.php';
requireLogin();

$number = trim((string) ($_GET['receipt'] ?? $_GET['id'] ?? ''));
$paid = null;
// Paid online: the ledger is the evidence.
if ($number !== '' && uthenga_table_exists('uthenga_customer_ledger') && ($row = dbQueryOne("SELECT * FROM uthenga_customer_ledger WHERE (receipt_number = ? OR intent_ref = ?) AND amount > 0 ORDER BY id LIMIT 1", [$number, $number]))) {
    $intent = dbQueryOne('SELECT service_type, booking_id FROM uthenga_payment_intents WHERE id = ?', [$row['payment_intent_id']]) ?: ['service_type' => '', 'booking_id' => ''];
    $what = match ((string) $intent['service_type']) {
        'shop' => 'Uthenga Shop',
        'request' => (string) (dbQueryOne("SELECT CONCAT_WS(', ', NULLIF(r.description, ''), u.name) AS t FROM payment_requests r LEFT JOIN users u ON u.id = r.vendor_id WHERE r.token = ?", [$intent['booking_id']])['t'] ?? ''),
        default => (string) (dbQueryOne('SELECT listing_title AS t FROM bookings WHERE id = ?', [$intent['booking_id']])['t'] ?? ''),
    };
    $paid = ['who' => $row['customer_id'], 'amount' => $row['amount'], 'how' => $row['payment_method'], 'number' => $row['receipt_number'], 'ref' => $row['intent_ref'], 'when' => $row['created_at'], 'what' => $what];
}
// Paid at a counter, a front desk or a bus office: the business recorded it against the booking.
elseif ($number !== '' && ($row = dbQueryOne("SELECT t.*, b.listing_title FROM transactions t LEFT JOIN bookings b ON b.id = t.booking_id WHERE t.receipt_number = ? AND LOWER(t.status) IN ('success', 'successful', 'completed', 'paid') ORDER BY t.created_at LIMIT 1", [$number]))) {
    $paid = ['who' => $row['customer_id'], 'amount' => $row['amount'], 'how' => $row['payment_channel'] ?: $row['gateway'], 'number' => $row['receipt_number'], 'ref' => $row['booking_id'], 'when' => $row['created_at'], 'what' => (string) $row['listing_title']];
}
if (!$paid || !((string) $paid['who'] === (string) $_SESSION['user_id'] || (hasRole(ADMIN_ROLES) && adminHasPermission('payments.view')))) {
    require __DIR__ . '/../404.php';
    exit;
}

$name = (string) (dbQueryOne('SELECT name FROM users WHERE id = ?', [$paid['who']])['name'] ?? '');
$pageTitle = 'Receipt ' . $paid['number'];
$pageStyles = ['assets/css/workspace.css'];
require __DIR__ . '/../includes/header.php';
?>
<section class="py-page"><div class="py-slip rc">
  <img class="rc-logo" src="<?= BASE_URL ?>assets/images/logo-light.png" alt="Uthenga" width="356" height="285">
  <h1>Receipt</h1>
  <p class="py-total"><?= formatMWK((float) $paid['amount']) ?></p>
  <dl>
    <?php foreach (['Paid for' => $paid['what'], 'Paid by' => $name, 'Date' => uthenga_local_time((string) $paid['when'], 'j F Y, H:i'), 'How' => ucfirst(strtolower(str_replace('_', ' ', (string) $paid['how']))), 'Receipt number' => $paid['number'], 'Reference' => $paid['ref']] as $label => $value): if ((string) $value === '') continue; ?>
      <div><dt><?= $label ?></dt><dd><?= e((string) $value) ?></dd></div>
    <?php endforeach; ?>
  </dl>
  <button type="button" class="btn btn-primary" onclick="window.print()">Print or save</button>
  <?php if ((string) $paid['who'] === (string) $_SESSION['user_id']): ?><p class="rc-back" style="margin-top:1rem"><a href="<?= BASE_URL ?>dashboard.php?tab=payments">All your payments</a></p><?php endif; ?>
</div></section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
