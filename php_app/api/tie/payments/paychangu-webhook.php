<?php
/** Public provider endpoint: no browser session, CSRF token, or response details. */
require_once __DIR__ . '/../../../config.php'; require_once __DIR__ . '/../../../db.php'; require_once __DIR__ . '/../../../includes/tie/bootstrap.php'; require_once __DIR__ . '/../../../includes/tie/Api.php'; require_once __DIR__ . '/../../../includes/financial_controls.php';
$requestId = UthengaTieObservability::requestId();
try {
    // A browser return is never payment proof. Forward it to the authenticated
    // status page; POST notifications retain signed webhook validation below.
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $intentId = trim((string) ($_GET['payment_intent_id'] ?? ''));
        if (!preg_match('/^(?:[a-f0-9-]{36}|UTH-[A-Z0-9]{4,28})$/i', $intentId)) throw UthengaTieErrors::validation(['payment_intent_id' => 'A valid payment intent ID is required.']);
        header('Location: ' . BASE_URL . 'tie-payment-return.php?payment_intent_id=' . rawurlencode($intentId), true, 303);
        exit;
    }
    // Either address may be the one given to PayChangu, so both do the same. Closed by uthenga_financial_callback_commit_allowed() while payment is off.
    require __DIR__ . '/../../payment/webhook/paychangu.php';
} catch (Throwable $error) { UthengaTieApi::handleError($error, $requestId); }
