<?php
/** A business asks for the money it is owed, and says which of its accounts it goes to. */
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/payout_accounts.php';
requireApprovedVendor();
$me = (string) $_SESSION['user_id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && validateCsrf()) {
    $owed = payout_owed($me);
    try {
        if ($owed > 0 && payout_asked($me) === '') {
            $mine = payout_accounts($me); $id = (int) ($_POST['account'] ?? 0) ?: (int) ($mine[0]['id'] ?? 0);
            $a = payout_account_choose($me, $id);
            if ($a['state'] !== 'VERIFIED') throw new RuntimeException('We are still checking that account.');
            dbExecute("INSERT INTO tie_event_withdrawals (id, vendor_id, amount, method, destination_label, account_number_masked, status, requested_at) VALUES (UUID(), ?, ?, ?, ?, ?, 'REQUESTED', NOW())",
                [$me, $owed, $a['kind'] === 'bank' ? 'BANK' : 'MOBILE_MONEY', mb_substr(payout_account_name($a), 0, 120), '••••' . substr((string) $a['number'], -4)]);
            logAction('Business asked for its money', formatMWK($owed) . ' to ' . payout_account_name($a));
        }
    } catch (RuntimeException $problem) { if ($problem instanceof PDOException) throw $problem; $_SESSION['wd_said'] = ''; }
}
redirect(BASE_URL . 'vendor/portal.php?tab=money#payouts');
