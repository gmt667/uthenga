<?php
/**
 * Uthenga - Admin Transactions Ledger
 */
$pageTitle = 'Transaction Ledger';
$activeNav = 'admin-transactions';

require_once __DIR__ . '/includes/admin_header.php';
require_once __DIR__ . '/../includes/vendor_workspace.php';

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    office_drop_page();
    $expStatus  = strtolower($_GET['status'] ?? 'all');
    $expGateway = trim($_GET['gateway'] ?? 'all');
    $expSearch  = trim($_GET['q'] ?? '');
    $expFrom    = $_GET['date_from'] ?? '';
    $expTo      = $_GET['date_to'] ?? '';

    $expWhere  = ['1=1'];
    $expParams = [];
    if ($expStatus !== 'all') {
        $expWhere[] = 'LOWER(t.status) = ?';
        $expParams[] = $expStatus;
    }
    if ($expGateway !== 'all') {
        $expWhere[] = 'COALESCE(t.gateway_name, "") = ?';
        $expParams[] = $expGateway;
    }
    if ($expSearch !== '') {
        $expWhere[] = '(t.transaction_reference LIKE ? OR CAST(t.booking_id AS CHAR) LIKE ? OR CAST(t.user_id AS CHAR) LIKE ? OR b.booking_code LIKE ? OR u.name LIKE ? OR u.email LIKE ?)';
        $expParams[] = "%$expSearch%";
        $expParams[] = "%$expSearch%";
        $expParams[] = "%$expSearch%";
        $expParams[] = "%$expSearch%";
        $expParams[] = "%$expSearch%";
        $expParams[] = "%$expSearch%";
    }
    if ($expFrom) {
        $expWhere[] = 'DATE(t.created_at) >= ?';
        $expParams[] = $expFrom;
    }
    if ($expTo) {
        $expWhere[] = 'DATE(t.created_at) <= ?';
        $expParams[] = $expTo;
    }

    $expRows = dbQuery(
        'SELECT t.id, t.transaction_reference, t.booking_id, t.user_id, t.amount, t.gateway_name, t.transaction_type, t.status, t.created_at, b.booking_code, u.name AS customer_name, u.email AS customer_email
         FROM transactions t
         LEFT JOIN bookings b ON b.id = t.booking_id
         LEFT JOIN users u ON u.id = t.user_id
         WHERE ' . implode(' AND ', $expWhere) . '
         ORDER BY t.created_at DESC',
        $expParams
    );

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="transactions_' . date('Y-m-d') . '.csv"');
    $fp = fopen('php://output', 'w');
    fputcsv($fp, ['Transaction ID', 'Reference', 'Booking ID', 'Booking Code', 'Customer ID', 'Customer Name', 'Customer Email', 'Amount (MWK)', 'Gateway', 'Type', 'Status', 'Date']);
    foreach ($expRows as $r) {
        fputcsv($fp, [
            $r['id'],
            $r['transaction_reference'],
            $r['booking_id'],
            $r['booking_code'],
            $r['user_id'],
            $r['customer_name'],
            $r['customer_email'],
            number_format((float)$r['amount'], 2, '.', ''),
            $r['gateway_name'],
            $r['transaction_type'] ?? '',
            txStatusLabel((string) $r['status']),
            $r['created_at'],
        ]);
    }
    fclose($fp);
    exit;
}

$kpi = [
    'cleared_amount' => (float)(dbQueryOne("SELECT COALESCE(SUM(amount),0) AS v FROM transactions WHERE LOWER(status) IN ('success','paid')")['v'] ?? 0),
    'cleared_count'  => (int)(dbQueryOne("SELECT COUNT(*) AS v FROM transactions WHERE LOWER(status) IN ('success','paid')")['v'] ?? 0),
    'pending_amount' => (float)(dbQueryOne("SELECT COALESCE(SUM(amount),0) AS v FROM transactions WHERE LOWER(status)='pending'")['v'] ?? 0),
    'pending_count'  => (int)(dbQueryOne("SELECT COUNT(*) AS v FROM transactions WHERE LOWER(status)='pending'")['v'] ?? 0),
    'failed_amount'  => (float)(dbQueryOne("SELECT COALESCE(SUM(amount),0) AS v FROM transactions WHERE LOWER(status)='failed'")['v'] ?? 0),
    'failed_count'   => (int)(dbQueryOne("SELECT COUNT(*) AS v FROM transactions WHERE LOWER(status)='failed'")['v'] ?? 0),
    'refunded_amount'=> (float)(dbQueryOne("SELECT COALESCE(SUM(amount),0) AS v FROM transactions WHERE LOWER(status)='refunded'")['v'] ?? 0),
    'refunded_count' => (int)(dbQueryOne("SELECT COUNT(*) AS v FROM transactions WHERE LOWER(status)='refunded'")['v'] ?? 0),
    'total_count'    => (int)(dbQueryOne("SELECT COUNT(*) AS v FROM transactions")['v'] ?? 0),
];

$filterStatus  = strtolower($_GET['status'] ?? 'all');
$filterGateway = trim($_GET['gateway'] ?? 'all');
$search        = trim($_GET['q'] ?? '');
$dateFrom      = $_GET['date_from'] ?? '';
$dateTo        = $_GET['date_to'] ?? '';
$page          = max(1, (int)($_GET['page'] ?? 1));
$perPage       = 20;

$where  = ['1=1'];
$params = [];
if ($filterStatus !== 'all') {
    if ($filterStatus === 'success') {
        $where[] = 'LOWER(t.status) IN (\'success\', \'paid\')';
    } else {
        $where[] = 'LOWER(t.status) = ?';
        $params[] = $filterStatus;
    }
}
if ($filterGateway !== 'all') {
    $where[] = 'COALESCE(t.gateway_name, "") = ?';
    $params[] = $filterGateway;
}
if ($search !== '') {
    $where[] = '(t.transaction_reference LIKE ? OR CAST(t.booking_id AS CHAR) LIKE ? OR CAST(t.user_id AS CHAR) LIKE ? OR b.booking_code LIKE ? OR u.name LIKE ? OR u.email LIKE ?)';
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
if ($dateFrom !== '') {
    $where[] = 'DATE(t.created_at) >= ?';
    $params[] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = 'DATE(t.created_at) <= ?';
    $params[] = $dateTo;
}

$whereStr   = implode(' AND ', $where);
$totalCount = dbCount("SELECT COUNT(*) FROM transactions t LEFT JOIN bookings b ON b.id = t.booking_id LEFT JOIN users u ON u.id = t.user_id WHERE $whereStr", $params);
$totalPages = max(1, (int)ceil($totalCount / $perPage));
$offset     = ($page - 1) * $perPage;

$txns = dbQuery(
    "SELECT t.id, t.transaction_reference, t.booking_id, t.user_id, t.amount, t.gateway_name, t.transaction_type, t.status, t.created_at, t.updated_at,
            b.booking_code, b.reference_name, u.name AS customer_name, u.email AS customer_email
     FROM transactions t
     LEFT JOIN bookings b ON b.id = t.booking_id
     LEFT JOIN users u ON u.id = t.user_id
     WHERE $whereStr
     ORDER BY t.created_at DESC
     LIMIT $perPage OFFSET $offset",
    $params
);

$gatewayOptions = dbQuery(
    "SELECT DISTINCT gateway_name
     FROM transactions
     WHERE gateway_name IS NOT NULL AND gateway_name <> ''
     ORDER BY gateway_name"
);

function txStatusBadge(string $s): string {
    return match (strtolower($s)) {
        'success' => 'badge-approved',
        'refunded' => 'badge-refunded',
        'failed' => 'badge-cancelled',
        default => 'badge-pending',
    };
}

function txStatusLabel(string $status): string {
    return match (strtolower(trim($status))) {
        'success', 'paid' => 'Successful',
        'pending' => 'Pending',
        'failed' => 'Failed',
        'refunded' => 'Refunded',
        'authorized' => 'Authorized',
        'processing' => 'Processing',
        default => ucwords(str_replace(['_', '-'], ' ', strtolower(trim($status)))),
    };
}

function txStatusHint(string $status): string {
    return match (strtolower(trim($status))) {
        'success', 'paid' => 'The transaction has cleared successfully.',
        'pending' => 'The payment is waiting for confirmation.',
        'failed' => 'The payment did not complete.',
        'refunded' => 'The payment was returned to the customer.',
        'authorized' => 'The payment has been authorized and is awaiting settlement.',
        'processing' => 'The payment is being processed.',
        default => 'Current transaction status.',
    };
}

function paginationQs(array $base, int $page): string {
    $base['page'] = $page;
    return '?' . http_build_query($base);
}

$filterQs = array_filter([
    'status'    => $filterStatus !== 'all' ? $filterStatus : null,
    'gateway'   => $filterGateway !== 'all' ? $filterGateway : null,
    'q'         => $search !== '' ? $search : null,
    'date_from' => $dateFrom !== '' ? $dateFrom : null,
    'date_to'   => $dateTo !== '' ? $dateTo : null,
]);
?>

<div class="page-header">
  <div>
    <h1 class="page-title"><?= admin_icon_svg('credit-card') ?> Transaction Ledger</h1>
    <p class="text-muted">Payments that came through online payment. Bookings paid another way are under Bookings.</p>
  </div>
  <div class="dashboard-head-meta">
    <a href="<?= 'transactions.php?' . http_build_query(array_merge($filterQs, ['export' => 'csv'])) ?>" class="btn btn-secondary btn-sm" id="txn-export-csv">
      <?= admin_icon_svg('download') ?> Export CSV
    </a>
    <a href="payments.php" class="btn btn-ghost btn-sm" id="txn-goto-payments"><?= admin_icon_svg('settings') ?> Payments</a>
  </div>
</div>

<?php $byDay = array_fill_keys(array_map(static fn(int $d): string => date('Y-m-d', strtotime("-$d days")), range(29, 0)), 0.0); foreach (dbQuery("SELECT DATE(created_at) AS d, SUM(amount) AS m FROM transactions WHERE LOWER(status) IN ('success','paid') AND created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) GROUP BY DATE(created_at)") as $r) if (isset($byDay[$r['d']])) $byDay[$r['d']] = (float) $r['m']; ?>
<div class="txn-kpi-grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1rem;margin-bottom:2rem;">
  <div class="glass-panel animate-in txn-kpi-card" style="padding:1.25rem;border-left:4px solid var(--clr-success,#22c55e);">
    <div style="font-size:0.75rem;color:var(--clr-text-muted);margin-bottom:0.35rem;">Went through</div>
    <div style="font-size:1.5rem;font-weight:800;color:var(--clr-success,#22c55e);"><?= formatMWK($kpi['cleared_amount']) ?></div>
    <div class="text-xs text-muted"><?= number_format($kpi['cleared_count']) ?> transaction<?= $kpi['cleared_count'] !== 1 ? 's' : '' ?></div>
  </div>
  <div class="glass-panel animate-in txn-kpi-card" style="padding:1.25rem;border-left:4px solid var(--clr-warning,#f59e0b);">
    <div style="font-size:0.75rem;color:var(--clr-text-muted);margin-bottom:0.35rem;">Waiting</div>
    <div style="font-size:1.5rem;font-weight:800;color:var(--clr-warning,#f59e0b);"><?= formatMWK($kpi['pending_amount']) ?></div>
    <div class="text-xs text-muted"><?= number_format($kpi['pending_count']) ?> transaction<?= $kpi['pending_count'] !== 1 ? 's' : '' ?></div>
  </div>
  <div class="glass-panel animate-in txn-kpi-card" style="padding:1.25rem;border-left:4px solid var(--clr-danger,#ef4444);">
    <div style="font-size:0.75rem;color:var(--clr-text-muted);margin-bottom:0.35rem;">Failed</div>
    <div style="font-size:1.5rem;font-weight:800;color:var(--clr-danger,#ef4444);"><?= formatMWK($kpi['failed_amount']) ?></div>
    <div class="text-xs text-muted"><?= number_format($kpi['failed_count']) ?> transaction<?= $kpi['failed_count'] !== 1 ? 's' : '' ?></div>
  </div>
  <div class="glass-panel animate-in txn-kpi-card" style="padding:1.25rem;border-left:4px solid var(--clr-cyan,#06b6d4);">
    <div style="font-size:0.75rem;color:var(--clr-text-muted);margin-bottom:0.35rem;">Given back</div>
    <div style="font-size:1.5rem;font-weight:800;color:var(--clr-cyan,#06b6d4);"><?= formatMWK($kpi['refunded_amount']) ?></div>
    <div class="text-xs text-muted"><?= number_format($kpi['refunded_count']) ?> transaction<?= $kpi['refunded_count'] !== 1 ? 's' : '' ?></div>
  </div>
  <div class="glass-panel animate-in txn-kpi-card" style="padding:1.25rem;border-left:4px solid var(--clr-accent,#7c3aed);">
    <div style="font-size:0.75rem;color:var(--clr-text-muted);margin-bottom:0.35rem;">All payments</div>
    <div style="font-size:1.5rem;font-weight:800;color:var(--clr-accent,#7c3aed);"><?= number_format($kpi['total_count']) ?></div>
    <div class="text-xs text-muted">online payments</div>
  </div>
</div>

<?php if (array_sum($byDay) > 0): ?><section style="margin-bottom:2rem"><h2>Received online, last 30 days</h2><?= vendor_sales_chart($byDay) ?></section><?php endif; ?>
<div class="glass-panel animate-in" style="padding:1.5rem;">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem;flex-wrap:wrap;gap:0.5rem;">
    <h3 style="font-size:1.1rem;margin:0;display:flex;align-items:center;gap:0.5rem;"><?= admin_icon_svg('report') ?> Each payment</h3>
    <span class="text-xs text-muted">Showing <strong><?= number_format(count($txns)) ?></strong> of <strong><?= number_format($totalCount) ?></strong> results</span>
  </div>

  <form method="get" class="ws-filter pay-find">
    <label>Find<input class="form-control" type="search" name="q" placeholder="Payment, booking or name" value="<?= e($search) ?>"></label>
    <label>State<select class="form-control" name="status"><?php foreach (['all' => 'All', 'success' => 'Went through', 'pending' => 'Waiting', 'failed' => 'Failed', 'refunded' => 'Given back'] as $k => $l): ?><option value="<?= $k ?>" <?= $filterStatus === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
    <label>Paid with<select class="form-control" name="gateway"><option value="all">All</option><?php foreach ($gatewayOptions as $gwRow): $gw = (string) ($gwRow['gateway_name'] ?? ''); ?><option value="<?= e($gw) ?>" <?= $filterGateway === $gw ? 'selected' : '' ?>><?= e($gw) ?></option><?php endforeach; ?></select></label>
    <label>From<input class="form-control" type="date" name="date_from" value="<?= e($dateFrom) ?>"></label>
    <label>To<input class="form-control" type="date" name="date_to" value="<?= e($dateTo) ?>"></label>
    <span><button class="btn btn-primary">Find</button> <a class="btn btn-secondary" href="transactions.php">Clear</a></span>
  </form>

  <div class="table-responsive">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Payment</th>
          <th>Reference</th>
          <th>Booking</th>
          <th>Customer</th>
          <th>Amount</th>
          <th>Paid with</th>
          <th>Status</th>
          <th>Date</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($txns)): ?>
          <tr><td colspan="8" style="text-align:center;padding:2rem;color:var(--clr-text-muted);">No transactions found.</td></tr>
        <?php else: ?>
          <?php foreach ($txns as $t): ?>
          <tr>
            <td class="font-mono text-xs"><?= e($t['id']) ?></td>
            <td class="text-xs"><?= e($t['transaction_reference']) ?></td>
            <td class="font-mono text-xs"><?= e($t['booking_code'] ?? $t['booking_id'] ?? '') ?></td>
            <td class="text-xs">
              <div><?= e($t['customer_name'] ?? 'N/A') ?></div>
              <div class="text-muted" style="font-size:0.72rem;"><?= e($t['customer_email'] ?? '') ?></div>
            </td>
            <td style="font-weight:700;color:var(--clr-accent);"><?= formatMWK((float)$t['amount']) ?></td>
            <td class="text-xs"><?= e($t['gateway_name'] ?? 'N/A') ?></td>
            <td>
              <span class="badge <?= txStatusBadge($t['status']) ?>"><?= e(txStatusLabel((string) $t['status'])) ?></span>
              <div class="text-xs text-muted" style="margin-top:.3rem;line-height:1.35;"><?= e(txStatusHint((string) $t['status'])) ?></div>
            </td>
            <td class="text-xs text-muted"><?= e(office_when($t['created_at'] ?? null)) ?></td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($totalPages > 1): ?>
  <div class="pagination" style="margin-top: 1.5rem;">
    <?php if ($page > 1): ?>
      <a href="<?= e(paginationQs($filterQs, $page - 1)) ?>" class="page-btn">&larr; Prev</a>
    <?php endif; ?>
    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
      <a href="<?= e(paginationQs($filterQs, $i)) ?>" class="page-btn <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
    <?php endfor; ?>
    <?php if ($page < $totalPages): ?>
      <a href="<?= e(paginationQs($filterQs, $page + 1)) ?>" class="page-btn">Next &rarr;</a>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <p class="text-xs text-muted" style="text-align:center;margin-top:1rem;">Showing <?= count($txns) ?> of <?= number_format($totalCount) ?> transactions</p>
</div>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
