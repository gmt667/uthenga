<?php
/**
 * Uthenga - Shop Order Receipt
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/shop_helpers.php';
requireCustomer();

$activeNav = 'shop';
$userId = (string) ($_SESSION['user_id'] ?? '');
$orderNumber = trim((string) ($_GET['order'] ?? ''));
$order = $orderNumber !== '' ? uthenga_shop_order_by_number($orderNumber) : null;

if (!$order || (string) ($order['user_id'] ?? '') !== $userId) {
    redirect(BASE_URL . 'shop-orders.php');
}

$items = uthenga_shop_order_items((int) $order['id']);
$payment = uthenga_shop_payment_by_order_id((int) $order['id']);
$deliveryStatus = dbQueryOne('SELECT * FROM shop_deliveries WHERE order_id = ? LIMIT 1', [(int) $order['id']]) ?: null;
$rider = null;
if (!empty($deliveryStatus['rider_id'])) {
    $rider = dbQueryOne('SELECT * FROM delivery_riders WHERE id = ? LIMIT 1', [(int) $deliveryStatus['rider_id']]) ?: null;
}

$success = !empty($_SESSION['shop_order_success']) && $_SESSION['shop_order_success'] === $orderNumber;
unset($_SESSION['shop_order_success']);

$downloadMode = (string) ($_GET['download'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && validateCsrf()) {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'cancel') {
        $result = uthenga_shop_cancel_order((int) $order['id'], (string) $userId);
        if (!empty($result['ok'])) {
            redirect(BASE_URL . 'shop-order.php?order=' . urlencode($orderNumber));
        }
        $notice = (string) ($result['message'] ?? '');
    }
}

if ($downloadMode !== '') {
    $safeOrderNumber = preg_replace('/[^A-Z0-9\-]/i', '', $orderNumber) ?: 'receipt';
    $downloadFile = 'uthenga-receipt-' . $safeOrderNumber . ($downloadMode === 'pdf' ? '.pdf' : '.html');
    $paymentLabel = $payment['provider'] ?? $payment['payment_method'] ?? ($order['payment_method'] ?? 'N/A');
    if ($downloadMode === 'pdf') {
        header('Content-Type: application/pdf');
        $pdf = uthenga_shop_generate_receipt_pdf($order, $items, $payment, $deliveryStatus, $rider);
        header('Content-Disposition: attachment; filename="' . $downloadFile . '"');
        echo $pdf;
        exit;
    }

    header('Content-Type: text/html; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $downloadFile . '"');
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Receipt <?= e($order['order_number']) ?> | <?= APP_NAME ?></title>
  <style>
    :root {
      --bg: #f8fafc;
      --panel: #fff;
      --line: #dbe4ee;
      --text: #102033;
      --muted: #64748b;
      --accent: #0ea5e9;
      --success: #16a34a;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      font-family: Arial, Helvetica, sans-serif;
      background: linear-gradient(180deg, #f8fafc, #eef3f8);
      color: var(--text);
    }
    .page {
      max-width: 920px;
      margin: 0 auto;
      padding: 24px;
    }
    .card {
      background: var(--panel);
      border: 1px solid var(--line);
      border-radius: 20px;
      box-shadow: 0 12px 40px rgba(15, 23, 42, .08);
      padding: 24px;
      margin-bottom: 18px;
    }
    .header { display:flex; justify-content:space-between; gap:16px; align-items:flex-start; flex-wrap:wrap; }
    .eyebrow {
      display:inline-block;
      color:var(--accent);
      font-size:12px;
      font-weight:700;
      letter-spacing:.08em;
      text-transform:uppercase;
      margin-bottom:8px;
    }
    h1, h2, h3, p { margin:0; }
    h1 { font-size:28px; line-height:1.15; margin-bottom:6px; }
    h2 { font-size:20px; margin-bottom:12px; }
    .muted { color: var(--muted); line-height:1.5; }
    .badges { display:flex; flex-wrap:wrap; gap:8px; margin-top:14px; }
    .badge {
      display:inline-flex;
      align-items:center;
      gap:6px;
      padding:6px 10px;
      border-radius:999px;
      background:#eff6ff;
      color:#0369a1;
      font-size:12px;
      font-weight:700;
    }
    .grid {
      display:grid;
      grid-template-columns: minmax(0, 1.1fr) minmax(260px, .9fr);
      gap:18px;
    }
    .lines { display:grid; gap:8px; }
    .line {
      display:flex;
      justify-content:space-between;
      gap:12px;
      padding:8px 0;
      border-bottom:1px solid var(--line);
    }
    .line:last-child { border-bottom:0; font-weight:800; font-size:16px; }
    .timeline { display:grid; gap:10px; margin-top:14px; }
    .step {
      border:1px solid var(--line);
      background:#f8fbff;
      border-radius:14px;
      padding:12px 14px;
    }
    .step strong { display:block; margin-bottom:4px; }
    .footer-note { color:var(--muted); font-size:13px; line-height:1.5; }
    .receipt-id { font-size:13px; color:var(--muted); }
    @media (max-width: 768px) {
      .page { padding:14px; }
      .card { padding:18px; border-radius:16px; }
      .grid { grid-template-columns:1fr; }
      .line { font-size:14px; }
      h1 { font-size:22px; }
    }
    @media print {
      body { background:#fff; }
      .page { padding:0; }
      .card { box-shadow:none; border-radius:0; page-break-inside:avoid; }
    }
  </style>
</head>
<body>
  <div class="page">
    <div class="card">
      <div class="header">
        <div>
          <div class="eyebrow">Receipt</div>
          <h1>Uthenga Shop</h1>
          <p class="muted">Order receipt for <?= e($order['customer_name']) ?></p>
        </div>
        <div class="receipt-id">
          <strong>Receipt No:</strong> <?= e($order['order_number']) ?><br>
          <strong>Order Date:</strong> <?= e($order['placed_at']) ?>
        </div>
      </div>
      <div class="badges">
        <span class="badge"><?= e($paymentLabel) ?></span>
        <span class="badge"><?= e(uthenga_shop_status_label((string) $order['order_status'])) ?></span>
        <span class="badge"><?= e(uthenga_shop_status_label((string) $order['payment_status'])) ?></span>
      </div>
    </div>

    <div class="grid">
      <section class="card">
        <h2>Order Summary</h2>
        <p class="muted" style="margin-bottom:14px;">Customer: <?= e($order['customer_name']) ?></p>
        <div class="lines">
          <?php foreach ($items as $item): ?>
            <div class="line"><span><?= e($item['product_name']) ?> x <?= (int) $item['quantity'] ?></span><strong><?= uthenga_shop_money((float) $item['line_total']) ?></strong></div>
          <?php endforeach; ?>
          <div class="line"><span>Subtotal</span><strong><?= uthenga_shop_money((float) $order['subtotal']) ?></strong></div>
          <div class="line"><span>Delivery Fee</span><strong><?= uthenga_shop_money((float) $order['delivery_fee']) ?></strong></div>
          <div class="line"><span>Discount</span><strong>-<?= uthenga_shop_money((float) $order['discount_amount']) ?></strong></div>
          <div class="line"><span>Total</span><strong><?= uthenga_shop_money((float) $order['total_amount']) ?></strong></div>
          <?php if (($order['charge_currency'] ?? '') === 'USD'): ?><div class="line"><span>To pay in dollars</span><strong><?= uthenga_usd((float) $order['charge_amount']) ?></strong></div><?php endif; ?>
        </div>
        <div style="margin-top:16px;" class="footer-note">
          Generated from the live Uthenga shop order data.
        </div>
      </section>

      <aside class="card">
        <h2>Delivery & Tracking</h2>
        <div class="timeline">
          <div class="step"><strong>Placed</strong><span class="muted"><?= e($order['placed_at']) ?></span></div>
          <div class="step"><strong>Confirmed</strong><span class="muted"><?= e($order['confirmed_at'] ?: 'Pending') ?></span></div>
          <div class="step"><strong>Prepared</strong><span class="muted"><?= e($order['prepared_at'] ?: 'Pending') ?></span></div>
          <div class="step"><strong>Dispatched</strong><span class="muted"><?= e($order['dispatched_at'] ?: 'Pending') ?></span></div>
          <div class="step"><strong>Delivered</strong><span class="muted"><?= e($order['delivered_at'] ?: 'Pending') ?></span></div>
        </div>
        <div style="margin-top:16px;">
          <h3 style="margin-bottom:8px;">Delivery Address</h3>
          <p class="muted"><?= nl2br(e($order['delivery_address'])) ?></p>
          <?php if (!empty($order['delivery_instructions'])): ?>
            <p class="muted" style="margin-top:8px;"><strong>Instructions:</strong> <?= nl2br(e($order['delivery_instructions'])) ?></p>
          <?php endif; ?>
          <?php if (!empty($order['preferred_delivery_time'])): ?>
            <p class="muted" style="margin-top:8px;"><strong>Preferred time:</strong> <?= e($order['preferred_delivery_time']) ?></p>
          <?php endif; ?>
        </div>
      </aside>
    </div>
  </div>
</body>
</html>
    <?php
    exit;
}

$status = strtolower((string) $order['order_status']);
$paid = strtolower((string) $order['payment_status']) === 'paid';
$online = $order['payment_method'] === 'pay_online';
$canPay = $online && !$paid && $status !== 'cancelled' && uthenga_shop_pay_online_ready();
$inDollars = ($order['charge_currency'] ?? '') === 'USD';
$steps = ['Ordered' => $order['placed_at'], 'Confirmed' => $order['confirmed_at'], 'Packed' => $order['prepared_at'], 'On its way' => $order['dispatched_at'], 'Delivered' => $order['delivered_at']];

require_once __DIR__ . '/includes/dashboard_shell.php';
renderDashboardChromeStart(['title' => 'Order ' . $order['order_number'], 'active' => 'shop-orders.php']);
?>
<div class="ut-wrap cx-page cx-help">
  <section>
    <h1><?= $status === 'cancelled' ? 'Order cancelled' : ($success ? 'Thank you. We have your order' : 'Your order') ?></h1>
    <p>Order <?= e($order['order_number']) ?>, <?= e(uthenga_local_time((string) $order['placed_at'], 'j F Y, H:i')) ?></p>
    <?php if (!empty($notice)): ?><div class="alert alert-error" role="alert"><?= e($notice) ?></div><?php endif; ?>
    <table class="ws-table"><tbody>
      <?php foreach ($items as $item): ?><tr><td><?= (int) $item['quantity'] ?> &times; <?= e($item['product_name']) ?></td><td class="num"><?= uthenga_shop_money((float) $item['line_total']) ?></td></tr><?php endforeach; ?>
      <tr><td>Delivery</td><td class="num"><?= (float) $order['delivery_fee'] > 0 ? uthenga_shop_money((float) $order['delivery_fee']) : 'Free' ?></td></tr>
      <?php if ((float) $order['tax_amount'] > 0): ?><tr><td>Tax</td><td class="num"><?= uthenga_shop_money((float) $order['tax_amount']) ?></td></tr><?php endif; ?>
      <tr class="sh-total"><td><?= $paid ? 'Paid' : 'To pay' ?></td><td class="num"><?= uthenga_shop_money((float) $order['total_amount']) ?></td></tr>
      <?php if ($inDollars): ?><tr><td>In dollars</td><td class="num"><?= uthenga_usd((float) $order['charge_amount']) ?></td></tr><?php endif; ?>
    </tbody></table>
    <?php if ($status !== 'cancelled'): ?>
      <?php if ($paid): ?><p>Your payment is confirmed.</p>
      <?php elseif ($canPay): ?><p><button type="button" class="btn btn-primary btn-lg" id="so-pay">Pay <?= uthenga_shop_money((float) $order['total_amount']) ?></button></p>
      <?php elseif ($online): ?><p>Online payment is not open right now, so this order has not been paid. You have not been charged.</p>
      <?php else: ?><p>Pay the rider <?= $inDollars ? uthenga_usd((float) $order['charge_amount']) : uthenga_shop_money((float) $order['total_amount']) ?> in cash when your drinks arrive.</p><?php endif; ?>
    <?php endif; ?>
    <div class="sh-go"><a class="btn btn-secondary" href="<?= BASE_URL ?>shop-order.php?order=<?= rawurlencode($orderNumber) ?>&amp;download=pdf">Download receipt</a><a href="<?= BASE_URL ?>shop.php">Back to the shop</a>
    <?php if (!$paid && in_array($status, ['pending', 'confirmed', 'preparing'], true)): ?><form method="post" data-confirm="Cancel this order?"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><input type="hidden" name="action" value="cancel"><button class="ut-link">Cancel order</button></form><?php endif; ?></div>
  </section>
  <section>
    <?php if ($status !== 'cancelled'): ?><h2>Where it is</h2>
    <ol class="sh-steps"><?php foreach ($steps as $name => $when): ?><li<?= $when ? ' class="done"' : '' ?>><strong><?= $name ?></strong><?php if ($when): ?><span><?= e(uthenga_local_time((string) $when, 'j M, H:i')) ?></span><?php else: ?><span class="sr-only">not yet</span><?php endif; ?></li><?php endforeach; ?></ol><?php endif; ?>
    <h2>Bringing it to</h2>
    <p><?= nl2br(e((string) $order['delivery_address'])) ?></p>
    <?php if (!empty($order['preferred_delivery_time'])): ?><p>You asked for: <?= e($order['preferred_delivery_time']) ?></p><?php endif; ?>
    <?php if (!empty($order['delivery_instructions'])): ?><p><?= nl2br(e((string) $order['delivery_instructions'])) ?></p><?php endif; ?>
    <?php if ($rider): ?><h2>Your rider</h2><p><?= e((string) $rider['name']) ?><?php if (!empty($rider['phone_number'])): ?>, <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string) $rider['phone_number'])) ?>"><?= e((string) $rider['phone_number']) ?></a><?php endif; ?></p><?php endif; ?>
  </section>
</div>
<?php if ($canPay): ?>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/uthenga-payment.css?v=<?= uthenga_asset_version('assets/css/uthenga-payment.css') ?>">
<?php require_once __DIR__ . '/includes/payment_modal.php'; ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var pay = function () { UthengaPay.initiate(<?= json_encode(['serviceType' => 'shop', 'serviceId' => 'uthenga-retail-org', 'bookingId' => (string) $order['order_number'], 'amount' => (float) $order['total_amount'], 'title' => 'Uthenga drinks shop', 'sub' => 'Order ' . $order['order_number']], JSON_HEX_TAG | JSON_HEX_AMP) ?>); };
  document.getElementById('so-pay').addEventListener('click', pay);
  <?php if ($success): ?>pay();<?php endif; ?>
});
</script>
<?php endif; ?>
<?php renderDashboardChromeEnd();
