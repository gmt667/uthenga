<?php
/**
 * Uthenga - Admin Vendor Validation & Compliance Center
 */
$pageTitle = 'Vendor Verification & Validation';
$activeNav = 'admin-vendors';

require_once __DIR__ . '/includes/admin_header.php';
require_once __DIR__ . '/../includes/papers.php';
require_once __DIR__ . '/../includes/connect.php';

$message = '';
$err = '';

// Vendor verification schema is provisioned by database migrations, never by page requests.

/** What was on the screen, so nobody agrees to an account they have not seen. */
function vendor_payout_mark(array $p): string
{
    return hash('sha256', json_encode(array_map(static fn(string $k): string => (string) ($p[$k] ?? ''), ['settlement_method', 'bank_name', 'bank_account_name', 'bank_account_number', 'mobile_money_provider', 'mobile_money_number'])));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && validateCsrf()) {
    $action   = (string)($_POST['action'] ?? '');
    requireAdminPermission(in_array($action, ['approve', 'reject', 'verify_payment_profile', 'reject_payment_profile'], true) ? 'vendors.review' : 'vendors.manage');
    if ($action === 'opening') {
        setSetting('vendor_opens_itself', !empty($_POST['self']) ? '1' : '0', $_SESSION['user_id']);
        logAction('How businesses open', !empty($_POST['self']) ? 'By themselves, once every paper is in' : 'After the office says yes');
        $message = !empty($_POST['self']) ? 'New businesses open by themselves once every paper is in.' : 'New businesses now wait for you.';
    }
    $vendorId = (string)($_POST['vendor_id'] ?? '');
    $reason   = trim((string)($_POST['reason'] ?? ''));

    if ($vendorId !== '') {
        $adminId = $_SESSION['user_id'] ?? 'admin';
        $who = uthenga_vendor_business_name($vendorId);
        if ($action === 'approve' && dbCount('SELECT COUNT(*) FROM vendor_profiles WHERE vendor_id = ? AND id_number_enc IS NOT NULL', [$vendorId]) === 0) {
            $err = 'This business has not given its ID details yet, so it cannot be approved. Ask the owner to sign in and add them.';
        } elseif ($action === 'approve') {
            uthenga_business_open($vendorId, (string) $adminId);
            logAction('Vendor Approved', $who);
            $message = "Approved. They have been told and can start selling.";
        } elseif ($action === 'reject') {
            dbExecute("UPDATE vendor_profiles SET approval_status='rejected', rejection_reason=? WHERE vendor_id=?", [$reason ?: 'Application credentials incomplete', $vendorId]);
            dbExecute("UPDATE users SET is_approved=0, account_status='rejected' WHERE id=?", [$vendorId]);
            logAction('Vendor Rejected', "$who. Reason: $reason");
            $message = "Turned down. They have been told why.";
        } elseif ($action === 'suspend') {
            dbExecute("UPDATE vendor_profiles SET approval_status='suspended', rejection_reason=? WHERE vendor_id=?", [$reason ?: 'Suspended by system administrator', $vendorId]);
            dbExecute("UPDATE users SET is_approved=0, account_status='suspended' WHERE id=?", [$vendorId]);
            logAction('Vendor Suspended', "$who. Reason: $reason");
            $message = "Paused. They have been told.";
        } elseif ($action === 'reactivate') {
            dbExecute("UPDATE vendor_profiles SET approval_status='approved', approved_at=NOW() WHERE vendor_id=?", [$vendorId]);
            dbExecute("UPDATE users SET is_approved=1, account_status='active' WHERE id=?", [$vendorId]);
            logAction('Vendor Reactivated', $who);
            $message = "Open again. They have been told.";
        } elseif ($action === 'verify_payment_profile' && !hash_equals(vendor_payout_mark(dbQueryOne('SELECT * FROM uthenga_vendor_payment_profiles WHERE vendor_id = ?', [$vendorId]) ?: []), (string) ($_POST['seen'] ?? ''))) {
            $err = 'They changed their payout details while this page was open. Check the new ones below.';
        } elseif ($action === 'verify_payment_profile' && dbCount('SELECT COUNT(*) FROM vendor_profiles WHERE vendor_id = ? AND opened_itself = 1 AND papers_checked_at IS NULL', [$vendorId]) > 0) {
            $err = 'This business opened by itself and nobody has looked at its papers yet. Check them first, then its payout details.';
        } elseif ($action === 'verify_payment_profile') {
            dbExecute("UPDATE uthenga_vendor_payment_profiles SET verification_status='VERIFIED', verified_by=?, verified_at=NOW() WHERE vendor_id=?", [$adminId, $vendorId]);
            logAction('Vendor Payment Profile Verified', $who);
            $message = "Payout details confirmed. They have been told.";
        } elseif ($action === 'reject_payment_profile') {
            dbExecute("UPDATE uthenga_vendor_payment_profiles SET verification_status='REJECTED', verified_by=?, verified_at=NOW() WHERE vendor_id=?", [$adminId, $vendorId]);
            logAction('Vendor Payment Profile Rejected', "$who. Reason: $reason");
            $message = "Payout details turned down. They have been told.";
        }
        if ($message !== '') uthenga_tell_vendor($vendorId, $action, $reason);
    }
}

$pendingPaymentProfiles = adminHasPermission('vendors.review') && uthenga_table_exists('uthenga_vendor_payment_profiles') ? dbQuery("
    SELECT p.*, u.name AS vendor_name, u.email AS vendor_email
    FROM uthenga_vendor_payment_profiles p
    INNER JOIN users u ON u.id = p.vendor_id
    WHERE p.verification_status = 'PENDING'
    ORDER BY p.updated_at DESC
") : [];

$statusFilter = strtolower(trim((string)($_GET['status'] ?? 'all')));
$search       = trim((string)($_GET['q'] ?? ''));

$where = ["1=1"];
$params = [];

if ($statusFilter === 'papers') $where[] = "vp.papers_checked_at IS NULL AND vp.approval_status IN ('approved', 'pending') AND (vp.opened_itself = 1 OR EXISTS (SELECT 1 FROM uthenga_vendor_papers pp WHERE BINARY pp.vendor_id = BINARY vp.vendor_id))";
if ($statusFilter !== 'all' && in_array($statusFilter, ['pending', 'approved', 'rejected', 'suspended'], true)) {
    $where[] = "LOWER(vp.approval_status) = ?";
    $params[] = $statusFilter;
}

if ($search !== '') {
    $where[] = "(vp.business_name LIKE ? OR u.name LIKE ? OR u.email LIKE ? OR vp.category LIKE ? OR vp.city LIKE ?)";
    $term = "%$search%";
    array_push($params, $term, $term, $term, $term, $term);
}

$whereStr = implode(" AND ", $where);

$vendors = dbQuery("
    SELECT vp.vendor_id AS id,
           COALESCE(NULLIF(vp.business_name, ''), u.name) AS business_name,
           vp.phone, vp.address, vp.city, vp.category, vp.description,
           COALESCE(vp.business_reg_number, 'Not given') AS reg_number,
           vp.nationality, vp.id_type, vp.id_last4, vp.id_number_enc, vp.date_of_birth, vp.district, vp.tax_number,
           COALESCE(vp.rejection_reason, '') AS rejection_reason,
           vp.approval_status AS status, vp.created_at, vp.approved_at, vp.papers_checked_at, vp.opened_itself, COALESCE(vp.check_note, '') AS check_note,
           (SELECT COUNT(*) FROM uthenga_vendor_papers pp WHERE BINARY pp.vendor_id = BINARY vp.vendor_id) AS papers,
           u.name AS full_name, u.email, u.role, u.is_approved
    FROM vendor_profiles vp
    INNER JOIN users u ON u.id = vp.vendor_id
    WHERE $whereStr
    ORDER BY FIELD(vp.approval_status, 'pending', 'rejected', 'suspended', 'approved'), vp.created_at DESC
", $params);

// The full ID number is opened only for an application that someone here can decide on.
foreach ($vendors as &$row) {
    $sealed = (string) ($row['id_number_enc'] ?? '');
    unset($row['id_number_enc']);
    $row['id_number'] = $sealed !== '' && strtolower((string) $row['status']) === 'pending' && adminHasPermission('vendors.review') ? uthenga_unseal($sealed) : '';
    $row['id_label'] = UTHENGA_ID_TYPES[$row['id_type'] ?? ''] ?? '';
}
unset($row);

// Counts for filter pills
$counts = [
    'all'       => (int)dbQueryOne("SELECT COUNT(*) AS c FROM vendor_profiles")['c'],
    'pending'   => (int)dbQueryOne("SELECT COUNT(*) AS c FROM vendor_profiles WHERE LOWER(approval_status)='pending'")['c'],
    'papers'    => dbCount("SELECT COUNT(*) FROM vendor_profiles vp WHERE vp.papers_checked_at IS NULL AND vp.approval_status IN ('approved', 'pending') AND (vp.opened_itself = 1 OR EXISTS (SELECT 1 FROM uthenga_vendor_papers pp WHERE BINARY pp.vendor_id = BINARY vp.vendor_id))"),
    'approved'  => (int)dbQueryOne("SELECT COUNT(*) AS c FROM vendor_profiles WHERE LOWER(approval_status)='approved'")['c'],
    'rejected'  => (int)dbQueryOne("SELECT COUNT(*) AS c FROM vendor_profiles WHERE LOWER(approval_status)='rejected'")['c'],
    'suspended' => (int)dbQueryOne("SELECT COUNT(*) AS c FROM vendor_profiles WHERE LOWER(approval_status)='suspended'")['c'],
];

function vendorStatusBadge(string $status): string {
    return match (strtolower(trim($status))) {
        'approved'  => 'badge-approved',
        'rejected'  => 'badge-rejected',
        'suspended' => 'badge-cancelled',
        default     => 'badge-pending',
    };
}

function vendorStatusLabel(string $status): string {
    return match (strtolower(trim($status))) {
        'approved'  => 'Approved',
        'rejected'  => 'Rejected',
        'suspended' => 'Suspended',
        'pending'   => 'Waiting',
        default     => ucwords(str_replace(['_', '-'], ' ', strtolower(trim($status)))),
    };
}
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Businesses</h1>
    <p class="text-muted">A new business opens by itself once its email is confirmed and every paper is in, unless a paper was used before. Look at the papers before you agree to its payout details.</p>
    <?php if (adminHasPermission('vendors.review')): ?><form method="POST"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><input type="hidden" name="action" value="opening"><label class="ws-check"><input type="checkbox" name="self" value="1" onchange="this.form.submit()"<?= (string) getSetting('vendor_opens_itself', '1') === '1' ? ' checked' : '' ?>> Let new businesses open by themselves</label><noscript><button class="btn btn-sm btn-secondary">Save</button></noscript></form><?php endif; ?>
  </div>
  <div style="display:flex;gap:0.75rem;flex-wrap:wrap;">
  </div>
</div>

<?php if ($message): ?><div class="alert alert-success"><?= e($message) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endif; ?>

<!-- Vendor Payment Settlement Profiles Awaiting Verification -->
<?php if (!empty($pendingPaymentProfiles)): ?>
<div class="glass-panel" id="payout-details" style="padding:1.25rem;margin-bottom:1.25rem;">
  <h2 style="margin-top:0;">Payout details to check</h2>
  <p class="text-muted text-sm">This is where each business wants its money. Ring them on the number you already have and read it back to them before you agree. We never pay an account nobody has checked.</p>
  <div class="table-responsive">
    <table class="admin-table">
      <thead><tr><th>Business</th><th>Kind</th><th>Send it to</th><th>Given on</th><th>Decide</th></tr></thead>
      <tbody>
        <?php foreach ($pendingPaymentProfiles as $pp): ?>
          <tr>
            <td><strong><?= e($pp['vendor_name']) ?></strong><div class="text-xs text-muted"><?= e($pp['vendor_email']) ?></div></td>
            <td><?= e($pp['settlement_method'] === 'bank' ? 'Bank account' : 'Mobile money') ?></td>
            <td class="text-sm">
              <?php if ($pp['settlement_method'] === 'bank'): ?>
                <?= e($pp['bank_name']) ?> — <?= e($pp['bank_account_name']) ?> (<?= e($pp['bank_account_number']) ?>)
              <?php else: ?>
                <?= e(ucfirst((string) $pp['mobile_money_provider'])) ?> — <?= e($pp['mobile_money_number']) ?>
              <?php endif; ?>
            </td>
            <td class="text-xs text-muted"><?= e(office_when($pp['updated_at'] ?? null)) ?></td>
            <td style="white-space:nowrap;">
              <form method="POST" style="display:inline;"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="verify_payment_profile"><input type="hidden" name="seen" value="<?= e(vendor_payout_mark($pp)) ?>"><input type="hidden" name="vendor_id" value="<?= e($pp['vendor_id']) ?>"><button type="submit" class="btn btn-sm btn-primary">Verify</button></form>
              <form method="POST" style="display:inline;"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="reject_payment_profile"><input type="hidden" name="vendor_id" value="<?= e($pp['vendor_id']) ?>"><button type="submit" class="btn btn-sm btn-secondary">Reject</button></form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<!-- Status Filter Tabs & Search Bar -->
<div class="glass-panel" style="padding:1rem;margin-bottom:1.25rem;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.85rem;">
  <div style="display:flex;gap:0.4rem;flex-wrap:wrap;">
    <a href="?status=all<?= $search ? '&q='.urlencode($search) : '' ?>" class="btn btn-sm <?= $statusFilter==='all'?'btn-primary':'btn-secondary' ?>">All (<?= $counts['all'] ?>)</a>
    <a href="?status=pending<?= $search ? '&q='.urlencode($search) : '' ?>" class="btn btn-sm <?= $statusFilter==='pending'?'btn-primary':'btn-secondary' ?>">
      Pending (<?= $counts['pending'] ?>)
    </a>
    <a href="?status=papers" class="btn btn-sm <?= $statusFilter==='papers'?'btn-primary':'btn-secondary' ?>">Papers to look at (<?= $counts['papers'] ?>)</a>
    <a href="?status=approved<?= $search ? '&q='.urlencode($search) : '' ?>" class="btn btn-sm <?= $statusFilter==='approved'?'btn-primary':'btn-secondary' ?>">Approved (<?= $counts['approved'] ?>)</a>
    <a href="?status=rejected<?= $search ? '&q='.urlencode($search) : '' ?>" class="btn btn-sm <?= $statusFilter==='rejected'?'btn-primary':'btn-secondary' ?>">Rejected (<?= $counts['rejected'] ?>)</a>
    <a href="?status=suspended<?= $search ? '&q='.urlencode($search) : '' ?>" class="btn btn-sm <?= $statusFilter==='suspended'?'btn-primary':'btn-secondary' ?>">Suspended (<?= $counts['suspended'] ?>)</a>
  </div>

  <form method="GET" style="display:flex;gap:0.5rem;margin:0;">
    <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
    <input type="text" name="q" placeholder="Search name, email, city..." value="<?= e($search) ?>" class="form-control" style="width:240px;padding:0.4rem 0.75rem;font-size:0.82rem;">
    <button type="submit" class="btn btn-sm btn-primary">Search</button>
  </form>
</div>

<div class="glass-panel" style="padding:1.25rem;">
  <?php if (empty($vendors)): ?>
    <div style="text-align:center;padding:3rem 0;">
      <h3>No vendors found matching your filter</h3>
      <p class="text-muted" style="margin-top:0.5rem;">Try adjusting search terms or status filter.</p>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="admin-table">
        <thead>
          <tr>
            <th>Business</th>
            <th>Contact Email</th>
            <th>Category</th>
            <th>Location</th>
            <th>Status</th>
            <th style="text-align:right;">Decide</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($vendors as $vendor): ?>
            <tr>
              <td>
                <div style="font-weight:800;color:var(--clr-text);"><?= e($vendor['business_name']) ?></div>
                <div class="text-xs text-muted">Owner: <?= e($vendor['full_name']) ?><br>Joined <?= e(uthenga_local_time((string) $vendor['created_at'], 'j M Y')) ?></div>
              </td>
              <td><?= e($vendor['email']) ?></td>
              <td><span class="badge" style="background:rgba(6,182,212,0.12);color:var(--clr-primary);"><?= e($vendor['category'] ?: 'Not said') ?></span></td>
              <td><?= e(implode(', ', array_filter([trim((string) $vendor['city'], ' ,'), trim((string) $vendor['address'], ' ,')])) ?: 'Malawi') ?></td>
              <td>
                <span class="badge <?= vendorStatusBadge($vendor['status']) ?>"><?= e(vendorStatusLabel((string) $vendor['status'])) ?></span>
                <?php if ($vendor['check_note'] !== ''): ?><div class="text-xs" style="margin-top:2px;color:#b30c19;"><?= e($vendor['check_note']) ?></div><?php endif; ?>
                <?php if ($vendor['status'] !== 'rejected' && !$vendor['papers_checked_at']): ?><div class="text-xs text-muted" style="margin-top:2px;"><?= (int) $vendor['papers'] ? 'Papers not looked at yet' : 'No papers yet' ?></div><?php endif; ?>
                <?php if ($vendor['rejection_reason']): ?>
                  <div class="text-xs text-muted" style="margin-top:2px;color:#ef4444;">Note: <?= e($vendor['rejection_reason']) ?></div>
                <?php endif; ?>
              </td>
              <td style="text-align:right;">
                <div style="display:inline-flex;gap:0.4rem;flex-wrap:wrap;justify-content:flex-end;">
                  <button class="btn btn-sm btn-secondary" onclick='viewDetails(<?= json_encode($vendor, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>Details</button>
                  <?php if (adminHasPermission('vendors.review')): ?><a class="btn btn-sm btn-secondary" href="<?= BASE_URL ?>admin/vendor-papers.php?id=<?= rawurlencode((string) $vendor['id']) ?>">Papers</a><?php endif; ?>

                  <?php if ($vendor['status'] !== 'approved'): ?>
                    <form method="POST" style="margin:0;">
                      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
                      <input type="hidden" name="vendor_id" value="<?= e($vendor['id']) ?>">
                      <input type="hidden" name="action" value="approve">
                      <button type="submit" class="btn btn-sm btn-primary">Approve</button>
                    </form>
                  <?php endif; ?>

                  <?php if ($vendor['status'] === 'approved'): ?>
                    <button class="btn btn-sm btn-warning" onclick="openActionModal('suspend', '<?= e($vendor['id']) ?>', '<?= e($vendor['business_name']) ?>')">Suspend</button>
                  <?php endif; ?>

                  <?php if ($vendor['status'] === 'suspended'): ?>
                    <form method="POST" style="margin:0;">
                      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
                      <input type="hidden" name="vendor_id" value="<?= e($vendor['id']) ?>">
                      <input type="hidden" name="action" value="reactivate">
                      <button type="submit" class="btn btn-sm btn-primary">Bring back</button>
                    </form>
                  <?php endif; ?>

                  <?php if ($vendor['status'] === 'pending'): ?>
                    <button class="btn btn-sm btn-danger" onclick="openActionModal('reject', '<?= e($vendor['id']) ?>', '<?= e($vendor['business_name']) ?>')">Reject</button>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- Modal: Vendor Profile Details -->
<div class="modal-overlay" id="vendor-details-modal" role="dialog" aria-modal="true" aria-hidden="true">
  <div class="modal" style="max-width:560px;">
    <div class="modal-header">
      <h3 id="modal-vendor-name">Vendor Business Profile</h3>
      <button class="modal-close" type="button" onclick="closeModal('vendor-details-modal')">&times;</button>
    </div>
    <div class="modal-body">
      <div style="display:grid;gap:1.1rem;">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:0.75rem;">
          <div>
            <div class="text-xs text-muted">Vendor ID</div>
            <div id="modal-vendor-id" class="font-mono" style="font-weight:700;margin-top:0.25rem;"></div>
          </div>
          <div>
            <div class="text-xs text-muted">Business Reg Number</div>
            <div id="modal-vendor-reg" class="font-mono" style="font-weight:700;margin-top:0.25rem;"></div>
          </div>
        </div>

        <div>
          <div class="text-xs text-muted">Contact Details</div>
          <div id="modal-vendor-contact" style="font-weight:600;margin-top:0.25rem;"></div>
        </div>

        <div>
          <div class="text-xs text-muted">Location</div>
          <div id="modal-vendor-location" style="font-weight:600;margin-top:0.25rem;"></div>
        </div>

        <div>
          <div class="text-xs text-muted">Owner's identity</div>
          <div id="modal-vendor-identity" style="font-weight:600;margin-top:0.25rem;"></div>
        </div>

        <div>
          <div class="text-xs text-muted">Business Description</div>
          <p id="modal-vendor-desc" class="text-sm" style="margin-top:0.25rem;line-height:1.5;color:var(--clr-text-soft);"></p>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-secondary" type="button" onclick="closeModal('vendor-details-modal')">Close</button>
    </div>
  </div>
</div>

<!-- Modal: Reject / Suspend Prompt -->
<div class="modal-overlay" id="vendor-action-modal" role="dialog" aria-modal="true" aria-hidden="true">
  <div class="modal" style="max-width:480px;">
    <form method="POST" id="vendor-action-form">
      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
      <input type="hidden" name="vendor_id" id="action-vendor-id">
      <input type="hidden" name="action" id="action-type">

      <div class="modal-header">
        <h3 id="action-modal-title">Vendor Action</h3>
        <button class="modal-close" type="button" onclick="closeModal('vendor-action-modal')">&times;</button>
      </div>
      <div class="modal-body">
        <p id="action-modal-msg" style="font-size:0.85rem;color:var(--clr-text-soft);margin-bottom:1rem;"></p>
        <div class="form-group">
          <label class="form-label" for="action-reason">Reason / Note (Sent to vendor)</label>
          <textarea name="reason" id="action-reason" class="form-control" rows="3" placeholder="Provide reason for this verification decision..."></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" type="button" onclick="closeModal('vendor-action-modal')">Cancel</button>
        <button class="btn btn-danger" type="submit" id="action-submit-btn">Confirm</button>
      </div>
    </form>
  </div>
</div>

<script>
function viewDetails(vendor) {
  document.getElementById('modal-vendor-name').textContent = (vendor.business_name || vendor.full_name);
  document.getElementById('modal-vendor-id').textContent = vendor.id || '';
  document.getElementById('modal-vendor-reg').textContent = vendor.reg_number || 'Not given';
  // Everything here was typed by an applicant, so it is only ever written as text.
  var contact = document.getElementById('modal-vendor-contact');
  contact.style.whiteSpace = 'pre-line';
  contact.textContent = 'Owner: ' + (vendor.full_name || 'N/A') + '\nEmail: ' + (vendor.email || 'N/A') + '\nPhone: ' + (vendor.phone || 'Not provided');
  var who = document.getElementById('modal-vendor-identity');
  who.style.whiteSpace = 'pre-line';
  who.textContent = vendor.id_label
    ? 'Nationality: ' + vendor.nationality + '\n' + vendor.id_label + ': ' + (vendor.id_number || 'ending ' + vendor.id_last4) + '\nBorn: ' + vendor.date_of_birth + '\nDistrict: ' + vendor.district + '\nTPIN: ' + (vendor.tax_number || 'Not given')
    : 'Not given yet';
  document.getElementById('modal-vendor-location').textContent = (vendor.city ? vendor.city + ' · ' : '') + (vendor.address || 'Malawi');
  document.getElementById('modal-vendor-desc').textContent = vendor.description || 'No business description provided.';
  openModal('vendor-details-modal');
}

function openActionModal(action, vendorId, businessName) {
  document.getElementById('action-vendor-id').value = vendorId;
  document.getElementById('action-type').value = action;
  var title = action === 'reject' ? 'Reject Vendor Application' : 'Suspend Vendor Account';
  var msg = 'Are you sure you want to ' + action + ' ' + (businessName || vendorId) + '?';
  document.getElementById('action-modal-title').textContent = title;
  document.getElementById('action-modal-msg').textContent = msg;
  document.getElementById('action-submit-btn').className = action === 'reject' ? 'btn btn-danger' : 'btn btn-warning';
  document.getElementById('action-submit-btn').textContent = action === 'reject' ? 'Confirm Rejection' : 'Confirm Suspension';
  openModal('vendor-action-modal');
}
</script>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
