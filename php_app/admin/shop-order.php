<?php
/** One drinks order: what to pack, where it goes, and what happens next. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/shop_helpers.php';
requireAdminPermission('shop.view');

$orderId = (int) ($_GET['id'] ?? 0);
$order = $orderId > 0 ? dbQueryOne('SELECT * FROM shop_orders WHERE id = ?', [$orderId]) : null;
$pageTitle = $order ? 'Order ' . $order['order_number'] : 'Order not found';
$activeNav = 'admin-shop';
if (!$order) {
    http_response_code(404);
    require_once __DIR__ . '/includes/admin_header.php';
    echo '<h1>Order not found</h1><p><a href="', BASE_URL, 'admin/shop.php">All orders</a></p>';
    require_once __DIR__ . '/includes/admin_footer.php';
    exit;
}
$downloadMode = (string) ($_GET['download'] ?? '');

if ($downloadMode === 'pdf') {
    $items = uthenga_shop_order_items($orderId);
    $payment = uthenga_shop_payment_by_order_id($orderId);
    $delivery = uthenga_table_exists('shop_deliveries') ? dbQueryOne('SELECT * FROM shop_deliveries WHERE order_id = ? LIMIT 1', [$orderId]) ?: null : null;
    $rider = !empty($delivery['rider_id']) ? dbQueryOne('SELECT * FROM delivery_riders WHERE id = ? LIMIT 1', [(int) $delivery['rider_id']]) ?: null : null;
    $safeOrderNumber = preg_replace('/[^A-Z0-9\-]/i', '', (string) $order['order_number']) ?: 'receipt';
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="uthenga-admin-order-' . $safeOrderNumber . '.pdf"');
    echo uthenga_shop_generate_receipt_pdf($order, $items, $payment, $delivery, $rider);
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAdminPermission('shop.manage');
    try {
        if (!validateCsrf()) throw new RuntimeException('Your session has expired. Please try again.');
        uthenga_shop_move_order($orderId, (string) ($_POST['order_status'] ?? ''), (int) ($_POST['assigned_rider_id'] ?? 0) ?: null, !empty($_POST['cash_collected']), (string) $_SESSION['user_id']);
        $_SESSION['admin_notice'] = 'Saved.';
        redirect(BASE_URL . 'admin/shop-order.php?id=' . $orderId);
    } catch (PDOException $fault) { throw $fault;
    } catch (RuntimeException $problem) { $error = $problem->getMessage(); }
}
$notice = $_SESSION['admin_notice'] ?? ''; unset($_SESSION['admin_notice']);

$items = uthenga_shop_order_items($orderId);
$payment = uthenga_shop_payment_by_order_id($orderId);
$rider = $order['assigned_rider_id'] ? dbQueryOne('SELECT name, phone_number FROM delivery_riders WHERE id = ?', [(int) $order['assigned_rider_id']]) : null;
$riders = dbQuery("SELECT id, name FROM delivery_riders WHERE status = 'active' OR id = ? ORDER BY name", [(int) $order['assigned_rider_id']]);
$states = ['pending' => 'New', 'confirmed' => 'Confirmed', 'preparing' => 'Being packed', 'assigned_to_rider' => 'With the rider', 'out_for_delivery' => 'On the way', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled'];
$state = (string) $order['order_status'];
$paid = $order['payment_status'] === 'paid';
$cash = $order['payment_method'] === 'cash_on_delivery';
$ways = ['cash_on_delivery' => 'Cash when it arrives', 'bank_transfer' => 'Bank transfer', 'tnm_mpamba' => 'TNM Mpamba', 'airtel_money' => 'Airtel Money', 'paychangu' => 'PayChangu', 'pay_online' => 'Online'];
$open = adminHasPermission('shop.manage') && !in_array($state, ['delivered', 'cancelled'], true);
require_once __DIR__ . '/includes/admin_header.php';
?>
<div class="page-header"><div><h1 class="page-title">Order <?= e($order['order_number']) ?></h1><p class="text-muted">Placed <?= e(office_when($order['placed_at'])) ?></p></div>
  <div><a class="btn btn-secondary btn-sm" href="<?= BASE_URL ?>admin/shop.php">All orders</a> <a class="btn btn-secondary btn-sm" href="?id=<?= $orderId ?>&amp;download=pdf">Receipt to print</a></div></div>
<?php if ($notice !== ''): ?><div class="alert alert-success" role="status"><?= e($notice) ?></div><?php endif; if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<div class="vw-split">
  <div>
    <section><h2>What to pack</h2><div class="ws-scroll"><table class="ws-table"><thead><tr><th>Drink</th><th class="num">How many</th><th class="num">Each</th><th class="num">Total</th></tr></thead><tbody>
      <?php foreach ($items as $i): ?><tr><td><strong><?= e($i['product_name']) ?></strong></td><td class="num"><?= (int) $i['quantity'] ?></td><td class="num"><?= uthenga_shop_money((float) $i['unit_price']) ?></td><td class="num"><?= uthenga_shop_money((float) $i['line_total']) ?></td></tr><?php endforeach; ?>
      <?php foreach ([['Delivery', $order['delivery_fee']], ['Tax', $order['tax_amount']], ['Taken off', -(float) $order['discount_amount']]] as [$label, $value]): if ((float) $value == 0.0) continue; ?><tr><td colspan="3"><?= $label ?></td><td class="num"><?= uthenga_shop_money((float) $value) ?></td></tr><?php endforeach; ?>
      <tr><td colspan="3"><strong>To pay</strong></td><td class="num"><strong><?= uthenga_shop_money((float) $order['total_amount']) ?></strong></td></tr></tbody></table></div></section>
    <section><h2>Where it goes</h2><dl class="ws-facts">
      <dt>Customer</dt><dd><?= e($order['customer_name']) ?></dd>
      <dt>Phone</dt><dd><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string) $order['customer_phone'])) ?>"><?= e($order['customer_phone']) ?></a></dd>
      <dt>Email</dt><dd><?= e($order['customer_email']) ?></dd>
      <dt>Address</dt><dd><?= e($order['delivery_address']) ?></dd>
      <?php if ($order['delivery_instructions']): ?><dt>How to find it</dt><dd><?= e($order['delivery_instructions']) ?></dd><?php endif; ?>
      <dt>When</dt><dd><?= e($order['preferred_delivery_time'] ?: 'Any time') ?></dd></dl></section>
  </div>
  <div>
    <section><h2><?= e($states[$state] ?? $state) ?></h2>
      <ol class="shop-steps"><?php foreach (['placed_at' => 'Ordered', 'confirmed_at' => 'Confirmed', 'prepared_at' => 'Packing started', 'dispatched_at' => 'Sent out', 'delivered_at' => 'Delivered', 'cancelled_at' => 'Cancelled'] as $col => $label): if (!$order[$col]) continue; ?><li><?= $label ?> <span class="text-muted"><?= e(office_when($order[$col])) ?></span></li><?php endforeach; ?></ol>
      <p><?= e($ways[$order['payment_method']] ?? $order['payment_method']) ?>, <strong><?= $paid ? 'paid' : 'not paid' ?></strong><?= $payment && !$cash && !empty($payment['payment_reference']) ? '. Payment number ' . e((string) $payment['payment_reference']) : '' ?>.</p>
      <?php if ($rider): ?><p>Rider: <strong><?= e($rider['name']) ?></strong>, <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string) $rider['phone_number'])) ?>"><?= e($rider['phone_number']) ?></a></p><?php endif; ?></section>
    <?php if ($open): ?><section><h2>Move it on</h2>
      <?php if (!$paid && !$cash): ?><p>This order must be paid before you pack it. You can still cancel it.</p><?php endif; ?>
      <form method="post" class="ws-form"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
        <label class="form-label" for="os">Where is it now?</label><select class="form-control" id="os" name="order_status"><?php foreach ($states as $key => $label): if ($key === 'cancelled' || $key === 'assigned_to_rider' && $state !== $key || (!$paid && !$cash && $key !== $state)) continue; ?><option value="<?= $key ?>" <?= $key === $state ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select>
        <label class="form-label" for="or">Rider</label><select class="form-control" id="or" name="assigned_rider_id"><option value="0">Nobody yet</option><?php foreach ($riders as $r): ?><option value="<?= (int) $r['id'] ?>" <?= (int) $r['id'] === (int) $order['assigned_rider_id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?></select>
        <?php if ($cash && !$paid): ?><label class="adm-check"><input type="checkbox" name="cash_collected" value="1"> The rider brought <?= uthenga_shop_money((float) $order['total_amount']) ?></label><?php endif; ?>
        <button class="btn btn-primary">Save</button></form></section>
      <section><details class="shop-cancel"><summary>Cancel this order</summary><p>The drinks go back into stock and the customer is told. It cannot be opened again.<?= $paid ? ' It is paid, so give the money back as well.' : '' ?></p>
        <form method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><input type="hidden" name="assigned_rider_id" value="<?= (int) $order['assigned_rider_id'] ?>"><button class="btn btn-danger" name="order_status" value="cancelled">Cancel the order</button></form></details></section><?php endif; ?>
  </div>
</div>
<?php require_once __DIR__ . '/includes/admin_footer.php';
