<?php
/** Paying businesses: who is owed, where to send it, and writing down that it was sent. */
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/payouts.php';
require_once __DIR__ . '/../../includes/connect.php';
require_once __DIR__ . '/../../includes/poster_orders.php';
require_once __DIR__ . '/../../includes/payment_services.php';
requireAdminPermission('settlements.review');
$pageTitle = 'Paying businesses';
$activeNav = 'admin-settlements';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!validateCsrf()) throw new RuntimeException('Your session has expired. Please try again.');
        requireRecentAdminReauthentication('settlements');
        if (($_POST['do'] ?? '') === 'sent') {
            $vendor = (string) ($_POST['vendor'] ?? '');
            $amount = round((float) ($_POST['amount'] ?? 0), 2);
            payout_record($vendor, (int) ($_POST['last_line'] ?? 0), $amount, (string) ($_POST['reference'] ?? ''), (string) $_SESSION['user_id']);
            uthenga_say($vendor, 'vendor', 'We have paid you ' . formatMWK($amount), 'The payment number is ' . trim((string) $_POST['reference']) . '. It can take a little while to show at your bank or on your phone.', 'vendor/portal.php?tab=money');
            $_SESSION['admin_notice'] = formatMWK($amount) . ' is written down as sent. The business has been told.';
        } elseif (($_POST['do'] ?? '') === 'send') {
            $_SESSION['admin_notice'] = payout_send((string) ($_POST['vendor'] ?? ''), (int) ($_POST['last_line'] ?? 0), round((float) ($_POST['amount'] ?? 0), 2), (string) $_SESSION['user_id']);
        } elseif (($_POST['do'] ?? '') === 'check') {
            $_SESSION['admin_notice'] = payout_send_check((int) ($_POST['id'] ?? 0)) ?: 'There is nothing to check.';
        } elseif (($_POST['do'] ?? '') === 'settle') {
            $_SESSION['admin_notice'] = payout_send_close((int) ($_POST['id'] ?? 0), ($_POST['how'] ?? '') === 'arrived', (string) ($_POST['note'] ?? ''), (string) $_SESSION['user_id']);
        } elseif (($_POST['do'] ?? '') === 'undo') {
            $vendor = payout_undo((int) ($_POST['id'] ?? 0), (string) ($_POST['why'] ?? ''));
            uthenga_say($vendor, 'vendor', 'A payment was written down by mistake', 'We had marked a payment to you as sent, but it was not. We still owe you that money. The office wrote: ' . mb_substr(trim((string) $_POST['why']), 0, 300), 'vendor/portal.php?tab=money');
            $_SESSION['admin_notice'] = 'Taken back. That money is owed again, and the business has been told.';
        }
        elseif (($_POST['do'] ?? '') === 'paid_in') {
            $vendor = (string) ($_POST['vendor'] ?? ''); $amount = round((float) str_replace([',', ' '], '', (string) ($_POST['amount'] ?? '')), 2);
            uthenga_vendor_paid_in($vendor, $amount, (string) ($_POST['reference'] ?? ''));
            uthenga_say($vendor, 'vendor', 'We have your ' . formatMWK($amount), 'Thank you. It is taken off what you owed Uthenga. The payment number is ' . trim((string) $_POST['reference']) . '.', 'vendor/portal.php?tab=money');
            $_SESSION['admin_notice'] = formatMWK($amount) . ' is written down as paid in. The business has been told.';
        } elseif (($_POST['do'] ?? '') === 'paid_in_undo') {
            $vendor = uthenga_vendor_paid_in_undo((int) ($_POST['id'] ?? 0), (string) ($_POST['why'] ?? ''));
            uthenga_say($vendor, 'vendor', 'A payment from you was written down by mistake', 'We had marked money from you as received, but it was not. The office wrote: ' . mb_substr(trim((string) $_POST['why']), 0, 300), 'vendor/portal.php?tab=money');
            $_SESSION['admin_notice'] = 'Taken back. The business owes it again, and has been told.';
        }
        redirect(BASE_URL . 'admin/finance/settlements.php');
    } catch (PDOException $fault) { throw $fault;
    } catch (RuntimeException $problem) { $error = $problem->getMessage(); }
}
$notice = $_SESSION['admin_notice'] ?? ''; unset($_SESSION['admin_notice']);
$rows = payout_list();
$owed = array_values(array_filter($rows, static fn(array $r): bool => (float) $r['owed'] > 0));
$owing = array_values(array_filter($rows, static fn(array $r): bool => (float) $r['owed'] < 0));
$sent = dbQuery("SELECT p.*, COALESCE(NULLIF(vp.business_name, ''), u.name, p.vendor_id) AS business FROM vendor_payouts p LEFT JOIN users u ON u.id = p.vendor_id LEFT JOIN vendor_profiles vp ON vp.vendor_id = p.vendor_id ORDER BY p.id DESC LIMIT 60");
$total = array_sum(array_map(static fn(array $r): float => (float) $r['owed'], $owed));
$service = service_for_payouts(); $serviceName = PAYMENT_SERVICES[$service] ?? ''; $serviceTest = $service !== '' && service_state($service)['test'];
$open = dbQuery("SELECT s.*, COALESCE(NULLIF(vp.business_name, ''), u.name, s.vendor_id) AS business FROM uthenga_payout_sends s LEFT JOIN users u ON BINARY u.id = BINARY s.vendor_id LEFT JOIN vendor_profiles vp ON BINARY vp.vendor_id = BINARY s.vendor_id WHERE s.state IN ('SENDING', 'PENDING', 'UNKNOWN') ORDER BY s.id");
$moving = array_column($open, null, 'vendor_id');
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
require_once __DIR__ . '/../includes/admin_header.php';
?>
<div class="page-header"><div><h1 class="page-title">Paying businesses</h1><p class="text-muted"><?= $service !== '' ? 'Press Send and ' . e($serviceName) . ' moves the money' . ($serviceTest ? '. Its keys are test keys, so no real money moves yet' : '') . '. You can also send it yourself and write it down.' : 'Send the money at the bank or from your phone first. Then write it down here, so the business sees it and nobody is paid twice.' ?></p></div></div>
<?php if ($notice !== ''): ?><div class="alert alert-<?= str_starts_with($notice, 'We are not sure') || str_contains($notice, 'could not send') ? 'error' : 'success' ?>" role="status"><?= e($notice) ?></div><?php endif; if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<dl class="vw-figures pay-figures"><div><dt>Owed now</dt><dd><?= formatMWK($total) ?></dd><p><?= count($owed) === 1 ? 'One business' : count($owed) . ' businesses' ?></p></div><div><dt>Have asked for it</dt><dd><?= count(array_filter($owed, static fn(array $r): bool => !empty($r['asked_at']))) ?></dd></div><div><dt>Sent so far</dt><dd><?= formatMWK(office_money()['sent']) ?></dd></div></dl>
<?php if ($open): ?><section><h2>On its way</h2><?php foreach ($open as $m): ?><article class="payee"><div><h3><?= e($m['business']) ?></h3><p class="payee__sum"><?= formatMWK((float) $m['amount']) ?></p><p class="text-muted"><?= e(PAYMENT_SERVICES[$m['service']]) ?>, <?= e(office_when($m['created_at'])) ?><?= $m['is_test'] ? '. A test, no real money' : '' ?></p></div>
  <div><p class="form-label"><?= $m['state'] === 'PENDING' ? 'The service is sending it' : 'We are not sure it was sent' ?></p><p><?= e((string) $m['said']) ?></p><p class="text-muted">Our number <?= e($m['our_ref']) ?><?= $m['their_ref'] ? ', theirs ' . e($m['their_ref']) : '' ?></p></div>
  <div><form method="post"><?= $csrf ?><input type="hidden" name="do" value="check"><input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><button class="btn btn-primary">Check it</button></form><?php if ($m['state'] === 'UNKNOWN'): ?><details class="payee__undo"><summary>I rang them and I know</summary><form method="post"><?= $csrf ?><input type="hidden" name="do" value="settle"><input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><label class="form-label" for="sn<?= (int) $m['id'] ?>">Payment number, or who said it was not sent</label><input class="form-control" id="sn<?= (int) $m['id'] ?>" name="note" required maxlength="120"><button class="btn btn-secondary btn-sm" name="how" value="arrived">It arrived</button> <button class="btn btn-danger btn-sm" name="how" value="not">It was not sent</button></form></details><?php endif; ?></div></article><?php endforeach; ?></section><?php endif; ?>
<section><h2>Owed</h2>
<?php if (!$owed): ?><p class="cx-none">Uthenga owes nobody money. A business appears here when a customer’s online payment for it has been verified.</p><?php endif; ?>
<?php foreach ($owed as $r): $where = payout_where($r); $ready = $where !== '' && $r['verification_status'] === 'VERIFIED'; $id = preg_replace('/\W/', '', (string) $r['vendor_id']); ?>
<article class="payee"><div><h3><?= e($r['business']) ?></h3><p class="payee__sum"><?= formatMWK((float) $r['owed']) ?></p><p class="text-muted"><?= (int) $r['sales'] === 1 ? 'One sale' : number_format((int) $r['sales']) . ' sales' ?> since <?= e(uthenga_local_time((string) $r['since'], 'j M Y')) ?>, after the fee, tax, refunds and boosts<?= $r['asked_at'] ? '. <strong>Asked for it on ' . e(uthenga_local_time((string) $r['asked_at'], 'j M')) . '</strong>' : '' ?></p></div>
  <div><p class="form-label">Send it to</p><p><?= $where !== '' ? e($where) : 'They have not said where to send it.' ?></p><?php if (!$ready): ?><p><?php if ($where !== ''): ?><a href="<?= BASE_URL ?>admin/vendors.php#payout-details">Check these details first</a><?php else: ?><a href="mailto:<?= e((string) $r['email']) ?>">Write to them</a><?php endif; ?></p><?php endif; ?></div>
  <div><?php if (isset($moving[$r['vendor_id']])): ?><p>Already on its way, see above.</p><?php elseif ($ready && $service !== ''): ?><form method="post" data-sure="Send <?= e(formatMWK((float) $r['owed'])) ?> to <?= e((string) $r['business']) ?> with <?= e($serviceName) ?><?= $serviceTest ? '? This is a test. No real money moves.' : '? Real money moves and it cannot be called back.' ?>"><?= $csrf ?><input type="hidden" name="do" value="send"><input type="hidden" name="vendor" value="<?= e($r['vendor_id']) ?>"><input type="hidden" name="last_line" value="<?= (int) $r['last_line'] ?>"><input type="hidden" name="amount" value="<?= e((string) $r['owed']) ?>"><button class="btn btn-primary">Send with <?= e($serviceName) ?></button></form><?php endif; ?>
  <?php if ($ready && !isset($moving[$r['vendor_id']])): ?><?php if ($service !== ''): ?><details class="payee__undo"><summary>I sent it myself</summary><?php endif; ?><form method="post" onsubmit="return confirm('Have you already sent <?= e(formatMWK((float) $r['owed'])) ?> to <?= e(addslashes((string) $r['business'])) ?>? This does not send any money.')"><?= $csrf ?><input type="hidden" name="do" value="sent"><input type="hidden" name="vendor" value="<?= e($r['vendor_id']) ?>"><input type="hidden" name="last_line" value="<?= (int) $r['last_line'] ?>"><input type="hidden" name="amount" value="<?= e((string) $r['owed']) ?>">
    <label class="form-label" for="n<?= $id ?>">Payment number from the bank or phone</label><input class="form-control" id="n<?= $id ?>" name="reference" required minlength="3" maxlength="150" autocomplete="off"><button class="btn btn-<?= $service !== '' ? 'secondary' : 'primary' ?>">I have sent it</button></form><?php if ($service !== ''): ?></details><?php endif; ?><?php endif; ?></div></article><?php endforeach; ?></section>
<?php if ($owing): ?><section><h2>These owe Uthenga</h2><p>Boosts, posters and refunds came to more than their sales. It comes off their next sales by itself. If one pays you now, write it down here.</p><div class="ws-scroll"><table class="ws-table"><thead><tr><th>Business</th><th class="num">Owes</th><th>They have paid</th></tr></thead><tbody><?php foreach ($owing as $r): ?><tr><td><strong><?= e($r['business']) ?></strong><small><?= e((string) $r['email']) ?></small></td><td class="num"><?= formatMWK(-(float) $r['owed']) ?></td><td><form method="post" class="paid-in"><?= $csrf ?><input type="hidden" name="do" value="paid_in"><input type="hidden" name="vendor" value="<?= e($r['vendor_id']) ?>"><input class="form-control" name="amount" inputmode="decimal" aria-label="How much, in kwacha" required value="<?= e(rtrim(rtrim(number_format(-(float) $r['owed'], 2, '.', ''), '0'), '.')) ?>"><input class="form-control" name="reference" aria-label="Payment or receipt number" placeholder="Payment or receipt number" required minlength="3" maxlength="40" autocomplete="off"><button class="btn btn-secondary btn-sm">Write it down</button></form></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
<?php $in = dbQuery("SELECT l.*, COALESCE(NULLIF(vp.business_name, ''), u.name, l.vendor_id) AS business, (SELECT COUNT(*) FROM uthenga_vendor_payable_ledger z WHERE z.payment_intent_id = l.payment_intent_id AND z.net_payable < 0 AND z.id > l.id) AS off FROM uthenga_vendor_payable_ledger l LEFT JOIN users u ON BINARY u.id = BINARY l.vendor_id LEFT JOIN vendor_profiles vp ON BINARY vp.vendor_id = BINARY l.vendor_id WHERE l.service_category = 'paid_in' AND l.net_payable > 0 ORDER BY l.id DESC LIMIT 40"); if ($in): ?><section><h2>Paid in by businesses</h2><div class="ws-scroll"><table class="ws-table"><thead><tr><th>Business</th><th class="num">Amount</th><th>Payment number</th><th>When</th><th><span class="sr-only">Take back</span></th></tr></thead><tbody><?php foreach ($in as $p): ?><tr><td><strong><?= e((string) $p['business']) ?></strong></td><td class="num"><?= $p['off'] ? '<s>' . formatMWK((float) $p['net_payable']) . '</s>' : formatMWK((float) $p['net_payable']) ?></td><td><?= e($p['intent_ref']) ?></td><td><?= e(office_when($p['created_at'])) ?></td><td><?php if ($p['off']): ?><span class="badge badge-cancelled">Taken back</span><?php else: ?><details class="payee__undo"><summary>Take back</summary><form method="post"><?= $csrf ?><input type="hidden" name="do" value="paid_in_undo"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><label class="form-label" for="i<?= (int) $p['id'] ?>">Why? The business reads this.</label><input class="form-control" id="i<?= (int) $p['id'] ?>" name="why" required maxlength="300"><button class="btn btn-danger btn-sm">Take back</button></form></details><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
<section><h2>Sent</h2><?php if (!$sent): ?><p class="cx-none">Nothing has been sent yet.</p><?php else: ?><div class="ws-scroll"><table class="ws-table"><thead><tr><th>Business</th><th class="num">Amount</th><th>Sent to</th><th>Payment number</th><th>When</th><th><span class="sr-only">Take back</span></th></tr></thead><tbody>
  <?php foreach ($sent as $p): $off = $p['status'] !== 'processed'; ?><tr><td><strong><?= e($p['business']) ?></strong></td><td class="num"><?= $off ? '<s>' . formatMWK((float) $p['amount']) . '</s>' : formatMWK((float) $p['amount']) ?></td><td><?= e((string) $p['payout_method']) ?></td><td><?= e((string) $p['transaction_reference']) ?></td><td><?= e(office_when($p['processed_at'])) ?></td>
    <td><?php if ($off): ?><span class="badge badge-cancelled">Taken back</span><?php else: ?><details class="payee__undo"><summary>Take back</summary><form method="post"><?= $csrf ?><input type="hidden" name="do" value="undo"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><label class="form-label" for="w<?= (int) $p['id'] ?>">Why? The business reads this.</label><input class="form-control" id="w<?= (int) $p['id'] ?>" name="why" required maxlength="300"><button class="btn btn-danger btn-sm">It was not sent</button></form></details><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php require_once __DIR__ . '/../includes/admin_footer.php';
