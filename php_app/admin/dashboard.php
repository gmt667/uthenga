<?php
/** First screen for the office. An admin sees the day's work; the super admin also sees the money and what is still to set up. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/vendor_workspace.php';
requireAdminPermission('overview.view');
$pageTitle = 'Overview';
$activeNav = 'admin-dashboard';
require __DIR__ . '/includes/admin_header.php';

$can = static fn(string $p): bool => adminHasPermission($p);
$paidWhere = "LOWER(payment_status) = 'paid' AND LOWER(booking_status) <> 'cancelled'";
$todayUtc = gmdate('Y-m-d H:i:s', strtotime(uthenga_malawi('Y-m-d') . ' 00:00:00 +02:00'));
$figures = [];
if ($can('bookings.view')) {
    $d = dbQueryOne("SELECT COUNT(*) AS n, COALESCE(SUM(CASE WHEN {$paidWhere} THEN total_price ELSE 0 END), 0) AS m FROM bookings WHERE created_at >= ?", [$todayUtc]);
    $w = dbQueryOne("SELECT COUNT(*) AS n, COALESCE(SUM(CASE WHEN {$paidWhere} THEN total_price ELSE 0 END), 0) AS m FROM bookings WHERE created_at >= ?", [gmdate('Y-m-d H:i:s', strtotime($todayUtc . ' UTC -6 days'))]);
    $figures[] = ['Bookings today', number_format((int) $d['n']), formatMWK((float) $d['m']) . ' paid'];
    $figures[] = ['Last 7 days', number_format((int) $w['n']) . ' bookings', formatMWK((float) $w['m']) . ' paid'];
}
if ($can('shop.view')) {
    $s = dbQueryOne("SELECT COUNT(*) AS n, COALESCE(SUM(total_amount), 0) AS m FROM shop_orders WHERE placed_at >= ? AND order_status <> 'cancelled'", [$todayUtc]);
    $figures[] = ['Drinks orders today', number_format((int) $s['n']), formatMWK((float) $s['m'])];
}
if ($can('vendors.view')) $figures[] = ['On sale now', number_format(dbCount("SELECT COUNT(*) FROM listings WHERE is_active = 1 AND listing_type <> 'event'") + dbCount("SELECT COUNT(*) FROM listings WHERE is_active = 1 AND listing_type = 'event' AND JSON_UNQUOTE(JSON_EXTRACT(meta, '$.date')) >= ?", [uthenga_malawi('Y-m-d')])), number_format(dbCount("SELECT COUNT(DISTINCT vendor_id) FROM listings WHERE is_active = 1")) . ' businesses'];

$latest = $can('bookings.view') ? dbQuery('SELECT id, customer_name, listing_title, listing_type, total_price, payment_status, booking_status, created_at FROM bookings ORDER BY created_at DESC LIMIT 7') : [];
$daily = [];
if ($can('payments.view')) {
    foreach (dbQuery("SELECT DATE(DATE_ADD(created_at, INTERVAL 2 HOUR)) AS day, SUM(total_price) AS m FROM bookings WHERE {$paidWhere} AND created_at >= ? GROUP BY day", [gmdate('Y-m-d H:i:s', strtotime($todayUtc . ' UTC -29 days'))]) as $r) $sum[$r['day']] = (float) $r['m'];
    for ($i = 29; $i >= 0; $i--) { $day = uthenga_malawi('Y-m-d', "-{$i} days"); $daily[$day] = $sum[$day] ?? 0.0; }
}
$coming = $can('events.view') ? dbQuery("SELECT l.id, l.title, l.location, JSON_UNQUOTE(JSON_EXTRACT(l.meta, '$.date')) AS day, (SELECT COALESCE(SUM(t.total_quantity), 0) FROM ticket_types t WHERE t.listing_id = l.id AND t.is_active = 1) AS seats, (SELECT COALESCE(SUM(t.total_quantity - t.remaining_quantity), 0) FROM ticket_types t WHERE t.listing_id = l.id AND t.is_active = 1) AS sold FROM listings l WHERE l.is_active = 1 AND l.listing_type = 'event' AND JSON_UNQUOTE(JSON_EXTRACT(l.meta, '$.date')) >= ? ORDER BY day LIMIT 6", [uthenga_malawi('Y-m-d')]) : [];
$queue = office_queue();
$states = ['paid' => 'upcoming', 'pending' => 'unpaid', 'refunded' => 'closed', 'failed' => 'closed'];
?>
<dl class="vw-figures"><?php foreach ($figures as [$label, $value, $note]): ?><div><dt><?= e($label) ?></dt><dd><?= e($value) ?></dd><p><?= e($note) ?></p></div><?php endforeach; ?></dl>
<?php if (!$officeIsOwner && !array_diff(adminPermissionsForCurrentAdmin(), ['overview.view'])): ?><p class="cx-none">Your account is ready, but nobody has chosen what you look after yet. Ask a super admin to open Staff accounts and tick your work.</p><?php endif; ?>
<div class="vw-split">
  <div>
    <section><h2>Waiting for you</h2>
      <?php if (!$queue): ?><p class="cx-none">Nothing is waiting. New applications, orders and questions show up here.</p><?php else: ?>
      <ul class="office-queue"><?php foreach ($queue as [$n, $what, $verb, $href]): ?><li><b><?= number_format($n) ?></b><span><?= e($what) ?></span><a class="btn btn-secondary btn-sm" href="<?= BASE_URL . e($href) ?>"><?= e($verb) ?></a></li><?php endforeach; ?></ul><?php endif; ?>
    </section>
    <?php if ($latest): ?><section><div class="cx-head"><h2>Latest bookings</h2><a href="<?= BASE_URL ?>admin/bookings.php">All bookings</a></div>
      <div class="ws-scroll"><table class="ws-table"><thead><tr><th>Customer</th><th>For</th><th class="num">Total</th><th>Paid</th></tr></thead><tbody><?php foreach ($latest as $b): $pay = strtolower((string) $b['payment_status']); $gone = strtolower((string) $b['booking_status']) === 'cancelled'; ?>
        <tr><td><a href="<?= BASE_URL ?>admin/bookings.php?q=<?= rawurlencode((string) $b['id']) ?>"><?= e((string) $b['customer_name']) ?></a><small><?= e(uthenga_local_time((string) $b['created_at'], 'j M, H:i')) ?></small></td><td><?= e((string) $b['listing_title']) ?></td><td class="num"><?= formatMWK((float) $b['total_price']) ?></td><td><span class="tag tag-<?= $gone ? 'closed' : ($states[$pay] ?? 'unpaid') ?>"><?= $gone ? 'Cancelled' : e(ucfirst($pay)) ?></span></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
  </div>
  <div>
    <?php if ($officeIsOwner): $setup = office_setup(); $charges = uthenga_charge_totals(); $owed = uthenga_table_exists('uthenga_vendor_payable_ledger') ? (float) dbQueryOne("SELECT COALESCE(SUM(net_payable), 0) AS m FROM uthenga_vendor_payable_ledger WHERE payout_status = 'PENDING'")['m'] : 0.0; ?>
    <?php if ($setup): ?><section class="office-setup"><h2>Still to set up</h2><ul><?php foreach ($setup as [$what, $why]): ?><li><strong><?= e($what) ?></strong> <?= e($why) ?></li><?php endforeach; ?></ul></section><?php endif; ?>
    <section><div class="cx-head"><h2>Uthenga's money</h2><a href="<?= BASE_URL ?>admin/money-terms.php">Details</a></div>
      <table class="ws-table"><tbody>
        <tr><td>Fees earned, 2% of each sale</td><td class="num"><?= formatMWK($charges['fee']) ?></td></tr>
        <tr><td>Tax to hand over, 1%</td><td class="num"><?= formatMWK($charges['tax']) ?></td></tr>
        <tr><td>Owed to businesses</td><td class="num"><?= formatMWK(max(0, $owed)) ?></td></tr>
        <tr><td>Drinks shop, paid orders</td><td class="num"><?= formatMWK((float) dbQueryOne("SELECT COALESCE(SUM(total_amount), 0) AS m FROM shop_orders WHERE payment_status = 'paid'")['m']) ?></td></tr>
      </tbody></table></section>
    <?php endif; ?>
    <?php if ($daily): ?><section><h2>Paid bookings, last 30 days</h2><?= vendor_sales_chart($daily) ?></section><?php endif; ?>
    <?php if ($coming): ?><section><div class="cx-head"><h2>Coming up</h2><a href="<?= BASE_URL ?>admin/listings.php?type=event">All events</a></div><ul class="vw-latest"><?php foreach ($coming as $c): ?><li><a href="<?= PUBLIC_BASE_URL ?>event-details.php?type=event&amp;id=<?= rawurlencode((string) $c['id']) ?>" target="_blank" rel="noopener"><?= e($c['title']) ?><span><?= date('l j F', strtotime($c['day'])) ?></span></a><span><?= number_format((int) $c['sold']) ?> of <?= number_format((int) $c['seats']) ?></span></li><?php endforeach; ?></ul></section><?php endif; ?>
    <?php if ($officeIsOwner): ?><section><div class="cx-head"><h2>What staff did</h2><a href="<?= BASE_URL ?>admin/logs.php">Audit log</a></div><ul class="vw-latest"><?php foreach (dbQuery("SELECT user_name, action, created_at FROM audit_logs WHERE user_role IN ('Super Administrator', 'Administrator') ORDER BY id DESC LIMIT 5") as $l): ?><li><a href="<?= BASE_URL ?>admin/logs.php"><?= e((string) $l['action']) ?><span><?= e((string) $l['user_name']) ?></span></a><span><?= e(uthenga_local_time((string) $l['created_at'], 'j M, H:i')) ?></span></li><?php endforeach; ?></ul></section><?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/includes/admin_footer.php';
