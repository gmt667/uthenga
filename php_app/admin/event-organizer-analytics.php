<?php
/**
 * Uthenga — Event Organizer Analytics Dashboard
 * Shows sales performance, ticket revenue, promo code usage for organizer-owned events
 */
$pageTitle = 'Event Organizer Analytics';
$activeNav = 'event-analytics';

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/auth_check.php';
requireAdminPermission('reports.view');

// ── Filters ─────────────────────────────────────────────────────────────────
$organizerId = trim($_GET['organizer_id'] ?? '');
$period      = in_array($_GET['period'] ?? '30', ['7','30','90','365']) ? (int)($_GET['period'] ?? 30) : 30;
$eventId     = trim($_GET['event_id'] ?? '');

// ── Organizer list (vendors) ─────────────────────────────────────────────────
$organizers = dbQuery("
    SELECT DISTINCT u.id, u.name
    FROM users u
    INNER JOIN listings l ON l.vendor_id = u.id AND l.listing_type = 'event'
    WHERE u.role IN (?, ?)
    ORDER BY u.name ASC
", [ROLE_EVENT_ORG, ROLE_VENDOR]);

// ── Events filter list ───────────────────────────────────────────────────────
$eventsFilter = dbQuery("
    SELECT id, title, vendor_name FROM listings
    WHERE listing_type = 'event' AND is_active = 1
    " . ($organizerId ? " AND vendor_id = ?" : "") . "
    ORDER BY title ASC
    LIMIT 100
", $organizerId ? [$organizerId] : []);

// ── Date boundary ────────────────────────────────────────────────────────────
$since = date('Y-m-d', strtotime("-{$period} days"));

// ── Build WHERE clause fragments ─────────────────────────────────────────────
$whereParams = ["$since 00:00:00"];
$whereSQL = "b.created_at >= ?";

if ($eventId) {
    $whereSQL   .= " AND b.listing_id = ?";
    $whereParams[] = $eventId;
} elseif ($organizerId) {
    $whereSQL   .= " AND l.vendor_id = ?";
    $whereParams[] = $organizerId;
}

// ── Headline KPIs ─────────────────────────────────────────────────────────────
$totalBookings = (int)dbCount("
    SELECT COUNT(*) FROM bookings b
    LEFT JOIN listings l ON l.id = b.listing_id
    WHERE b.listing_type = 'event' AND $whereSQL
", $whereParams);

$totalRevenue = (float)(dbQueryOne("
    SELECT COALESCE(SUM(b.total_price), 0) AS rev FROM bookings b
    LEFT JOIN listings l ON l.id = b.listing_id
    WHERE b.listing_type = 'event' AND LOWER(b.payment_status) = 'paid' AND $whereSQL
", $whereParams)['rev'] ?? 0);

$paidBookings = (int)dbCount("
    SELECT COUNT(*) FROM bookings b
    LEFT JOIN listings l ON l.id = b.listing_id
    WHERE b.listing_type = 'event' AND LOWER(b.payment_status) = 'paid' AND $whereSQL
", $whereParams);

$cancelledBookings = (int)dbCount("
    SELECT COUNT(*) FROM bookings b
    LEFT JOIN listings l ON l.id = b.listing_id
    WHERE b.listing_type = 'event' AND LOWER(b.booking_status) = 'cancelled' AND $whereSQL
", $whereParams);

$avgTicketPrice = $paidBookings > 0 ? $totalRevenue / $paidBookings : 0;

// ── Top performing events ─────────────────────────────────────────────────────
$topEvents = dbQuery("
    SELECT b.listing_id, b.listing_title,
           COUNT(*) AS total_bookings,
           SUM(CASE WHEN LOWER(b.payment_status) = 'paid' THEN b.total_price ELSE 0 END) AS revenue
    FROM bookings b
    LEFT JOIN listings l ON l.id = b.listing_id
    WHERE b.listing_type = 'event' AND $whereSQL
    GROUP BY b.listing_id, b.listing_title
    ORDER BY revenue DESC
    LIMIT 10
", $whereParams);

// ── Daily revenue trend (chart data) ─────────────────────────────────────────
$dailyTrend = dbQuery("
    SELECT DATE(b.created_at) AS day, COUNT(*) AS bookings, SUM(b.total_price) AS revenue
    FROM bookings b
    LEFT JOIN listings l ON l.id = b.listing_id
    WHERE b.listing_type = 'event' AND LOWER(b.payment_status) = 'paid' AND $whereSQL
    GROUP BY DATE(b.created_at)
    ORDER BY day ASC
", $whereParams);

// ── Ticket type breakdown ─────────────────────────────────────────────────────
$ticketBreakdown = dbQuery("
    SELECT
        COALESCE(JSON_UNQUOTE(JSON_EXTRACT(b.details, '$.ticket_type')), 'Standard') AS ticket_type,
        COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(b.details, '$.quantity')) AS UNSIGNED), 1) AS quantity,
        b.total_price AS revenue
    FROM bookings b
    LEFT JOIN listings l ON l.id = b.listing_id
    WHERE b.listing_type = 'event' AND LOWER(b.payment_status) = 'paid' AND $whereSQL
", $whereParams);

$ticketTypeStats = ['Standard' => ['count' => 0, 'revenue' => 0.0], 'VIP' => ['count' => 0, 'revenue' => 0.0]];
foreach ($ticketBreakdown as $row) {
    $type = trim((string)($row['ticket_type'] ?? 'Standard')) ?: 'Standard';
    if (!isset($ticketTypeStats[$type])) {
        $ticketTypeStats[$type] = ['count' => 0, 'revenue' => 0.0];
    }
    $ticketTypeStats[$type]['count'] += (int)($row['quantity'] ?? 1);
    $ticketTypeStats[$type]['revenue'] += (float)($row['revenue'] ?? 0);
}

// ── Promo code usage ──────────────────────────────────────────────────────────
$hasPromoCodes = uthenga_table_exists('event_promo_codes');
$hasBookingPromo = uthenga_column_exists('bookings', 'promo_code');
$promoUsage = ($hasPromoCodes && $hasBookingPromo) ? dbQuery("
    SELECT p.code, p.discount_type, p.discount_value,
           COUNT(b.id) AS uses, COALESCE(SUM(b.discount_amount), 0) AS total_discount,
           COALESCE(SUM(b.total_price), 0) AS gross_rev
    FROM event_promo_codes p
    LEFT JOIN bookings b ON b.promo_code = p.code AND LOWER(b.payment_status) = 'paid'
    GROUP BY p.code, p.discount_type, p.discount_value
    ORDER BY uses DESC
    LIMIT 20
") : [];

// ── Recent bookings ───────────────────────────────────────────────────────────
$recentBookings = dbQuery("
    SELECT
        b.id, b.listing_title, b.customer_name,
        COALESCE(b.quantity, 1) AS quantity,
        b.total_price, b.payment_status,
        COALESCE(b.payment_gateway, '—') AS gateway,
        b.created_at,
        " . ($hasBookingPromo ? "b.promo_code AS coupon_code," : "NULL AS coupon_code,") . "
        COALESCE(b.discount_amount, 0) AS discount
    FROM bookings b
    LEFT JOIN listings l ON l.id = b.listing_id
    WHERE b.listing_type = 'event' AND $whereSQL
    ORDER BY b.created_at DESC
    LIMIT 50
", $whereParams);

require_once __DIR__ . '/includes/admin_header.php';
require_once __DIR__ . '/../includes/vendor_workspace.php';
?>

<style>
  .analytics-kpi-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(180px,1fr)); gap:1.25rem; margin-bottom:2rem; }
  .kpi-card { background:var(--clr-surface); border:1px solid var(--clr-border); border-radius:var(--radius-lg); padding:1.25rem 1.5rem; }
  .kpi-label { font-size:0.73rem; font-weight:600; text-transform:uppercase; letter-spacing:.05em; color:var(--clr-text-soft); margin-bottom:.35rem; }
  .kpi-value { font-size:1.7rem; font-weight:800; color:var(--clr-accent); line-height:1.1; }
  .kpi-sub   { font-size:0.73rem; color:var(--clr-text-soft); margin-top:.25rem; }
  .analytics-chart-grid { display:grid; grid-template-columns:1fr 340px; gap:1.5rem; margin-bottom:2rem; }
  .chart-card { background:var(--clr-surface); border:1px solid var(--clr-border); border-radius:var(--radius-lg); padding:1.5rem; }
  .section-heading { font-size:1rem; font-weight:700; margin-bottom:1.25rem; padding-bottom:.5rem; border-bottom:1px solid var(--clr-border); display:flex; align-items:center; gap:.5rem; }
  canvas { max-width:100%; }
  .promo-badge { display:inline-flex; align-items:center; gap:.3rem; padding:.2rem .55rem; border-radius:100px; font-size:.72rem; font-weight:700; background:rgba(6,182,212,.12); color:var(--clr-primary); border:1px solid rgba(6,182,212,.25); }
  @media(max-width:900px){ .analytics-chart-grid{grid-template-columns:1fr;} }
  .filter-bar { background:var(--clr-surface); border:1px solid var(--clr-border); border-radius:var(--radius-lg); padding:1rem 1.5rem; margin-bottom:1.5rem; display:flex; gap:1rem; align-items:flex-end; flex-wrap:wrap; }
  .filter-bar .form-group { margin:0; min-width:160px; }
  .progress-bar-wrap { height:6px; background:var(--clr-surface2); border-radius:3px; overflow:hidden; margin-top:4px; }
  .progress-bar-fill { height:100%; background:var(--clr-primary); border-radius:3px; }
</style>

<main class="dashboard-main">
  <div class="dashboard-content-area">
    <div style="display:flex;align-items:center;gap:1rem;margin-bottom:2rem;flex-wrap:wrap;">
      <div>
        <h1 style="font-size:1.5rem;font-weight:800;margin:0;display:flex;align-items:center;gap:0.5rem;"><?= admin_icon_svg('chart') ?> Event Organizer Analytics</h1>
        <div class="text-sm text-muted" style="margin-top:.25rem;">How events are selling.</div>
      </div>
      <a href="<?= BASE_URL ?>admin/event_report.php" class="btn btn-secondary btn-sm" style="margin-left:auto;">Event reports</a>
    </div>

    <!-- Filter Bar -->
    <form method="GET" class="filter-bar">
      <div class="form-group">
        <label class="form-label" for="period-filter">Period</label>
        <select name="period" id="period-filter" class="form-control" onchange="this.form.submit()">
          <option value="7"   <?= $period==7   ? 'selected':'' ?>>Last 7 days</option>
          <option value="30"  <?= $period==30  ? 'selected':'' ?>>Last 30 days</option>
          <option value="90"  <?= $period==90  ? 'selected':'' ?>>Last 90 days</option>
          <option value="365" <?= $period==365 ? 'selected':'' ?>>Last 12 months</option>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label" for="organizer-filter">Organiser</label>
        <select name="organizer_id" id="organizer-filter" class="form-control" onchange="this.form.submit()">
          <option value="">All organisers</option>
          <?php foreach ($organizers as $org): ?>
            <option value="<?= e($org['id']) ?>" <?= $organizerId === $org['id'] ? 'selected' : '' ?>>
              <?= e($org['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label" for="event-filter">Event</label>
        <select name="event_id" id="event-filter" class="form-control" onchange="this.form.submit()">
          <option value="">All Events</option>
          <?php foreach ($eventsFilter as $ev): ?>
            <option value="<?= e($ev['id']) ?>" <?= $eventId === $ev['id'] ? 'selected' : '' ?>>
              <?= e(mb_strimwidth($ev['title'], 0, 45, '…')) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </form>

    <!-- KPI Cards -->
    <div class="analytics-kpi-grid">
      <div class="kpi-card">
        <div class="kpi-label">Bookings</div>
        <div class="kpi-value"><?= number_format($totalBookings) ?></div>
        <div class="kpi-sub">In the last <?= $period ?> days</div>
      </div>
      <div class="kpi-card">
        <div class="kpi-label">Paid</div>
        <div class="kpi-value"><?= number_format($paidBookings) ?></div>
        <div class="kpi-sub"><?= $totalBookings > 0 ? round($paidBookings / $totalBookings * 100) : 0 ?>% of all bookings</div>
      </div>
      <div class="kpi-card">
        <div class="kpi-label">Money taken</div>
        <div class="kpi-value" style="font-size:1.3rem;"><?= formatMWK($totalRevenue) ?></div>
        <div class="kpi-sub">Paid bookings only</div>
      </div>
      <div class="kpi-card">
        <div class="kpi-label">Average booking</div>
        <div class="kpi-value" style="font-size:1.3rem;"><?= formatMWK($avgTicketPrice) ?></div>
        <div class="kpi-sub">For each paid booking</div>
      </div>
      <div class="kpi-card">
        <div class="kpi-label">Cancellations</div>
        <div class="kpi-value" style="color:var(--clr-red);"><?= number_format($cancelledBookings) ?></div>
        <div class="kpi-sub"><?= $totalBookings > 0 ? round($cancelledBookings / $totalBookings * 100) : 0 ?>% of all bookings</div>
      </div>
    </div>

    <!-- Charts Row -->
    <div class="analytics-chart-grid">
      <div class="chart-card">
        <div class="section-heading"><?= admin_icon_svg('chart') ?> Money taken, day by day</div>
        <?php $days = array_fill_keys(array_map(static fn(int $d): string => date('Y-m-d', strtotime("-$d days")), range($period - 1, 0)), 0.0);
        foreach ($dailyTrend as $r) if (isset($days[$r['day']])) $days[$r['day']] = (float) $r['revenue']; ?>
        <?= array_sum($days) > 0 ? vendor_sales_chart($days) : '<p class="text-muted">No money taken in this time.</p>' ?>
      </div>
      <div class="chart-card">
        <div class="section-heading"><?= uthenga_public_icon_svg('ticket') ?> Ticket Types</div>
        <div>
          <?php foreach ($ticketTypeStats as $ttype => $tdata): ?>
            <?php if ($tdata['count'] > 0): ?>
            <div style="display:flex;align-items:center;justify-content:space-between;padding:.35rem 0;border-bottom:1px solid var(--clr-border);font-size:.85rem;">
              <span><?= e($ttype) ?></span>
              <span class="text-muted"><?= number_format($tdata['count']) ?> sold · <?= formatMWK($tdata['revenue']) ?></span>
            </div>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <section class="chart-card" style="margin-bottom:2rem">
      <h2 class="section-heading">Events that took the most</h2>
      <?php if (!$topEvents): ?><p class="text-muted">No event bookings in this time.</p><?php else: ?>
      <div class="table-responsive"><table class="admin-table"><thead><tr><th>Event</th><th>Bookings</th><th>Money taken</th></tr></thead><tbody>
        <?php foreach ($topEvents as $ev): ?><tr><td><strong><?= e((string) $ev['listing_title']) ?></strong></td><td><?= number_format((int) $ev['total_bookings']) ?></td><td class="nowrap"><?= formatMWK((float) $ev['revenue']) ?></td></tr><?php endforeach; ?>
      </tbody></table></div><?php endif; ?>
    </section>

    <?php if ($promoUsage): ?>
    <section class="chart-card" style="margin-bottom:2rem">
      <h2 class="section-heading">Discount codes</h2>
      <div class="table-responsive"><table class="admin-table"><thead><tr><th>Code</th><th>Used</th><th>Taken off</th><th>Sales with it</th></tr></thead><tbody>
        <?php foreach ($promoUsage as $promo): ?><tr>
          <td><strong><?= e((string) $promo['code']) ?></strong> <span class="text-muted"><?= $promo['discount_type'] === 'percentage' ? e((string) $promo['discount_value']) . '%' : formatMWK((float) $promo['discount_value']) ?> off</span></td>
          <td><?= number_format((int) $promo['uses']) ?></td><td class="nowrap"><?= formatMWK((float) ($promo['total_discount'] ?? 0)) ?></td><td class="nowrap"><?= formatMWK((float) ($promo['gross_rev'] ?? 0)) ?></td>
        </tr><?php endforeach; ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <!-- Recent Bookings -->
    <div class="chart-card">
      <div class="section-heading"><?= uthenga_public_icon_svg('calendar') ?> Recent Event Bookings</div>
      <?php if (!$recentBookings): ?><p class="text-muted">No event bookings in this time.</p><?php else: ?>
      <div class="table-responsive"><table class="admin-table"><thead><tr><th>Event</th><th>Customer</th><th>Booked</th><th>Amount</th><th>Payment</th></tr></thead><tbody>
        <?php foreach ($recentBookings as $b): ?><tr>
          <td><strong><?= e((string) $b['listing_title']) ?></strong></td>
          <td><?= e((string) ($b['customer_name'] ?? '')) ?></td>
          <td class="text-muted"><?= e(office_when($b['created_at'])) ?></td>
          <td class="nowrap"><?= formatMWK((float) $b['total_price']) ?></td>
          <td><span class="badge <?= strtolower((string) $b['payment_status']) === 'paid' ? 'badge-approved' : 'badge-pending' ?>"><?= e(ucfirst(strtolower((string) $b['payment_status']))) ?></span></td>
        </tr><?php endforeach; ?>
      </tbody></table></div><?php endif; ?>
    </div>
  </div>
</main>
<?php require_once __DIR__ . '/includes/admin_footer.php';
