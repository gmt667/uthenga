<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/tie/TicketTemplates.php';

if (!isLoggedIn()) {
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
if ((string) $_SESSION['user_id'] !== (string) $bk['customer_id'] && !hasRole(ADMIN_ROLES)) {
    require __DIR__ . '/../404.php';
    exit;
}

// Nobody gets in on a ticket that is not paid for, and no code is shown for one.
if (!in_array(strtolower((string) $bk['payment_status']), ['paid', 'refunded'], true)) {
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
$downloadMode = (string) ($_GET['download'] ?? '');

if ($downloadMode === 'pdf') {
    $safeTitle = preg_replace('/[^A-Z0-9\-]+/i', '-', (string) ($bk['listing_title'] ?? 'ticket')) ?: 'ticket';
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="uthenga-ticket-' . $safeTitle . '.pdf"');
    $ticketLines = [
        'UTHENGA ENTRY TICKET',
        'Event: ' . (string) ($bk['listing_title'] ?? ''),
        'Ticket Code: ' . $ticketCode,
        'Customer: ' . (string) ($bk['customer_name'] ?? ''),
        'Email: ' . (string) ($bk['customer_email'] ?? ''),
        'Location: ' . (string) ($listing['location'] ?? 'Venue Details'),
        'Date: ' . (string) ($listingMeta['date'] ?? 'TBC'),
        'Time: ' . (string) ($listingMeta['time'] ?? 'TBC'),
        'Ticket Type: ' . (string) ($details['ticket_type'] ?? 'Standard'),
        'Quantity: ' . (string) ((int) $bk['quantity'] . ' Ticket' . ((int) $bk['quantity'] > 1 ? 's' : '')),
        'Used: ' . (string) ((int) $bk['tickets_used'] . ' / ' . (int) $bk['quantity']),
        'Status: ' . (string) ($bk['ticket_status'] ?? 'active'),
        'Gate Instruction: Present this ticket at the venue for scanning.',
    ];

    $pdfText = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', implode("\n", $ticketLines)) : implode("\n", $ticketLines);
    $pdfText = preg_replace('/[^\x09\x0A\x0D\x20-\x7E]/', '', (string) $pdfText) ?: '';
    $pdfText = str_replace(['\\', '(', ')', "\r"], ['\\\\', '\\(', '\\)', ''], $pdfText);
    $contentLines = [];
    $y = 780;
    foreach (explode("\n", $pdfText) as $line) {
        $contentLines[] = 'BT /F1 12 Tf 48 ' . $y . ' Td (' . $line . ') Tj ET';
        $y -= 20;
        if ($y < 60) {
            break;
        }
    }

    $objects = [];
    $catalogId = 1;
    $pagesId = 2;
    $fontId = 3;
    $pageId = 4;
    $contentId = 5;
    $contentStream = implode("\n", $contentLines);
    $objects[$fontId] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
    $objects[$contentId] = "<< /Length " . strlen($contentStream) . " >>\nstream\n" . $contentStream . "\nendstream";
    $objects[$pageId] = '<< /Type /Page /Parent ' . $pagesId . ' 0 R /MediaBox [0 0 595.28 841.89] /Resources << /Font << /F1 ' . $fontId . ' 0 R >> >> /Contents ' . $contentId . ' 0 R >>';
    $objects[$pagesId] = '<< /Type /Pages /Kids [' . $pageId . ' 0 R] /Count 1 >>';
    $objects[$catalogId] = '<< /Type /Catalog /Pages ' . $pagesId . ' 0 R >>';
    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $id => $body) {
        $offsets[$id] = strlen($pdf);
        $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
    }
    $xrefPos = strlen($pdf);
    $pdf .= "xref\n0 6\n";
    $pdf .= sprintf("%010d %05d f \n", 0, 65535);
    for ($i = 1; $i <= 5; $i++) {
        $pdf .= sprintf("%010d %05d n \n", $offsets[$i] ?? 0, 0);
    }
    $pdf .= "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n" . $xrefPos . "\n%%EOF";
    echo $pdf;
    exit;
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
            'qr_payload' => $et['qr_token']
                ? 'UTHENGA|' . $et['id'] . '|' . $et['qr_token'] . '|' . ($et['verification_signature'] ?? '')
                : $et['id'],
            'holder' => trim((string) ($et['holder_name'] ?? '')) ?: (string) ($bk['customer_name'] ?? ''),
            'status' => $et['status'] ?? '',
        ];
    }
} else {
    for ($i = 1; $i <= $quantity; $i++) {
        $code = $quantity > 1 ? $ticketCode . '-' . str_pad((string) $i, 3, '0', STR_PAD_LEFT) : $ticketCode;
        $tickets[] = [
            'id' => $code,
            'qr_payload' => $code,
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
$ticketRow = !empty($bk['ticket_type_id']) ? (dbQueryOne('SELECT name, description FROM ticket_types WHERE id = ?', [$bk['ticket_type_id']]) ?: []) : [];
$perks = array_slice(array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', (string) ($ticketRow['description'] ?? ''))))), 0, 4);
$perkIcons = [];

$statusRaw = strtolower(trim((string) ($bk['ticket_status'] ?? 'active')));
$statusCls = in_array($statusRaw, ['fully_used', 'cancelled', 'refunded'], true) ? 'used' : 'active';

require_once __DIR__ . '/../includes/dashboard_shell.php';
require_once __DIR__ . '/../includes/customer_trips.php';
[$fromDay, $toDay] = uthenga_booking_dates($bk, $listingMeta ?: []);
$isOver = in_array($statusRaw, ['cancelled', 'refunded'], true) || strtolower((string) $bk['booking_status']) === 'cancelled' || strtolower((string) $bk['payment_status']) === 'refunded';

// One pass per person or room: who holds it and what the scanner reads.
$passes = [];
if ($bk['listing_type'] === 'transport') {
    foreach (dbQuery('SELECT t.*, d.departure_at, d.arrival_estimate FROM tie_bus_tickets t INNER JOIN tie_bus_departures d ON d.id = t.departure_id WHERE t.booking_id = ? ORDER BY t.id', [$bookingId]) as $seat) {
        $fromDay = $toDay = uthenga_local_time($seat['departure_at'], 'Y-m-d');
        $passes[] = ['id' => $seat['id'], 'code' => $seat['id'] . '.' . $seat['qr_token'], 'holder' => $seat['passenger_name'], 'off' => ['boarded' => 'Used', 'cancelled' => 'Cancelled', 'no_show' => 'Not used'][$seat['status']] ?? '',
            'facts' => ['Leaves' => uthenga_local_time($seat['departure_at'], 'H:i'), 'Arrives about' => $seat['arrival_estimate'] ? uthenga_local_time($seat['arrival_estimate'], 'H:i') : '', 'Seat' => (string) $seat['seat_label'], 'Vehicle' => trim($seat['vehicle_make_model'] . ' ' . $seat['vehicle_reg_number'])]];
    }
} else {
    $facts = match ($bk['listing_type']) {
        'event' => ['Ticket' => (string) ($ticketRow['name'] ?? $ticketType), 'Time' => (string) ($listingMeta['time'] ?? ''), 'Includes' => implode(', ', $perks)],
        'tour' => ['Meet at' => (string) ($listingMeta['meetingPoint'] ?? ''), 'Run by' => (string) ($listing['vendor_name'] ?? '')],
        default => ['Check in' => $fromDay ? date('j M Y', strtotime($fromDay)) : '', 'Check out' => $toDay ? date('j M Y', strtotime($toDay)) : '', 'Host' => (string) ($listing['vendor_name'] ?? '')],
    };
    foreach ($eventTickets ? $tickets : [] as $tk) $passes[] = ['id' => $tk['id'], 'code' => str_starts_with((string) $tk['qr_payload'], 'UTHENGA|') ? $tk['qr_payload'] : '', 'holder' => $tk['holder'], 'facts' => $facts,
        'off' => ['CHECKED_IN' => 'Used', 'CHECKED_OUT' => 'Used', 'CANCELLED' => 'Cancelled', 'REFUNDED' => 'Refunded', 'TRANSFERRED' => 'Given to someone else'][strtoupper((string) $tk['status'])] ?? ''];
}
$hint = ['transport' => 'Show this to the driver.', 'accommodation' => 'Show this at reception.', 'tour' => 'Show this to your guide.'][$bk['listing_type']] ?? 'Show this at the gate.';
renderDashboardChromeStart(['title' => (string) $bk['listing_title'], 'active' => 'dashboard.php?tab=bookings', 'scripts' => ['assets/js/qrcode-generator.js']]);
?>
<div class="tk-page"><div class="tk-column">
  <p class="tk-bar"><a href="<?= BASE_URL ?>dashboard.php?tab=bookings">All trips</a><button type="button" class="ut-link" onclick="print()">Print</button><a href="?id=<?= rawurlencode($bookingId) ?>&amp;download=pdf">Save as PDF</a></p>
  <?php if (!$passes): ?><div class="alert alert-info">Your payment is confirmed. The ticket is still being prepared; refresh in a moment, or <a href="<?= BASE_URL ?>dashboard.php?tab=support&amp;booking=<?= rawurlencode($bookingId) ?>">ask for help</a>.</div><?php endif; ?>
  <?php foreach ($passes as $n => $pass): $off = $isOver ? 'Cancelled' : $pass['off']; ?>
    <article class="tk<?= $off !== '' ? ' is-off' : '' ?>">
      <?php if (!empty($listing['image'])): ?><img class="tk-photo" src="<?= e($listing['image']) ?>" alt=""><?php endif; ?>
      <header>
        <p class="cx-pass__day"><?php if ($fromDay): ?><b><?= date('j', strtotime($fromDay)) ?></b><span><?= date('M Y', strtotime($fromDay)) ?></span><?php endif; ?></p>
        <div><h1><?= e($bk['listing_title']) ?></h1><p><?= e((string) ($listing['location'] ?? '')) ?></p></div>
      </header>
      <?php if ($off !== ''): ?><p class="tk-off"><?= e($off) ?></p>
      <?php elseif ($pass['code'] !== ''): ?><div class="qr-code" data-qr="<?= e($pass['code']) ?>" role="img" aria-label="Entry code"></div><p class="tk-hint"><?= $hint ?> It works once, so do not post it online.</p>
      <?php else: ?><p class="tk-hint"><?= $hint ?></p><?php endif; ?>
      <dl class="ws-facts">
        <dt>Name</dt><dd><?= e($pass['holder']) ?></dd>
        <?php foreach (array_filter($pass['facts'], static fn($v): bool => trim((string) $v) !== '') as $label => $value): ?><dt><?= e($label) ?></dt><dd><?= e($value) ?></dd><?php endforeach; ?>
        <dt>Number</dt><dd><?= e($pass['id']) ?></dd>
      </dl>
      <?php if (count($passes) > 1): ?><footer><?= $n + 1 ?> of <?= count($passes) ?></footer><?php endif; ?>
    </article>
  <?php endforeach; ?>
  <p class="tk-bar"><a href="<?= BASE_URL ?>dashboard.php?tab=support&amp;booking=<?= rawurlencode($bookingId) ?>">Something wrong with this booking?</a></p>
</div></div>
<?php renderDashboardChromeEnd();
