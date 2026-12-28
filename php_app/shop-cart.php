<?php
/**
 * Uthenga - Shopping Cart
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/shop_helpers.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') redirect(BASE_URL . 'shop-orders.php'); // the cart is shown with the orders
requireCustomer();

$activeNav = 'shop';
$flashMessage = '';
$flashError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $flashError = 'Security check failed. Please try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $productId = (int) ($_POST['product_id'] ?? 0);
        $quantity = (int) ($_POST['quantity'] ?? 1);
        $returnTo = uthenga_safe_redirect_url((string) ($_POST['return_to'] ?? ''), BASE_URL . 'shop-orders.php');

        if ($action === 'add') {
            $result = uthenga_shop_cart_add($productId, $quantity);
            $flashMessage = $result['message'] ?? '';
        } elseif ($action === 'update') {
            $result = uthenga_shop_cart_update($productId, $quantity);
            $flashMessage = $result['message'] ?? '';
        } elseif ($action === 'remove') {
            uthenga_shop_cart_remove($productId);
            $flashMessage = 'Item removed from cart.';
        } elseif ($action === 'clear') {
            uthenga_shop_cart_clear();
            $flashMessage = 'Cart cleared.';
        }

        if ($flashMessage !== '' || $flashError !== '') {
            $_SESSION['shop_flash'] = ['message' => $flashMessage, 'error' => $flashError];
        }

        redirect($returnTo);
    }
}
redirect(BASE_URL . 'shop-orders.php');
