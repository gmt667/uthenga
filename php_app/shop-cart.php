<?php
/**
 * Uthenga - Shopping Cart
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/shop_helpers.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') redirect(BASE_URL . 'shop-orders.php'); // the cart is shown with the orders
if (isLoggedIn()) requireCustomer(); // guests fill a cart first and sign in at checkout

$activeNav = 'shop';
$flashMessage = '';
$flashError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        if (($_POST['ajax'] ?? '') === '1') { http_response_code(403); exit; }
        $flashError = 'Security check failed. Please try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $productId = (int) ($_POST['product_id'] ?? 0);
        $quantity = (int) ($_POST['quantity'] ?? 1);
        $returnTo = uthenga_safe_redirect_url((string) ($_POST['return_to'] ?? ''), BASE_URL . 'shop.php');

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

        if (($_POST['ajax'] ?? '') === '1') {
            require_once __DIR__ . '/includes/shop_view.php';
            header('Content-Type: application/json');
            echo json_encode(uthenga_shop_cart_summary() + ['quantity' => (int) (uthenga_shop_cart_state()[$productId]['quantity'] ?? 0)]);
            exit;
        }
        if ($flashMessage !== '' || $flashError !== '') {
            $_SESSION['shop_flash'] = ['message' => $flashMessage, 'error' => $flashError];
        }

        redirect($returnTo);
    }
}
redirect(BASE_URL . 'shop-orders.php');
