<?php
/** Every booking made on Uthenga: find one, cancel it, and write down money given back. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/includes/bookings_read.php';
requireAdminPermission('bookings.view');
$pageTitle = 'Bookings'; $activeNav = 'admin-bookings';
$me = (string) $_SESSION['user_id']; $id = trim((string) ($_GET['id'] ?? '')); $error = '';
// Who may cancel: whoever looks after that kind of business, or refunds.
$mayCancel = static fn(array $b): bool => adminHasPermission('refunds.manage') || adminHasPermission(['event' => 'events.manage', 'tour' => 'events.manage', 'accommodation' => 'stays.manage', 'transport' => 'transport.manage'][$b['listing_type']] ?? 'refunds.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $id !== '') {
    $do = (string) ($_POST['do'] ?? ''); $note = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 400);
    try {
        if (!validateCsrf()) throw new RuntimeException('Your session has expired. Please try again.');
        if ($do === 'cancel') {
            $row = dbQueryOne('SELECT listing_type FROM bookings WHERE id = ?', [$id]) ?: throw new RuntimeException('That booking does not exist.');
            if (!$mayCancel($row)) adminDenyPermission('refunds.manage');
            $said = giveback_cancel($id, $note, $me);
        } elseif ($do === 'back') {
            requireAdminPermission('refunds.manage');
            $typed = trim((string) ($_POST['amount'] ?? ''));
            $said = giveback_record($id, $typed === '' || $typed === '0' ? 0.0 : stay_money($typed, 'how much you sent back'), !empty($_POST['rest']), $note, $me);
        } else throw new RuntimeException('Nothing was changed.');
        $_SESSION['admin_notice'] = $said; redirect(BASE_URL . 'admin/bookings.php?id=' . rawurlencode($id));
    } catch (RuntimeException $problem) { $error = $problem->getMessage(); }
}

$show = in_array($_GET['show'] ?? '', ['back', 'unpaid', 'paid', 'cancelled'], true) ? $_GET['show'] : ''; if (($_GET['payment'] ?? '') === 'paid') $show = 'paid';
$kind = isset(OFFICE_KINDS[$_GET['type'] ?? '']) ? $_GET['type'] : ''; $find = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
$where = ['1 = 1']; $args = [];
if ($show === 'unpaid') $where[] = "LOWER(b.payment_status) = 'pending' AND LOWER(b.booking_status) <> 'cancelled' AND COALESCE(b.payment_gateway, '') NOT IN ('desk', 'Complimentary')";
if ($show === 'paid') $where[] = "LOWER(b.payment_status) = 'paid' AND LOWER(b.booking_status) <> 'cancelled'";
if ($show === 'cancelled') $where[] = "LOWER(b.booking_status) = 'cancelled'";
if ($kind !== '') { $where[] = 'b.listing_type = ?'; $args[] = $kind; }
if ($find !== '') {
    $like = '%' . addcslashes($find, '%_\\') . '%'; $phone = preg_match('/^[\d\s+]{6,}$/', $find) ? '%' . substr(preg_replace('/\D/', '', $find), -8) . '%' : $like;
    $where[] = "(b.id LIKE ? OR b.listing_title LIKE ? OR b.customer_name LIKE ? OR b.customer_email LIKE ? OR u.phone LIKE ? OR EXISTS (SELECT 1 FROM event_tickets t WHERE t.booking_id = b.id AND (t.id LIKE ? OR t.holder_name LIKE ? OR REPLACE(t.holder_phone, ' ', '') LIKE ?)) OR EXISTS (SELECT 1 FROM tie_bus_tickets s WHERE s.booking_id = b.id AND (s.id LIKE ? OR s.passenger_name LIKE ? OR REPLACE(s.passenger_phone, ' ', '') LIKE ?)))";
    array_push($args, $like, $like, $like, $like, $phone, $like, $like, $phone, $like, $like, $phone);
}
$from = ' FROM bookings b LEFT JOIN users u ON u.id = b.customer_id WHERE ' . implode(' AND ', $where); $waiting = giveback_waiting();
if ($show === 'back') { $ids = array_column($waiting, 'id'); $from .= $ids ? ' AND b.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')' : ' AND 1 = 0'; array_push($args, ...$ids); }

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="bookings_' . uthenga_malawi('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF"); fputcsv($out, ['Number', 'Customer', 'Email', 'Phone', 'For', 'Kind', 'Day', 'Places', 'Price (MK)', 'Money', 'Booking', 'Made on'], ',', '"', '');
    // A cell that starts like a sum is run by Excel, so it is made plain text.
    $safe = static fn($v): string => preg_match('/^[=+\-@\t]/', (string) $v) ? "'" . $v : (string) $v;
    foreach (office_bookings(dbQuery('SELECT b.*, u.phone' . $from . ' ORDER BY b.created_at DESC LIMIT 20000', $args)) as $b) fputcsv($out, array_map($safe, [$b['id'], $b['customer_name'], $b['customer_email'], $b['phone'], $b['listing_title'], OFFICE_KINDS[$b['listing_type']] ?? '', $b['day'], $b['quantity'], round((float) $b['total_price']), $b['money'], $b['state'], uthenga_local_time((string) $b['booked_at'], 'Y-m-d H:i')]), ',', '"', '');
    exit;
}
$notice = $_SESSION['admin_notice'] ?? ''; unset($_SESSION['admin_notice']);
$one = $id !== '' ? dbQueryOne('SELECT b.*, u.phone, l.vendor_id, l.vendor_name FROM bookings b LEFT JOIN users u ON u.id = b.customer_id LEFT JOIN listings l ON l.id = b.listing_id WHERE b.id = ?', [$id]) : null;
if ($id !== '' && !$one) http_response_code(404);
require __DIR__ . '/includes/admin_header.php';
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
$link = static fn(array $change): string => BASE_URL . 'admin/bookings.php?' . http_build_query(array_filter(array_merge(['show' => $show, 'type' => $kind, 'q' => $find], $change), static fn($v): bool => $v !== '' && $v !== null));
if ($notice !== '') echo '<div class="alert alert-info" role="status">' . e($notice) . '</div>';
if ($error !== '') echo '<div class="alert alert-error" role="alert">' . e($error) . '</div>';

if ($id !== ''): if (!$one): ?><p>That booking does not exist. <a href="<?= BASE_URL ?>admin/bookings.php">See all bookings</a></p><?php else:
    $b = office_bookings([$one])[0]; $x = giveback_details($b); $tickets = office_tickets($b); $off = strtolower((string) $b['booking_status']) === 'cancelled'; $mine = (string) $b['customer_id'] === (string) $b['vendor_id']; $phone = (string) ($mine ? ($tickets[0][1] ?? '') : $b['phone']); $email = $mine ? '' : (string) $b['customer_email']; ?>
  <p><a href="<?= e($link([])) ?>">All bookings</a></p>
  <section class="ob-head"><h2><?= e((string) $b['customer_name']) ?></h2><p><?= e((string) ($b['listing_title'] ?: 'No longer listed')) ?><?= $b['day'] !== '' ? ', ' . e($b['day']) : '' ?></p><p><span class="tag tag-<?= $off ? 'closed' : 'upcoming' ?>"><?= e($b['state']) ?></span> <span class="tag tag-<?= $b['key'] ?>"><?= e($b['money']) ?></span></p></section>
  <dl class="ob-facts">
    <div><dt>Price</dt><dd><?= formatMWK(giveback_paid($b)) ?> for <?= (int) $b['quantity'] ?></dd></div>
    <?php if ($b['sent'] > 0): ?><div><dt>Given back</dt><dd><?= formatMWK($b['sent']) ?></dd></div><?php endif; ?>
    <?php if (!empty($x['kept_back'])): ?><div><dt>Not given back</dt><dd><?= formatMWK((float) $x['kept_back']) ?>. <?= e((string) ($x['kept_why'] ?? '')) ?></dd></div><?php endif; ?>
    <?php if ($phone !== ''): ?><div><dt>Phone</dt><dd><a href="tel:<?= e(preg_replace('/[^\d+]/', '', $phone)) ?>"><?= e($phone) ?></a></dd></div><?php endif; ?>
    <?php if ($email !== ''): ?><div><dt>Email</dt><dd><a href="mailto:<?= e($email) ?>"><?= e($email) ?></a></dd></div><?php endif; ?>
    <div><dt>Business</dt><dd><?= e((string) ($b['vendor_name'] ?: 'Uthenga')) ?><?= $b['by_hand'] ? ', who took this booking themselves' : '' ?></dd></div>
    <div><dt>Made on</dt><dd><?= e(office_when($b['booked_at'])) ?></dd></div><div><dt>Number</dt><dd><?= e((string) $b['id']) ?></dd></div>
  </dl>
  <?php if ($tickets): ?><section><h2><?= ['transport' => 'Seats', 'accommodation' => 'Room'][$b['listing_type']] ?? 'Tickets' ?></h2><div class="ws-scroll"><table class="ws-table"><thead><tr><th>Who</th><th>Phone</th><th>Now</th><th>Number</th></tr></thead><tbody><?php foreach ($tickets as [$who, $tel, $now, $no]): ?><tr><td><?= e($who) ?></td><td><?= e($tel) ?></td><td><?= e($now) ?></td><td><?= e($no) ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
  <?php if ($b['ride'] && !$off && adminHasPermission('transport.view')): ?><p><a class="btn btn-primary" href="<?= BASE_URL ?>admin/rides.php">Answer it under Drivers and cars</a></p><?php endif; ?>
  <?php if ($b['due'] > 0): ?><section class="ob-do"><h2><?= formatMWK($b['due']) ?> is due back</h2>
    <?php if (adminHasPermission('refunds.manage')): ?><p>Send the money first, to the phone or account they paid from. Then write it down here. Uthenga does not send it for you.</p>
    <form method="post"><?= $csrf ?><input type="hidden" name="do" value="back"><label>You sent back (MK)<input class="form-control" name="amount" inputmode="decimal" value="<?= e((string) ($_POST['amount'] ?? number_format($b['due'], fmod($b['due'], 1) > 0 ? 2 : 0))) ?>"></label><label>Note to the customer, if you like<input class="form-control" name="note" maxlength="400" value="<?= e((string) ($_POST['note'] ?? '')) ?>"></label><label class="adm-check"><input type="checkbox" name="rest" value="1"<?= !empty($_POST['rest']) ? ' checked' : '' ?>> That is all they get. I wrote why in the note.</label><button class="btn btn-primary">I have sent it</button></form>
    <?php else: ?><p>A super admin, or someone who looks after refunds, sends it and writes it down here.</p><?php endif; ?></section><?php endif; ?>
  <?php if (!$off && !$b['ride'] && $mayCancel($b)): ?><details class="ob-do"<?= ($_POST['do'] ?? '') === 'cancel' ? ' open' : '' ?>><summary>Cancel this booking</summary><p><?= $b['by_hand'] ? 'The places go back on sale and the tickets stop working. The business took this booking, so any money is between them and the customer.' : 'The places go back on sale, the tickets stop working, and the customer and the business are told. Tickets already used are left as they are.' . (strtolower((string) $b['payment_status']) === 'paid' ? ' What they paid becomes due back to them.' : '') ?></p>
    <form method="post" data-sure="Cancel this booking? It cannot be undone."><?= $csrf ?><input type="hidden" name="do" value="cancel"><label>Why?<input class="form-control" name="note" maxlength="400" required minlength="5" value="<?= ($_POST['do'] ?? '') === 'cancel' ? e((string) ($_POST['note'] ?? '')) : '' ?>"></label><button class="btn btn-danger">Cancel the booking</button></form></details><?php endif; ?>
<?php endif; else:
    $total = dbCount('SELECT COUNT(*)' . $from, $args); $pages = max(1, (int) ceil($total / 25)); $page = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
    $rows = office_bookings(dbQuery('SELECT b.*, u.phone' . $from . ' ORDER BY ' . ($show === 'back' ? 'COALESCE(b.cancelled_at, b.updated_at)' : 'b.created_at DESC') . ' LIMIT 25 OFFSET ' . (($page - 1) * 25), $args)); ?>
  <nav class="adm-tabs" aria-label="Which bookings"><?php foreach (['' => 'All', 'back' => 'Money to give back', 'paid' => 'Paid', 'unpaid' => 'Not paid yet', 'cancelled' => 'Cancelled'] as $k => $say): ?><a href="<?= e($link(['show' => $k])) ?>"<?= $show === $k ? ' aria-current="page"' : '' ?>><?= $say ?><?= $k === 'back' && $waiting ? ' (' . count($waiting) . ')' : '' ?></a><?php endforeach; ?></nav>
  <form method="get" class="adm-find ob-find"><?php if ($show !== ''): ?><input type="hidden" name="show" value="<?= e($show) ?>"><?php endif; ?><label class="sr-only" for="q">Search</label><input id="q" type="search" name="q" class="form-control" placeholder="Name, phone, number or event" value="<?= e($find) ?>"><label class="sr-only" for="type">Kind</label><select id="type" name="type" class="form-control" onchange="this.form.submit()"><option value="">Every kind</option><?php foreach (OFFICE_KINDS as $k => $say): ?><option value="<?= $k ?>"<?= $kind === $k ? ' selected' : '' ?>><?= $say ?></option><?php endforeach; ?></select><button class="btn btn-secondary">Search</button></form>
  <?php if (!$rows): ?><p class="cx-none"><?= $show === 'back' ? 'Nobody is waiting for money.' : 'No booking matches.' ?><?php if ($find . $kind !== ''): ?> <a href="<?= e($link(['q' => '', 'type' => ''])) ?>">Clear the search</a><?php endif; ?></p><?php else: ?>
  <div class="ws-scroll"><table class="ws-table ob-list"><thead><tr><th>Customer</th><th>For</th><th class="num">Price</th><th>Money</th><th>Booking</th></tr></thead><tbody><?php foreach ($rows as $b): ?>
    <tr><td><a href="<?= BASE_URL ?>admin/bookings.php?id=<?= rawurlencode((string) $b['id']) ?>"><?= e((string) $b['customer_name']) ?></a><small><?= e(uthenga_local_time((string) $b['booked_at'], 'j M, H:i')) ?></small></td><td><?= e((string) ($b['listing_title'] ?: 'No longer listed')) ?><small><?= e(implode(', ', array_filter([OFFICE_KINDS[$b['listing_type']] ?? '', $b['day']]))) ?></small></td><td class="num"><?= formatMWK((float) $b['total_price']) ?><small>for <?= (int) $b['quantity'] ?></small></td><td><span class="tag tag-<?= $b['key'] ?>"><?= e($b['money']) ?></span></td><td><?= e($b['state']) ?></td></tr><?php endforeach; ?></tbody></table></div>
  <div class="ob-foot"><p><?= number_format($total) ?> booking<?= $total === 1 ? '' : 's' ?>. <a href="<?= e($link(['export' => 'csv'])) ?>">Download for Excel</a></p>
  <?php if ($pages > 1): ?><nav class="pagination" aria-label="Pages"><?php if ($page > 1): ?><a class="page-btn" href="<?= e($link(['page' => $page - 1])) ?>">Newer</a><?php endif; ?><span>Page <?= $page ?> of <?= $pages ?></span><?php if ($page < $pages): ?><a class="page-btn" href="<?= e($link(['page' => $page + 1])) ?>">Older</a><?php endif; ?></nav><?php endif; ?></div>
<?php endif; endif;
require __DIR__ . '/includes/admin_footer.php';
