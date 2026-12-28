<?php
/**
 * Browser return point for TIE PayChangu checkout.
 * A return is never treated as payment proof: this page reads only the
 * authenticated user's server-owned intent status, which is updated after
 * signed webhook receipt and provider verification.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/tie/bootstrap.php';

$pageTitle = 'Payment status';
$pageStyles = ['assets/css/workspace.css'];
$activeNav = 'trip-planner';
$intentId = trim((string) ($_GET['payment_intent_id'] ?? ''));
$isBusBooking = preg_match('/^BKG-[A-F0-9]{12}$/', $intentId) === 1;
$isSale = preg_match('/^UTH-[A-Z0-9]{4,28}$/', $intentId) === 1; // tickets, rooms, tours, drinks and scan to pay
$validIntentId = $isBusBooking || $isSale || preg_match('/^[a-f0-9-]{36}$/i', $intentId) === 1;
$signedIn = isLoggedIn();
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>

<main class="py-page">
  <section class="py-slip" aria-live="polite">
    <h1>Checking your payment</h1>
    <?php if (!$validIntentId): ?>
      <p>We do not know that payment number. Your tickets and payments are in your account.</p>
      <a class="btn btn-primary" href="<?= BASE_URL ?>dashboard.php?tab=payments">Your payments</a>
    <?php elseif (!$signedIn): ?>
      <p>Sign in with the account you paid from and we will show you how it went.</p>
      <a class="btn btn-primary" href="<?= BASE_URL ?>login.php?redirect=<?= urlencode($_SERVER['REQUEST_URI'] ?? BASE_URL . 'tie-payment-return.php') ?>">Sign in to continue</a>
    <?php else: ?>
      <p id="payment-status-message">Waiting for verified confirmation from PayChangu…</p>
      <p id="payment-status-detail" class="text-muted"></p>
      <div id="payment-status-actions" style="margin-top:1.25rem;"></div>
    <?php endif; ?>
  </section>
</main>

<?php if ($isSale && $signedIn): ?>
<script>
(() => {
  const ref = <?= json_encode($intentId) ?>, base = <?= json_encode(BASE_URL, JSON_UNESCAPED_SLASHES) ?>;
  const say = document.getElementById('payment-status-message'), more = document.getElementById('payment-status-detail'), next = document.getElementById('payment-status-actions');
  const link = (to, text, main) => { const a = document.createElement('a'); a.href = base + to; a.textContent = text; a.className = 'btn ' + (main ? 'btn-primary' : 'btn-secondary'); a.style.marginBottom = '.6rem'; next.append(a); };
  let tries = 0;
  const look = async () => {
    let r = null;
    try { r = await (await fetch(base + 'api/payment/process.php?action=check_status&intent_ref=' + encodeURIComponent(ref), { credentials: 'same-origin' })).json(); } catch (e) { r = { pending: true }; }
    if (r.success) {
      document.querySelector('main h1').textContent = 'Paid. Thank you';
      say.textContent = 'Your payment of MK ' + Number(r.intent.gross_amount).toLocaleString() + ' came through.';
      link(r.intent.service_type === 'shop' ? 'shop-orders.php' : r.intent.service_type === 'request' ? 'dashboard.php?tab=payments' : 'dashboard.php', r.intent.service_type === 'shop' ? 'See your order' : r.intent.service_type === 'request' ? 'Your payments' : 'See your tickets', true);
      if (r.receipt_number) link('payments/receipt.php?receipt=' + encodeURIComponent(r.receipt_number), 'Receipt');
    } else if (!r.pending && r.status !== 'pending') {
      document.querySelector('main h1').textContent = r.needs_review ? 'We need to look at this payment' : 'This payment did not go through';
      say.textContent = r.needs_review ? r.error : 'You have not been charged. You can try again from your tickets.';
      link(r.needs_review ? 'support.php' : 'dashboard.php', r.needs_review ? 'Ask us about it' : 'Your tickets', true);
    } else if (++tries < 40) setTimeout(look, 3000);
    else { say.textContent = 'We are still waiting to hear from PayChangu. You can close this page. We will tell you when it comes through.'; more.textContent = 'Payment number ' + ref; link('dashboard.php', 'Your tickets', true); }
  };
  say.textContent = 'This takes a few seconds.';
  look();
})();
</script>
<?php endif; ?>
<?php if ($validIntentId && $signedIn && !$isBusBooking && !$isSale): ?>
<script>
(() => {
  const intentId = <?= json_encode($intentId, JSON_UNESCAPED_SLASHES) ?>;
  const baseUrl = <?= json_encode(BASE_URL, JSON_UNESCAPED_SLASHES) ?>;
  const message = document.getElementById('payment-status-message');
  const detail = document.getElementById('payment-status-detail');
  const actions = document.getElementById('payment-status-actions');
  let attempts = 0;
  const complete = new Set(['BOOKED', 'FAILED', 'CANCELLED', 'REFUND_REQUIRED', 'REFUNDED', 'MANUAL_REVIEW']);
  const showPlan = () => { actions.innerHTML = '<a class="btn btn-primary" href="' + baseUrl + 'trip-planner.php">Plan a trip</a>'; };
  const check = async () => {
    attempts += 1;
    try {
      const response = await fetch(baseUrl + 'api/tie/payments/status.php?payment_intent_id=' + encodeURIComponent(intentId), {credentials: 'same-origin'});
      const data = await response.json();
      if (!response.ok || !data.success) throw new Error('status_unavailable');
      const payment = data.payment_intent || {};
      const state = String(payment.status || 'PAYMENT_PENDING');
      detail.textContent = 'Payment status: ' + state.replaceAll('_', ' ').toLowerCase() + '.';
      if (state === 'BOOKED') {
        message.textContent = 'Payment verified — your booking is confirmed.';
        showPlan();
        return;
      }
      if (complete.has(state)) {
        message.textContent = state === 'REFUND_REQUIRED' ? 'Your payment needs support review before the booking can be completed.' : 'This payment was not completed.';
        showPlan();
        return;
      }
      message.textContent = 'We are waiting for verified confirmation from PayChangu…';
      if (attempts < 8) window.setTimeout(check, 3000);
      else { message.textContent = 'Payment confirmation is still processing. You can safely return to your trip planner and check again shortly.'; showPlan(); }
    } catch (_) {
      message.textContent = 'We could not retrieve the payment status right now. No booking has been assumed.';
      showPlan();
    }
  };
  check();
})();
</script>
<?php endif; ?>

<?php if ($isBusBooking && $signedIn): ?>
<script>
(() => {
  const bookingId = <?= json_encode($intentId, JSON_UNESCAPED_SLASHES) ?>;
  const baseUrl = <?= json_encode(BASE_URL, JSON_UNESCAPED_SLASHES) ?>;
  const message = document.getElementById('payment-status-message');
  const detail = document.getElementById('payment-status-detail');
  const actions = document.getElementById('payment-status-actions');
  let attempts = 0;
  const showTickets = () => { actions.innerHTML = '<a class="btn btn-primary" href="' + baseUrl + 'bus-tickets.php?view=my-tickets">View my tickets</a> <a class="btn btn-secondary" href="' + baseUrl + 'transport.php">Back to Transport</a>'; };
  const check = async () => {
    attempts += 1;
    try {
      const response = await fetch(baseUrl + 'api/tie/transport/purchase-status.php?booking_id=' + encodeURIComponent(bookingId), { credentials: 'same-origin' });
      const data = await response.json();
      if (!response.ok || !data.success) throw new Error('status_unavailable');
      const result = data.result || {};
      detail.textContent = 'Payment status: ' + String(result.payment_status || 'Pending').toLowerCase() + '.';
      if (result.payment_status === 'Paid') { message.textContent = 'Payment verified — your ticket' + (result.tickets.length > 1 ? 's are' : ' is') + ' ready.'; showTickets(); return; }
      if (result.payment_status === 'Failed') { message.textContent = 'This payment was not completed. Your seat has been released.'; showTickets(); return; }
      message.textContent = 'We are waiting for verified confirmation from PayChangu…';
      if (attempts < 8) window.setTimeout(check, 3000);
      else { message.textContent = 'Payment confirmation is still processing. Check My Tickets again shortly.'; showTickets(); }
    } catch (_) {
      message.textContent = 'We could not retrieve the payment status right now. No ticket has been assumed.';
      showTickets();
    }
  };
  check();
})();
</script>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
