<?php
/** The money in one place: what came in, what Uthenga keeps, what businesses are owed, and what each sale is charged. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/financial_controls.php';
require_once __DIR__ . '/../includes/shop_helpers.php';
requireAdminPermission('payments.view');
$pageTitle = 'Payments';
$activeNav = 'admin-payments';
require_once __DIR__ . '/includes/admin_header.php';

$money = office_money();
$kinds = ['event' => 'Events', 'accommodation' => 'Accommodation', 'tour' => 'Tours', 'transport' => 'Transport'];
$rates = [];
foreach (dbQuery('SELECT * FROM uthenga_fee_rules WHERE effective_from <= NOW() AND (effective_to IS NULL OR effective_to > NOW()) ORDER BY effective_from') as $r) if (isset($kinds[$r['service_category']])) $rates[$r['service_category']] = $r;
$percent = static fn(mixed $n): string => rtrim(rtrim(number_format((float) $n, 2), '0'), '.') . '%';
$q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
$find = '%' . addcslashes($q, '%_\\') . '%';
$shop = dbQuery(
    'SELECT p.order_id, p.payment_method, p.payment_status, p.payment_reference, p.amount, p.paid_at, p.created_at, o.order_number, o.order_status, o.customer_name FROM shop_payments p INNER JOIN shop_orders o ON o.id = p.order_id '
    . ($q !== '' ? 'WHERE o.order_number LIKE ? OR o.customer_name LIKE ? OR p.payment_reference LIKE ? ' : '') . 'ORDER BY p.id DESC LIMIT 60', $q !== '' ? [$find, $find, $find] : []
);
?>
<div class="page-header"><div><h1 class="page-title">Payments</h1><p class="text-muted">What customers have paid, what Uthenga keeps and what businesses are owed.</p></div></div>
<dl class="vw-figures pay-figures"><?php foreach ([
    ['Paid for bookings', $money['bookings'], 'admin/bookings.php?payment=paid', 'See the bookings'], ['Paid for drinks', $money['shop'], 'admin/shop.php?show=done', 'See the orders'],
    ['Fees earned', $money['fee'], 'admin/money-terms.php', 'See each business'], ['Tax to hand over', $money['tax'], '', ''],
    ['Owed to businesses', $money['owed'], 'admin/finance/settlements.php', 'Pay a business'], ['Sent to businesses', $money['sent'], '', '']] as [$label, $value, $page, $words]): ?>
  <div><dt><?= $label ?></dt><dd><?= formatMWK($value) ?></dd><?php if ($page !== '' && ($page !== 'admin/finance/settlements.php' || adminHasPermission('settlements.review'))): ?><p><a href="<?= BASE_URL . e($page) ?>"><?= $words ?></a></p><?php endif; ?></div><?php endforeach; ?></dl>
<p><?php if ($money['online'] > 0 || uthenga_financial_callback_commit_allowed()): ?><?= formatMWK($money['online']) ?> is written down as online payment. <a href="<?= BASE_URL ?>admin/transactions.php">See each one</a>. <?php endif; ?><?php if (!uthenga_financial_callback_commit_allowed()): ?>Online payment is switched off now, so new bookings and orders are not paid through the website.<?php endif; ?></p>

<section><h2>What each sale is charged</h2>
  <div class="ws-scroll"><table class="ws-table" style="max-width:640px"><thead><tr><th>Sale</th><th class="num">Uthenga keeps</th><th class="num">Tax</th><th class="num">The business gets</th><th>Since</th></tr></thead><tbody>
    <?php foreach ($kinds as $key => $label): $r = $rates[$key] ?? null; ?><tr><td><?= $label ?></td><?php if (!$r): ?><td colspan="4">No charge is set</td><?php else: ?><td class="num"><?= $percent($r['commission_rate']) . ((float) $r['service_fee'] > 0 ? ' + ' . formatMWK((float) $r['service_fee']) : '') ?></td><td class="num"><?= $percent($r['tax_rate'] ?? 0) ?></td><td class="num"><?= $percent(100 - (float) $r['commission_rate'] - (float) ($r['tax_rate'] ?? 0)) ?></td><td><?= e(uthenga_local_time((string) $r['effective_from'], 'j M Y')) ?></td><?php endif; ?></tr><?php endforeach; ?></tbody></table></div>
  <p class="text-muted">A sale keeps the charge it was made under. These cannot be changed from the office while the money checks are being finished. The drinks shop is Uthenga’s own, so it is not charged.</p></section>

<section><div class="cx-head"><h2>Paid for drinks</h2><form method="get" class="ws-filter" style="margin:0"><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Order, name or payment number" aria-label="Find a payment"><button class="btn btn-secondary">Find</button></form></div>
  <?php if (!$shop): ?><p class="cx-none"><?= $q !== '' ? 'Nothing matches “' . e($q) . '”.' : 'No drinks orders yet.' ?></p><?php else: ?>
  <div class="ws-scroll"><table class="ws-table"><thead><tr><th>Order</th><th>Customer</th><th>How</th><th class="num">Amount</th><th>Paid</th></tr></thead><tbody>
    <?php foreach ($shop as $p): $paid = $p['payment_status'] === 'paid'; $gone = $p['order_status'] === 'cancelled'; ?><tr><td><a href="<?= BASE_URL ?>admin/shop-order.php?id=<?= (int) $p['order_id'] ?>"><?= e($p['order_number']) ?></a><small><?= e(office_when($p['created_at'])) ?></small></td><td><?= e($p['customer_name']) ?></td><td><?= e(uthenga_shop_payment_method_label((string) $p['payment_method'])) ?><?php if ($p['payment_method'] !== 'cash_on_delivery' && $p['payment_reference']): ?><small><?= e($p['payment_reference']) ?></small><?php endif; ?></td><td class="num"><?= formatMWK((float) $p['amount']) ?></td>
      <td><span class="badge <?= $paid ? 'badge-approved' : ($gone ? 'badge-cancelled' : 'badge-pending') ?>"><?= $paid ? 'Paid' : ($gone ? 'Cancelled' : e(uthenga_shop_status_label((string) $p['payment_status']) === 'Pending' ? 'Not yet' : uthenga_shop_status_label((string) $p['payment_status']))) ?></span><?php if ($paid): ?><small><?= e(office_when($p['paid_at'])) ?></small><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php require_once __DIR__ . '/includes/admin_footer.php';
