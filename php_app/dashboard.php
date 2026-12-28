<?php
/** Customer home: what is next, what needs attention, and everything booked. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/auth_check.php';
requireCustomer();
require_once __DIR__ . '/includes/dashboard_shell.php';
require_once __DIR__ . '/includes/customer_trips.php';
require_once __DIR__ . '/includes/public_components.php';

$userId = (string) $_SESSION['user_id'];
// Older links used other names for the same places.
$tab = ['tickets' => 'overview', 'bookings' => 'overview', 'favorites' => 'saved', 'viewed' => 'saved', 'loyalty' => 'overview', 'messages' => 'support'][$_GET['tab'] ?? ''] ?? (string) ($_GET['tab'] ?? 'overview');
if ($tab === 'settings') redirect(BASE_URL . 'profile.php');
if ($tab === 'shop') redirect(BASE_URL . 'shop-orders.php');
if (!in_array($tab, ['overview', 'payments', 'saved', 'support'], true)) $tab = 'overview';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['read']) && validateCsrf()) {
    dbExecute('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0', [$userId]);
    redirect(BASE_URL . 'dashboard.php');
}

$firstName = explode(' ', trim((string) ($_SESSION['user_name'] ?? '')))[0];
$kindLabels = ['event' => 'Event', 'tour' => 'Tour', 'accommodation' => 'Stay', 'transport' => 'Bus', 'taxi' => 'Taxi'];

/** One booking in a list. */
function cx_trip(array $trip, array $kindLabels): void
{
    ?>
    <li class="cx-trip">
      <span class="cx-date"><?php if ($trip['from']): ?><b><?= date('j', strtotime($trip['from'])) ?></b><?= date('M', strtotime($trip['from'])) ?><?php else: ?><b>?</b>Date<?php endif; ?></span>
      <div class="cx-trip__what">
        <a href="<?= e($trip['url']) ?>"><?= e($trip['title']) ?></a>
        <p><?= e(implode(', ', array_filter([$kindLabels[$trip['kind']] ?? 'Booking', $trip['time'], $trip['place']]))) ?></p>
        <p><?= e($trip['quantity_label']) ?><?= $trip['option'] !== '' ? ', ' . e($trip['option']) : '' ?></p>
      </div>
      <div class="cx-trip__end">
        <span class="tag tag-<?= e($trip['state']) ?>"><?= e($trip['status']) ?></span>
        <strong><?= $trip['amount'] > 0 ? formatMWK($trip['amount']) : '' ?></strong>
        <?php if ($trip['pay_url'] !== ''): ?><a class="btn btn-primary btn-sm" href="<?= e($trip['pay_url']) ?>">Pay now</a><?php endif; ?>
        <?php if ($trip['state'] === 'past' && $trip['listing_id'] !== ''): ?><a href="<?= BASE_URL ?>event-details.php?id=<?= e($trip['listing_id']) ?>&amp;type=<?= e($trip['kind']) ?>#reviews">Write a review</a><?php endif; ?>
        <?php if ($trip['cancellable']): ?>
          <form data-api="cancel_booking" data-confirm="<?= e($trip['paid'] ? 'Cancel this booking? We will open a refund request for ' . formatMWK($trip['amount']) . '. Refunds are reviewed by our team.' : 'Cancel this booking? You have not paid for it.') ?>">
            <input type="hidden" name="booking_id" value="<?= e($trip['id']) ?>"><button class="ut-link" type="submit">Cancel booking</button>
          </form>
        <?php endif; ?>
      </div>
    </li>
    <?php
}

$titles = ['overview' => 'My tickets', 'payments' => 'Payments', 'saved' => 'Saved', 'support' => 'Help'];
$asBusiness = $tab === 'support' && in_array((string) ($_SESSION['user_role'] ?? ''), VENDOR_ROLES, true);
renderDashboardChromeStart(['title' => $asBusiness ? 'Ask the office' : $titles[$tab], 'active' => $asBusiness ? 'support.php' : 'dashboard.php' . ($tab === 'overview' ? '' : '?tab=' . $tab), 'scripts' => $tab === 'overview' ? ['assets/js/home.js'] : []]);

if ($tab === 'overview'):
    $trips = uthenga_customer_trips($userId);
    $upcoming = uthenga_trips_in_state($trips, 'upcoming');
    $next = $upcoming[0] ?? null;
    $groups = ['unpaid' => 'Waiting for payment', 'upcoming' => 'Coming up', 'past' => 'Been and done', 'closed' => 'Cancelled and unpaid'];
?>
<section class="cx-next">
  <div class="ut-wrap">
    <?php if ($next): ?>
      <h1><?= e($firstName) ?>, <?= $next['from'] === date('Y-m-d') ? 'today is the day' : 'your next trip is ' . e(lcfirst(uthenga_days_away($next['from'])) ?: 'booked') ?></h1>
      <div class="ut-ticket cx-pass">
        <?php if ($next['image'] !== ''): ?><img class="cx-pass__pic" src="<?= e($next['image']) ?>" alt=""><?php endif; ?>
        <div class="ut-ticket__fields">
          <p class="cx-pass__day"><?php if ($next['from']): ?><b><?= date('j', strtotime($next['from'])) ?></b><span><?= date('F', strtotime($next['from'])) ?></span><?php else: ?><span>Date to be confirmed</span><?php endif; ?></p>
          <div>
            <h2><?= e($next['title']) ?></h2>
            <p><?= e(uthenga_date_range($next['from'], $next['to'])) ?><?= $next['time'] !== '' ? '. ' . e($next['time']) : '' ?></p>
            <p><?= e($next['place']) ?></p>
            <p><?= e($next['quantity_label']) ?><?= $next['option'] !== '' ? ', ' . e($next['option']) : '' ?></p>
          </div>
        </div>
        <a class="ut-ticket__stub" href="<?= e($next['url']) ?>">Open ticket</a>
      </div>
    <?php else: ?>
      <h1><?= e($firstName) ?>, where to next?</h1>
      <?php ut_finder('bus', array_column(dbQuery("SELECT DISTINCT location FROM listings WHERE is_active = 1 AND location <> '' ORDER BY location LIMIT 60"), 'location')); ?>
    <?php endif; ?>
  </div>
</section>
<div class="ut-wrap cx-page">
  <?php if ($news = dbQuery('SELECT id, title, message FROM notifications WHERE user_id = ? AND is_read = 0 ORDER BY created_at DESC LIMIT 3', [$userId])): $unread = dbCount('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$userId]); ?>
    <section class="cx-news"><h2>News for you</h2><ul><?php foreach ($news as $n): ?><li><strong><?= e($n['title']) ?></strong><p><?= nl2br(e($n['message'])) ?></p></li><?php endforeach; ?></ul>
      <form method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><button class="ut-link" name="read" value="1"><?= $unread > 3 ? 'Mark all ' . $unread . ' as read' : 'I have read these' ?></button></form></section>
  <?php endif; ?>
  <?php $order = uthenga_table_exists('shop_orders') ? dbQueryOne("SELECT order_number, order_status, total_amount, payment_method, payment_status FROM shop_orders WHERE user_id = ? AND order_status NOT IN ('delivered', 'cancelled') ORDER BY id DESC LIMIT 1", [$userId]) : null; if ($order): ?>
    <section><h2>Your drinks</h2><p class="cx-drinks"><span>Order <?= e($order['order_number']) ?>: <strong><?= e(['pending' => 'we have it', 'confirmed' => 'confirmed', 'preparing' => 'being packed', 'assigned_to_rider' => 'with the rider', 'out_for_delivery' => 'on its way'][$order['order_status']] ?? $order['order_status']) ?></strong></span> <a href="<?= BASE_URL ?>shop-order.php?order=<?= rawurlencode($order['order_number']) ?>">Follow it</a></p></section>
  <?php endif; ?>
  <?php if (!$trips): ?><p class="cx-none">Everything you book or buy is kept here, with its ticket.</p><?php endif; ?>
  <?php foreach ($groups as $state => $label): $list = $state === 'upcoming' ? $upcoming : uthenga_trips_in_state($trips, $state); if (!$list) continue; ?>
    <?php if ($state === 'closed'): ?><details class="cx-closed"><summary><?= e($label) ?> (<?= count($list) ?>)</summary><?php else: ?><section><h2><?= e($label) ?></h2><?php endif; ?>
      <ul class="cx-trips"><?php foreach ($list as $t) cx_trip($t, $kindLabels); ?></ul>
    <?= $state === 'closed' ? '</details>' : '</section>' ?>
  <?php endforeach; ?>
  <section><h2>What next?</h2><ul class="cx-do"><?php foreach ([['events.php', 'Find an event'], ['bus-tickets.php', 'Book a bus'], ['hotels.php', 'Find a room'], ['tours.php', 'Join a tour'], ['shop.php', 'Order drinks'], ['scan.php', 'Scan to pay'], ['dashboard.php?tab=saved', 'Things you saved']] as [$to, $say]): ?><li><a href="<?= BASE_URL . $to ?>"><?= $say ?></a></li><?php endforeach; ?></ul></section>
</div>

<?php elseif ($tab === 'payments'):
    $payments = dbQuery(
        "SELECT t.id, t.amount, t.status, t.receipt_number, t.created_at, COALESCE(NULLIF(t.gateway_name,''), t.payment_channel, t.gateway) AS method, b.listing_title, b.id AS booking_id
         FROM transactions t LEFT JOIN bookings b ON b.id = t.booking_id WHERE COALESCE(t.customer_id, t.user_id) = ? ORDER BY t.created_at DESC LIMIT 100", [$userId]
    );
    foreach (uthenga_table_exists('uthenga_customer_ledger') ? dbQuery(
        "SELECT c.intent_ref AS id, c.amount, c.status, c.receipt_number, c.created_at, c.payment_method AS method, r.description, u.name AS payee, i.service_type
         FROM uthenga_customer_ledger c INNER JOIN uthenga_payment_intents i ON i.id = c.payment_intent_id LEFT JOIN payment_requests r ON i.service_type = 'request' AND r.token = i.booking_id
         LEFT JOIN users u ON u.id = r.vendor_id WHERE c.customer_id = ? AND i.service_type IN ('request', 'shop') ORDER BY c.created_at DESC LIMIT 100", [$userId]
    ) : [] as $row) $payments[] = $row + ['listing_title' => $row['service_type'] === 'shop' ? 'Uthenga Shop' : trim($row['description'] . ', ' . $row['payee'], ', ')];
    usort($payments, static fn(array $a, array $b): int => strcmp((string) $b['created_at'], (string) $a['created_at']));
    $isPaid = static fn(array $p): bool => in_array(strtolower((string) $p['status']), ['success', 'successful', 'completed', 'paid', 'authorized'], true);
    $year = array_sum(array_map(static fn(array $p): float => $isPaid($p) && str_starts_with((string) $p['created_at'], date('Y')) ? (float) $p['amount'] : 0.0, $payments));
?>
<div class="ut-wrap cx-page">
  <div class="cx-head"><h1>Payments</h1><a href="<?= BASE_URL ?>payment-methods.php">Payment methods</a></div>
  <?php if (!$payments): ?><p class="ut-empty">You have not paid for anything yet. Receipts will be kept here.</p>
  <?php else: ?>
    <p class="cx-lede">You have spent <strong><?= formatMWK($year) ?></strong> on Uthenga in <?= date('Y') ?>.</p>
    <div class="ws-scroll"><table class="ws-table">
      <thead><tr><th>Date</th><th>For</th><th>Paid with</th><th>Status</th><th class="num">Amount</th><th><span class="sr-only">Receipt</span></th></tr></thead>
      <tbody><?php foreach ($payments as $p): ?><tr>
        <td><?= e(uthenga_local_time((string) $p['created_at'], 'j M Y')) ?></td><td><?= e($p['listing_title'] ?: 'Uthenga payment') ?></td><td><?= e(ucfirst(str_replace('_', ' ', (string) $p['method']))) ?></td>
        <td><span class="tag tag-<?= $isPaid($p) ? 'upcoming' : (strtolower((string) $p['status']) === 'pending' ? 'unpaid' : 'closed') ?>"><?= $isPaid($p) ? 'Paid' : e(ucfirst(strtolower((string) $p['status']))) ?></span></td>
        <td class="num"><?= formatMWK((float) $p['amount']) ?></td>
        <td><?php if ($isPaid($p) && $p['receipt_number']): ?><a href="<?= BASE_URL ?>payments/receipt.php?receipt=<?= rawurlencode((string) $p['receipt_number']) ?>">Receipt</a><?php endif; ?></td>
      </tr><?php endforeach; ?></tbody>
    </table></div>
  <?php endif; ?>
</div>

<?php elseif ($tab === 'saved'): $saved = marketplace_fetch_favorites($userId); ?>
<div class="ut-wrap cx-page">
  <h1>Saved</h1>
  <?php if (!$saved): ?><p class="ut-empty">Nothing saved yet. Tap the heart on an event, tour or stay to keep it here.</p>
  <?php else: ?><ul class="ut-results"><?php foreach ($saved as $item): ?><li class="cx-keep">
      <a href="<?= e($item['detail_url']) ?>"><img src="<?= e($item['image']) ?>" alt="" loading="lazy"><span><strong><?= e($item['title']) ?></strong><span><?= e(implode(', ', array_filter([$item['type_label'], $item['location'] ?? '']))) ?></span></span><b><?= e($item['price_label']) ?></b></a>
      <form data-api="toggle_wishlist"><input type="hidden" name="listing_id" value="<?= e($item['id']) ?>"><input type="hidden" name="listing_type" value="<?= e($item['type']) ?>"><button class="ut-link" type="submit">Remove</button></form>
    </li><?php endforeach; ?></ul><?php endif; ?>
</div>

<?php else:
    $requests = dbQuery('SELECT * FROM support_tickets WHERE COALESCE(customer_id, requester_user_id) = ? AND deleted_at IS NULL ORDER BY updated_at DESC, created_at DESC LIMIT 50', [$userId]);
    $about = trim((string) ($_GET['booking'] ?? ''));
?>
<div class="ut-wrap cx-page cx-help">
  <section>
    <?php $isBusiness = in_array((string) ($_SESSION['user_role'] ?? ''), VENDOR_ROLES, true); echo $isBusiness ? '<h2>Your questions</h2>' : '<h1>Help</h1>'; ?>
    <?php if (!$requests): ?><p class="cx-none">You have not asked us anything yet. Your questions and our answers are kept here.</p><?php endif; ?>
    <?php foreach ($requests as $r): $open = !in_array(strtolower((string) $r['status']), ['resolved', 'closed'], true); ?>
      <details class="cx-thread" id="<?= e($r['id']) ?>" <?= $open ? 'open' : '' ?>>
        <summary><strong><?= e($r['subject']) ?></strong><span class="tag tag-<?= $open ? 'unpaid' : 'upcoming' ?>"><?= $open ? 'Waiting for us' : 'Answered' ?></span></summary>
        <article><b>You</b> <time><?= e(uthenga_local_time((string) $r['created_at'], 'j M, H:i')) ?></time><p><?= nl2br(e($r['message'])) ?></p></article>
        <?php foreach (dbQuery('SELECT sender, message, created_at FROM ticket_responses WHERE ticket_id = ? ORDER BY id', [$r['id']]) as $reply): $mine = $reply['sender'] === $r['customer_name']; ?>
          <article class="<?= $mine ? '' : 'is-us' ?>"><b><?= $mine ? 'You' : 'Uthenga support' ?></b> <time><?= e(uthenga_local_time((string) $reply['created_at'], 'j M, H:i')) ?></time><p><?= nl2br(e($reply['message'])) ?></p></article>
        <?php endforeach; ?>
        <form data-api="customer_reply_ticket"><input type="hidden" name="ticket_id" value="<?= e($r['id']) ?>"><label class="form-label" for="reply-<?= e($r['id']) ?>">Reply</label><textarea class="form-control" id="reply-<?= e($r['id']) ?>" name="message" rows="2" required></textarea><button class="btn btn-secondary" type="submit">Send reply</button></form>
      </details>
    <?php endforeach; ?>
  </section>
  <section>
    <h2>Ask us something</h2>
    <form class="ws-form" data-api="create_support_ticket">
      <label class="form-label" for="h-cat">What is it about?</label>
      <select class="form-control" id="h-cat" name="category"><?php if ($isBusiness): ?><option value="Vendor help">Running my business on Uthenga</option><?php endif; ?><option>Booking issue</option><option value="Billing">A payment or refund</option><option value="Vendor help">A bus company, host or organiser</option><option value="Technical">The website is not working</option></select>
      <label class="form-label" for="h-sub">Subject</label><input class="form-control" id="h-sub" name="subject" maxlength="200" required value="<?= $about !== '' ? 'Booking ' . e($about) : '' ?>">
      <label class="form-label" for="h-msg">Message</label><textarea class="form-control" id="h-msg" name="message" rows="6" maxlength="5000" required></textarea>
      <button class="btn btn-primary" type="submit">Send to support</button>
    </form>
  </section>
</div>
<?php endif;
renderDashboardChromeEnd();
