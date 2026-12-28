<?php
/** Paying businesses: who is owed, where to send it, and writing down that it was sent. */
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/payouts.php';
require_once __DIR__ . '/../../includes/connect.php';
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
        } elseif (($_POST['do'] ?? '') === 'undo') {
            $vendor = payout_undo((int) ($_POST['id'] ?? 0), (string) ($_POST['why'] ?? ''));
            uthenga_say($vendor, 'vendor', 'A payment was written down by mistake', 'We had marked a payment to you as sent, but it was not. We still owe you that money. The office wrote: ' . mb_substr(trim((string) $_POST['why']), 0, 300), 'vendor/portal.php?tab=money');
            $_SESSION['admin_notice'] = 'Taken back. That money is owed again, and the business has been told.';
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
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
require_once __DIR__ . '/../includes/admin_header.php';
?>
<div class="page-header"><div><h1 class="page-title">Paying businesses</h1><p class="text-muted">Send the money at the bank or from your phone first. Then write it down here, so the business sees it and nobody is paid twice.</p></div></div>
<?php if ($notice !== ''): ?><div class="alert alert-success" role="status"><?= e($notice) ?></div><?php endif; if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<dl class="vw-figures pay-figures"><div><dt>Owed now</dt><dd><?= formatMWK($total) ?></dd><p><?= count($owed) === 1 ? 'One business' : count($owed) . ' businesses' ?></p></div><div><dt>Have asked for it</dt><dd><?= count(array_filter($owed, static fn(array $r): bool => !empty($r['asked_at']))) ?></dd></div><div><dt>Sent so far</dt><dd><?= formatMWK(office_money()['sent']) ?></dd></div></dl>
<section><h2>Owed</h2>
<?php if (!$owed): ?><p class="cx-none">Uthenga owes nobody money. A business appears here when a customer’s online payment for it has been verified.</p><?php endif; ?>
<?php foreach ($owed as $r): $where = payout_where($r); $ready = $where !== '' && $r['verification_status'] === 'VERIFIED'; $id = preg_replace('/\W/', '', (string) $r['vendor_id']); ?>
<article class="payee"><div><h3><?= e($r['business']) ?></h3><p class="payee__sum"><?= formatMWK((float) $r['owed']) ?></p><p class="text-muted"><?= (int) $r['sales'] === 1 ? 'One sale' : number_format((int) $r['sales']) . ' sales' ?> since <?= e(uthenga_local_time((string) $r['since'], 'j M Y')) ?>, after the fee, tax, refunds and boosts<?= $r['asked_at'] ? '. <strong>Asked for it on ' . e(uthenga_local_time((string) $r['asked_at'], 'j M')) . '</strong>' : '' ?></p></div>
  <div><p class="form-label">Send it to</p><p><?= $where !== '' ? e($where) : 'They have not said where to send it.' ?></p><?php if (!$ready): ?><p><?php if ($where !== ''): ?><a href="<?= BASE_URL ?>admin/vendors.php#payout-details">Check these details first</a><?php else: ?><a href="mailto:<?= e((string) $r['email']) ?>">Write to them</a><?php endif; ?></p><?php endif; ?></div>
  <div><?php if ($ready): ?><form method="post" onsubmit="return confirm('Have you already sent <?= e(formatMWK((float) $r['owed'])) ?> to <?= e(addslashes((string) $r['business'])) ?>? This does not send any money.')"><?= $csrf ?><input type="hidden" name="do" value="sent"><input type="hidden" name="vendor" value="<?= e($r['vendor_id']) ?>"><input type="hidden" name="last_line" value="<?= (int) $r['last_line'] ?>"><input type="hidden" name="amount" value="<?= e((string) $r['owed']) ?>">
    <label class="form-label" for="n<?= $id ?>">Payment number from the bank or phone</label><input class="form-control" id="n<?= $id ?>" name="reference" required minlength="3" maxlength="150" autocomplete="off"><button class="btn btn-primary">I have sent it</button></form><?php endif; ?></div></article><?php endforeach; ?></section>
<?php if ($owing): ?><section><h2>These owe Uthenga</h2><p>Boosts and refunds came to more than their sales. It comes off their next sales by itself.</p><div class="ws-scroll"><table class="ws-table" style="max-width:560px"><tbody><?php foreach ($owing as $r): ?><tr><td><strong><?= e($r['business']) ?></strong><small><?= e((string) $r['email']) ?></small></td><td class="num"><?= formatMWK(-(float) $r['owed']) ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
<section><h2>Sent</h2><?php if (!$sent): ?><p class="cx-none">Nothing has been sent yet.</p><?php else: ?><div class="ws-scroll"><table class="ws-table"><thead><tr><th>Business</th><th class="num">Amount</th><th>Sent to</th><th>Payment number</th><th>When</th><th><span class="sr-only">Take back</span></th></tr></thead><tbody>
  <?php foreach ($sent as $p): $off = $p['status'] !== 'processed'; ?><tr><td><strong><?= e($p['business']) ?></strong></td><td class="num"><?= $off ? '<s>' . formatMWK((float) $p['amount']) . '</s>' : formatMWK((float) $p['amount']) ?></td><td><?= e((string) $p['payout_method']) ?></td><td><?= e((string) $p['transaction_reference']) ?></td><td><?= e(office_when($p['processed_at'])) ?></td>
    <td><?php if ($off): ?><span class="badge badge-cancelled">Taken back</span><?php else: ?><details class="payee__undo"><summary>Take back</summary><form method="post"><?= $csrf ?><input type="hidden" name="do" value="undo"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><label class="form-label" for="w<?= (int) $p['id'] ?>">Why? The business reads this.</label><input class="form-control" id="w<?= (int) $p['id'] ?>" name="why" required maxlength="300"><button class="btn btn-danger btn-sm">It was not sent</button></form></details><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php require_once __DIR__ . '/../includes/admin_footer.php';
