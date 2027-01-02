<?php
/**
 * PayChangu lets a shop give one address for its messages, so this one place takes them all and hands
 * each to the part of the site that made the sale. A message is only a nudge to look: whether money
 * came in, and how much, is always asked of PayChangu directly.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/tie/bootstrap.php';
require_once __DIR__ . '/payment_engine.php';
require_once __DIR__ . '/financial_controls.php';

/** @return array{0:int,1:string} the HTTP answer and a short word for the log. PayChangu tries again on anything but 200. */
function uthenga_paychangu_message(string $payload, string $signature): array
{
    $secret = (string) uthenga_env('TIE_PAYCHANGU_WEBHOOK_SECRET', uthenga_env('PAYCHANGU_WEBHOOK_SECRET', ''));
    if ($secret === '' || $signature === '' || strlen($payload) > 65536 || !hash_equals(hash_hmac('sha256', $payload, $secret), strtolower($signature))) return [401, 'bad signature'];
    // Money we sent to a business: looked up with PayChangu, whether or not customers can pay online.
    if (preg_match('/\bUTHPO[0-9A-Z]{10,30}\b/', $payload, $out)) { require_once __DIR__ . '/payment_services.php'; $send = dbQueryOne('SELECT id FROM uthenga_payout_sends WHERE our_ref = ?', [$out[0]]); if ($send) payout_send_check((int) $send['id']); return [200, $send ? 'looked' : 'not one of ours']; }
    if (!uthenga_financial_callback_commit_allowed()) { uthenga_financial_callback_block('paychangu_webhook'); return [503, 'payment is switched off']; }
    $all = json_decode($payload, true);
    if (!is_array($all)) return [400, 'not readable'];
    $data = is_array($all['data'] ?? null) ? $all['data'] : [];
    // Card payments are known by tx_ref, mobile money and bank transfers by charge_id.
    foreach ([$all['tx_ref'] ?? '', $data['tx_ref'] ?? '', $all['charge_id'] ?? '', $data['charge_id'] ?? '', $all['reference'] ?? ''] as $candidate)
        if (is_string($candidate) && ($ref = trim($candidate)) !== '' && strlen($ref) <= 128 && ($answer = uthenga_paychangu_settle($ref, $payload, $signature)) !== null) return $answer;
    return [200, 'not one of ours'];
}

/** Null when no sale carries that reference. */
function uthenga_paychangu_settle(string $ref, string $payload, string $signature): ?array
{
    $is = static fn(string $table, string $sql): bool => uthenga_table_exists($table) && dbQueryOne($sql, [$ref]) !== null && dbQueryOne($sql, [$ref]) !== false;
    if (uthenga_table_exists('uthenga_payment_intents') && dbQueryOne('SELECT id FROM uthenga_payment_intents WHERE intent_ref = ? OR provider_tx_ref = ?', [$ref, $ref])) {
        try { dbExecute("INSERT INTO uthenga_payment_webhook_logs (provider, event_type, tx_ref, signature, payload, verification_status) VALUES ('paychangu', ?, ?, ?, ?, 'RECEIVED')", ['payment', $ref, $signature, $payload]); } catch (Throwable $e) { error_log('[PayChangu message] not logged: ' . $e->getMessage()); }
        $result = UthengaPaymentEngine::verifyAndPostLedgers($ref);
        if (!empty($result['success'])) return [200, 'paid'];
        return !empty($result['pending']) ? [503, 'not paid yet'] : [200, 'closed'];
    }
    $kernel = new UthengaTieKernel();
    if ($is('transactions', 'SELECT id FROM transactions WHERE gateway_ref = ? LIMIT 1')) { $kernel->busOperations->receiveWebhook($payload, $signature); return [200, 'bus seat']; }
    if ($is('tie_transport_payments', 'SELECT id FROM tie_transport_payments WHERE provider_reference = ? LIMIT 1')) { $kernel->transportPayments->receiveWebhook($payload, $signature); return [200, 'taxi']; }
    if ($is('tie_payment_intents', 'SELECT id FROM tie_payment_intents WHERE provider_tx_ref = ? LIMIT 1')) { $kernel->payments->receiveWebhook($payload, $signature); return [200, 'trip plan']; }
    return null;
}
