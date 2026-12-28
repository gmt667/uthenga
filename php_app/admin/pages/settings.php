<?php
/**
 * Uthenga - Admin Platform Settings & Coupons
 */
$pageTitle = 'Platform Settings';
$activeNav = 'admin-settings';

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../includes/auth_check.php';

requireAdminPermission('settings.view');

$message = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && validateCsrf()) {
    requireAdminPermission('settings.manage');
    $action = $_POST['action'] ?? '';

    if ($action === 'update_settings') {
        $vReg = isset($_POST['allow_vendor_registration']) ? '1' : '0';
        setSetting('allow_vendor_registration', $vReg, $_SESSION['user_id'] ?? null);
        logAction($vReg === '1' ? 'Opened business sign-up' : 'Closed business sign-up', '');
        $message = $vReg === '1' ? 'New businesses can sign up.' : 'New businesses can no longer sign up.';
    } elseif ($action === 'social') {
        try {
            $links = [];
            foreach (UT_SOCIAL as $site => $about) $links[$site] = ut_social_clean($site, is_string($_POST[$site] ?? null) ? $_POST[$site] : '');
            setSetting('social_links', json_encode($links, JSON_UNESCAPED_SLASHES), $_SESSION['user_id'] ?? null);
            logAction('Changed social pages', implode(', ', array_keys(array_filter($links))));
            $message = 'Your pages are saved. Their icons are on the site now.';
        } catch (RuntimeException $problem) { $err = $problem->getMessage(); }
    } elseif ($action === 'create_coupon') {
        try {
            $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
            $percent = ($_POST['discount_type'] ?? '') !== 'fixed';
            $val = (float) str_replace([',', ' '], '', (string) ($_POST['value'] ?? ''));
            $least = trim((string) ($_POST['min_spend'] ?? '')) !== '' ? (float) str_replace([',', ' '], '', (string) $_POST['min_spend']) : null;
            $end = DateTime::createFromFormat('!Y-m-d', (string) ($_POST['expiry_date'] ?? ''));
            if (!preg_match('/^[A-Z0-9]{3,30}$/', $code)) throw new RuntimeException('Use 3 to 30 letters and numbers for the code, with no spaces.');
            if ($val <= 0 || ($percent && $val > 100)) throw new RuntimeException($percent ? 'Enter a percentage from 1 to 100.' : 'Enter how many kwacha come off.');
            if ($least !== null && $least < 0) throw new RuntimeException('The least they must spend cannot be below zero.');
            if (!$end || $end->format('Y-m-d') < date('Y-m-d')) throw new RuntimeException('Choose a last day that has not passed.');
            // One box at checkout takes both kinds of code, so no two may be the same.
            if (dbQueryOne('SELECT code FROM coupons WHERE code = ?', [$code]) || (uthenga_table_exists('events_marketing_promocodes') && dbQueryOne('SELECT code FROM events_marketing_promocodes WHERE code = ?', [$code]))) throw new RuntimeException('That code is already used. Choose another.');
            dbExecute('INSERT INTO coupons (code, discount_type, value, min_spend, expiry_date, is_active) VALUES (?, ?, ?, ?, ?, 1)', [$code, $percent ? 'percentage' : 'fixed', $val, $least, $end->format('Y-m-d')]);
            logAction('Discount code made', $code . ', ' . ($percent ? rtrim(rtrim(number_format($val, 2), '0'), '.') . '% off' : 'MK ' . number_format($val) . ' off'));
            $message = $code . ' works now.';
        } catch (PDOException $fault) { throw $fault; } catch (RuntimeException $problem) { $err = $problem->getMessage(); }
    } elseif ($action === 'toggle_coupon' || $action === 'delete_coupon') {
        $code = (string) ($_POST['coupon_code'] ?? '');
        $row = dbQueryOne('SELECT code FROM coupons WHERE code = ?', [$code]);
        if (!$row) $err = 'That code is already gone.';
        elseif ($action === 'delete_coupon') {
            dbExecute('DELETE FROM coupons WHERE code = ?', [$code]);
            logAction('Discount code deleted', $code);
            $message = $code . ' is deleted.';
        } else {
            $on = (int) ($_POST['state'] ?? 0) === 1 ? 1 : 0;
            dbExecute('UPDATE coupons SET is_active = ? WHERE code = ?', [$on, $code]);
            logAction($on ? 'Discount code switched on' : 'Discount code stopped', $code);
            $message = $on ? $code . ' works again.' : $code . ' has stopped working.';
        }
    }
    if ($err === '' && $message !== '') { $_SESSION['admin_notice'] = $message; redirect(BASE_URL . 'admin/settings.php'); }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') $err = 'Your session has expired. Please try again.';
$message = $_SESSION['admin_notice'] ?? ''; unset($_SESSION['admin_notice']);

$allowVendorReg = (int) getSetting('allow_vendor_registration', 1);
$coupons = uthenga_table_exists('coupons') ? dbQuery("SELECT c.*, (SELECT COUNT(*) FROM bookings b WHERE b.promo_code = c.code AND LOWER(b.payment_status) = 'paid') AS used FROM coupons c ORDER BY c.expiry_date < CURDATE(), c.is_active DESC, c.expiry_date") : [];
$may = adminHasPermission('settings.manage');
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
$kept = static fn(string $k): string => e((string) ($err !== '' && ($_POST['action'] ?? '') === 'create_coupon' ? ($_POST[$k] ?? '') : ''));
$social = $err !== '' && ($_POST['action'] ?? '') === 'social' ? $_POST : ut_social_links();
require_once __DIR__ . '/../includes/admin_header.php';
?>
<div class="page-header"><div><h1 class="page-title">Settings</h1></div></div>
<?php if ($message !== ''): ?><div class="alert alert-success" role="status"><?= e($message) ?></div><?php endif; if ($err !== ''): ?><div class="alert alert-error" role="alert"><?= e($err) ?></div><?php endif; ?>
<section><h2>Discount codes</h2><p class="text-muted">These work on event tickets and tours from every business. The business is paid its share of the lower price. Businesses can also make codes for their own listings.</p>
<?php if (!$coupons): ?><p class="cx-none">There are none.</p><?php else: ?><table class="ws-table"><thead><tr><th>Code</th><th>Takes off</th><th>When they spend</th><th>Last day</th><th class="num">Used</th><th>State</th><th><span class="sr-only">Change</span></th></tr></thead><tbody><?php foreach ($coupons as $c): $over = $c['expiry_date'] < date('Y-m-d'); ?><tr><td><strong><?= e($c['code']) ?></strong></td><td><?= $c['discount_type'] === 'percentage' ? e(rtrim(rtrim((string) $c['value'], '0'), '.')) . '%' : 'MK ' . number_format((float) $c['value']) ?></td><td><?= (float) $c['min_spend'] > 0 ? 'MK ' . number_format((float) $c['min_spend']) . ' or more' : 'Any amount' ?></td><td><?= date('j M Y', strtotime((string) $c['expiry_date'])) ?></td><td class="num"><?= number_format((int) $c['used']) ?></td><td><span class="badge <?= $over || !$c['is_active'] ? 'badge-cancelled' : 'badge-approved' ?>"><?= $over ? 'Ended' : ($c['is_active'] ? 'Works' : 'Stopped') ?></span></td>
<td><?php if ($may): ?><form method="post"><?= $csrf ?><input type="hidden" name="coupon_code" value="<?= e($c['code']) ?>"><input type="hidden" name="state" value="<?= $c['is_active'] ? 0 : 1 ?>"><?php if (!$over): ?><button class="btn btn-secondary btn-sm" name="action" value="toggle_coupon"><?= $c['is_active'] ? 'Stop' : 'Switch on' ?></button> <?php endif; ?><button class="btn btn-danger btn-sm" name="action" value="delete_coupon" onclick="return confirm('Delete <?= e($c['code']) ?>? Bookings that used it keep their price.')">Delete</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
<?php if ($may): ?><h3 id="new">Make a code</h3><form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="action" value="create_coupon"><div class="ws-three">
  <div><label class="form-label" for="cc">Code</label><input class="form-control" id="cc" name="code" maxlength="30" pattern="[A-Za-z0-9]{3,30}" title="3 to 30 letters and numbers, no spaces" placeholder="LAKE20" style="text-transform:uppercase" required value="<?= $kept('code') ?>"></div>
  <div><label class="form-label" for="ct">Takes off</label><select class="form-control" id="ct" name="discount_type"><option value="percentage">A percentage</option><option value="fixed" <?= $kept('discount_type') === 'fixed' ? 'selected' : '' ?>>An amount in kwacha</option></select></div>
  <div><label class="form-label" for="cv">How much</label><input class="form-control" id="cv" name="value" inputmode="decimal" required value="<?= $kept('value') ?>"></div>
  <div><label class="form-label" for="cm">Least they must spend, if any</label><input class="form-control" id="cm" name="min_spend" inputmode="decimal" value="<?= $kept('min_spend') ?>"></div>
  <div><label class="form-label" for="ce">Last day</label><input class="form-control" id="ce" type="date" name="expiry_date" min="<?= date('Y-m-d') ?>" required value="<?= $kept('expiry_date') ?>"></div></div><p><button class="btn btn-primary">Make it</button></p></form><?php endif; ?></section>
<div class="vw-split vw-split--even"><div><section><h2>Your pages on other sites</h2><p class="text-muted">Paste the address of each page, or type its @name. An icon shows on the site for every one you fill in.</p>
<form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="action" value="social"><?php foreach (UT_SOCIAL as $site => $about): ?><label class="form-label" for="s-<?= $site ?>"><?= e($about[0]) ?></label><input class="form-control" id="s-<?= $site ?>" name="<?= $site ?>" maxlength="300" value="<?= e((string) ($social[$site] ?? '')) ?>"><?php endforeach; ?><?php if ($may): ?><p><button class="btn btn-secondary">Save pages</button></p><?php endif; ?></form></section></div>
<div><section><h2>New businesses</h2><form method="post" class="ws-form"><?= $csrf ?><input type="hidden" name="action" value="update_settings"><label class="adm-check"><input type="checkbox" name="allow_vendor_registration" value="1" <?= $allowVendorReg ? 'checked' : '' ?>> Let businesses sign up by themselves</label><p class="text-muted">Untick this to close the sign-up page. Businesses already here keep working.</p><?php if ($may): ?><p><button class="btn btn-secondary">Save</button></p><?php endif; ?></form></section>
<section><h2>Set in other places</h2><ul class="vw-latest"><li><a href="<?= BASE_URL ?>admin/money-terms.php">Charges, dollar rate and boost price</a></li><li><a href="<?= BASE_URL ?>admin/users.php">Who works here</a></li><li><a href="<?= BASE_URL ?>admin/popup_manager.php">Home page notice</a></li></ul></section></div></div>
<?php require_once __DIR__ . '/../includes/admin_footer.php';
