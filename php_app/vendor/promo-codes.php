<?php
/** Codes a business gives out: make one, see what it sold, stop it. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/dashboard_shell.php';
require_once __DIR__ . '/../includes/promo.php';
requireApprovedVendor();
$vendorId = (string) $_SESSION['user_id'];
$listings = dbQuery("SELECT id, title, listing_type FROM listings WHERE vendor_id = ? AND listing_type IN ('event', 'tour') AND is_active = 1 ORDER BY title", [$vendorId]);
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!validateCsrf()) throw new RuntimeException('Your session has expired. Please try again.');
        if (isset($_POST['status'])) {
            dbExecute('UPDATE events_marketing_promocodes SET status = ? WHERE id = ? AND vendor_id = ?', [$_POST['status'] === 'Active' ? 'Active' : 'Paused', (string) ($_POST['id'] ?? ''), $vendorId]);
            $_SESSION['vendor_notice'] = $_POST['status'] === 'Active' ? 'The code works again.' : 'The code is stopped. Bookings already made keep their price.';
        } else {
            $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
            $kind = ($_POST['kind'] ?? '') === 'amount' ? 'amount' : 'percent';
            $value = round((float) str_replace([',', ' '], '', (string) ($_POST['value'] ?? '')), 2);
            $for = (string) ($_POST['listing_id'] ?? '');
            $cap = (int) ($_POST['cap'] ?? 0);
            $ends = (string) ($_POST['ends_on'] ?? '');
            if (!preg_match('/^[A-Z0-9]{4,20}$/', $code)) throw new RuntimeException('Use 4 to 20 letters and numbers for the code, with no spaces.');
            if ($value <= 0 || ($kind === 'percent' && $value > 100)) throw new RuntimeException($kind === 'percent' ? 'Enter a percentage from 1 to 100.' : 'Enter how much to take off.');
            if ($for !== '' && !in_array($for, array_column($listings, 'id'), true)) throw new RuntimeException('Choose one of your own events or tours.');
            if ($cap < 1 || $cap > 1000000) throw new RuntimeException('Enter how many bookings may use it.');
            if ($ends !== '' && (!preg_match('/^\d{4}-\d\d-\d\d$/', $ends) || $ends < date('Y-m-d'))) throw new RuntimeException('Choose an end date in the future.');
            if (dbCount('SELECT COUNT(*) FROM coupons WHERE code = ?', [$code]) + dbCount('SELECT COUNT(*) FROM events_marketing_promocodes WHERE code = ?', [$code]) > 0) throw new RuntimeException('That code is taken. Choose another.');
            dbExecute("INSERT INTO events_marketing_promocodes (id, code, vendor_id, listing_id, discount_type, percent_off, amount_off, usage_cap, ends_on, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')",
                ['code-' . bin2hex(random_bytes(6)), $code, $vendorId, $for ?: null, $kind, $kind === 'percent' ? $value : null, $kind === 'amount' ? $value : null, $cap, $ends ?: null]);
            $_SESSION['vendor_notice'] = "$code is ready to give out.";
        }
        redirect(BASE_URL . 'vendor/promo-codes.php');
    } catch (RuntimeException $problem) { $error = $problem->getMessage(); }
}
$codes = dbQuery("SELECT c.*, l.title AS listing, (SELECT COALESCE(SUM(b.total_price), 0) FROM bookings b WHERE b.promo_code = c.code AND LOWER(b.payment_status) = 'paid' AND LOWER(b.booking_status) <> 'cancelled') AS sold FROM events_marketing_promocodes c LEFT JOIN listings l ON l.id = c.listing_id WHERE c.vendor_id = ? ORDER BY c.created_at DESC", [$vendorId]);
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
$old = static fn(string $k, string $d = ''): string => e((string) ($_POST[$k] ?? $d));
renderDashboardChromeStart(['title' => 'Promo codes', 'active' => 'vendor/promo-codes.php']);
if ($notice = $_SESSION['vendor_notice'] ?? '') { unset($_SESSION['vendor_notice']); echo '<div class="alert alert-success" role="status">' . e(is_array($notice) ? $notice[1] : $notice) . '</div>'; }
if ($error !== '') echo '<div class="alert alert-error" role="alert">' . e($error) . '</div>';
?>
<?php if (!$codes): ?><p class="cx-none">No codes yet. Make one below and share it on posters, radio or WhatsApp. Buyers type it in when they book.</p>
<?php else: ?><div class="ws-scroll"><table class="ws-table"><thead><tr><th>Code</th><th>Takes off</th><th>For</th><th>Used</th><th>Until</th><th class="num">Paid sales</th><th><span class="sr-only">Actions</span></th></tr></thead><tbody>
  <?php foreach ($codes as $c): $over = $c['ends_on'] !== null && $c['ends_on'] < date('Y-m-d'); ?><tr><td><strong><?= e($c['code']) ?></strong></td>
    <td><?= $c['percent_off'] !== null ? rtrim(rtrim((string) $c['percent_off'], '0'), '.') . '%' : ($c['amount_off'] !== null ? formatMWK((float) $c['amount_off']) : 'Nothing') ?></td><td><?= e($c['listing'] ?? 'All your events and tours') ?></td>
    <td><?= UthengaPromo::used($c['code']) ?> of <?= number_format((int) $c['usage_cap']) ?></td><td><?= $c['ends_on'] ? date('j M Y', strtotime($c['ends_on'])) : 'No end date' ?></td><td class="num"><?= formatMWK((float) $c['sold']) ?></td>
    <td><?php if ($over): ?>Ended<?php else: ?><form method="post"><?= $csrf ?><input type="hidden" name="id" value="<?= e($c['id']) ?>"><button class="ut-link" name="status" value="<?= $c['status'] === 'Active' ? 'Paused' : 'Active' ?>"><?= $c['status'] === 'Active' ? 'Stop' : 'Start again' ?></button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<h2>Make a code</h2>
<?php if (!$listings): ?><p class="cx-none">Codes work on events and tours. Put one on sale first.</p><?php else: ?>
<form method="post" class="ws-form"><?= $csrf ?>
  <label class="form-label" for="p-code">Code</label><input class="form-control" id="p-code" name="code" maxlength="20" required placeholder="EASTER20" style="text-transform:uppercase" value="<?= $old('code') ?>">
  <div class="ws-three"><div><label class="form-label" for="p-kind">Takes off</label><select class="form-control" id="p-kind" name="kind"><option value="percent">A percentage</option><option value="amount" <?= $old('kind') === 'amount' ? 'selected' : '' ?>>Kwacha</option></select></div>
    <div><label class="form-label" for="p-value">How much</label><input class="form-control" id="p-value" name="value" inputmode="decimal" required value="<?= $old('value') ?>"></div>
    <div><label class="form-label" for="p-cap">Bookings that may use it</label><input class="form-control" id="p-cap" type="number" min="1" name="cap" required value="<?= $old('cap', '100') ?>"></div></div>
  <label class="form-label" for="p-for">For</label><select class="form-control" id="p-for" name="listing_id"><option value="">All my events and tours</option><?php foreach ($listings as $l): ?><option value="<?= e($l['id']) ?>" <?= $old('listing_id') === e($l['id']) ? 'selected' : '' ?>><?= e($l['title']) ?></option><?php endforeach; ?></select>
  <label class="form-label" for="p-ends">Last day, if it has one</label><input class="form-control" id="p-ends" type="date" name="ends_on" min="<?= date('Y-m-d') ?>" value="<?= $old('ends_on') ?>">
  <button class="btn btn-primary">Make this code</button>
</form><?php endif; ?>
<?php renderDashboardChromeEnd();
