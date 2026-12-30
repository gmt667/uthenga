<?php
/**
 * Uthenga - Scheduled Bus Tickets Booking Experience
 * Real search, real seat-class purchase (PayChangu checkout), real
 * per-ticket QR codes — no fabricated data or fake payment confirmation.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/public_components.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/tie/bootstrap.php';

$pageTitle = 'Bus Tickets';
$activeNav = 'transport';
$view = ($_GET['view'] ?? '') === 'my-tickets' ? 'my-tickets' : 'search';

$fromLoc = trim($_GET['from'] ?? '');
$toLoc = trim($_GET['to'] ?? '');
$date = trim($_GET['date'] ?? '');
$passengers = max(1, (int) ($_GET['passengers'] ?? 1));

$kernel = new UthengaTieKernel();
$searchResult = ['departures' => []];
$myTickets = [];

if ($view === 'my-tickets') {
    if (isLoggedIn()) {
        try { $myTickets = $kernel->busOperations->myTickets((string) $_SESSION['user_id'])['tickets']; } catch (Throwable $e) { $myTickets = []; }
    }
} else {
    try { $searchResult = $kernel->busOperations->searchDepartures(['origin' => $fromLoc, 'destination' => $toLoc, 'date' => $date]); } catch (Throwable $e) { $searchResult = ['departures' => []]; }
}

function bt_icon(string $paths, int $size = 16): string {
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-3px;">' . $paths . '</svg>';
}
const BT_ICON_ROUTE = '<circle cx="6" cy="19" r="2"/><circle cx="18" cy="5" r="2"/><path d="M8.5 17.5 15.5 6.5"/>';
const BT_ICON_CLOCK = '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>';
const BT_ICON_USERS = '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>';
const BT_ICON_TICKET = '<path d="M3 7a2 2 0 0 1 2-2h14v3a2 2 0 1 0 0 4v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-3a2 2 0 1 0 0-4z"/>';
const BT_ICON_CHECK = '<polyline points="20 6 9 17 4 12"/>';
const BT_ICON_SEAT = '<path d="M5 11V6a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v5"/><path d="M4 11h11a2 2 0 0 1 2 2v3H6a2 2 0 0 1-2-2z"/><path d="M17 13h2a2 2 0 0 1 2 2v3h-4"/>';

/** Renders one of the 5 controlled bus-ticket template designs. Company
 * branding is always the dominant header element; Uthenga's own mark is
 * always present but small; the QR code and ticket ID never vary in
 * prominence between styles — only the surrounding layout/color does. */
function bt_render_ticket_card(array $t): string {
    $style = in_array($t['template_style'] ?? '', ['classic_blue', 'modern_card', 'minimal_white', 'premium_dark', 'mobile_wallet'], true) ? $t['template_style'] : 'classic_blue';
    $uthengaLogo = BASE_URL . 'assets/images/' . ($style === 'minimal_white' ? 'logo-dark.png' : 'logo-light.png');
    $accentStyle = !empty($t['template_accent_color']) ? ' style="--btt-accent-override:' . e($t['template_accent_color']) . ';"' : '';
    $companyInitial = strtoupper(mb_substr((string) $t['operator'], 0, 1)) ?: 'U';
    $logoHtml = !empty($t['template_logo_url'])
        ? '<img class="btt-logo-img" src="' . e($t['template_logo_url']) . '" alt="">'
        : '<div class="btt-logo-fallback">' . e($companyInitial) . '</div>';
    $photoHtml = in_array($style, ['modern_card', 'premium_dark'], true) && !empty($t['image'])
        ? '<div class="btt-photo-strip" style="background-image:url(\'' . e($t['image']) . '\');"></div>' : '';
    $eyebrow = $style === 'modern_card' ? '<div class="btt-eyebrow">Your Journey</div>' : '';
    $fare = $t['fare'] !== null ? 'MK ' . number_format((float) $t['fare']) : '—';
    $footerParts = [];
    if (!empty($t['template_footer_message'])) $footerParts[] = e($t['template_footer_message']);
    $contactParts = array_filter([$t['template_contact_phone'] ?? null, $t['template_contact_email'] ?? null]);
    if ($contactParts) $footerParts[] = e(implode(' · ', $contactParts));
    $footerText = $footerParts ? implode(' — ', $footerParts) : 'Safe travels.';

    ob_start(); ?>
    <div class="btt-card btt-card--<?= e($style) ?>"<?= $accentStyle ?>>
      <div class="btt-header">
        <div class="btt-brand">
          <?= $logoHtml ?>
          <div>
            <div class="btt-company-name"><?= e($t['operator']) ?></div>
            <?php if ($style !== 'classic_blue' && $style !== 'mobile_wallet'): ?><div class="btt-company-sub">Bus Ticket</div><?php endif; ?>
          </div>
        </div>
        <span class="btt-badge"><?= $style === 'premium_dark' ? 'Premium' : ($style === 'minimal_white' ? 'Standard' : 'Economy') ?></span>
      </div>
      <div class="btt-body">
        <?= $eyebrow ?>
        <?= $photoHtml ?>
        <div class="btt-route"><?= e($t['origin']) ?> <span class="btt-route-arrow"><?= bt_icon('<line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/>', 20) ?></span> <?= e($t['destination']) ?></div>
        <div class="btt-meta-grid">
          <div class="btt-meta-item"><?= bt_icon(BT_ICON_CLOCK) ?><div><div class="btt-meta-value"><?= e(uthenga_local_time((string) $t['departure_at'], 'd M Y')) ?></div><div class="btt-meta-label">Date</div></div></div>
          <div class="btt-meta-item"><?= bt_icon(BT_ICON_CLOCK) ?><div><div class="btt-meta-value"><?= e(uthenga_local_time((string) $t['departure_at'], 'H:i')) ?></div><div class="btt-meta-label">Departure</div></div></div>
          <div class="btt-meta-item"><?= bt_icon('<rect x="1" y="4" width="22" height="16" rx="2"/>') ?><div><div class="btt-meta-value"><?= e($t['vehicle_reg_number'] ?: 'Not yet assigned') ?></div><div class="btt-meta-label"><?= e($t['vehicle_make_model'] ?: 'Bus') ?></div></div></div>
          <div class="btt-meta-item"><?= bt_icon(BT_ICON_SEAT) ?><div><div class="btt-meta-value"><?= e($t['seat_label'] ?: '—') ?></div><div class="btt-meta-label">Seat</div></div></div>
          <div class="btt-meta-item"><?= bt_icon(BT_ICON_TICKET) ?><div><div class="btt-meta-value"><?= e($t['booking_id']) ?></div><div class="btt-meta-label">Booking ID</div></div></div>
          <div class="btt-meta-item"><?= bt_icon('<line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>') ?><div><div class="btt-meta-value"><?= e($fare) ?></div><div class="btt-meta-label">Fare</div></div></div>
        </div>
        <div class="btt-passenger"><?= bt_icon(BT_ICON_USERS) ?> <?= e($t['passenger_name']) ?></div>
        <div class="btt-stub">
          <div class="btt-qr-box tc-qr" data-qr-payload="<?= e($t['qr_payload']) ?>"></div>
          <div class="btt-ticket-id-block">
            <div class="btt-ticket-id"><?= e($t['ticket_id']) ?></div>
            <div class="btt-scan-hint"><?= $t['status'] === 'issued' ? 'Scan to verify' : e(ucfirst($t['status'])) ?></div>
          </div>
        </div>
      </div>
      <div class="btt-footer">
        <span><?= $footerText ?></span>
        <span class="btt-powered-by"><img src="<?= e($uthengaLogo) ?>" alt=""> Powered by <?= e(APP_NAME) ?></span>
      </div>
    </div>
    <?php
    return (string) ob_get_clean();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Book inter-city bus tickets with real seat availability across Malawi on Uthenga.">
  <meta name="base-url" content="<?= BASE_URL ?>">
  <meta name="csrf-token" content="<?= e($_SESSION['csrf_token'] ?? '') ?>">
  <title><?= e($pageTitle) ?> | <?= APP_NAME ?></title>
  <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css?v=<?= uthenga_asset_version('assets/css/style.css') ?>">
  <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/bus-ticket-templates.css?v=<?= uthenga_asset_version('assets/css/bus-ticket-templates.css') ?>">
  <script src="<?= BASE_URL ?>assets/js/qrcode-generator.js?v=<?= uthenga_asset_version('assets/js/qrcode-generator.js') ?>"></script>
  <style>
    #bus-seat-modal h4 { margin: 1.2rem 0 .5rem; font-size: 1.1rem; } #bs-form-body > h4:first-child, #bs-confirm-state h4 { margin-top: 0; }
    .seat-class-option { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: .85rem 0; border-bottom: 1px solid var(--clr-border); cursor: pointer; }
    .seat-class-option > span:first-child { display: flex; align-items: center; gap: .7rem; } #bus-seat-modal .seat-class-option input { width: 20px; height: 20px; margin: 0; accent-color: var(--ut-red, #d5101f); }
    .seat-class-option .scn { font-weight: 600; } .seat-class-option .scp { color: var(--clr-text-2); } .seat-class-option .scf { font-weight: 700; }
    .bs-total { display: flex; justify-content: space-between; align-items: baseline; margin-top: 1.2rem; } .bs-total b { font: 700 1.6rem 'Bricolage Grotesque', sans-serif; letter-spacing: -.02em; }
    .passenger-row { display: grid; grid-template-columns: 1fr 1fr; gap: .6rem; margin-bottom: .6rem; }

  </style>
  <?= ut_app_head() ?>
</head>
<body>
<?php $documentStarted = true; require_once __DIR__ . '/includes/header.php'; ?>

<section class="ut-lead">
  <div class="ut-wrap">
    <div class="ut-lead__top">
      <h1><?= $view === 'my-tickets' ? 'My bus tickets' : 'Bus tickets' ?></h1>
      <?php if ($view === 'my-tickets'): ?><a href="<?= BASE_URL ?>bus-tickets.php">Find a bus</a><?php else: ?><a href="<?= BASE_URL ?>bus-tickets.php?view=my-tickets">My tickets</a><?php endif; ?>
    </div>
    <?php if ($view === 'search') ut_finder('bus', ['Karonga', 'Mzuzu', 'Kasungu', 'Lilongwe', 'Mangochi', 'Zomba', 'Blantyre', 'Mulanje'], ['from' => $fromLoc, 'to' => $toLoc, 'date' => $date]); ?>
  </div>
</section>

<?php if ($view === 'my-tickets'): ?>
<div class="ut-wrap" style="padding-block: 2.5rem 5rem;">
  <?php if (!isLoggedIn()): ?>
    <p class="text-muted">Sign in to see your bus tickets.</p>
    <a class="btn btn-primary" href="<?= BASE_URL ?>login.php?redirect=<?= urlencode(BASE_URL . 'bus-tickets.php?view=my-tickets') ?>">Sign in</a>
  <?php elseif (!$myTickets): ?>
    <p class="text-muted">You don't have any bus tickets yet.</p>
    <a class="btn btn-primary" href="<?= BASE_URL ?>bus-tickets.php">Search for a route</a>
  <?php else: ?>
    <div style="display:flex;flex-direction:column;gap:1.5rem;">
    <?php foreach ($myTickets as $t): ?>
      <?= bt_render_ticket_card($t) ?>
    <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php else: ?>

<div class="ut-wrap" style="padding-block: 2.5rem 5rem;">
  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1.5rem;">
    <div>
      <h2 style="font-size:1.4rem;font-weight:800;margin:0;"><?= $fromLoc !== '' || $toLoc !== '' ? e(($fromLoc ?: 'Anywhere') . ' to ' . ($toLoc ?: 'anywhere')) : 'All departures' ?></h2>
      <p class="text-muted" style="margin:0.2rem 0 0;font-size:0.85rem;"><?= $date !== '' ? e(date('D, d M Y', strtotime($date))) . ', ' : '' ?><?= count($searchResult['departures']) ?> departure<?= count($searchResult['departures']) === 1 ? '' : 's' ?> found</p>
    </div>
  </div>

  <div>
    <?php if (!$searchResult['departures']): ?>
      <p class="text-muted">No scheduled departures match this search yet. Try a different route or date.</p>
    <?php endif; ?>
    <?php foreach ($searchResult['departures'] as $dep): ?>
      <?php
        $cheapest = null; foreach ($dep['seat_classes'] as $sc) if ($cheapest === null || $sc['price'] < $cheapest['price']) $cheapest = $sc;
        $seatsLeft = array_sum(array_column($dep['seat_classes'], 'remaining_seats'));
      ?>
      <article class="bt-trip">
        <?php if ($dep['image']): ?><img src="<?= e($dep['image']) ?>" alt="" loading="lazy"><?php endif; ?>
        <p class="bt-trip__when"><b><?= e(uthenga_local_time((string) $dep['departure_at'], 'H:i')) ?></b> <?= e(uthenga_local_time((string) $dep['departure_at'], 'D j M')) ?></p>
        <div class="bt-trip__what"><h3><?= e($dep['origin']) ?> to <?= e($dep['destination']) ?></h3><p><?= e($dep['operator']) ?><?= $dep['pickup_location'] ? ', leaves from ' . e($dep['pickup_location']) : '' ?></p>
          <p class="bt-trip__seats"><?php foreach ($dep['seat_classes'] as $sc): ?><span><?= e($sc['class_name']) ?> <?= ut_left((int) $sc['remaining_seats'], 'seat', 'bus.' . $dep['departure_id'] . ':' . $sc['departure_seat_id']) ?></span><?php endforeach; ?></p>
          <?php if (!empty($dep['customer_description'])): ?><p><?= e($dep['customer_description']) ?></p><?php endif; ?><?php if (!empty($dep['highlights'])): ?><p><?= e(implode(', ', $dep['highlights'])) ?></p><?php endif; ?></div>
        <p class="bt-trip__fare"><b><?= e(formatMWK((float) ($cheapest['price'] ?? 0))) ?></b></p>
        <button class="btn btn-primary" <?= $seatsLeft > 0 ? '' : 'disabled' ?> onclick='openSeatSelectionModal(<?= json_encode($dep, JSON_UNESCAPED_SLASHES | JSON_HEX_APOS) ?>)'><?= $seatsLeft > 0 ? 'Choose seats' : 'Sold out' ?></button>
      </article>
    <?php endforeach; ?>
    <?php require_once __DIR__ . '/includes/coaches.php'; echo ut_coach_routes($fromLoc, $toLoc); ?>
  </div>
</div>
<?php endif; ?>

<!-- SEAT CLASS SELECTION & BOOKING MODAL -->
<div class="modal-overlay" id="bus-seat-modal" role="dialog" aria-hidden="true" style="display:none;">
  <div class="modal" style="max-width: 520px;">
    <div class="modal-header">
      <div>
        <h3 id="bs-operator-name">Operator</h3>
        <div style="font-size:0.8rem;color:var(--clr-text-soft);" id="bs-route-name">Route</div>
      </div>
      <button class="modal-close" aria-label="Close" onclick="closeModal('bus-seat-modal')">&times;</button>
    </div>
    <div class="modal-body">
      <div id="bs-form-body">
        <h4>Which seat?</h4>
        <div id="bs-seat-classes"></div>

        <div class="form-group" style="margin-top:1rem;">
          <label class="form-label" for="bs-quantity">How many people?</label>
          <select id="bs-quantity" class="form-control"><?php for ($q = 1; $q <= 6; $q++): ?><option value="<?= $q ?>"><?= $q ?></option><?php endfor; ?></select>
        </div>
        <div id="bs-passenger-fields"></div>

        <p class="text-sm text-muted" style="margin:.75rem 0 0;">Seats are booked by class. The operator gives you your seat when you board.</p>

        <h4>Pay with</h4>
        <div id="bs-payment-methods"><div class="text-muted text-sm">Loading your payment methods…</div></div>

        <div class="bs-total">
          <span>To pay for <span id="bs-total-qty">1 seat</span></span>
          <b id="bs-total-fare">MK 0</b>
        </div>
        <div id="bs-error" class="alert alert-error" role="alert" style="margin-top:.8rem;display:none;"></div>
      </div>

      <div id="bs-confirm-state" style="display:none;">
        <h4 id="bs-confirm-message" role="status"></h4>
        <p id="bs-confirm-detail"></p>
      </div>
    </div>
    <div class="modal-footer" id="bs-modal-footer">
      <button class="btn btn-secondary" onclick="closeModal('bus-seat-modal')">Cancel</button>
      <button class="btn btn-primary" id="bs-pay-btn" onclick="purchaseBusTicket()">Pay</button>
    </div>
  </div>
</div>

<script>
(function () {
  var isLoggedIn = <?= isLoggedIn() ? 'true' : 'false' ?>;
  var loginUrl = <?= json_encode(BASE_URL . 'login.php?redirect=' . urlencode(BASE_URL . 'bus-tickets.php'), JSON_UNESCAPED_SLASHES) ?>;
  var purchaseApi = <?= json_encode(BASE_URL . 'api/tie/transport/purchase.php', JSON_UNESCAPED_SLASHES) ?>;
  var statusApi = <?= json_encode(BASE_URL . 'api/tie/transport/purchase-status.php', JSON_UNESCAPED_SLASHES) ?>;
  var paymentMethodsApi = <?= json_encode(BASE_URL . 'api/tie/transport/payment-methods.php', JSON_UNESCAPED_SLASHES) ?>;
  var paymentMethodsPageUrl = <?= json_encode(BASE_URL . 'payment-methods.php', JSON_UNESCAPED_SLASHES) ?>;
  var csrf = <?= json_encode($_SESSION['csrf_token'] ?? '', JSON_UNESCAPED_SLASHES) ?>;
  var currentDeparture = null;
  var selectedSeatClassId = null;
  var selectedPaymentMethodId = null;
  var pollTimer = null;


  window.openSeatSelectionModal = function (dep) {
    if (!isLoggedIn) { window.location.href = loginUrl; return; }
    currentDeparture = dep;
    document.getElementById('bs-operator-name').innerText = dep.operator;
    document.getElementById('bs-route-name').innerText = dep.title + ', leaves ' + new Date(dep.departure_at).toLocaleString('en-GB', { timeZone: 'Africa/Blantyre', weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
    renderSeatClasses();
    document.getElementById('bs-quantity').value = '1';
    renderPassengerFields();
    updateTotal();
    resetToForm();
    loadPaymentMethods();
    document.getElementById('bus-seat-modal').style.display = 'flex';
  };

  function resetToForm() {
    document.getElementById('bs-error').style.display = 'none';
    document.getElementById('bs-form-body').style.display = '';
    document.getElementById('bs-confirm-state').style.display = 'none';
    document.getElementById('bs-modal-footer').style.display = 'flex';
    if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
  }

  function showConfirmState(message, detail) {
    document.getElementById('bs-form-body').style.display = 'none';
    document.getElementById('bs-modal-footer').style.display = 'none';
    document.getElementById('bs-confirm-message').textContent = message;
    document.getElementById('bs-confirm-detail').innerHTML = detail;
    document.getElementById('bs-confirm-state').style.display = 'block';
  }

  function pollBookingStatus(bookingId) {
    if (pollTimer) clearInterval(pollTimer);
    pollTimer = setInterval(function () {
      fetch(statusApi + '?booking_id=' + encodeURIComponent(bookingId), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        if (!j || !j.success) return;
        if (j.result.payment_status === 'Paid') {
          clearInterval(pollTimer); pollTimer = null;
          showConfirmState('Payment received!', 'Your ticket is confirmed. <a href="' + <?= json_encode(BASE_URL . 'dashboard.php?tab=tickets', JSON_UNESCAPED_SLASHES) ?> + '">View your ticket</a>.');
        } else if (j.result.payment_status === 'Failed') {
          clearInterval(pollTimer); pollTimer = null;
          showConfirmState('Payment did not go through', 'Your seat has been released. You can try again with a different payment method.');
        }
      });
    }, 4000);
  }

  function loadPaymentMethods() {
    var wrap = document.getElementById('bs-payment-methods');
    var payBtn = document.getElementById('bs-pay-btn');
    fetch(paymentMethodsApi + '?action=list', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      var methods = (j && j.success) ? j.result.methods : [];
      if (!methods.length) {
        wrap.innerHTML = '<div class="glass-panel" style="padding:1rem;">You need a payment method before buying a ticket. <a href="' + paymentMethodsPageUrl + '">Add one now</a>.</div>';
        payBtn.disabled = true;
        selectedPaymentMethodId = null;
        return;
      }
      wrap.innerHTML = '';
      var chosen = Math.max(0, methods.findIndex(function (m) { return !!m.is_default; }));
      methods.forEach(function (m, i) {
        var isDefault = i === chosen;
        var label = document.createElement('label');
        label.className = 'seat-class-option' + (isDefault ? ' selected' : '');
        var title = m.channel === 'mobile_money' ? (m.operator_name + ', ' + m.mobile_number_masked) : (m.bank_name ? 'Bank transfer, ' + m.bank_name : 'Bank transfer');
        label.innerHTML = '<span><input type="radio" name="bs-payment-method" value="' + m.id + '" ' + (isDefault ? 'checked' : '') + '> <span class="scn">' + esc(title) + '</span></span>';
        label.querySelector('input').addEventListener('change', function () {
          document.querySelectorAll('#bs-payment-methods .seat-class-option').forEach(function (el) { el.classList.remove('selected'); });
          label.classList.add('selected');
          selectedPaymentMethodId = m.id;
        });
        wrap.appendChild(label);
        if (isDefault) selectedPaymentMethodId = m.id;
      });
      payBtn.disabled = false;
    }).catch(function () {
      wrap.innerHTML = '<div class="text-muted text-sm">Could not load payment methods. Refresh and try again.</div>';
      payBtn.disabled = true;
    });
  }

  function renderSeatClasses() {
    var wrap = document.getElementById('bs-seat-classes');
    wrap.innerHTML = '';
    currentDeparture.seat_classes.forEach(function (sc, i) {
      var label = document.createElement('label');
      label.className = 'seat-class-option' + (i === 0 ? ' selected' : '');
      label.innerHTML = '<span><input type="radio" name="bs-seat-class" value="' + sc.departure_seat_id + '" ' + (i === 0 ? 'checked' : '') + '> <span class="scn">' + esc(sc.class_name) + '</span> <span class="scp">' + sc.remaining_seats + ' left</span></span><span class="scf">MK ' + Number(sc.price).toLocaleString() + '</span>';
      label.querySelector('input').addEventListener('change', function () {
        document.querySelectorAll('#bs-seat-classes .seat-class-option').forEach(function (el) { el.classList.remove('selected'); });
        label.classList.add('selected');
        selectedSeatClassId = sc.departure_seat_id;
        updateTotal();
      });
      wrap.appendChild(label);
      if (i === 0) selectedSeatClassId = sc.departure_seat_id;
    });
    document.getElementById('bs-quantity').onchange = function () { renderPassengerFields(); updateTotal(); };
  }

  function renderPassengerFields() {
    var qty = Number(document.getElementById('bs-quantity').value);
    var wrap = document.getElementById('bs-passenger-fields');
    wrap.innerHTML = '';
    for (var i = 0; i < qty; i++) {
      var row = document.createElement('div');
      row.className = 'passenger-row';
      row.innerHTML = '<input type="text" class="form-control bs-p-name" placeholder="Passenger ' + (i + 1) + ' full name" required>' +
        '<input type="tel" class="form-control bs-p-phone" placeholder="Phone (optional)">';
      wrap.appendChild(row);
    }
    document.getElementById('bs-total-qty').innerText = qty + (qty === 1 ? ' seat' : ' seats');
  }

  function currentSeatClass() {
    return currentDeparture.seat_classes.find(function (sc) { return sc.departure_seat_id === selectedSeatClassId; });
  }
  function updateTotal() {
    var sc = currentSeatClass();
    var qty = Number(document.getElementById('bs-quantity').value);
    document.getElementById('bs-total-fare').innerText = 'MK ' + (sc ? (sc.price * qty).toLocaleString() : '0');
  }

  function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

  window.closeModal = function (id) { document.getElementById(id).style.display = 'none'; };

  window.purchaseBusTicket = function () {
    var names = Array.prototype.slice.call(document.querySelectorAll('.bs-p-name'));
    var phones = Array.prototype.slice.call(document.querySelectorAll('.bs-p-phone'));
    var passengers = names.map(function (n, i) { return { name: n.value.trim(), phone: phones[i].value.trim() || null }; });
    var errorEl = document.getElementById('bs-error');
    if (passengers.some(function (p) { return !p.name; })) { errorEl.textContent = 'Enter a name for every passenger.'; errorEl.style.display = 'block'; return; }
    if (!selectedPaymentMethodId) { errorEl.textContent = 'Add a payment method before purchasing a ticket.'; errorEl.style.display = 'block'; return; }
    var btn = document.getElementById('bs-pay-btn');
    btn.disabled = true; btn.textContent = 'One moment…';
    fetch(purchaseApi, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify({ departure_seat_id: selectedSeatClassId, quantity: passengers.length, passengers: passengers, payment_method_id: selectedPaymentMethodId }),
    }).then(function (r) { return r.json(); }).then(function (j) {
      if (!j || j.success !== true) throw new Error((j && j.error && j.error.message) || 'Could not start checkout.');
      var result = j.result;
      btn.disabled = false; btn.textContent = 'Pay';
      if (result.status === 'awaiting_mobile_confirmation') {
        showConfirmState('Check your phone', esc(result.instructions));
      } else if (result.status === 'awaiting_bank_transfer') {
        showConfirmState('Complete your bank transfer', 'Transfer <strong>MK ' + Number(result.amount).toLocaleString() + '</strong> to:<br>' +
          '<strong>' + esc(result.bank_name) + '</strong><br>Account: ' + esc(result.account_number) + '<br>Name: ' + esc(result.account_name));
      }
      pollBookingStatus(result.booking_id);
    }).catch(function (err) {
      errorEl.textContent = err.message; errorEl.style.display = 'block';
      btn.disabled = false; btn.textContent = 'Pay';
    });
  };
})();

document.querySelectorAll('.tc-qr[data-qr-payload]').forEach(function (el) {
  var payload = el.getAttribute('data-qr-payload');
  if (!payload || typeof qrcode === 'undefined') return;
  try { var qr = qrcode(0, 'M'); qr.addData(payload); qr.make(); el.innerHTML = qr.createSvgTag(2, 0); } catch (e) {}
});
</script>

<?php $pageFooterScripts = ['assets/js/home.js']; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
