<?php
/**
 * Uthenga - Checkout
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/shop_helpers.php';
requireCustomer();

$activeNav = 'shop';
$cartItems = uthenga_shop_cart_items();
if (empty($cartItems)) {
    redirect(BASE_URL . 'shop-orders.php');
}

$settings = uthenga_shop_settings();
$totals = uthenga_shop_order_totals($cartItems);
$methods = uthenga_shop_payment_methods();
$user = currentUser() ?: [];
$userId = (string) ($_SESSION['user_id'] ?? '');
$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $error = 'Security check failed. Please refresh and try again.';
    } elseif (abs((float) ($_POST['seen_total'] ?? 0) - (float) $totals['total']) > 0.009) {
        // Never place an order the customer has not seen.
        $error = 'Prices or stock changed while you were here, so your order is now ' . uthenga_shop_money((float) $totals['total']) . '. Check it and place it again if you are happy.';
    } else {
        $result = uthenga_shop_create_order_from_cart($cartItems, [
            'customer_name'           => $_POST['customer_name'] ?? ($_SESSION['user_name'] ?? ''),
            'customer_email'          => $_POST['customer_email'] ?? ($_SESSION['user_email'] ?? ''),
            'customer_phone'          => $_POST['customer_phone'] ?? ($user['phone'] ?? ''),
            'delivery_address'        => $_POST['delivery_address'] ?? '',
            'delivery_instructions'   => $_POST['delivery_instructions'] ?? '',
            'preferred_delivery_time' => $_POST['preferred_delivery_time'] ?? '',
            'payment_method'          => $_POST['payment_method'] ?? 'cash_on_delivery',
            'user_id'                 => $userId,
            'age_confirmed'           => ($_POST['age_confirmed'] ?? '') === '1',
        ]);

        if ($result['success'] && ($_POST['currency'] ?? '') === 'USD' && uthenga_usd_rate() > 0) {
            // The order stays in kwacha; the dollar sum is fixed at today's rate.
            dbExecute("UPDATE shop_orders SET charge_currency = 'USD', charge_amount = ? WHERE id = ?", [uthenga_usd_from_mwk((float) $result['total']), $result['order_id']]);
        }
        if (!$result['success']) {
            $error = $result['error'];
        } else {
            // For "pay_online", the order is created Pending — shop-order.php
            // opens the real Uthenga Checkout modal from here; nothing is
            // marked paid until UthengaPaymentEngine verifies a real payment.
            $_SESSION['shop_order_success'] = $result['order_number'];
            redirect(BASE_URL . 'shop-order.php?order=' . urlencode($result['order_number']));
        }
    }
}

$alcohol = uthenga_shop_has_alcohol($cartItems);
$old = static fn(string $key, $saved = ''): string => e((string) ($_POST[$key] ?? $saved));
require_once __DIR__ . '/includes/dashboard_shell.php';
renderDashboardChromeStart(['title' => 'Checkout', 'active' => 'shop-orders.php']);
?>
<div class="ut-wrap cx-page cx-help">
  <section>
    <h1>Checkout</h1>
    <?php if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="ws-form"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
      <label class="form-label" for="c-name">Name</label><input class="form-control" id="c-name" name="customer_name" autocomplete="name" required value="<?= $old('customer_name', $user['name'] ?? '') ?>">
      <label class="form-label" for="c-phone">Phone, so the rider can call you</label><input class="form-control" id="c-phone" type="tel" name="customer_phone" autocomplete="tel" required value="<?= $old('customer_phone', $user['phone'] ?? '') ?>">
      <input type="hidden" name="customer_email" value="<?= e((string) ($user['email'] ?? $_SESSION['user_email'] ?? '')) ?>">
      <label class="form-label" for="c-where">Where should we bring it?</label><textarea class="form-control" id="c-where" name="delivery_address" rows="2" required placeholder="Area 47, sector 3, blue gate opposite the clinic"><?= $old('delivery_address') ?></textarea>
      <label class="form-label" for="c-time">When suits you?</label><input class="form-control" id="c-time" name="preferred_delivery_time" placeholder="Today after 17:00" value="<?= $old('preferred_delivery_time') ?>">
      <label class="form-label" for="c-note">Anything the rider should know?</label><input class="form-control" id="c-note" name="delivery_instructions" value="<?= $old('delivery_instructions') ?>">
      <fieldset class="sh-pay"><legend>How will you pay?</legend>
        <?php $ways = uthenga_shop_payment_methods_map(); $chosen = (string) ($_POST['payment_method'] ?? array_key_first($ways)); ?>
        <label><input type="radio" name="payment_method" value="pay_online" required <?= isset($ways['pay_online']) ? ($chosen === 'pay_online' ? 'checked' : '') : 'disabled' ?>><span>Pay now</span><small><?= isset($ways['pay_online']) ? 'Airtel Money, TNM Mpamba, bank transfer or card' : 'Airtel Money, TNM Mpamba, bank and card. Not open yet.' ?></small></label>
        <?php if (isset($ways['cash_on_delivery'])): ?><label><input type="radio" name="payment_method" value="cash_on_delivery" required <?= $chosen === 'cash_on_delivery' ? 'checked' : '' ?>><span>Pay the rider in cash</span><small>Have <?= uthenga_shop_money((float) $totals['total']) ?> ready when your drinks arrive</small></label><?php endif; ?>
      </fieldset>
      <?php if (uthenga_usd_rate() > 0 && isset($ways['pay_online'])): ?><label class="form-label" for="c-cur">Which money will you pay with?</label><select class="form-control" id="c-cur" name="currency" data-no-usd><option value="MWK">Kwacha, <?= uthenga_shop_money((float) $totals['total']) ?></option><option value="USD" <?= ($_POST['currency'] ?? '') === 'USD' ? 'selected' : '' ?>>US dollars, <?= uthenga_usd(uthenga_usd_from_mwk((float) $totals['total'])) ?></option></select><?php endif; ?>
      <?php if ($alcohol): ?><label class="ut-check"><input type="checkbox" name="age_confirmed" value="1" required>I am 18 or older and will show my ID when it arrives</label><?php endif; ?>
      <input type="hidden" name="seen_total" value="<?= e((string) $totals['total']) ?>">
      <button class="btn btn-primary">Place order for <?= uthenga_shop_money((float) $totals['total']) ?></button>
    </form>
  </section>
  <section>
    <h2>Your order</h2>
    <table class="ws-table"><tbody><?php foreach ($cartItems as $item): ?><tr><td><?= (int) $item['quantity'] ?> &times; <?= e($item['name']) ?></td><td class="num"><?= uthenga_shop_money((float) $item['line_total']) ?></td></tr><?php endforeach; ?>
      <tr><td>Delivery</td><td class="num"><?= $totals['delivery_fee'] > 0 ? uthenga_shop_money((float) $totals['delivery_fee']) : 'Free' ?></td></tr><?php if ($totals['tax_amount'] > 0): ?><tr><td>Tax</td><td class="num"><?= uthenga_shop_money((float) $totals['tax_amount']) ?></td></tr><?php endif; ?>
      <tr class="sh-total"><td>To pay</td><td class="num"><?= uthenga_shop_money((float) $totals['total']) ?></td></tr></tbody></table>
    <p><a href="<?= BASE_URL ?>shop-orders.php">Change cart</a></p>
  </section>
</div>
<?php renderDashboardChromeEnd();
