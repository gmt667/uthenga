<?php
/** Reconciliation: do our own records of online money agree, and has Uthenga's share reached its bank. Records only; nothing here moves money. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/financial_controls.php';
require_once __DIR__ . '/../includes/money.php';
require_once __DIR__ . '/../includes/payment_engine.php';
requireAdminPermission('payments.view');
$pageTitle = 'Reconciliation';
$activeNav = 'admin-reconciliation';
$error = '';
$me = (string) $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = (string) ($_POST['do'] ?? '');
    requireAdminPermission($do === 'agree' || $do === 'refuse' ? 'settlements.review' : 'finance.manage');
    try {
        if (!validateCsrf()) throw new RuntimeException('Your session has expired. Please try again.');
        requireRecentAdminReauthentication('finance');
        if ($do === 'account') {
            $bank = ($_POST['account_type'] ?? '') !== 'mobile_money';
            $in = static fn(string $k): string => mb_substr(trim((string) ($_POST[$k] ?? '')), 0, 120);
            if ($bank && ($in('bank_name') === '' || $in('account_name') === '' || $in('account_number') === '')) throw new RuntimeException('Fill in the bank, the account name and the account number.');
            if (!$bank && (!in_array($_POST['mobile_money_provider'] ?? '', ['airtel', 'tnm'], true) || !preg_match('/^[0-9+ ]{9,16}$/', $in('mobile_money_number')))) throw new RuntimeException('Choose Airtel Money or TNM Mpamba and enter the number.');
            $row = $bank ? ['bank', $in('bank_name'), $in('account_name'), $in('account_number'), null, null] : ['mobile_money', null, null, null, $_POST['mobile_money_provider'], $in('mobile_money_number')];
            $old = dbQueryOne('SELECT id FROM uthenga_platform_settlement_accounts ORDER BY id DESC LIMIT 1');
            if ($old) dbExecute('UPDATE uthenga_platform_settlement_accounts SET account_type = ?, bank_name = ?, account_name = ?, account_number = ?, mobile_money_provider = ?, mobile_money_number = ?, updated_by = ? WHERE id = ?', [...$row, $me, $old['id']]);
            else dbExecute('INSERT INTO uthenga_platform_settlement_accounts (account_type, bank_name, account_name, account_number, mobile_money_provider, mobile_money_number, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?)', [...$row, $me]);
            logAction('Uthenga bank account changed', $bank ? $in('bank_name') . ', ending ' . substr($in('account_number'), -3) : 'Mobile money, ending ' . substr($in('mobile_money_number'), -3));
            $said = 'Saved.';
        } elseif ($do === 'banked') {
            $day = static fn(string $k): string => ($d = DateTime::createFromFormat('!Y-m-d', (string) ($_POST[$k] ?? ''))) ? $d->format('Y-m-d') : throw new RuntimeException('Choose both dates.');
            if (!dbQueryOne('SELECT id FROM uthenga_platform_settlement_accounts LIMIT 1')) throw new RuntimeException('Write down which account it goes into first.');
            $note = trim((string) ($_POST['note'] ?? ''));
            UthengaFinancialReview::submitManualSettlement(['period_start' => $day('from'), 'period_end' => $day('to'), 'amount_mwk' => str_replace([',', ' '], '', (string) ($_POST['amount'] ?? '')), 'provider_or_channel' => mb_substr(trim((string) ($_POST['by'] ?? '')), 0, 80),
                'external_reference' => mb_substr(trim((string) ($_POST['reference'] ?? '')), 0, 160), 'idempotency_key' => (string) ($_POST['once'] ?? ''), 'evidence_reference' => '', 'supporting_note' => $note !== '' ? mb_substr($note, 0, 500) : 'Banked'], $me);
            logAction('Money banked, to be checked', 'MK ' . trim((string) $_POST['amount']) . ', ' . trim((string) $_POST['reference']));
            $said = 'Written down. It counts once a second person has checked it.';
        } elseif ($do === 'agree') {
            UthengaFinancialReview::approveSettlement((string) ($_POST['id'] ?? ''), $me, 'Checked against the bank');
            logAction('Banked money checked', (string) $_POST['id']);
            $said = 'Checked. It now counts as banked.';
        } elseif ($do === 'refuse') {
            UthengaFinancialReview::rejectSettlement((string) ($_POST['id'] ?? ''), $me, mb_substr(trim((string) ($_POST['why'] ?? '')), 0, 500));
            logAction('Banked money refused', trim((string) ($_POST['why'] ?? '')));
            $said = 'Refused. It does not count as banked.';
        } elseif ($do === 'dealt') {
            $how = mb_substr(trim((string) ($_POST['how'] ?? '')), 0, 300);
            if (mb_strlen($how) < 5) throw new RuntimeException('Say what you did, so the next person knows.');
            UthengaPaymentEngine::dealtWith((string) ($_POST['payment'] ?? ''), $me, $how);
            logAction('Payment dealt with', (string) $_POST['payment'] . ': ' . $how);
            $said = 'Written down.';
        } else throw new RuntimeException('That did not work. Please try again.');
        $_SESSION['admin_notice'] = $said;
        redirect(BASE_URL . 'admin/reconciliation.php');
    } catch (PDOException $fault) { throw $fault;
    } catch (RuntimeException | InvalidArgumentException $problem) { $error = $problem->getMessage(); }
}
$notice = $_SESSION['admin_notice'] ?? ''; unset($_SESSION['admin_notice']);
$mk = static fn(mixed $v): string => 'MK ' . number_format((float) $v);
$sum = static fn(string $sql): float => (float) (dbQueryOne($sql)['v'] ?? 0);
$account = dbQueryOne('SELECT * FROM uthenga_platform_settlement_accounts ORDER BY id DESC LIMIT 1');
$toCheck = dbQuery("SELECT r.*, u.name FROM uthenga_financial_review_requests r LEFT JOIN users u ON u.id = r.maker_id WHERE r.domain = 'platform_settlement' AND r.status = 'SUBMITTED' ORDER BY r.created_at");
$refused = dbQuery("SELECT r.*, u.name FROM uthenga_financial_review_requests r LEFT JOIN users u ON u.id = r.maker_id WHERE r.domain = 'platform_settlement' AND r.status = 'REJECTED' AND r.updated_at > DATE_SUB(NOW(), INTERVAL 30 DAY) ORDER BY r.updated_at DESC LIMIT 5");
$banked = dbQuery('SELECT s.*, u.name FROM uthenga_platform_settlements s LEFT JOIN users u ON u.id = s.actor_id ORDER BY s.created_at DESC LIMIT 20');
$earned = $sum('SELECT COALESCE(SUM(net_revenue), 0) AS v FROM uthenga_revenue_ledger');
$inBank = $sum('SELECT COALESCE(SUM(amount), 0) AS v FROM uthenga_platform_settlements');
$left = max(0, UthengaFinancialReview::toBankMinor() / 100);
$kind = static fn(string $s): string => ['event' => 'Event tickets', 'tour' => 'Tours', 'stay' => 'Accommodation', 'accommodation' => 'Accommodation', 'bus' => 'Bus seats', 'transport' => 'Transport', 'taxi' => 'Taxis', 'shop' => 'Drinks shop', 'request' => 'Scan to pay', 'boost' => 'Poster boosts', 'poster_boost' => 'Poster boosts', 'poster' => 'Posters made here', 'paid_in' => 'Paid in by businesses'][$s] ?? ucfirst(str_replace('_', ' ', $s));
$stage = static fn(?string $s): string => ['CREATED' => 'Started', 'PAYMENT_PENDING' => 'Waiting for the customer', 'PENDING' => 'Waiting for the customer', 'PROCESSING' => 'Being checked', 'CONFIRMED' => 'Paid', 'SETTLED' => 'Paid and written down', 'FAILED' => 'Failed', 'EXPIRED' => 'Ran out of time', 'CANCELLED' => 'Cancelled', 'REFUNDED' => 'Given back', 'PARTIALLY_REFUNDED' => 'Partly given back', '' => ''][(string) $s] ?? ucfirst(strtolower(str_replace('_', ' ', (string) $s)));
$byKind = dbQuery("SELECT r.service_category, SUM(r.gross_amount) AS gross, SUM(r.net_revenue) AS kept, COUNT(*) AS n, (SELECT COALESCE(SUM(p.net_payable), 0) FROM uthenga_vendor_payable_ledger p WHERE p.service_category = r.service_category AND p.payout_status = 'PENDING') AS owed, (SELECT COALESCE(SUM(p.net_payable), 0) FROM uthenga_vendor_payable_ledger p WHERE p.service_category = r.service_category AND p.payout_status = 'PROCESSED') AS sent FROM uthenga_revenue_ledger r GROUP BY r.service_category ORDER BY gross DESC");
$stages = dbQuery('SELECT status, COUNT(*) AS c FROM uthenga_payment_intents GROUP BY status ORDER BY c DESC');
// Every payment that went through must be in both books, and nobody can be given back more than they paid.
$paid = "i.status IN ('SETTLED', 'PARTIALLY_REFUNDED', 'REFUNDED')";
$wrong = [
    ['Paid, but Uthenga’s share is missing', dbQuery("SELECT i.intent_ref, i.service_type, i.gross_amount, i.updated_at AS at FROM uthenga_payment_intents i WHERE $paid AND NOT EXISTS (SELECT 1 FROM uthenga_revenue_ledger r WHERE r.intent_ref = i.intent_ref AND r.gross_amount > 0) ORDER BY i.updated_at DESC LIMIT 50")],
    ['Paid, but the business is not owed for it', dbQuery("SELECT i.intent_ref, i.service_type, i.gross_amount, i.updated_at AS at FROM uthenga_payment_intents i WHERE $paid AND NOT EXISTS (SELECT 1 FROM uthenga_vendor_payable_ledger v WHERE v.intent_ref = i.intent_ref AND v.gross_amount > 0) ORDER BY i.updated_at DESC LIMIT 50")],
    ['Given back more than was paid', dbQuery('SELECT i.intent_ref, i.service_type, i.gross_amount, MAX(r.created_at) AS at FROM uthenga_payment_intents i INNER JOIN uthenga_refund_ledger r ON r.intent_ref = i.intent_ref GROUP BY i.intent_ref, i.service_type, i.gross_amount HAVING SUM(r.amount) > i.gross_amount + 0.01')],
];
$odd = dbQuery(UthengaPaymentEngine::NEEDS_A_PERSON . ' ORDER BY a.id');
$wrongs = array_sum(array_map(static fn(array $w): int => count($w[1]), $wrong));
$never = dbCount("SELECT COUNT(*) FROM uthenga_payment_intents WHERE status IN ('CREATED', 'PAYMENT_PENDING', 'PROCESSING') AND expires_at < NOW()");
$ref = mb_substr(trim((string) ($_GET['payment'] ?? $_GET['intent_ref'] ?? '')), 0, 40);
$steps = $ref !== '' ? dbQuery('SELECT a.*, u.name FROM uthenga_payment_audit_log a LEFT JOIN users u ON u.id = a.actor_id WHERE a.intent_ref = ? ORDER BY a.id', [$ref]) : dbQuery('SELECT a.*, u.name FROM uthenga_payment_audit_log a LEFT JOIN users u ON u.id = a.actor_id ORDER BY a.id DESC LIMIT 25');
$first = dbQueryOne('SELECT MIN(created_at) AS a FROM uthenga_revenue_ledger')['a'] ?? null;
$last = dbQueryOne("SELECT MAX(period_end) AS a FROM uthenga_financial_review_requests WHERE domain = 'platform_settlement' AND status IN ('SUBMITTED', 'APPROVED', 'EXECUTED')")['a'] ?? null;
$from = $last ? date('Y-m-d', strtotime($last . ' +1 day')) : ($first ? substr((string) $first, 0, 10) : date('Y-m-d'));
$v = static fn(string $k, string $else = ''): string => e((string) ($error !== '' && isset($_POST[$k]) ? $_POST[$k] : $else));
$may = adminHasPermission('finance.manage'); $check = adminHasPermission('settlements.review');
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
$mobile = ($error !== '' && isset($_POST['account_type']) ? $_POST['account_type'] : ($account['account_type'] ?? 'bank')) === 'mobile_money';
$dates = static fn(array $r): string => date('j M Y', strtotime((string) $r['period_start'])) . ' to ' . date('j M Y', strtotime((string) $r['period_end']));
require_once __DIR__ . '/includes/admin_header.php';
?>
<div class="page-header"><div><h1 class="page-title">Reconciliation</h1><p class="text-muted">Whether our records of online money agree, and whether Uthenga’s share has been banked. Nothing on this page moves money.</p></div></div>
<?php if ($notice !== ''): ?><div class="alert alert-success" role="status"><?= e($notice) ?></div><?php endif; if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if ($odd): ?><section id="odd"><h2><?= count($odd) === 1 ? 'One payment needs you' : count($odd) . ' payments need you' ?></h2><p>PayChangu has this money but no booking was confirmed for it. Give it back in PayChangu or agree it with the customer, then write down what you did.</p>
<?php foreach ($odd as $o): ?><article class="payee"><div><h3><?= $mk($o['gross_amount']) ?></h3><p><a href="?payment=<?= rawurlencode((string) $o['intent_ref']) ?>#steps"><?= e($o['intent_ref']) ?></a><br><?= e($kind((string) $o['service_type'])) ?></p></div><div><p><?= e($o['note']) ?><br><span class="text-muted"><?= e(office_when($o['at'])) ?></span></p></div><div><?php if ($may): ?><form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="do" value="dealt"><input type="hidden" name="payment" value="<?= e($o['intent_ref']) ?>"><label class="form-label" for="how-<?= e($o['intent_ref']) ?>">What did you do?</label><input class="form-control" id="how-<?= e($o['intent_ref']) ?>" name="how" maxlength="300" required><p><button class="btn btn-secondary">Dealt with</button></p></form><?php endif; ?></div></article><?php endforeach; ?></section><?php endif; ?>
<section><h2><?= $wrongs ? ($wrongs === 1 ? 'One payment does not add up' : $wrongs . ' payments do not add up') : 'Everything adds up' ?></h2>
<?php foreach ($wrong as [$what, $rows]): if (!$rows) continue; ?><h3><?= $what ?></h3><table class="ws-table"><thead><tr><th>Payment</th><th>For</th><th class="num">Amount</th><th>When</th></tr></thead><tbody><?php foreach ($rows as $r): ?><tr><td><a href="?payment=<?= rawurlencode((string) $r['intent_ref']) ?>#steps"><?= e($r['intent_ref']) ?></a></td><td><?= e($kind((string) $r['service_type'])) ?></td><td class="num"><?= $mk($r['gross_amount']) ?></td><td><?= e(office_when($r['at'])) ?></td></tr><?php endforeach; ?></tbody></table><?php endforeach; ?>
<?php if (!$wrongs): ?><p>Every online payment that went through is in Uthenga’s records and in the business’s.</p><?php endif; ?>
<?php if ($stages): ?><p class="text-muted">Online payments so far: <?= e(implode(', ', array_map(static fn(array $s): string => number_format((int) $s['c']) . ' ' . lcfirst($stage($s['status'])), $stages))) ?>.<?= $never ? ' ' . ($never === 1 ? 'One was' : number_format($never) . ' were') . ' started and left unfinished, which is ordinary. No money was taken.' : '' ?></p><?php endif; ?></section>
<section><h2>Uthenga’s share</h2><dl class="vw-figures"><div><dt>Earned online</dt><dd><?= $mk($earned) ?></dd></div><div><dt>In the bank</dt><dd><?= $mk($inBank) ?></dd></div><div><dt>Still to bank</dt><dd><?= $mk($left) ?></dd></div></dl>
<?php foreach ($toCheck as $w): $mine = $w['maker_id'] === $me; ?><article class="payee"><div><h3><?= $mk($w['amount_minor'] / 100) ?></h3><p><?= e($dates($w)) ?></p></div><div><p><?= e($w['provider_or_channel']) ?>, <?= e($w['external_reference']) ?><br><?= $mine ? 'You wrote this down' : 'Written down by ' . e($w['name'] ?? 'someone who has left') ?> on <?= e(office_when($w['created_at'])) ?></p></div><div><?php if ($mine || !$check): ?><p class="text-muted"><?= $mine ? 'Someone else who can pay businesses has to check this.' : 'Waiting to be checked.' ?></p><?php else: ?><form method="post"><?= $csrf ?><input type="hidden" name="id" value="<?= e($w['id']) ?>"><p>Find it on the bank statement first.</p><button class="btn btn-primary" name="do" value="agree">It is in the bank</button></form><details><summary>It is not right</summary><form method="post"><?= $csrf ?><input type="hidden" name="id" value="<?= e($w['id']) ?>"><label class="form-label" for="w-<?= e($w['id']) ?>">What is wrong</label><input class="form-control" id="w-<?= e($w['id']) ?>" name="why" maxlength="200" required><button class="btn btn-secondary" name="do" value="refuse">Refuse it</button></form></details><?php endif; ?></div></article><?php endforeach; ?>
<?php foreach ($refused as $r): ?><p class="text-muted"><?= $mk($r['amount_minor'] / 100) ?> with number <?= e($r['external_reference']) ?> was refused: <?= e($r['decision_reason']) ?></p><?php endforeach; ?>
<?php if ($may): ?><div class="vw-split vw-split--even"><div><section><h3 id="banked">Write down money you have banked</h3>
<?php if ($left <= 0): ?><p class="cx-none">There is nothing to bank yet. Uthenga’s share shows here once people pay online.</p><?php elseif (!$account): ?><p class="cx-none">Write down which account it goes into first.</p><?php else: ?><form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="do" value="banked"><input type="hidden" name="once" value="banked-<?= bin2hex(random_bytes(12)) ?>">
  <label class="form-label" for="ba">How much, in kwacha</label><input class="form-control" id="ba" name="amount" inputmode="decimal" required value="<?= $v('amount') ?>">
  <label class="form-label" for="bf">For sales from</label><input class="form-control" id="bf" type="date" name="from" required value="<?= $v('from', $from) ?>">
  <label class="form-label" for="bt">To</label><input class="form-control" id="bt" type="date" name="to" required value="<?= $v('to', max($from, date('Y-m-d'))) ?>">
  <label class="form-label" for="bb">Bank or mobile money used</label><input class="form-control" id="bb" name="by" maxlength="80" required value="<?= $v('by', (string) ($account['bank_name'] ?? '')) ?>">
  <label class="form-label" for="br">Payment number</label><input class="form-control" id="br" name="reference" maxlength="160" required value="<?= $v('reference') ?>">
  <label class="form-label" for="bn">Note, if you want one</label><input class="form-control" id="bn" name="note" maxlength="300" value="<?= $v('note') ?>">
  <p><button class="btn btn-primary">Write it down</button></p></form><?php endif; ?></section></div>
<div><section><h3>The account it goes into</h3><form method="post" class="ws-form" data-account><?= $csrf ?><input type="hidden" name="do" value="account">
  <label class="form-label" for="at">Kind</label><select class="form-control" id="at" name="account_type"><option value="bank">Bank account</option><option value="mobile_money" <?= $mobile ? 'selected' : '' ?>>Mobile money</option></select>
  <div data-for="bank"><label class="form-label" for="an">Bank</label><input class="form-control" id="an" name="bank_name" maxlength="120" value="<?= $v('bank_name', (string) ($account['bank_name'] ?? '')) ?>"><label class="form-label" for="ac">Account name</label><input class="form-control" id="ac" name="account_name" maxlength="120" value="<?= $v('account_name', (string) ($account['account_name'] ?? '')) ?>"><label class="form-label" for="au">Account number</label><input class="form-control" id="au" name="account_number" inputmode="numeric" maxlength="40" value="<?= $v('account_number', (string) ($account['account_number'] ?? '')) ?>"></div>
  <div data-for="mobile_money"><label class="form-label" for="ap">Service</label><select class="form-control" id="ap" name="mobile_money_provider"><option value="airtel">Airtel Money</option><option value="tnm" <?= ($account['mobile_money_provider'] ?? '') === 'tnm' ? 'selected' : '' ?>>TNM Mpamba</option></select><label class="form-label" for="am">Number</label><input class="form-control" id="am" name="mobile_money_number" inputmode="tel" maxlength="16" value="<?= $v('mobile_money_number', (string) ($account['mobile_money_number'] ?? '')) ?>"></div>
  <p><button class="btn btn-secondary">Save account</button></p></form></section></div></div>
<script>(() => { const f = document.querySelector('[data-account]'); const show = () => f.querySelectorAll('[data-for]').forEach((d) => { d.hidden = d.dataset.for !== f.account_type.value; d.querySelectorAll('input').forEach((i) => { i.required = !d.hidden; }); }); f.account_type.addEventListener('change', show); show(); })();</script><?php endif; ?>
<?php if ($banked): ?><h3>Banked before</h3><table class="ws-table"><thead><tr><th>For sales</th><th class="num">Amount</th><th>Payment</th><th>Written down by</th><th>When</th></tr></thead><tbody><?php foreach ($banked as $b): ?><tr><td><?= e($dates($b)) ?></td><td class="num"><?= $mk($b['amount']) ?></td><td><?= e($b['reference_note']) ?></td><td><?= e($b['name'] ?? 'Someone who has left') ?></td><td><?= e(office_when($b['created_at'])) ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></section>
<?php if ($byKind): ?><section><h2>By kind of sale</h2><table class="ws-table"><thead><tr><th>Kind</th><th class="num">Payments</th><th class="num">Paid</th><th class="num">Uthenga’s share</th><th class="num">Owed to businesses</th><th class="num">Sent to businesses</th></tr></thead><tbody><?php foreach ($byKind as $k): ?><tr><td><?= e($kind((string) $k['service_category'])) ?></td><td class="num"><?= number_format((int) $k['n']) ?></td><td class="num"><?= $mk($k['gross']) ?></td><td class="num"><?= $mk($k['kept']) ?></td><td class="num"><?= $mk($k['owed']) ?></td><td class="num"><?= $mk($k['sent']) ?></td></tr><?php endforeach; ?></tbody></table></section><?php endif; ?>
<section><h2 id="steps">What happened to a payment</h2><form class="ws-filter" method="get" action="#steps"><input class="form-control" type="search" name="payment" aria-label="Payment number" placeholder="Payment number, like UTH-1A2B3C" value="<?= e($ref) ?>"><button class="btn btn-secondary">Find</button><?php if ($ref !== ''): ?> <a class="btn btn-secondary" href="reconciliation.php#steps">Show the latest</a><?php endif; ?></form>
<?php if (!$steps): ?><p class="cx-none"><?= $ref !== '' ? 'We have no payment with that number.' : 'Nobody has paid online yet.' ?></p><?php else: ?><table class="ws-table"><thead><tr><th>When</th><th>Payment</th><th>What</th><th>Who</th><th>Note</th></tr></thead><tbody><?php foreach ($steps as $s): $note = (string) $s['note']; if (preg_match('/^([a-z_]+):[A-Za-z0-9_-]+$/', $note, $m)) $note = $kind($m[1]); ?><tr><td><?= e(office_when($s['created_at'])) ?></td><td><a href="?payment=<?= rawurlencode((string) $s['intent_ref']) ?>#steps"><?= e($s['intent_ref']) ?></a></td><td><?= e($s['to_status'] ? $stage($s['to_status']) : ucfirst(str_replace('_', ' ', (string) $s['action']))) ?></td><td><?= e($s['name'] ?? ($s['source'] === 'customer' ? 'A customer' : 'Uthenga')) ?></td><td><?= e($note) ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></section>
<?php require_once __DIR__ . '/includes/admin_footer.php';
