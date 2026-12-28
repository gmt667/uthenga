<?php
/** Vendor home. Figures, bookings, customers, listings, money and reviews. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
requireApprovedVendor();
require_once __DIR__ . '/../includes/dashboard_shell.php';
require_once __DIR__ . '/../includes/vendor_workspace.php';

$vendorId = (string) $_SESSION['user_id'];
$self = BASE_URL . 'vendor/portal.php';
// Names used by older links.
$tab = ['revenue' => 'money', 'analytics' => 'money', 'activity' => 'overview', 'messages' => 'overview'][$_GET['tab'] ?? ''] ?? (string) ($_GET['tab'] ?? 'overview');
if ($tab === 'settings') redirect(BASE_URL . 'profile.php');
$titles = ['overview' => date('l j F'), 'bookings' => 'Bookings', 'customers' => 'Customers', 'listings' => 'Listings', 'money' => 'Money', 'reviews' => 'Reviews'];
if (!isset($titles[$tab])) $tab = 'overview';

$text = static fn(string $key): string => trim((string) ($_GET[$key] ?? ''));
$filters = ['q' => $text('q'), 'kind' => $text('kind'), 'state' => $text('state'), 'id' => $text('id')];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bookingId = trim((string) ($_POST['booking_id'] ?? ''));
    $booking = vendor_bookings($vendorId, ['id' => $bookingId], 1)[0] ?? null;
    if (!validateCsrf() || !$booking) {
        $_SESSION['vendor_notice'] = ['bad', 'That could not be saved. Please refresh the page and try again.'];
    } elseif (isset($_POST['save_note'])) {
        dbExecute('UPDATE bookings SET vendor_notes = ? WHERE id = ?', [mb_substr(trim((string) $_POST['vendor_notes']), 0, 2000), $booking['id']]);
        $_SESSION['vendor_notice'] = ['good', 'Note saved.'];
    } elseif (isset($_POST['complete'])) {
        // Only a paid booking whose day has come can be completed.
        $ready = $booking['state'] === 'upcoming' && $booking['from'] !== null && $booking['from'] <= date('Y-m-d');
        if ($ready) dbExecute("UPDATE bookings SET booking_status = 'completed', completed_at = NOW() WHERE id = ? AND LOWER(payment_status) = 'paid'", [$booking['id']]);
        $_SESSION['vendor_notice'] = $ready ? ['good', 'Marked as completed.'] : ['bad', 'Only paid bookings that have started can be completed.'];
    }
    redirect($self . '?tab=bookings&id=' . rawurlencode($bookingId));
}

if ($tab === 'bookings' && isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="bookings-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Booking', 'Booked on', 'For', 'Type', 'Date', 'Customer', 'Email', 'Phone', 'Quantity', 'Total (MWK)', 'Commission (MWK)', 'Status'], ',', '"', '');
    // A cell that starts like a formula would run when the file is opened in Excel.
    $safe = static fn($v): string => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;
    foreach (vendor_bookings($vendorId, $filters, 5000) as $b) {
        fputcsv($out, array_map($safe, [$b['id'], $b['created_at'], $b['title'], UTHENGA_KIND_LABELS[$b['kind']] ?? $b['kind'], $b['from'] ?? '', $b['customer'], $b['email'], $b['phone'], $b['people'], number_format($b['amount'], 2, '.', ''), number_format($b['commission'], 2, '.', ''), $b['status']]), ',', '"', '');
    }
    exit;
}

$actions = $tab === 'bookings' ? '<a class="btn btn-secondary btn-sm" href="' . e($self . '?' . http_build_query(array_filter($filters) + ['tab' => 'bookings', 'export' => 1])) . '">Download as CSV</a>' : '';
renderDashboardChromeStart(['title' => $titles[$tab], 'active' => 'vendor/portal.php' . ($tab === 'overview' ? '' : '?tab=' . $tab), 'actions' => $actions]);
if ($notice = $_SESSION['vendor_notice'] ?? null) { unset($_SESSION['vendor_notice']); echo '<div class="alert alert-' . ($notice[0] === 'good' ? 'success' : 'error') . '" role="status">' . e($notice[1]) . '</div>'; }

$tag = static fn(array $b): string => '<span class="tag tag-' . e($b['state']) . '">' . e($b['status']) . '</span>';

if ($tab === 'overview'):
    $tomorrow = date('Y-m-d', strtotime('+1 day'));
    $week = vendor_sales_between($vendorId, date('Y-m-d', strtotime('-6 days')), $tomorrow);
    $before = vendor_sales_between($vendorId, date('Y-m-d', strtotime('-13 days')), date('Y-m-d', strtotime('-6 days')));
    $payable = uthenga_vendor_payable_summary($vendorId);
    $sheet = vendor_day_sheet($vendorId);
    $comingWeek = 0;
    foreach ($sheet as $day => $lines) if ($day <= date('Y-m-d', strtotime('+6 days'))) $comingWeek += array_sum(array_column($lines, 'people'));
    $attention = vendor_attention($vendorId);
    $latest = array_slice(vendor_bookings($vendorId, [], 6), 0, 6);
    $change = $before['sales'] > 0 ? round(($week['sales'] - $before['sales']) / $before['sales'] * 100) : null;
?>
<dl class="vw-figures">
  <div><dt>Sales, last 7 days</dt><dd><?= formatMWK($week['sales']) ?></dd><p><?= $change === null ? ($week['sales'] > 0 ? 'Nothing sold the week before' : 'No sales yet') : ($change === 0.0 ? 'Same as the week before' : abs($change) . '% ' . ($change > 0 ? 'more' : 'less') . ' than the week before') ?></p></div>
  <div><dt>Paid bookings, last 7 days</dt><dd><?= number_format($week['bookings']) ?></dd><p><?= number_format($before['bookings']) ?> the week before</p></div>
  <div><dt>People coming this week</dt><dd><?= number_format($comingWeek) ?></dd><p>Guests, passengers and ticket holders</p></div>
  <div><dt>Owed to you</dt><dd><?= formatMWK($payable['unpaid']) ?></dd><p><a href="<?= $self ?>?tab=money">See how it is worked out</a></p></div>
</dl>
<div class="vw-split">
  <section class="vw-sheet">
    <h2>Next two weeks</h2>
    <?php if (!$sheet): ?><p class="cx-none">Nobody is booked for the next two weeks.</p><?php endif; ?>
    <?php foreach ($sheet as $day => $lines): ?>
      <div class="vw-day<?= $day === date('Y-m-d') ? ' is-today' : '' ?>">
        <h3><b><?= date('j', strtotime($day)) ?></b><?= $day === date('Y-m-d') ? 'Today' : date('D', strtotime($day)) ?></h3>
        <ul><?php foreach ($lines as $line): ?><li>
          <span class="vw-day__time"><?= e($line['time']) ?></span>
          <span><a href="<?= BASE_URL . e($line['href']) ?>"><?= e($line['title']) ?></a><?php if ($line['who']): ?><small><?= e(implode(', ', array_slice($line['who'], 0, 3))) ?><?= count($line['who']) > 3 ? ' and ' . (count($line['who']) - 3) . ' more' : '' ?></small><?php endif; ?></span>
          <strong><?= (int) $line['people'] ?> <small><?= $line['note'] !== '' ? e($line['note']) : ($line['people'] === 1 ? 'person' : 'people') ?></small></strong>
        </li><?php endforeach; ?></ul>
      </div>
    <?php endforeach; ?>
  </section>
  <div>
    <?php if ($attention): ?><section><h2>Needs you</h2><ul class="cx-todo"><?php foreach ($attention as [$what, $verb, $href]): ?><li><span><?= e($what) ?></span><a href="<?= BASE_URL . e($href) ?>"><?= e($verb) ?></a></li><?php endforeach; ?></ul></section><?php endif; ?>
    <section><h2>Sales, last 30 days</h2><?= vendor_sales_chart(vendor_daily_sales($vendorId)) ?></section>
    <section>
      <div class="cx-head"><h2>Latest bookings</h2><a href="<?= $self ?>?tab=bookings">All bookings</a></div>
      <?php if (!$latest): ?><p class="cx-none">Your first booking will show up here.</p><?php else: ?>
      <ul class="vw-latest"><?php foreach ($latest as $b): ?><li><a href="<?= $self ?>?tab=bookings&amp;id=<?= rawurlencode($b['id']) ?>"><strong><?= e($b['customer']) ?></strong><span><?= e($b['title']) ?></span></a><span><?= formatMWK($b['amount']) ?><?= $tag($b) ?></span></li><?php endforeach; ?></ul><?php endif; ?>
    </section>
  </div>
</div>

<?php elseif ($tab === 'bookings' && $filters['id'] !== ''):
    $b = vendor_bookings($vendorId, ['id' => $filters['id']], 1)[0] ?? null; ?>
<p><a href="<?= $self ?>?tab=bookings">Back to all bookings</a></p>
<?php if (!$b): ?><p class="cx-none">That booking does not exist or is not yours.</p><?php else: ?>
<div class="vw-split vw-split--even">
  <section>
    <h2><?= e($b['title']) ?></h2>
    <p><?= $tag($b) ?></p>
    <dl class="ws-facts">
      <dt>Booking</dt><dd><?= e($b['id']) ?></dd>
      <dt>Date</dt><dd><?= e(uthenga_date_range($b['from'], $b['to'])) ?></dd>
      <dt>Quantity</dt><dd><?= $b['people'] ?><?= $b['option'] !== '' ? ', ' . e($b['option']) : '' ?></dd>
      <dt>Booked</dt><dd><?= e(uthenga_local_time($b['created_at'], 'j M Y, H:i')) ?></dd>
      <dt>Customer paid</dt><dd><?= formatMWK($b['amount']) ?></dd>
      <dt>Uthenga commission</dt><dd><?= formatMWK($b['commission']) ?></dd>
    </dl>
  </section>
  <section>
    <h2><?= e($b['customer']) ?></h2>
    <p><a href="mailto:<?= e($b['email']) ?>"><?= e($b['email']) ?></a><?php if ($b['phone'] !== ''): ?><br><a href="tel:<?= e(preg_replace('/[^+\d]/', '', $b['phone'])) ?>"><?= e($b['phone']) ?></a><?php endif; ?></p>
    <?php if ($b['customer_notes'] !== ''): ?><blockquote class="ws-quote"><?= nl2br(e($b['customer_notes'])) ?></blockquote><?php endif; ?>
    <form method="post" class="ws-form">
      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><input type="hidden" name="booking_id" value="<?= e($b['id']) ?>">
      <label class="form-label" for="note">Your private note</label><textarea class="form-control" id="note" name="vendor_notes" rows="4" maxlength="2000"><?= e($b['notes']) ?></textarea>
      <button class="btn btn-secondary" name="save_note" value="1">Save note</button>
      <?php if ($b['state'] === 'upcoming' && $b['from'] !== null && $b['from'] <= date('Y-m-d')): ?><button class="btn btn-primary" name="complete" value="1">Mark as completed</button><?php endif; ?>
    </form>
  </section>
</div>
<?php endif; ?>

<?php elseif ($tab === 'bookings'): $rows = vendor_bookings($vendorId, $filters); $kinds = array_column(dbQuery('SELECT DISTINCT listing_type FROM listings WHERE vendor_id = ?', [$vendorId]), 'listing_type'); ?>
<form class="ws-filter" method="get">
  <input type="hidden" name="tab" value="bookings">
  <label class="sr-only" for="f-q">Search</label><input class="form-control" id="f-q" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Name, email, booking or listing">
  <?php if (count($kinds) > 1): ?><label class="sr-only" for="f-k">Type</label><select class="form-control" id="f-k" name="kind"><option value="">All types</option><?php foreach ($kinds as $k): ?><option value="<?= e($k) ?>" <?= $filters['kind'] === $k ? 'selected' : '' ?>><?= e(UTHENGA_KIND_LABELS[$k] ?? ucfirst($k)) ?></option><?php endforeach; ?></select><?php endif; ?>
  <label class="sr-only" for="f-s">Status</label><select class="form-control" id="f-s" name="state"><?php foreach (['' => 'Any status', 'upcoming' => 'Confirmed', 'unpaid' => 'Waiting for payment', 'past' => 'Completed', 'closed' => 'Cancelled or not paid'] as $k => $label): ?><option value="<?= $k ?>" <?= $filters['state'] === $k ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select>
  <button class="btn btn-secondary">Show</button>
</form>
<?php if (!$rows): ?><p class="cx-none"><?= array_filter($filters) ? 'No booking matches that. Clear the search to see them all.' : 'You have no bookings yet.' ?></p><?php else: ?>
<div class="ws-scroll"><table class="ws-table">
  <thead><tr><th>Customer</th><th>For</th><th>Date</th><th class="num">Qty</th><th class="num">Total</th><th>Status</th></tr></thead>
  <tbody><?php foreach ($rows as $b): ?><tr>
    <td><a href="<?= $self ?>?tab=bookings&amp;id=<?= rawurlencode($b['id']) ?>"><?= e($b['customer']) ?></a><small><?= e($b['id']) ?></small></td>
    <td><?= e($b['title']) ?><?= $b['option'] !== '' ? '<small>' . e($b['option']) . '</small>' : '' ?></td><td><?= $b['from'] ? date('j M Y', strtotime($b['from'])) : 'Not set' ?></td>
    <td class="num"><?= $b['people'] ?></td><td class="num"><?= formatMWK($b['amount']) ?></td><td><?= $tag($b) ?></td></tr><?php endforeach; ?></tbody>
</table></div><?php endif; ?>

<?php elseif ($tab === 'customers'): $rows = vendor_customers($vendorId, $filters['q']); ?>
<form class="ws-filter" method="get"><input type="hidden" name="tab" value="customers"><label class="sr-only" for="c-q">Search customers</label><input class="form-control" id="c-q" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Name or email"><button class="btn btn-secondary">Search</button></form>
<?php if (!$rows): ?><p class="cx-none"><?= $filters['q'] !== '' ? 'No customer matches that.' : 'People who book with you will be listed here.' ?></p><?php else: ?>
<div class="ws-scroll"><table class="ws-table"><thead><tr><th>Name</th><th>Contact</th><th class="num">Bookings</th><th class="num">Spent with you</th><th>Last booking</th></tr></thead><tbody>
  <?php foreach ($rows as $c): ?><tr><td><a href="<?= $self ?>?tab=bookings&amp;q=<?= rawurlencode((string) $c['email']) ?>"><?= e($c['name']) ?></a></td><td><a href="mailto:<?= e($c['email']) ?>"><?= e($c['email']) ?></a><?= $c['phone'] ? '<small>' . e($c['phone']) . '</small>' : '' ?></td><td class="num"><?= (int) $c['bookings'] ?></td><td class="num"><?= formatMWK((float) $c['spent']) ?></td><td><?= date('j M Y', strtotime($c['last_booking'])) ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>

<?php elseif ($tab === 'listings'):
    $services = dashboard_vendor_services($vendorId, (string) $_SESSION['user_role']);
    $manage = ['event' => 'vendor/events-control-center.php', 'accommodation' => 'vendor/accommodation-control-center.php', 'tour' => 'vendor/tours-control-center.php', 'transport' => 'vendor/bus-control-center.php'];
    $rows = dbQuery("SELECT l.*, (SELECT COALESCE(SUM(b.quantity), 0) FROM bookings b WHERE b.listing_id = l.id AND LOWER(b.payment_status) = 'paid') AS sold FROM listings l WHERE l.vendor_id = ? ORDER BY l.is_active DESC, l.created_at DESC", [$vendorId]);
?>
<?php if (!$rows): ?><p class="cx-none">You have nothing for sale yet. Pick what you offer and add it there.</p><?php else: ?>
<div class="ws-scroll"><table class="ws-table"><thead><tr><th>Listing</th><th>Type</th><th>Price</th><th class="num">Sold</th><th>Rating</th><th>On the website</th><th><span class="sr-only">Actions</span></th></tr></thead><tbody>
  <?php foreach ($rows as $l): $item = marketplace_normalize_item($l); ?><tr>
    <td class="ws-pic"><img src="<?= e($item['image']) ?>" alt="" loading="lazy"><span><?= e($l['title']) ?><small><?= e($l['location']) ?></small></span></td>
    <td><?= e(UTHENGA_KIND_LABELS[$l['listing_type']] ?? ucfirst($l['listing_type'])) ?></td><td><?= e($item['price_label']) ?></td><td class="num"><?= number_format((int) $l['sold']) ?></td>
    <td><?= dbCount('SELECT COUNT(*) FROM reviews WHERE listing_id = ?', [$l['id']]) ? number_format((float) $l['rating'], 1) : 'None yet' ?></td>
    <td><?= $l['is_active'] ? '<a href="' . BASE_URL . e($item['detail_url']) . '">Showing</a>' : 'Hidden' ?></td><td><a href="<?= BASE_URL . e($manage[$l['listing_type']] ?? 'vendor/portal.php?tab=listings') ?><?= $l['listing_type'] === 'tour' ? '?tour=' . rawurlencode($l['id']) : '' ?>">Manage</a></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
<h2>Add something new</h2>
<ul class="vw-add"><?php foreach ($services['mine'] + $services['other'] as [$label, $icon, $href]): ?><li><a href="<?= BASE_URL . e($href) ?>"><?= dashboard_icon_svg($icon) ?><?= e($label) ?></a></li><?php endforeach; ?></ul>

<?php elseif ($tab === 'money'):
    $payable = uthenga_vendor_payable_summary($vendorId);
    $all = dbQueryOne("SELECT COALESCE(SUM(b.total_price), 0) AS gross, COALESCE(SUM(COALESCE(NULLIF(b.commission_paid, 0), b.commission_amount)), 0) AS commission FROM bookings b INNER JOIN listings l ON l.id = b.listing_id WHERE l.vendor_id = ? AND LOWER(b.payment_status) = 'paid'", [$vendorId]);
    $months = dbQuery("SELECT DATE_FORMAT(b.created_at, '%Y-%m') AS month, COUNT(*) AS bookings, SUM(b.total_price) AS gross, SUM(COALESCE(NULLIF(b.commission_paid, 0), b.commission_amount)) AS commission FROM bookings b INNER JOIN listings l ON l.id = b.listing_id WHERE l.vendor_id = ? AND LOWER(b.payment_status) = 'paid' GROUP BY 1 ORDER BY 1 DESC LIMIT 12", [$vendorId]);
    $best = dbQuery("SELECT l.title, SUM(b.quantity) AS sold, SUM(b.total_price) AS gross FROM bookings b INNER JOIN listings l ON l.id = b.listing_id WHERE l.vendor_id = ? AND LOWER(b.payment_status) = 'paid' GROUP BY l.id, l.title ORDER BY gross DESC LIMIT 5", [$vendorId]);
    $ledger = uthenga_table_exists('uthenga_vendor_payable_ledger') ? dbQuery('SELECT * FROM uthenga_vendor_payable_ledger WHERE vendor_id = ? ORDER BY created_at DESC LIMIT 50', [$vendorId]) : [];
    $destination = dbQueryOne('SELECT * FROM uthenga_vendor_payment_profiles WHERE vendor_id = ?', [$vendorId]);
?>
<dl class="vw-figures">
  <div><dt>Customers have paid</dt><dd><?= formatMWK((float) $all['gross']) ?></dd><p>All paid bookings</p></div>
  <div><dt>Uthenga commission</dt><dd><?= formatMWK((float) $all['commission']) ?></dd><p>Taken from those bookings</p></div>
  <div><dt>Owed to you</dt><dd><?= formatMWK($payable['unpaid']) ?></dd><p>Verified payments not yet paid out</p></div>
  <div><dt>Paid out to you</dt><dd><?= formatMWK($payable['paid']) ?></dd><p><?= $destination ? ($destination['verification_status'] === 'VERIFIED' ? 'Payout details checked' : 'Payout details being checked') : '<a href="' . BASE_URL . 'vendor/payment-settings.php">Add payout details</a>' ?></p></div>
</dl>
<div class="vw-split vw-split--even">
  <section><h2>Sales, last 30 days</h2><?= vendor_sales_chart(vendor_daily_sales($vendorId)) ?></section>
  <section><h2>Best sellers</h2><?php if (!$best): ?><p class="cx-none">Nothing sold yet.</p><?php else: ?><table class="ws-table"><thead><tr><th>Listing</th><th class="num">Sold</th><th class="num">Sales</th></tr></thead><tbody><?php foreach ($best as $r): ?><tr><td><?= e($r['title']) ?></td><td class="num"><?= number_format((int) $r['sold']) ?></td><td class="num"><?= formatMWK((float) $r['gross']) ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></section>
</div>
<?php if ($months): ?><h2>By month</h2><div class="ws-scroll"><table class="ws-table"><thead><tr><th>Month</th><th class="num">Bookings</th><th class="num">Customers paid</th><th class="num">Commission</th><th class="num">Yours</th></tr></thead><tbody><?php foreach ($months as $m): ?><tr><td><?= date('F Y', strtotime($m['month'] . '-01')) ?></td><td class="num"><?= (int) $m['bookings'] ?></td><td class="num"><?= formatMWK((float) $m['gross']) ?></td><td class="num"><?= formatMWK((float) $m['commission']) ?></td><td class="num"><?= formatMWK((float) $m['gross'] - (float) $m['commission']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<div class="cx-head"><h2>Payments owed and paid</h2><a href="<?= BASE_URL ?>vendor/finance/withdrawals.php">Withdrawals</a></div>
<?php if (!$ledger): ?><p class="cx-none">Each verified customer payment adds a line here, with what is yours after commission.</p><?php else: ?><div class="ws-scroll"><table class="ws-table"><thead><tr><th>Date</th><th>Payment</th><th class="num">Customer paid</th><th class="num">Commission</th><th class="num">Yours</th><th>Status</th></tr></thead><tbody><?php foreach ($ledger as $r): ?><tr><td><?= e(uthenga_local_time($r['created_at'], 'j M Y')) ?></td><td><?= e($r['intent_ref']) ?></td><td class="num"><?= formatMWK((float) $r['gross_amount']) ?></td><td class="num"><?= formatMWK((float) $r['commission_fee']) ?></td><td class="num"><?= formatMWK((float) $r['net_payable']) ?></td><td><span class="tag tag-<?= $r['payout_status'] === 'PENDING' ? 'unpaid' : 'upcoming' ?>"><?= $r['payout_status'] === 'PENDING' ? 'Owed' : 'Paid out' ?></span></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>

<?php else:
    $rows = dbQuery('SELECT r.*, l.title FROM reviews r INNER JOIN listings l ON l.id = r.listing_id WHERE l.vendor_id = ? ORDER BY r.review_date DESC, r.created_at DESC LIMIT 200', [$vendorId]);
    $spread = array_count_values(array_map(static fn(array $r): int => (int) $r['rating'], $rows)) + array_fill(1, 5, 0);
?>
<?php if (!$rows): ?><p class="cx-none">No reviews yet. Customers can write one after a paid booking.</p><?php else: ?>
<div class="vw-rating"><p><b><?= number_format(array_sum(array_column($rows, 'rating')) / count($rows), 1) ?></b> out of 5, from <?= count($rows) ?> <?= count($rows) === 1 ? 'review' : 'reviews' ?></p>
  <ol><?php for ($s = 5; $s >= 1; $s--): ?><li><span><?= $s ?></span><i><b style="width:<?= round($spread[$s] / count($rows) * 100) ?>%"></b></i><span><?= $spread[$s] ?></span></li><?php endfor; ?></ol></div>
<ul class="vw-reviews"><?php foreach ($rows as $r): ?><li><p><strong><?= (int) $r['rating'] ?> out of 5</strong> for <?= e($r['title']) ?></p><blockquote><?= nl2br(e($r['comment'])) ?></blockquote><p class="cx-none"><?= e($r['user_name']) ?>, <?= date('j M Y', strtotime((string) ($r['review_date'] ?: $r['created_at']))) ?></p></li><?php endforeach; ?></ul>
<?php endif; endif;
renderDashboardChromeEnd();
