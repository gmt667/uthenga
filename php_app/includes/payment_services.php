<?php
/**
 * The companies that can move money for Uthenga: PayChangu, OneKhusa and GiantPay.
 * Keys are typed on the server with scripts/set_payments.php and never shown. Sending money is off until a super admin turns it on.
 */
require_once __DIR__ . '/payout_accounts.php';

const PAYMENT_SERVICES = ['paychangu' => 'PayChangu', 'onekhusa' => 'OneKhusa', 'giantpay' => 'GiantPay'];

/** Said when a service clearly refused: no money moved. */
final class PaymentServiceRefused extends RuntimeException {}

function service_env(string $key): string { return trim((string) uthenga_env($key, '')); }

/** @return array{ready:bool,test:bool,in:bool,out:bool,why:string} what a service can do here today */
function service_state(string $s): array
{
    if ($s === 'paychangu') { $key = service_env('TIE_PAYCHANGU_SECRET_KEY') ?: service_env('PAYCHANGU_SECRET_KEY'); return ['ready' => $key !== '', 'test' => stripos($key, 'test') !== false, 'in' => true, 'out' => true, 'why' => $key === '' ? 'Its key is not on the server yet.' : '']; }
    if ($s === 'onekhusa') { $have = !in_array('', array_map('service_env', ['UTHENGA_ONEKHUSA_KEY', 'UTHENGA_ONEKHUSA_SECRET', 'UTHENGA_ONEKHUSA_ORG', 'UTHENGA_ONEKHUSA_ACCOUNT']), true); return ['ready' => $have, 'test' => service_env('UTHENGA_ONEKHUSA_LIVE') !== '1', 'in' => true, 'out' => true, 'why' => $have ? '' : 'Its keys are not on the server yet.']; }
    return ['ready' => false, 'test' => true, 'in' => false, 'out' => false, 'why' => 'GiantPay has not opened real payments yet, and has not published how to connect. It can be added once they send their developer guide and keys.'];
}

/** Who sends money to businesses: '' means a person does it by hand. */
function service_for_payouts(): string { $s = (string) getSetting('payout_service', ''); return isset(PAYMENT_SERVICES[$s]) && service_state($s)['ready'] && service_state($s)['out'] ? $s : ''; }
/** Whether customers are offered OneKhusa beside PayChangu. */
function service_onekhusa_in(): bool { return (string) getSetting('onekhusa_in', '0') === '1' && service_state('onekhusa')['ready']; }

/** One request. @return array{0:int,1:array} the answer code, 0 when the service could not be reached, and what it said */
function service_call(string $method, string $url, array $headers, ?array $body = null): array
{
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 30, CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPHEADER => array_merge(['Accept: application/json', 'Content-Type: application/json'], $headers)]);
    if ($body !== null) curl_setopt($c, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    $raw = curl_exec($c); $code = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE); $fault = curl_error($c); curl_close($c);
    if ($raw === false) { error_log('[Payment service] ' . parse_url($url, PHP_URL_HOST) . ': ' . $fault); return [0, []]; }
    $said = json_decode((string) $raw, true);
    return [$code, is_array($said) ? $said : []];
}

/** A short reason from whatever shape the answer has. */
function service_reason(array $said, int $code): string
{
    $m = $said['message'] ?? $said['detail'] ?? $said['title'] ?? $said['responseMessage'] ?? $said['error'] ?? '';
    if (is_array($m)) $m = implode('. ', array_map(static fn($x): string => is_array($x) ? implode(', ', array_filter($x, 'is_string')) : (string) $x, $m));
    return mb_substr(trim((string) $m) !== '' ? trim((string) $m) : 'It answered with code ' . $code . '.', 0, 250);
}

/* ── PayChangu ───────────────────────────────────────────────────────────── */

function paychangu_call(string $method, string $path, ?array $body = null): array
{
    return service_call($method, rtrim(service_env('TIE_PAYCHANGU_API_BASE_URL') ?: 'https://api.paychangu.com', '/') . $path, ['Authorization: Bearer ' . (service_env('TIE_PAYCHANGU_SECRET_KEY') ?: service_env('PAYCHANGU_SECRET_KEY'))], $body);
}

/* ── OneKhusa ────────────────────────────────────────────────────────────── */

function onekhusa_base(): string { return rtrim(service_env('UTHENGA_ONEKHUSA_URL') ?: 'https://api.onekhusa.com/' . (service_env('UTHENGA_ONEKHUSA_LIVE') === '1' ? 'live' : 'sandbox') . '/v1', '/'); }

/** A key that works for five minutes; asked for again after four. */
function onekhusa_token(): string
{
    static $token = '', $until = 0; if ($token !== '' && time() < $until) return $token;
    [$code, $said] = service_call('POST', onekhusa_base() . '/account/getAccessToken', [], ['apiKey' => service_env('UTHENGA_ONEKHUSA_KEY'), 'apiSecret' => service_env('UTHENGA_ONEKHUSA_SECRET'), 'organisationId' => service_env('UTHENGA_ONEKHUSA_ORG'), 'merchantAccountNumber' => (int) service_env('UTHENGA_ONEKHUSA_ACCOUNT')]);
    if (empty($said['accessToken'])) throw new PaymentServiceRefused($code === 0 ? 'OneKhusa could not be reached.' : 'OneKhusa did not accept our keys. ' . service_reason($said, $code));
    $until = time() + 240; return $token = (string) $said['accessToken'];
}

function onekhusa_call(string $method, string $path, ?array $body = null, string $once = ''): array
{
    return service_call($method, onekhusa_base() . $path, array_merge(['Authorization: Bearer ' . onekhusa_token()], $once !== '' ? ['X-Idempotency-Key: ' . $once] : []), $body);
}

/* ── Sending money to a business ─────────────────────────────────────────── */

/** The service's own number for a bank or network. */
function service_place(string $s, array $a): string
{
    $want = ['airtel' => 'airtel', 'tnm' => 'tnm|mpamba'][$a['kind']] ?? '';
    if ($want === '') { $name = mb_strtolower((string) $a['bank_name']); foreach (['national', 'standard', 'fdh', 'nbs', 'first capital', 'ecobank', 'cdh', 'centenary|mybucks', 'reserve'] as $w) if (preg_match('/' . $w . '/', $name)) $want = $w; if ($want === '') $want = preg_quote($name, '/'); }
    [$code, $said] = $s === 'paychangu' ? paychangu_call('GET', '/direct-charge/payouts/supported-banks?currency=MWK') : onekhusa_call('GET', '/core/connectors/GetAll');
    $list = $s === 'paychangu' ? ($said['data'] ?? []) : $said;
    if ($code !== 200 || !is_array($list)) throw new PaymentServiceRefused(PAYMENT_SERVICES[$s] . ($code === 0 ? ' could not be reached.' : ' did not give its list of banks. ' . service_reason($said, $code)));
    foreach ($list as $p) if (is_array($p)) {
        $name = (string) ($p['name'] ?? $p['bank_name'] ?? $p['connectorName'] ?? ''); $id = (string) ($p['uuid'] ?? $p['bank_uuid'] ?? $p['connectorId'] ?? '');
        if ($id !== '' && ($p['isActive'] ?? true) && preg_match('/' . $want . '/i', $name)) return $id;
    }
    throw new PaymentServiceRefused(PAYMENT_SERVICES[$s] . ' cannot send to ' . payout_account_name($a) . '. Send this one by hand.');
}

/** Asks the service to send. @return array{0:string,1:string,2:string} SENT, PENDING or UNKNOWN; its number; what it said. Refusals are thrown. */
function service_send(string $s, array $a, float $amount, string $ref, string $by): array
{
    $place = service_place($s, $a);
    $number = $a['kind'] === 'bank' ? (string) $a['number'] : '265' . substr((string) $a['number'], 1);
    if ($s === 'paychangu') {
        [$code, $said] = paychangu_call('POST', '/direct-charge/payouts/initialize', ['payout_method' => 'bank_transfer', 'bank_uuid' => $place, 'amount' => number_format($amount, fmod($amount, 1) > 0 ? 2 : 0, '.', ''), 'charge_id' => $ref, 'bank_account_name' => (string) $a['holder_name'], 'bank_account_number' => $number]);
        $t = $said['data']['transaction'] ?? $said['data'] ?? []; $number = (string) ($t['ref_id'] ?? $t['trans_id'] ?? '');
        if ($code >= 200 && $code < 300 && strtolower((string) ($said['status'] ?? '')) === 'success') return [service_word((string) ($t['status'] ?? 'pending')), $number, ''];
    } else {
        [$code, $said] = onekhusa_call('POST', '/disbursements/single/add', ['merchantAccountNumber' => (int) service_env('UTHENGA_ONEKHUSA_ACCOUNT'), 'beneficiaryName' => (string) $a['holder_name'], 'connectorId' => (int) $place, 'beneficiaryAccountNumber' => $number, 'transactionDescription' => 'Uthenga ' . $ref, 'transactionAmount' => round($amount, 2), 'sourceReferenceNumber' => $ref, 'capturedBy' => $by], $ref);
        $number = (string) ($said['transactionReferenceNumber'] ?? '');
        if ($code >= 200 && $code < 300 && $number !== '') return ['PENDING', $number, ''];
    }
    // A plain refusal means nothing moved. Silence or a fault on their side does not: that is checked, never sent again.
    if ($code >= 400 && $code < 500 && $code !== 408 && $code !== 409) throw new PaymentServiceRefused(PAYMENT_SERVICES[$s] . ' said no: ' . service_reason($said, $code));
    return ['UNKNOWN', $number, $code === 0 ? PAYMENT_SERVICES[$s] . ' did not answer.' : service_reason($said, $code)];
}

function service_word(string $w): string
{
    $w = strtolower(trim($w));
    return in_array($w, ['success', 'successful', 'completed', 'complete', 'paid', 's'], true) ? 'SENT' : (in_array($w, ['failed', 'fail', 'declined', 'cancelled', 'canceled', 'rejected', 'reversed', 'refunded', 'f', 'r'], true) ? 'FAILED' : 'PENDING');
}

/** Asks the service what became of a send. @return array{0:string,1:string,2:string} */
function service_ask(array $send): array
{
    if ($send['service'] === 'paychangu') {
        [$code, $said] = paychangu_call('GET', '/direct-charge/payouts/' . rawurlencode((string) $send['our_ref']) . '/details');
        $t = $said['data']['transaction'] ?? $said['data'] ?? [];
        if ($code === 200 && is_array($t) && isset($t['status'])) {
            if (isset($t['amount']) && abs((float) $t['amount'] - (float) $send['amount']) > 0.009) return ['UNKNOWN', (string) $send['their_ref'], 'PayChangu has a different amount for this number. Ring them.'];
            return [service_word((string) $t['status']), (string) ($t['ref_id'] ?? $t['trans_id'] ?? $send['their_ref']), ''];
        }
    } elseif ((string) $send['their_ref'] !== '') {
        [$code, $said] = onekhusa_call('POST', '/disbursements/single/getTransaction', ['merchantAccountNumber' => (int) service_env('UTHENGA_ONEKHUSA_ACCOUNT'), 'transactionReferenceNumber' => (string) $send['their_ref']]);
        if ($code === 200 && isset($said['transactionStatusCode'])) return [service_word((string) $said['transactionStatusCode']), (string) $send['their_ref'], (string) ($said['responseMessage'] ?? '')];
    } else return ['UNKNOWN', '', 'OneKhusa gave no number for this. Look for ' . $send['our_ref'] . ' on its website.'];
    return [$send['state'] === 'SENDING' ? 'UNKNOWN' : (string) $send['state'], (string) $send['their_ref'], ($code ?? 0) === 0 ? 'It could not be reached. Try again later.' : service_reason($said ?? [], (int) $code)];
}

/** Sends what a business is owed. The record is written first, so a send is never lost and never made twice. */
function payout_send(string $vendor, int $lastLine, float $amount, string $staff): string
{
    $s = service_for_payouts(); if ($s === '') throw new RuntimeException('No service is set to send money. Send it yourself and write it down.');
    $me = dbQueryOne('SELECT email FROM users WHERE id = ?', [$staff]); $test = service_state($s)['test'];
    [$id, $a, $ref] = stay_once(static function () use ($vendor, $lastLine, $amount, $staff, $s, $test): array {
        $lines = dbQuery("SELECT net_payable FROM uthenga_vendor_payable_ledger WHERE vendor_id = ? AND payout_status = 'PENDING' AND id <= ? FOR UPDATE", [$vendor, $lastLine]);
        $sum = round(array_sum(array_map(static fn(array $l): float => (float) $l['net_payable'], $lines)), 2);
        if (!$lines || $sum <= 0 || abs($sum - $amount) > 0.004) throw new RuntimeException('What we owe this business has changed since you opened the page. Check the amount and try again.');
        if (dbCount("SELECT COUNT(*) FROM uthenga_payout_sends WHERE vendor_id = ? AND state IN ('SENDING', 'PENDING', 'UNKNOWN')", [$vendor])) throw new RuntimeException('Money is already on its way to this business. Wait for the answer first.');
        $a = payout_accounts($vendor)[0] ?? null;
        if (!$a || !$a['is_main'] || $a['state'] !== 'VERIFIED') throw new RuntimeException('Check this business’s withdrawal account first, under Businesses.');
        if (trim((string) $a['holder_name']) === '') throw new RuntimeException('The account has no name on it. Ask the business to add it again with the name.');
        $ref = 'UTHPO' . gmdate('ymd') . strtoupper(bin2hex(random_bytes(5)));
        dbExecute("INSERT INTO uthenga_payout_sends (vendor_id, account_id, last_line, amount, service, is_test, our_ref, asked_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)", [$vendor, $a['id'], $lastLine, $sum, $s, $test ? 1 : 0, $ref, $staff]);
        return [(int) dbLastId(), $a, $ref];
    });
    try { [$state, $theirs, $said] = service_send($s, $a, $amount, $ref, (string) ($me['email'] ?? 'office@uthenga.co')); }
    catch (PaymentServiceRefused $no) { dbExecute("UPDATE uthenga_payout_sends SET state = 'FAILED', said = ? WHERE id = ?", [mb_substr($no->getMessage(), 0, 300), $id]); throw new RuntimeException($no->getMessage() . ' No money was sent.'); }
    catch (Throwable $fault) { dbExecute("UPDATE uthenga_payout_sends SET state = 'UNKNOWN', said = ? WHERE id = ?", ['Something broke while sending. Check with ' . PAYMENT_SERVICES[$s] . '.', $id]); error_log('[Payout send] ' . $fault->getMessage()); throw new RuntimeException('We are not sure it was sent. Press Check it below before anything else.'); }
    logAction('Money sent by service', formatMWK($amount) . ' to ' . $vendor . ' with ' . PAYMENT_SERVICES[$s] . ', ' . $ref . ($test ? ' (test)' : ''));
    dbExecute('UPDATE uthenga_payout_sends SET their_ref = ? WHERE id = ?', [$theirs ?: null, $id]);
    return payout_send_answer($id, $state, $theirs, $said);
}

/** Writes down what became of a send, once. When it arrived, the sales it covered are closed. */
function payout_send_answer(int $id, string $state, string $theirs, string $said): string
{
    [$send, $new] = stay_once(static function () use ($id, $state, $theirs, $said): array {
        $send = dbQueryOne('SELECT * FROM uthenga_payout_sends WHERE id = ? FOR UPDATE', [$id]) ?: throw new RuntimeException('That payment was not found.');
        if (in_array($send['state'], ['SENT', 'FAILED'], true)) return [$send, false];
        if ($state === 'SENT' && !$send['is_test']) payout_record((string) $send['vendor_id'], (int) $send['last_line'], (float) $send['amount'], $theirs ?: (string) $send['our_ref'], (string) $send['asked_by'], true);
        dbExecute('UPDATE uthenga_payout_sends SET state = ?, their_ref = COALESCE(?, their_ref), said = ? WHERE id = ?', [$state, $theirs ?: null, mb_substr($said, 0, 300) ?: null, $id]);
        return [$send, true];
    });
    $name = PAYMENT_SERVICES[$send['service']]; $much = formatMWK((float) $send['amount']);
    if ($new && $state === 'SENT' && !$send['is_test']) { require_once __DIR__ . '/connect.php'; uthenga_say((string) $send['vendor_id'], 'vendor', 'We have paid you ' . $much, 'It was sent with ' . $name . '. The payment number is ' . ($theirs ?: $send['our_ref']) . '.', 'vendor/portal.php?tab=money'); }
    if ($send['is_test']) return ['SENT' => 'The test worked: ' . $name . ' would have sent ' . $much . '. No real money moved, so the business is still owed.', 'FAILED' => 'The test was refused. ' . $said][$state] ?? 'The test is with ' . $name . '. No real money moves.';
    return ['SENT' => $much . ' has arrived. The business has been told.', 'FAILED' => $name . ' could not send it, and no money left. ' . $said . ' You can try again or send it by hand.', 'PENDING' => $much . ' is on its way with ' . $name . '. We write it down by itself once it arrives.'][$state] ?? 'We are not sure it was sent. ' . ($said !== '' ? rtrim(ucfirst($said), '. ') . '. ' : '') . 'Press Check it in a few minutes. Do not send it again.';
}

/** Looks again at every send still open. */
function payout_send_check(int $id = 0): string
{
    $last = '';
    foreach (dbQuery("SELECT * FROM uthenga_payout_sends WHERE state IN ('SENDING', 'PENDING', 'UNKNOWN')" . ($id ? ' AND id = ?' : '') . ' ORDER BY id LIMIT 20', $id ? [$id] : []) as $send) {
        try { [$state, $theirs, $said] = service_ask($send); $last = payout_send_answer((int) $send['id'], $state, $theirs, $said); }
        catch (PaymentServiceRefused $no) { $last = $no->getMessage(); }
    }
    return $last;
}

/** When the service cannot say, a person who has asked it writes down what happened. */
function payout_send_close(int $id, bool $arrived, string $note, string $staff): string
{
    $send = dbQueryOne('SELECT * FROM uthenga_payout_sends WHERE id = ?', [$id]) ?: throw new RuntimeException('That payment was not found.');
    if ($send['state'] !== 'UNKNOWN') throw new RuntimeException('Check it first. Only a payment nobody is sure of can be settled by hand.');
    $note = mb_substr(trim($note), 0, 120);
    if (mb_strlen($note) < 3) throw new RuntimeException($arrived ? 'Enter the payment number ' . PAYMENT_SERVICES[$send['service']] . ' gave you.' : 'Write who told you it was not sent.');
    logAction('Uncertain payment settled', $send['our_ref'] . ': ' . ($arrived ? 'arrived, ' : 'not sent, ') . $note);
    return payout_send_answer($id, $arrived ? 'SENT' : 'FAILED', $arrived ? $note : '', $arrived ? '' : $note);
}

/* ── OneKhusa's messages ─────────────────────────────────────────────────── */

/** @return array{0:int,1:string} the HTTP answer and a word for the log */
function onekhusa_message(string $payload, string $event, string $signature): array
{
    $secret = service_env(['payrequest.success' => 'UTHENGA_ONEKHUSA_HOOK_PAID', 'payrequest.reversed' => 'UTHENGA_ONEKHUSA_HOOK_REVERSED', 'payout.success' => 'UTHENGA_ONEKHUSA_HOOK_SENT', 'payout.failed' => 'UTHENGA_ONEKHUSA_HOOK_FAILED', 'payout.reversed' => 'UTHENGA_ONEKHUSA_HOOK_RETURNED'][$event] ?? '-');
    if ($secret === '' || $signature === '' || strlen($payload) > 65536 || !hash_equals(hash_hmac('sha512', $payload, $secret), strtolower($signature))) return [401, 'bad signature'];
    $m = json_decode($payload, true); if (!is_array($m)) return [400, 'not readable'];
    if (isset($m['transaction']) && is_array($m['transaction'])) $m = $m['transaction'];
    $ours = mb_substr((string) ($m['sourceReferenceNumber'] ?? ''), 0, 60); $theirs = mb_substr((string) ($m['transactionReferenceNumber'] ?? ''), 0, 80);
    if ($ours === '' && $theirs === '') return [400, 'no reference'];
    dbExecute('INSERT IGNORE INTO uthenga_service_messages (service, event, our_ref, their_ref, amount, state) VALUES (\'onekhusa\', ?, ?, ?, ?, ?)', [$event, $ours, $theirs, (float) ($m['transactionAmount'] ?? 0), mb_substr((string) ($m['transactionStatusCode'] ?? ''), 0, 4)]);
    if (str_starts_with($event, 'payout.')) {
        $send = dbQueryOne("SELECT * FROM uthenga_payout_sends WHERE service = 'onekhusa' AND (our_ref = ? OR their_ref = ?) LIMIT 1", [$ours, $theirs]);
        if (!$send) return [200, 'not one of ours'];
        if ($event === 'payout.reversed' && $send['state'] === 'SENT') { uthenga_office_notice('settlements.review', 'Money sent to a business came back', 'OneKhusa returned ' . formatMWK((float) $send['amount']) . ', number ' . $theirs . '. Take it back under Paying businesses, so it is owed again.', 'admin/finance/settlements.php'); return [200, 'office told']; }
        // The message says something happened; what happened is asked of OneKhusa itself.
        if ((string) $send['their_ref'] === '' && $theirs !== '') { dbExecute('UPDATE uthenga_payout_sends SET their_ref = ? WHERE id = ?', [$theirs, $send['id']]); $send['their_ref'] = $theirs; }
        payout_send_check((int) $send['id']); return [200, 'looked'];
    }
    require_once __DIR__ . '/financial_controls.php';
    if (!uthenga_financial_callback_commit_allowed()) { uthenga_financial_callback_block('onekhusa_webhook'); return [503, 'payment is switched off']; }
    require_once __DIR__ . '/payment_engine.php';
    if ($event === 'payrequest.success') { $r = UthengaPaymentEngine::verifyAndPostLedgers($ours); return [!empty($r['pending']) ? 503 : 200, !empty($r['success']) ? 'paid' : 'looked']; }
    uthenga_office_notice('payments.view', 'A customer payment was taken back', 'OneKhusa reversed the payment ' . $ours . ', ' . formatMWK((float) ($m['transactionAmount'] ?? 0)) . '. Look at the booking.', 'admin/reconciliation.php?payment=' . rawurlencode($ours) . '#steps');
    return [200, 'office told'];
}
