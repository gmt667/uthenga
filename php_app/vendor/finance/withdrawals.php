<?php
/** A business asks for the money it is owed. The money itself is on the Money page. */
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/payouts.php';
requireApprovedVendor();
$me = (string) $_SESSION['user_id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && validateCsrf()) {
    $owed = payout_owed($me);
    $where = dbQueryOne('SELECT * FROM uthenga_vendor_payment_profiles WHERE vendor_id = ?', [$me]) ?: [];
    if ($owed > 0 && $where && payout_asked($me) === '') {
        $number = (string) ($where['settlement_method'] === 'bank' ? $where['bank_account_number'] : $where['mobile_money_number']);
        dbExecute("INSERT INTO tie_event_withdrawals (id, vendor_id, amount, method, destination_label, account_number_masked, status, requested_at) VALUES (UUID(), ?, ?, ?, ?, ?, 'REQUESTED', NOW())",
            [$me, $owed, $where['settlement_method'] === 'bank' ? 'BANK' : 'MOBILE_MONEY', mb_substr(explode(',', payout_where($where))[0], 0, 120), '••••' . substr($number, -4)]);
        logAction('Business asked for its money', formatMWK($owed));
    }
}
redirect(BASE_URL . 'vendor/portal.php?tab=money#payouts');
