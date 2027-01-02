<?php
/**
 * Accounts money is withdrawn to: Airtel Money, TNM Mpamba or a bank. A business can keep several and chooses one.
 * The chosen one is copied to uthenga_vendor_payment_profiles, which the paying pages read.
 */
require_once __DIR__ . '/stays.php';
require_once __DIR__ . '/payouts.php';

const PAYOUT_KINDS = ['airtel' => 'Airtel Money', 'tnm' => 'TNM Mpamba', 'bank' => 'Bank account'];
const PAYOUT_BANKS = ['National Bank of Malawi', 'Standard Bank', 'FDH Bank', 'NBS Bank', 'First Capital Bank', 'Ecobank', 'CDH Investment Bank', 'Centenary Bank'];
const PAYOUT_MOST = 6;

/** Details given before there could be several become the first account. */
function payout_accounts_fill(): void
{
    static $done = false; if ($done) return; $done = true;
    dbExecute("INSERT INTO uthenga_payout_accounts (owner_id, kind, bank_name, holder_name, number, branch, state, is_main, checked_by, checked_at)
        SELECT p.vendor_id, CASE WHEN p.settlement_method = 'bank' THEN 'bank' WHEN p.mobile_money_provider = 'airtel' THEN 'airtel' ELSE 'tnm' END, p.bank_name, COALESCE(p.bank_account_name, ''),
               COALESCE(NULLIF(p.bank_account_number, ''), p.mobile_money_number, ''), p.bank_branch, p.verification_status, 1, p.verified_by, p.verified_at
        FROM uthenga_vendor_payment_profiles p WHERE NOT EXISTS (SELECT 1 FROM uthenga_payout_accounts a WHERE BINARY a.owner_id = BINARY p.vendor_id)");
}

/** @return list<array> the chosen one first */
function payout_accounts(string $owner): array
{
    payout_accounts_fill();
    return dbQuery('SELECT * FROM uthenga_payout_accounts WHERE owner_id = ? AND removed_at IS NULL ORDER BY is_main DESC, state = \'VERIFIED\' DESC, id', [$owner]);
}

function payout_account(string $owner, int $id): array
{
    return dbQueryOne('SELECT * FROM uthenga_payout_accounts WHERE id = ? AND owner_id = ? AND removed_at IS NULL', [$id, $owner]) ?: throw new RuntimeException('That account is not on your list any more.');
}

/** "Airtel Money" or the bank's name. */
function payout_account_name(array $a): string { return $a['kind'] === 'bank' ? (string) $a['bank_name'] : (PAYOUT_KINDS[$a['kind']] ?? 'Mobile money'); }
/** Enough of the number to know it by, and no more. */
function payout_account_end(array $a): string { return 'ending ' . substr(preg_replace('/\W/', '', (string) $a['number']), $a['kind'] === 'bank' ? -4 : -3); }

/** A Malawi mobile number as 0XXXXXXXXX, checked against the network it was given for. */
function payout_phone(string $typed, string $kind): string
{
    $n = preg_replace('/\D/', '', $typed); if (str_starts_with($n, '265')) $n = '0' . substr($n, 3); elseif (strlen($n) === 9) $n = '0' . $n;
    if (!preg_match('/^0[89]\d{8}$/', $n)) throw new RuntimeException('Write the phone number with ten digits, like ' . ($kind === 'airtel' ? '0991 234 567' : '0881 234 567') . '.');
    $is = preg_match('/^0(99|98)/', $n) ? 'airtel' : (preg_match('/^0(88|89|31)/', $n) ? 'tnm' : '');
    if ($is !== '' && $is !== $kind) throw new RuntimeException('That is a ' . ['airtel' => 'Airtel', 'tnm' => 'TNM'][$is] . ' number. Choose ' . PAYOUT_KINDS[$is] . ', or check the number.');
    return $n;
}

/** Adds an account. The first one is used straight away; later ones once the office has checked them. */
function payout_account_add(string $owner, array $in): array
{
    $kind = (string) ($in['kind'] ?? ''); $clean = static fn(string $k, int $n = 120): string => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($in[$k] ?? ''))), 0, $n);
    if (!isset(PAYOUT_KINDS[$kind])) throw new RuntimeException('Choose Airtel Money, TNM Mpamba or a bank.');
    $bank = null; $branch = null;
    if ($kind === 'bank') {
        $bank = $clean('bank') === 'other' ? $clean('other_bank') : $clean('bank'); $number = preg_replace('/[\s-]/', '', $clean('number', 60)); $branch = $clean('branch') ?: null;
        if ($bank === '' || ($clean('bank') !== 'other' && !in_array($bank, PAYOUT_BANKS, true))) throw new RuntimeException('Choose the bank, or write its name.');
        if (!preg_match('/^[0-9A-Za-z]{5,30}$/', $number)) throw new RuntimeException('Check the account number. It is the long number on your bank card letter or statement.');
    } else $number = payout_phone($clean('phone', 30), $kind);
    $holder = $clean('holder', 160);
    if (mb_strlen($holder) < 3) throw new RuntimeException('Write the name the account is in, exactly as the bank or network has it.');
    return stay_once(static function () use ($owner, $kind, $bank, $holder, $number, $branch, $in): array {
        $have = payout_accounts($owner);
        foreach ($have as $a) if ($a['kind'] === $kind && $a['number'] === $number && (string) $a['bank_name'] === (string) $bank && $a['state'] !== 'REJECTED') throw new RuntimeException('That account is already on your list.');
        if (count($have) >= PAYOUT_MOST) throw new RuntimeException('You have ' . PAYOUT_MOST . ' accounts already. Remove one you no longer use first.');
        $ours = $owner === 'uthenga'; $first = !array_filter($have, static fn(array $a): bool => $a['state'] !== 'REJECTED');
        dbExecute('INSERT INTO uthenga_payout_accounts (owner_id, kind, bank_name, holder_name, number, branch, state, is_main, wanted) VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?)', [$owner, $kind, $bank, $holder, $number, $branch, $ours ? 'VERIFIED' : 'PENDING', empty($in['later']) ? 1 : 0]);
        $a = payout_account($owner, dbLastId() ? (int) dbLastId() : 0);
        if ($first || ($ours && empty($in['later']))) payout_account_main($owner, $a);
        return payout_account($owner, (int) $a['id']);
    });
}

/** Makes one the chosen account and copies it to where the paying pages look. */
function payout_account_main(string $owner, array $a): void
{
    dbExecute('UPDATE uthenga_payout_accounts SET is_main = (id = ?) WHERE owner_id = ?', [$a['id'], $owner]);
    $bank = $a['kind'] === 'bank';
    if ($owner === 'uthenga') {
        $row = $bank ? ['bank', $a['bank_name'], $a['holder_name'], $a['number'], null, null] : ['mobile_money', null, null, null, $a['kind'], $a['number']]; $by = (string) ($_SESSION['user_id'] ?? 'system');
        $old = dbQueryOne('SELECT id FROM uthenga_platform_settlement_accounts ORDER BY id DESC LIMIT 1');
        if ($old) dbExecute('UPDATE uthenga_platform_settlement_accounts SET account_type = ?, bank_name = ?, account_name = ?, account_number = ?, mobile_money_provider = ?, mobile_money_number = ?, updated_by = ? WHERE id = ?', [...$row, $by, $old['id']]);
        else dbExecute('INSERT INTO uthenga_platform_settlement_accounts (account_type, bank_name, account_name, account_number, mobile_money_provider, mobile_money_number, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?)', [...$row, $by]);
        return;
    }
    $row = [$bank ? 'bank' : 'mobile_money', $bank ? $a['bank_name'] : null, $a['holder_name'], $bank ? $a['number'] : null, $bank ? $a['branch'] : null, $bank ? null : $a['kind'], $bank ? null : $a['number'], $a['state'], $a['checked_by'], $a['checked_at']];
    if (dbCount('SELECT COUNT(*) FROM uthenga_vendor_payment_profiles WHERE vendor_id = ?', [$owner])) dbExecute('UPDATE uthenga_vendor_payment_profiles SET settlement_method = ?, bank_name = ?, bank_account_name = ?, bank_account_number = ?, bank_branch = ?, mobile_money_provider = ?, mobile_money_number = ?, verification_status = ?, verified_by = ?, verified_at = ? WHERE vendor_id = ?', [...$row, $owner]);
    else dbExecute('INSERT INTO uthenga_vendor_payment_profiles (settlement_method, bank_name, bank_account_name, bank_account_number, bank_branch, mobile_money_provider, mobile_money_number, verification_status, verified_by, verified_at, vendor_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$row, $owner]);
}

/** The owner picks another of their checked accounts. */
function payout_account_choose(string $owner, int $id): array
{
    $a = payout_account($owner, $id);
    if ($a['is_main']) return $a;
    if ($a['state'] !== 'VERIFIED') throw new RuntimeException('We have not checked that account yet. You can choose it once we have.');
    if (dbCount("SELECT COUNT(*) FROM uthenga_payout_sends WHERE vendor_id = ? AND state IN ('SENDING', 'PENDING', 'UNKNOWN')", [$owner])) throw new RuntimeException('Money is on its way to you now. Change the account once it has arrived.');
    stay_once(static function () use ($owner, $a): void { payout_account_main($owner, $a); dbExecute('UPDATE uthenga_payout_accounts SET wanted = 0 WHERE owner_id = ?', [$owner]); }); // their own choice now beats an earlier wish
    return payout_account($owner, $id);
}

function payout_account_remove(string $owner, int $id): array
{
    $a = payout_account($owner, $id);
    if ($a['is_main'] && count(payout_accounts($owner)) > 1) throw new RuntimeException('Your money goes to that one. Choose another account first, then remove it.');
    if ($a['is_main'] && ($owner === 'uthenga' || payout_asked($owner) !== '')) throw new RuntimeException('You need one account for your money to go to. Add the new one first.');
    dbExecute('UPDATE uthenga_payout_accounts SET removed_at = NOW(), is_main = 0 WHERE id = ?', [$id]);
    if ($a['is_main']) dbExecute('DELETE FROM uthenga_vendor_payment_profiles WHERE vendor_id = ?', [$owner]);
    return $a;
}

/** Accounts of businesses the office has to check, oldest first. */
function payout_accounts_waiting(): array
{
    payout_accounts_fill();
    return dbQuery("SELECT a.*, COALESCE(NULLIF(v.business_name, ''), u.name, a.owner_id) AS business, u.name AS owner, u.email, u.phone FROM uthenga_payout_accounts a LEFT JOIN users u ON BINARY u.id = BINARY a.owner_id LEFT JOIN vendor_profiles v ON BINARY v.vendor_id = BINARY a.owner_id WHERE a.state = 'PENDING' AND a.removed_at IS NULL AND a.owner_id <> 'uthenga' ORDER BY a.created_at LIMIT 200");
}

/** The office agrees to an account, or not. Returns the business. */
function payout_account_decide(int $id, bool $yes, string $staff): array
{
    return stay_once(static function () use ($id, $yes, $staff): array {
        $a = dbQueryOne("SELECT * FROM uthenga_payout_accounts WHERE id = ? AND removed_at IS NULL FOR UPDATE", [$id]);
        if (!$a || $a['state'] !== 'PENDING') throw new RuntimeException('Somebody has already decided, or the business took that account away.');
        dbExecute('UPDATE uthenga_payout_accounts SET state = ?, checked_by = ?, checked_at = NOW() WHERE id = ?', [$yes ? 'VERIFIED' : 'REJECTED', $staff, $id]);
        $owner = (string) $a['owner_id']; $a = payout_account($owner, $id);
        $main = dbQueryOne("SELECT id, state FROM uthenga_payout_accounts WHERE owner_id = ? AND is_main = 1 AND removed_at IS NULL", [$owner]);
        if ($a['is_main']) payout_account_main($owner, $a); // the same account, now with its answer
        elseif ($yes && ($a['wanted'] || !$main || $main['state'] !== 'VERIFIED') && !dbCount("SELECT COUNT(*) FROM uthenga_payout_sends WHERE vendor_id = ? AND state IN ('SENDING', 'PENDING', 'UNKNOWN')", [$owner])) { payout_account_main($owner, $a); dbExecute('UPDATE uthenga_payout_accounts SET wanted = 0 WHERE owner_id = ? AND id <= ?', [$owner, $id]); }
        return $a;
    });
}
