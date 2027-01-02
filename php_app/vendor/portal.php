<?php
/** Vendor home. Figures, bookings, customers, listings, money and reviews. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
requireWaitingVendor();
require_once __DIR__ . '/../includes/dashboard_shell.php';
require_once __DIR__ . '/../includes/vendor_homes.php';

$vendorId = (string) $_SESSION['user_id'];
$self = BASE_URL . 'vendor/portal.php';
// Names used by older links.
$tab = ['revenue' => 'money', 'analytics' => 'money', 'activity' => 'overview', 'messages' => 'overview'][$_GET['tab'] ?? ''] ?? (string) ($_GET['tab'] ?? 'overview');
if ($tab === 'settings') redirect(BASE_URL . 'profile.php');
if ($tab === 'listings') redirect(BASE_URL . 'vendor/tickets.php');
$kind = dashboard_vendor_kind($vendorId, (string) $_SESSION['user_role']);
$words = dashboard_vendor_words($kind);
$titles = ['overview' => $words[0], 'bookings' => $words[4], 'customers' => $words[5], 'money' => 'Money', 'reviews' => 'Reviews'];
if (!isset($titles[$tab])) $tab = 'overview';
$waiting = vendorStanding($vendorId) === 'waiting';
// A lodge has its own pages for these, which also show guests who rang or walked in.
if (!$waiting && $kind === 'accommodation' && $_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['export']) && !isset($_GET['id']) && in_array($tab, ['bookings', 'customers'], true)) redirect(BASE_URL . 'vendor/stays.php?' . http_build_query(['go' => $tab === 'bookings' ? 'bookings' : 'guests'] + array_filter(['q' => (string) ($_GET['q'] ?? '')])));
if (!$waiting && $kind === 'accommodation' && $tab === 'bookings' && $_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['export']) && $ticket = trim((string) ($_GET['id'] ?? ''))) {
    // Older links carry the number on the customer's ticket.
    if ($found = dbQueryOne('SELECT r.id FROM tie_accommodation_reservations r INNER JOIN tie_accommodation_properties p ON p.id = r.property_id WHERE r.booking_id = ? AND p.vendor_id = ?', [$ticket, $vendorId])) redirect(BASE_URL . 'vendor/stays.php?go=booking&id=' . rawurlencode($found['id']));
}
if (!$waiting && $kind === 'tour' && $_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['export']) && in_array($tab, ['bookings', 'customers'], true)) redirect(BASE_URL . 'vendor/tours.php?' . http_build_query(['go' => 'people'] + array_filter(['q' => (string) ($_GET['q'] ?? $_GET['id'] ?? '')])));
if (!$waiting && $kind === 'event' && $_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['export']) && in_array($tab, ['bookings', 'customers'], true)) redirect(BASE_URL . 'vendor/events.php?' . http_build_query(['go' => 'people'] + array_filter(['q' => (string) ($_GET['q'] ?? $_GET['id'] ?? '')])));
if (!$waiting && $kind === 'transport' && $_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['export']) && in_array($tab, ['bookings', 'customers'], true)) redirect(BASE_URL . (isset(dashboard_vendor_services($vendorId, (string) $_SESSION['user_role'])['mine']['bus']) ? 'vendor/trips.php?' . http_build_query(['go' => 'passengers'] + array_filter(['q' => (string) ($_GET['q'] ?? $_GET['id'] ?? '')])) : 'vendor/taxi.php'));
if ($waiting) $tab = 'overview'; // there is nothing sold yet to look at

$text = static fn(string $key): string => trim((string) ($_GET[$key] ?? ''));
$filters = ['q' => $text('q'), 'kind' => $text('kind'), 'state' => $text('state'), 'id' => $text('id')];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['read_news'])) {
    if (validateCsrf()) dbExecute('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0', [$vendorId]);
    redirect($self);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$waiting) {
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
    fputcsv($out, ['Booking', 'Booked on', 'For', 'Type', 'Date', 'Customer', 'Email', 'Phone', 'Quantity', 'Total (MWK)', 'Fee and tax (MWK)', 'Status'], ',', '"', '');
    // A cell that starts like a formula would run when the file is opened in Excel.
    $safe = static fn($v): string => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;
    foreach (vendor_bookings($vendorId, $filters, 5000) as $b) {
        fputcsv($out, array_map($safe, [$b['id'], $b['created_at'], $b['title'], UTHENGA_KIND_LABELS[$b['kind']] ?? $b['kind'], $b['from'] ?? '', $b['customer'], $b['email'], $b['phone'], $b['people'], number_format($b['amount'], 2, '.', ''), number_format($b['commission'], 2, '.', ''), $b['status']]), ',', '"', '');
    }
    exit;
}

$actions = $tab === 'bookings' ? '<a class="btn btn-secondary btn-sm" href="' . e($self . '?' . http_build_query(array_filter($filters) + ['tab' => 'bookings', 'export' => 1])) . '">Download as CSV</a>' : '';
renderDashboardChromeStart(['title' => $titles[$tab], 'active' => 'vendor/portal.php' . ($tab === 'overview' ? '' : '?tab=' . $tab), 'actions' => $actions] + (in_array($kind, ['accommodation', 'transport', 'event', 'tour'], true) ? ['pageStyles' => ['assets/css/stays.css?v=' . uthenga_asset_version('assets/css/stays.css'), 'assets/css/trips.css?v=' . uthenga_asset_version('assets/css/trips.css'), 'assets/css/events-desk.css?v=' . uthenga_asset_version('assets/css/events-desk.css')], 'scripts' => ['assets/js/stays.js']] : []));
require_once __DIR__ . '/../includes/pictures.php';
if (ut_pictures_ready() && ($held = dbCount("SELECT COUNT(DISTINCT grp) FROM uthenga_pictures WHERE BINARY owner_id = ? AND state = 'held'", [$vendorId])) > 0) echo '<div class="alert alert-info">' . ($held === 1 ? 'One of your pictures is' : $held . ' of your pictures are') . ' being checked. You can see ' . ($held === 1 ? 'it' : 'them') . ' now, and customers will once our office has looked.</div>';
if ($notice = $_SESSION['vendor_notice'] ?? null) { unset($_SESSION['vendor_notice']); echo '<div class="alert alert-' . ($notice[0] === 'good' ? 'success' : 'error') . '" role="status">' . e($notice[1]) . '</div>'; }

$tag = static fn(array $b): string => '<span class="tag tag-' . e($b['state']) . '">' . e($b['status']) . '</span>';

if ($tab === 'overview'):
    vendor_news($vendorId);
    if (!vendor_start_here($vendorId, $kind)) ('vendor_home_' . $kind)($vendorId);
?>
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
      <dt>Uthenga fee and tax</dt><dd><?= formatMWK($b['commission']) ?></dd>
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

<?php elseif ($tab === 'money'):
    require_once __DIR__ . '/../includes/poster_orders.php';
    $payable = uthenga_vendor_payable_summary($vendorId);
    $made = (float) (dbQueryOne("SELECT COALESCE(SUM(amount), 0) AS v FROM uthenga_poster_orders WHERE vendor_id = ? AND status = 'charged'", [$vendorId])['v'] ?? 0);
    uthenga_sync_charges($vendorId);
    $charges = uthenga_charge_totals($vendorId);
    $boosted = uthenga_boost_owed($vendorId);
    $lines = dbQuery('SELECT c.*, l.title FROM uthenga_ticket_charges c LEFT JOIN listings l ON l.id = c.listing_id WHERE c.vendor_id = ? AND c.voided_at IS NULL ORDER BY c.sold_at DESC LIMIT 50', [$vendorId]);
    $all = dbQueryOne("SELECT COALESCE(SUM(b.total_price), 0) AS gross, COALESCE(SUM(COALESCE(NULLIF(b.commission_paid, 0), b.commission_amount)), 0) AS commission FROM bookings b INNER JOIN listings l ON l.id = b.listing_id WHERE l.vendor_id = ? AND LOWER(b.payment_status) = 'paid'", [$vendorId]);
    $months = dbQuery("SELECT DATE_FORMAT(b.created_at, '%Y-%m') AS month, COUNT(*) AS bookings, SUM(b.total_price) AS gross, SUM(COALESCE(NULLIF(b.commission_paid, 0), b.commission_amount)) AS commission FROM bookings b INNER JOIN listings l ON l.id = b.listing_id WHERE l.vendor_id = ? AND LOWER(b.payment_status) = 'paid' GROUP BY 1 ORDER BY 1 DESC LIMIT 12", [$vendorId]);
    $best = dbQuery("SELECT l.title, SUM(b.quantity) AS sold, SUM(b.total_price) AS gross FROM bookings b INNER JOIN listings l ON l.id = b.listing_id WHERE l.vendor_id = ? AND LOWER(b.payment_status) = 'paid' GROUP BY l.id, l.title ORDER BY gross DESC LIMIT 5", [$vendorId]);
    $ledger = uthenga_table_exists('uthenga_vendor_payable_ledger') ? dbQuery('SELECT * FROM uthenga_vendor_payable_ledger WHERE vendor_id = ? ORDER BY created_at DESC LIMIT 50', [$vendorId]) : [];
    $destination = dbQueryOne('SELECT * FROM uthenga_vendor_payment_profiles WHERE vendor_id = ?', [$vendorId]);
?>
<dl class="vw-figures">
  <div><dt>Customers have paid</dt><dd><?= formatMWK((float) $all['gross']) ?></dd><p>All paid bookings</p></div>
  <div><dt>Fees and tax taken</dt><dd><?= formatMWK((float) $all['commission']) ?></dd><p>At the rate in force when each was booked</p></div>
  <div><dt><?= ($balance = uthenga_balance_words((float) $payable['unpaid']))[0] ?></dt><dd><?= $balance[1] ?></dd><p><?= $payable['unpaid'] < 0 ? 'Charges and refunds are more than your unpaid sales. It comes off your next payout. To pay now, ring us on ' . SUPPORT_CONTACT['phone'] . '.' : 'Verified payments not yet paid out' ?></p></div>
  <div><dt>Paid out to you</dt><dd><?= formatMWK($payable['paid']) ?></dd><p><?= $destination ? ($destination['verification_status'] === 'VERIFIED' ? 'Your account is checked' : 'Your account is being checked') : '<a href="' . BASE_URL . 'vendor/payment-settings.php">Choose an account</a>' ?></p></div>
</dl>
<h2>Charges on each sale</h2>
<p>For every ticket or booking sold we take 2% as our fee and 1% tax. Boosted posters<?= uthenga_poster_price() > 0 || $made > 0 ? ' and posters you make here' : '' ?> are taken from your payout too.</p>
<?php if (!$lines): ?><p class="cx-none">No paid sales under these terms yet.</p><?php else: ?>
<div class="ws-scroll"><table class="ws-table"><thead><tr><th>Sold</th><th>For</th><th class="num">Tickets</th><th class="num">Customer paid</th><th class="num">Fee 2%</th><th class="num">Tax 1%</th><th class="num">Yours</th></tr></thead><tbody>
<?php foreach ($lines as $c): ?><tr><td><?= date('j M Y', strtotime($c['sold_at'])) ?></td><td><?= e((string) $c['title']) ?></td><td class="num"><?= (int) $c['tickets'] ?></td><td class="num"><?= formatMWK((float) $c['gross_amount']) ?></td><td class="num"><?= formatMWK((float) $c['fee_amount']) ?></td><td class="num"><?= formatMWK((float) $c['tax_amount']) ?></td><td class="num"><?= formatMWK((float) $c['net_amount']) ?></td></tr><?php endforeach; ?>
</tbody><tfoot><tr><td colspan="2">All sales</td><td class="num"><?= number_format($charges['tickets']) ?></td><td class="num"><?= formatMWK($charges['gross']) ?></td><td class="num"><?= formatMWK($charges['fee']) ?></td><td class="num"><?= formatMWK($charges['tax']) ?></td><td class="num"><?= formatMWK($charges['net']) ?></td></tr></tfoot></table></div><?php endif; ?>
<?php if ($boosted + $made > 0): ?><p>You have had <?= implode(' and ', array_filter([$boosted > 0 ? '<strong>' . formatMWK($boosted) . '</strong> of poster boosts' : '', $made > 0 ? '<strong>' . formatMWK($made) . '</strong> of posters made here' : ''])) ?>. That is already in what we owe you, or what you owe us.</p><?php endif; ?>
<div class="vw-split vw-split--even">
  <section><h2>Sales, last 30 days</h2><?= vendor_sales_chart(vendor_daily_sales($vendorId)) ?></section>
  <section><h2>Best sellers</h2><?php if (!$best): ?><p class="cx-none">Nothing sold yet.</p><?php else: ?><table class="ws-table"><thead><tr><th>Listing</th><th class="num">Sold</th><th class="num">Sales</th></tr></thead><tbody><?php foreach ($best as $r): ?><tr><td><?= e($r['title']) ?></td><td class="num"><?= number_format((int) $r['sold']) ?></td><td class="num"><?= formatMWK((float) $r['gross']) ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></section>
</div>
<?php if ($months): ?><h2>By month</h2><div class="ws-scroll"><table class="ws-table"><thead><tr><th>Month</th><th class="num">Bookings</th><th class="num">Customers paid</th><th class="num">Fee and tax</th><th class="num">Yours</th></tr></thead><tbody><?php foreach ($months as $m): ?><tr><td><?= date('F Y', strtotime($m['month'] . '-01')) ?></td><td class="num"><?= (int) $m['bookings'] ?></td><td class="num"><?= formatMWK((float) $m['gross']) ?></td><td class="num"><?= formatMWK((float) $m['commission']) ?></td><td class="num"><?= formatMWK((float) $m['gross'] - (float) $m['commission']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<?php require_once __DIR__ . '/../includes/payouts.php'; $asked = payout_asked($vendorId); $payouts = dbQuery("SELECT amount, payout_method, transaction_reference, processed_at FROM vendor_payouts WHERE vendor_id = ? AND status = 'processed' ORDER BY id DESC LIMIT 30", [$vendorId]); ?>
<h2 id="payouts">Money sent to you</h2>
<?php if ($asked !== ''): ?><p>You asked for your money on <?= e(uthenga_local_time($asked, 'j M Y')) ?>. We will tell you when it is sent.</p>
<?php else: require_once __DIR__ . '/../includes/payout_accounts.php'; $ready = array_values(array_filter(payout_accounts($vendorId), static fn(array $a): bool => $a['state'] === 'VERIFIED')); ?>
<?php if ((float) $payable['unpaid'] > 0 && $ready): ?><form method="post" action="<?= BASE_URL ?>vendor/finance/withdrawals.php" class="ws-form" style="margin-bottom:1.5rem"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><div><label class="form-label" for="wd-to">Send it to</label><select class="form-control" id="wd-to" name="account"><?php foreach ($ready as $a): ?><option value="<?= (int) $a['id'] ?>"><?= e(payout_account_name($a) . ', ' . payout_account_end($a)) ?></option><?php endforeach; ?></select><small><a href="<?= BASE_URL ?>vendor/payment-settings.php">Add or change accounts</a></small></div><button class="btn btn-primary">Ask for <?= formatMWK((float) $payable['unpaid']) ?></button></form>
<?php elseif ((float) $payable['unpaid'] > 0): ?><p><?= $destination ? 'We are checking your withdrawal account. You can ask for your money as soon as that is done.' : '<a class="btn btn-primary" href="' . BASE_URL . 'vendor/payment-settings.php">Choose where your money goes</a>' ?></p><?php endif; ?><?php endif; ?>
<?php if (!$payouts): ?><p class="cx-none">Nothing has been sent yet. What we owe you goes to Airtel Money, TNM Mpamba or your bank, whichever you choose under <a href="<?= BASE_URL ?>vendor/payment-settings.php">Withdrawal accounts</a>.</p><?php else: ?><div class="ws-scroll"><table class="ws-table"><thead><tr><th>Sent</th><th class="num">Amount</th><th>To</th><th>Payment number</th></tr></thead><tbody><?php foreach ($payouts as $p): ?><tr><td><?= e(uthenga_local_time((string) $p['processed_at'], 'j M Y')) ?></td><td class="num"><?= formatMWK((float) $p['amount']) ?></td><td><?= e((string) $p['payout_method']) ?></td><td><?= e((string) $p['transaction_reference']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<h2>Payments owed and paid</h2>
<?php if (!$ledger): ?><p class="cx-none">Each verified customer payment adds a line here, with what is yours after the fee and tax.</p><?php else: ?><div class="ws-scroll"><table class="ws-table"><thead><tr><th>Date</th><th>Payment</th><th class="num">Customer paid</th><th class="num">Fee and tax</th><th class="num">Yours</th><th>Status</th></tr></thead><tbody><?php foreach ($ledger as $r): ?><tr><td><?= e(uthenga_local_time($r['created_at'], 'j M Y')) ?></td><td><?= e(uthenga_ledger_words($r)) ?></td><td class="num"><?= formatMWK((float) $r['gross_amount']) ?></td><td class="num"><?= formatMWK((float) $r['commission_fee']) ?></td><td class="num"><?= formatMWK((float) $r['net_payable']) ?></td><td><span class="tag tag-<?= $r['payout_status'] === 'PENDING' ? 'unpaid' : 'upcoming' ?>"><?= $r['payout_status'] === 'PENDING' ? 'Owed' : 'Paid out' ?></span></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>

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
