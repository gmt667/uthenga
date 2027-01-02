<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/tie/TicketTemplates.php';

$sharedTicket ??= null; // set by show.php, which has already checked the ticket's own secret
if (!$sharedTicket && !isLoggedIn()) {
    redirect(BASE_URL . 'login.php');
}

$bookingId = trim($_GET['id'] ?? '');
if ($bookingId === '') {
    redirect(BASE_URL . 'bookings.php');
}

// Fetch booking
$bk = dbQueryOne("SELECT * FROM bookings WHERE id = ?", [$bookingId]);
if (!$bk) {
    require __DIR__ . '/../404.php';
    exit;
}

// IDs are strings such as "U-1A2B3C4D". An integer cast turns every one of
// them into 0, which would make each customer the owner of every ticket.
if (!$sharedTicket && (string) $_SESSION['user_id'] !== (string) $bk['customer_id'] && !hasRole(ADMIN_ROLES)) {
    require __DIR__ . '/../404.php';
    exit;
}

if (in_array(substr((string) $bk['id'], 0, 3), ['AP-', 'CR-'], true)) redirect(BASE_URL . 'ride.php?id=' . rawurlencode($bookingId));

// Nobody gets in on a ticket that is not paid for, and no code is shown for one.
// A seat sold at the company's own counter is the company's to hand out.
if ($bk['payment_gateway'] !== 'desk' && !in_array(strtolower((string) $bk['payment_status']), ['paid', 'refunded'], true)) {
    $payable = strtolower((string) $bk['payment_status']) === 'pending' && strtolower((string) $bk['booking_status']) !== 'cancelled';
    redirect(BASE_URL . ($payable && $bk['listing_type'] !== 'transport' ? 'pay.php?type=' . rawurlencode((string) $bk['listing_type']) . '&id=' . rawurlencode($bookingId) : 'dashboard.php?tab=bookings'));
}

// Older purchases may have been paid before tickets were issued automatically.
if (strtolower((string) $bk['booking_status']) !== 'cancelled') {
    require_once __DIR__ . '/../includes/tie/bootstrap.php';
    try { UthengaTicketsService::issueOnCommit($pdo, $bookingId); } catch (Throwable $error) { error_log('[Ticket] ' . $error->getMessage()); }
}

// Fetch listing
$listing = dbQueryOne("SELECT * FROM listings WHERE id = ?", [$bk['listing_id']]);
$listingMeta = $listing ? json_decode($listing['meta'], true) : [];

$details = json_decode($bk['details'], true) ?? [];
$ticketBackground = $listing['image'] ?? 'https://images.unsplash.com/photo-1504701954957-2010ec3bcec1?w=1400&fit=crop&q=80';
$ticketCity = trim($listing['location'] ?? 'Malawi');
$ticketCode = trim((string)($bk['qr_code'] ?? $bk['booking_code'] ?? $bk['id']));
$ticketFormat = strtolower(trim((string)($details['ticket_format'] ?? $listingMeta['ticketCodeFormat'] ?? $listingMeta['ticket_code_format'] ?? $listingMeta['scanFormat'] ?? $listingMeta['scan_format'] ?? 'qr')));
if (!in_array($ticketFormat, ['qr', 'barcode', 'code'], true)) {
    $ticketFormat = 'qr';
}
$ticketModeLabel = match ($ticketFormat) {
    'barcode' => 'Barcode Ticket',
    'code' => 'Code Ticket',
    default => 'QR Ticket',
};

function ticketStatusLabel(string $status): string {
    return match (strtolower(trim($status))) {
        'active' => 'Active',
        'pending' => 'Pending',
        'partially_used' => 'Partially Used',
        'fully_used' => 'Fully Used',
        'cancelled' => 'Cancelled',
        'refunded' => 'Refunded',
        default => ucwords(str_replace(['_', '-'], ' ', strtolower(trim($status)))),
    };
}
// ── Per-ticket entries (each ticket gets its own unique QR code) ──────
$eventTickets = [];
if (uthenga_table_exists('event_tickets')) {
    $eventTickets = dbQuery("SELECT id, qr_token, verification_signature, holder_name, status, checked_in_at FROM event_tickets WHERE booking_id = ? ORDER BY id ASC", [$bookingId]);
}
$quantity = max(1, (int) ($bk['quantity'] ?? 1));
$tickets = [];
if (!empty($eventTickets)) {
    foreach ($eventTickets as $et) {
        $tickets[] = [
            'id' => (string) $et['id'],
            'token' => (string) $et['qr_token'],
            'holder' => trim((string) ($et['holder_name'] ?? '')) ?: (string) ($bk['customer_name'] ?? ''),
            'status' => $et['status'] ?? '',
        ];
    }
} else {
    for ($i = 1; $i <= $quantity; $i++) {
        $code = $quantity > 1 ? $ticketCode . '-' . str_pad((string) $i, 3, '0', STR_PAD_LEFT) : $ticketCode;
        $tickets[] = [
            'id' => $code,
            'token' => '',
            'holder' => (string) ($bk['customer_name'] ?? ''),
            'status' => '',
        ];
    }
}

$template = strtolower((string) ($details['ticket_template'] ?? $listingMeta['ticketTemplate'] ?? 'general'));
if (!in_array($template, ['vip', 'vvip', 'early_bird', 'general', 'group', 'season'], true)) {
    $ticketTypeLower = strtolower((string) ($details['ticket_type'] ?? ''));
    $template = $ticketTypeLower === 'vip' || $ticketTypeLower === 'vvip' ? $ticketTypeLower : 'general';
}

$ticketType = (string) ($details['ticket_type'] ?? 'Standard');
$ticketNameShort = strtoupper(preg_replace('/[^A-Z0-9 ]/', '', $ticketType)) ?: 'TICKET';
// Say only what the organiser promised for this ticket.
$ticketRow = !empty($bk['ticket_type_id']) ? (dbQueryOne('SELECT name, description, branding FROM ticket_types WHERE id = ?', [$bk['ticket_type_id']]) ?: []) : [];
$perks = array_slice(array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', (string) ($ticketRow['description'] ?? ''))))), 0, 4);
$perkIcons = [];

$statusRaw = strtolower(trim((string) ($bk['ticket_status'] ?? 'active')));
$statusCls = in_array($statusRaw, ['fully_used', 'cancelled', 'refunded'], true) ? 'used' : 'active';

require_once __DIR__ . '/../includes/dashboard_shell.php';
require_once __DIR__ . '/../includes/customer_trips.php';
require_once __DIR__ . '/../includes/gate.php';
[$fromDay, $toDay] = uthenga_booking_dates($bk, $listingMeta ?: []);
$photo = (string) ((json_decode((string) ($ticketRow['branding'] ?? ''), true) ?: [])['image'] ?? '') ?: (string) ($listing['image'] ?? '');
$isOver = in_array($statusRaw, ['cancelled', 'refunded'], true) || strtolower((string) $bk['booking_status']) === 'cancelled' || strtolower((string) $bk['payment_status']) === 'refunded';

// One pass per person or room: who holds it and what the scanner reads.
$passes = [];
if ($bk['listing_type'] === 'transport') {
    foreach (dbQuery('SELECT t.*, d.departure_at, d.arrival_estimate FROM tie_bus_tickets t INNER JOIN tie_bus_departures d ON d.id = t.departure_id WHERE t.booking_id = ? ORDER BY t.id', [$bookingId]) as $seat) {
        $fromDay = $toDay = uthenga_local_time($seat['departure_at'], 'Y-m-d');
        $passes[] = ['id' => $seat['id'], 'code' => strtoupper($seat['id'] . '.' . $seat['qr_token']), 'holder' => $seat['passenger_name'], 'off' => ['boarded' => 'Used', 'cancelled' => 'Cancelled', 'no_show' => 'Not used'][$seat['status']] ?? '',
            'facts' => ['Leaves' => uthenga_local_time($seat['departure_at'], 'H:i'), 'Arrives about' => $seat['arrival_estimate'] ? uthenga_local_time($seat['arrival_estimate'], 'H:i') : '', 'Seat' => (string) $seat['seat_label'], 'Vehicle' => trim($seat['vehicle_make_model'] . ' ' . $seat['vehicle_reg_number'])]];
    }
} else {
    $facts = match ($bk['listing_type']) {
        'event' => ['Ticket' => (string) ($ticketRow['name'] ?? $ticketType), 'Time' => (string) ($listingMeta['time'] ?? ''), 'Gates open' => substr((string) ($listingMeta['doorsOpen'] ?? ''), 0, 5), 'Place' => (string) ($listingMeta['venueName'] ?? ''), 'Ends' => !empty($listingMeta['endDate']) && $listingMeta['endDate'] !== ($listingMeta['date'] ?? '') ? date('j M Y', strtotime((string) $listingMeta['endDate'])) : '', 'Includes' => implode(', ', $perks)],
        'tour' => ['Leaves' => (string) ($listingMeta['leaves'] ?? ''), 'Meet at' => (string) ($listingMeta['meetingPoint'] ?? ''), 'Run by' => (string) ($listing['vendor_name'] ?? '')],
        default => ['Check in' => $fromDay ? date('j M Y', strtotime($fromDay)) : '', 'Check out' => $toDay ? date('j M Y', strtotime($toDay)) : '', 'Host' => (string) ($listing['vendor_name'] ?? '')],
    };
    foreach ($eventTickets ? $tickets : [] as $tk) $passes[] = ['id' => $tk['id'], 'code' => $tk['token'] !== '' ? UthengaGate::code($tk['id'], $tk['token']) : '', 'holder' => $tk['holder'], 'facts' => $facts,
        'off' => ['CHECKED_IN' => 'Used', 'CHECKED_OUT' => 'Used', 'CANCELLED' => 'Cancelled', 'REFUNDED' => 'Refunded', 'TRANSFERRED' => 'Given to someone else'][strtoupper((string) $tk['status'])] ?? ''];
}
if ($sharedTicket) $passes = array_values(array_filter($passes, static fn(array $p): bool => $p['id'] === $sharedTicket['id']));
$kind = (string) $bk['listing_type'];
$hint = ['transport' => 'Show this to the driver', 'accommodation' => 'Show this at reception', 'tour' => 'Show this to your guide'][$kind] ?? 'Show this at the gate';
$place = (string) ($listing['location'] ?? '');
$tier = $kind === 'event' && stripos((string) ($ticketRow['name'] ?? $ticketType), 'vip') !== false ? ' tk--vip' : '';
$route = $kind === 'transport' ? [(string) ($listingMeta['routeFrom'] ?? ''), (string) ($listingMeta['routeTo'] ?? '')] : ['', ''];
$nights = $kind === 'accommodation' && $fromDay && $toDay ? max(1, (int) round((strtotime($toDay) - strtotime($fromDay)) / 86400)) : 0;
if ($sharedTicket) { $pageTitle = 'Your ticket for ' . $bk['listing_title']; $activeNav = ''; $pageStyles = ['assets/css/workspace.css']; $pageScripts = ['assets/js/qrcode-generator.js', 'assets/js/workspace.js']; require __DIR__ . '/../includes/header.php'; }
else renderDashboardChromeStart(['title' => (string) $bk['listing_title'], 'active' => 'dashboard.php', 'scripts' => ['assets/js/qrcode-generator.js']]);
?>
<div class="tk-page"><div class="tk-column">
  <p class="tk-bar"><?php if (!$sharedTicket && $bk['payment_gateway'] === 'desk' && $kind === 'transport'): ?><a href="<?= BASE_URL ?>vendor/trips.php?go=trip&amp;id=<?= rawurlencode((string) ($details['departure_id'] ?? '')) ?>">Back to the trip</a><?php elseif ($bk['customer_id'] === ($listing['vendor_id'] ?? null) && $kind === 'event'): ?><?php if (!$sharedTicket): ?><a href="<?= BASE_URL ?>vendor/events.php?go=event&amp;id=<?= rawurlencode((string) $bk['listing_id']) ?>">Back to the event</a><?php else: ?><span>Save this page, or take a picture of it.</span><?php endif; ?><?php elseif ($sharedTicket): ?><span>Save this page, or take a picture of it.</span><?php else: ?><a href="<?= BASE_URL ?>dashboard.php">All my tickets</a><?php endif; ?><button type="button" class="ut-link" onclick="print()">Print or save as PDF</button></p>
  <?php if (!$passes): ?><div class="alert alert-info">Your payment is confirmed. The ticket is still being prepared; refresh in a moment, or <a href="<?= BASE_URL ?>support.php">ask for help</a>.</div><?php endif; ?>
  <?php foreach ($passes as $n => $pass): $off = $isOver ? 'Cancelled' : $pass['off']; $facts = array_filter($pass['facts'], static fn($v): bool => trim((string) $v) !== ''); ?>
    <article class="tk tk--<?= e($kind) ?><?= $tier ?><?= $off !== '' ? ' is-off' : '' ?>">
      <div class="tk-main">
        <?php if ($kind === 'transport' && $route[0] !== ''): unset($facts['Leaves'], $facts['Arrives about']); ?>
          <h1 class="sr-only"><?= e($bk['listing_title']) ?></h1>
          <?php if ($photo !== ''): ?><img class="tk-photo" src="<?= e($photo) ?>" alt=""><?php endif; ?>
          <div class="tk-route">
            <p><b><?= e($pass['facts']['Leaves']) ?></b><strong><?= e($route[0]) ?></strong></p>
            <svg viewBox="0 0 300 40" preserveAspectRatio="none" aria-hidden="true"><path d="M0 20H300" stroke="currentColor" stroke-width="22"/><path d="M8 20H300" stroke="#fff" stroke-width="3" stroke-dasharray="16 12"/></svg>
            <p><b><?= e($pass['facts']['Arrives about'] ?: '') ?></b><strong><?= e($route[1]) ?></strong></p>
          </div>
          <p class="tk-when"><?= $fromDay ? e(date('l j F Y', strtotime($fromDay))) : '' ?></p>
          <p class="tk-where">From <?= e($place) ?></p>
        <?php else: ?>
          <?php if ($photo !== ''): ?><img class="tk-photo" src="<?= e($photo) ?>" alt=""><?php endif; ?>
          <div class="tk-title">
            <?php if ($fromDay && !$nights): ?><p class="cx-pass__day"><b><?= date('j', strtotime($fromDay)) ?></b><span><?= date('M Y', strtotime($fromDay)) ?></span></p><?php endif; ?>
            <div><h1><?= e($bk['listing_title']) ?></h1><p class="tk-where"><?= e($place) ?></p></div>
          </div>
          <?php if ($nights): unset($facts['Check in'], $facts['Check out']); ?><div class="tk-stay"><p>Check in<b><?= date('D j M', strtotime($fromDay)) ?></b></p><p><b><?= $nights ?></b><?= $nights === 1 ? 'night' : 'nights' ?></p><p>Check out<b><?= date('D j M', strtotime($toDay)) ?></b></p></div><?php endif; ?>
        <?php endif; ?>
        <dl class="tk-facts"><div><dt>Name</dt><dd><?= e($pass['holder']) ?></dd></div><?php foreach ($facts as $label => $value): ?><div><dt><?= e($label) ?></dt><dd><?= e($value) ?></dd></div><?php endforeach; ?></dl>
      </div>
      <div class="tk-stub">
        <img class="tk-logo" src="<?= BASE_URL ?>assets/images/logo-light.png" alt="Uthenga" width="356" height="285">
        <?php if ($off !== ''): ?><p class="tk-off"><?= e($off) ?></p>
        <?php elseif ($pass['code'] !== ''): ?><div class="qr-code" data-qr="<?= e($pass['code']) ?>" role="img" aria-label="Entry code"></div><p><?= $hint ?>. It works once.</p>
        <?php else: ?><p><?= $hint ?>.</p><?php endif; ?>
        <p class="tk-no"><?= e($pass['id']) ?><?= count($passes) > 1 ? '<br>' . ($n + 1) . ' of ' . count($passes) : '' ?></p>
      </div>
    </article>
  <?php endforeach; ?>
  <p class="tk-bar"><span>Keep the code to yourself: whoever shows it first gets in.</span><a href="<?= BASE_URL ?>support.php">Get help with this booking</a></p>
</div></div>
<?php if ($sharedTicket) require __DIR__ . '/../includes/footer.php'; else renderDashboardChromeEnd();
