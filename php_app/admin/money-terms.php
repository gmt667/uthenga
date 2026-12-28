<?php
/** Poster boosts to check, the dollar rate, the boost price, and what each business's sales have been charged. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/shop_helpers.php';
require_once __DIR__ . '/../includes/connect.php';

$pageTitle = 'Charges and boosts';
$activeNav = 'admin-terms';
require_once __DIR__ . '/includes/admin_header.php';

$message = $error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAdminPermission('marketing.view');
    if (!validateCsrf()) {
        $error = 'Please refresh the page and try again.';
    } elseif (isset($_POST['boost_id'])) {
        requireAdminPermission('marketing.manage');
        $id = (int) $_POST['boost_id'];
        $approve = ($_POST['decision'] ?? '') === 'approve';
        $note = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 300);
        $done = $approve
            ? uthenga_approve_boost($id, (string) $_SESSION['user_id'], $note)
            : dbExecuteAffected("UPDATE uthenga_poster_boosts SET status = 'rejected', reviewed_at = NOW(), reviewed_by = ?, note = ? WHERE id = ? AND status = 'pending'", [$_SESSION['user_id'], $note ?: null, $id]);
        if ($done) uthenga_tell_vendor((string) dbQueryOne('SELECT vendor_id FROM uthenga_poster_boosts WHERE id = ?', [$id])['vendor_id'], $approve ? 'poster_on' : 'poster_off', $note);
        $message = $done ? ($approve ? 'The poster is on the home page.' : 'The poster was turned down. Nothing is charged.') : 'That one has already been dealt with.';
    } elseif (isset($_POST['save_rates'])) {
        // Money settings are for the people who run the money.
        requireAdminPermission('settlements.review');
        $usd = trim((string) ($_POST['usd_mwk_rate'] ?? ''));
        $boost = trim((string) ($_POST['boost_price_mwk'] ?? ''));
        $days = (int) ($_POST['boost_days'] ?? 0);
        if ($usd === '') $usd = '0';
        if (!is_numeric($usd) || (float) $usd < 0 || ((float) $usd > 0 && (float) $usd < 500)) $error = 'Enter how many kwacha one dollar costs, or leave it empty to stop taking dollars.';
        elseif (!is_numeric($boost) || (float) $boost < 0) $error = 'Enter the price of a poster boost in kwacha.';
        elseif ($days < 1 || $days > 90) $error = 'A boost can run from 1 to 90 days.';
        else {
            setSetting('usd_mwk_rate', (string) (float) $usd, $_SESSION['user_id']);
            setSetting('boost_price_mwk', (string) (float) $boost, $_SESSION['user_id']);
            setSetting('boost_days', (string) $days, $_SESSION['user_id']);
            $message = 'Saved.';
        }
    }
}

uthenga_sync_charges();
$waiting = dbQuery("SELECT b.*, l.title, u.name AS vendor_name FROM uthenga_poster_boosts b LEFT JOIN listings l ON l.id = b.listing_id LEFT JOIN users u ON u.id = b.vendor_id WHERE b.status = 'pending' ORDER BY b.created_at");
$totals = uthenga_charge_totals();
$byVendor = dbQuery(
    "SELECT u.name, c.vendor_id, SUM(c.tickets) AS tickets, SUM(c.gross_amount) AS gross, SUM(c.fee_amount) AS fee, SUM(c.tax_amount) AS tax, SUM(c.net_amount) AS net,
            (SELECT COALESCE(SUM(amount),0) FROM uthenga_poster_boosts p WHERE p.vendor_id = c.vendor_id AND p.status = 'approved') AS boosts
     FROM uthenga_ticket_charges c LEFT JOIN users u ON u.id = c.vendor_id WHERE c.voided_at IS NULL GROUP BY c.vendor_id, u.name ORDER BY gross DESC LIMIT 200"
);
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
?>
<div class="container dashboard-content-frame" style="padding-block:2rem 3rem">
  <h1 class="page-title">Charges and boosts</h1>
  <?php if ($message !== ''): ?><div class="alert alert-success" role="status"><?= e($message) ?></div><?php endif; ?>
  <?php if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>

  <h2>Posters waiting</h2>
  <?php if (!$waiting): ?><p class="text-muted">No posters to check.</p><?php endif; ?>
  <?php foreach ($waiting as $b): ?>
    <form method="post" class="glass-panel" style="display:flex;flex-wrap:wrap;gap:1rem;align-items:center;padding:1rem;margin-bottom:.75rem"><?= $csrf ?><input type="hidden" name="boost_id" value="<?= (int) $b['id'] ?>">
      <a href="<?= e(uthenga_shop_asset_url((string) $b['image_url'])) ?>" target="_blank" rel="noopener"><img src="<?= e(uthenga_shop_asset_url((string) $b['image_url'])) ?>" alt="Poster for <?= e((string) $b['title']) ?>" width="96" height="120" style="object-fit:cover;border-radius:6px"></a>
      <p style="flex:1;min-width:200px;margin:0"><strong><?= e((string) $b['title']) ?></strong><br><?= e((string) $b['vendor_name']) ?><br><?= (int) $b['days'] ?> days, <?= formatMWK((float) $b['amount']) ?></p>
      <label>Note to the business<input class="form-control" name="note" maxlength="300"></label>
      <span style="display:flex;gap:.5rem"><button class="btn btn-primary" name="decision" value="approve">Put it up</button><button class="btn btn-secondary" name="decision" value="reject">Turn down</button></span>
    </form>
  <?php endforeach; ?>

  <?php if (adminHasPermission('settlements.review')): ?>
  <h2>Prices and dollars</h2>
  <form method="post" class="glass-panel" style="display:grid;gap:.75rem;max-width:420px;padding:1rem"><?= $csrf ?>
    <label>Kwacha for one US dollar<input class="form-control" type="number" step="0.01" min="0" name="usd_mwk_rate" value="<?= uthenga_usd_rate() > 0 ? e((string) uthenga_usd_rate()) : '' ?>" placeholder="Empty means no dollar payments"></label>
    <label>One poster boost, in kwacha<input class="form-control" type="number" step="1" min="0" name="boost_price_mwk" value="<?= e((string) uthenga_boost_price()) ?>" required></label>
    <label>Days it stays on the home page<input class="form-control" type="number" min="1" max="90" name="boost_days" value="<?= uthenga_boost_days() ?>" required></label>
    <button class="btn btn-primary" name="save_rates" value="1">Save</button>
  </form>
  <?php endif; ?>

  <h2>What sales have been charged</h2>
  <p><?= number_format($totals['tickets']) ?> tickets and bookings, <?= formatMWK($totals['gross']) ?> paid by customers. Platform fee <?= formatMWK($totals['fee']) ?>, tax to hand over <?= formatMWK($totals['tax']) ?>.</p>
  <?php if ($byVendor): ?><div style="overflow-x:auto"><table class="data-table" style="width:100%"><thead><tr><th>Business</th><th>Sold</th><th>Customers paid</th><th>Fee 2%</th><th>Tax 1%</th><th>Boosts</th><th>Left for the business</th></tr></thead><tbody>
    <?php foreach ($byVendor as $r): ?><tr><td><?= e((string) $r['name']) ?></td><td><?= (int) $r['tickets'] ?></td><td><?= formatMWK((float) $r['gross']) ?></td><td><?= formatMWK((float) $r['fee']) ?></td><td><?= formatMWK((float) $r['tax']) ?></td><td><?= formatMWK((float) $r['boosts']) ?></td><td><?= formatMWK((float) $r['net'] - (float) $r['boosts']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</div>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
