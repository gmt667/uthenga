<?php
/**
 * Uthenga - Customer Shop Orders
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/shop_view.php';
requireCustomer();

$activeNav = 'shop';
$userId = (string) ($_SESSION['user_id'] ?? '');
$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && validateCsrf()) {
    $action = (string) ($_POST['action'] ?? '');
    $orderId = (int) ($_POST['order_id'] ?? 0);

    if ($action === 'cancel') {
        $result = uthenga_shop_cancel_order($orderId, (string) $userId);
        if (!empty($result['ok'])) {
            $success = $result['message'] ?? 'Order cancelled.';
        } else {
            $error = $result['message'] ?? 'Unable to cancel the order.';
        }
    }
}

$orders = uthenga_table_exists('shop_orders')
    ? dbQuery('SELECT * FROM shop_orders WHERE user_id = ? ORDER BY placed_at DESC, id DESC', [$userId])
    : [];

$cart = uthenga_shop_cart_items();
$sum = uthenga_shop_order_totals($cart);
$flash = $_SESSION['shop_flash'] ?? [];
unset($_SESSION['shop_flash']);
$success = $success ?: (string) ($flash['message'] ?? '');
$error = $error ?: (string) ($flash['error'] ?? '');
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
$open = ['pending', 'confirmed', 'preparing', 'assigned_to_rider', 'out_for_delivery'];

require_once __DIR__ . '/includes/dashboard_shell.php';
renderDashboardChromeStart(['title' => 'Cart and orders', 'active' => 'shop-orders.php']);
?>
<div class="ut-wrap cx-page">
  <h1>Cart and orders</h1>
  <?php if ($error !== '' || $success !== ''): ?><div class="alert alert-<?= $error !== '' ? 'error' : 'success' ?>" role="status"><?= e($error ?: $success) ?></div><?php endif; ?>
  <section>
    <h2>Your cart</h2>
    <?php if (!$cart): ?><p class="cx-none">Your cart is empty. <a href="<?= BASE_URL ?>shop.php">Go to the drinks shop</a>.</p>
    <?php else: ?>
    <div class="ws-scroll"><table class="ws-table sh-cart"><thead><tr><th>Drink</th><th>How many</th><th class="num">Price</th><th class="num">Total</th></tr></thead><tbody>
      <?php foreach ($cart as $id => $item): ?><tr><td><a href="<?= BASE_URL ?>shop.php?product=<?= rawurlencode((string) $item['slug']) ?>"><?= e($item['name']) ?></a><small><?= e((string) $item['unit_label']) ?></small></td>
        <td><form method="post" action="<?= BASE_URL ?>shop-cart.php" class="sh-qty"><?= $csrf ?><input type="hidden" name="action" value="update"><input type="hidden" name="product_id" value="<?= (int) $id ?>"><input type="hidden" name="return_to" value="<?= BASE_URL ?>shop-orders.php"><input class="form-control" type="number" name="quantity" min="0" max="<?= (int) $item['stock_quantity'] ?>" value="<?= (int) $item['quantity'] ?>" aria-label="How many <?= e($item['name']) ?>" onchange="this.form.submit()"><button class="ut-link" name="quantity" value="0">Remove</button></form></td>
        <td class="num"><?= uthenga_shop_money((float) $item['unit_price']) ?></td><td class="num"><?= uthenga_shop_money((float) $item['line_total']) ?></td></tr><?php endforeach; ?>
    </tbody><tfoot><tr><td colspan="3">Delivery</td><td class="num"><?= $sum['delivery_fee'] > 0 ? uthenga_shop_money((float) $sum['delivery_fee']) : 'Free' ?></td></tr><?php if ($sum['tax_amount'] > 0): ?><tr><td colspan="3">Tax</td><td class="num"><?= uthenga_shop_money((float) $sum['tax_amount']) ?></td></tr><?php endif; ?><tr class="sh-total"><td colspan="3">To pay</td><td class="num"><?= uthenga_shop_money((float) $sum['total']) ?></td></tr></tfoot></table></div>
    <p class="sh-go"><a class="btn btn-primary" href="<?= BASE_URL ?>shop-checkout.php">Go to checkout</a> <a href="<?= BASE_URL ?>shop.php">Add more</a></p>
    <?php endif; ?>
  </section>
  <section>
    <h2>Your orders</h2>
    <?php if (!$orders): ?><p class="cx-none">You have not ordered from the shop yet.</p><?php endif; ?>
    <ul class="cx-trips"><?php foreach ($orders as $order): $status = strtolower((string) $order['order_status']); $lines = uthenga_shop_order_items((int) $order['id']); ?>
      <li class="cx-trip"><span class="cx-date"><b><?= date('j', strtotime($order['placed_at'])) ?></b><?= date('M', strtotime($order['placed_at'])) ?></span>
        <div class="cx-trip__what"><a href="<?= BASE_URL ?>shop-order.php?order=<?= rawurlencode((string) $order['order_number']) ?>"><?= e(implode(', ', array_map(static fn(array $l): string => (int) $l['quantity'] . ' ' . $l['product_name'], array_slice($lines, 0, 3)))) ?><?= count($lines) > 3 ? ' and more' : '' ?></a><p>Order <?= e($order['order_number']) ?></p><p><?= e(uthenga_shop_status_hint($status)) ?></p></div>
        <div class="cx-trip__end"><span class="tag tag-<?= $status === 'cancelled' ? 'closed' : (in_array($status, $open, true) ? 'unpaid' : 'upcoming') ?>"><?= e(uthenga_shop_status_label($status)) ?></span><strong><?= uthenga_shop_money((float) $order['total_amount']) ?></strong>
          <?php if (in_array($status, ['pending', 'confirmed', 'preparing'], true)): ?><form method="post" data-confirm="Cancel order <?= e($order['order_number']) ?>?"><?= $csrf ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>"><button class="ut-link">Cancel order</button></form><?php endif; ?></div></li>
    <?php endforeach; ?></ul>
  </section>
</div>
<?php renderDashboardChromeEnd();
