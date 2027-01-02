<?php
/** Security: wrong passwords, staff on new devices, and payments that look wrong. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/account_verification.php';
requireAdminPermission('security.view');
$pageTitle = 'Security';
$activeNav = 'admin-security';
$error = '';
const WRONG_SIGN_IN = "('Failed Admin Login', 'Admin Login Failed', 'Admin Login Denied')";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAdminPermission('security.manage');
    try {
        if (!validateCsrf()) throw new RuntimeException('Your session has expired. Please try again.');
        if (isset($_POST['seen'])) {
            // Everything up to what was on the screen. A sign-in that came in since still shows.
            dbExecute('UPDATE login_alerts SET is_read = 1 WHERE is_read = 0 AND id <= ?', [(int) $_POST['seen']]);
            logAction('Staff sign-ins checked', '');
            $_SESSION['admin_notice'] = 'Marked as seen.';
        } elseif (isset($_POST['odd'])) {
            $to = ($_POST['is'] ?? '') === 'fine' ? 'dismissed' : 'escalated';
            dbExecute("UPDATE fraud_alerts SET status = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ? AND status IN ('open', 'escalated')", [$to, $_SESSION['user_id'], (int) $_POST['odd']]);
            logAction('Odd payment checked', 'Number ' . (int) $_POST['odd'] . ($to === 'dismissed' ? ', it is fine' : ', still being looked at'));
            $_SESSION['admin_notice'] = $to === 'dismissed' ? 'Marked as fine.' : 'Kept on the list.';
        }
        redirect(BASE_URL . 'admin/security.php');
    } catch (PDOException $fault) { throw $fault;
    } catch (RuntimeException $problem) { $error = $problem->getMessage(); }
}
$notice = $_SESSION['admin_notice'] ?? ''; unset($_SESSION['admin_notice']);
$odd = uthenga_table_exists('fraud_alerts') ? dbQuery("SELECT f.*, u.name AS person, b.booking_code FROM fraud_alerts f LEFT JOIN users u ON u.id = f.user_id LEFT JOIN bookings b ON b.id = f.booking_id WHERE f.status IN ('open', 'escalated') ORDER BY f.risk_score DESC, f.created_at DESC LIMIT 50") : [];
// A customer on a new phone is ordinary and they are told themselves. A member of staff on one is worth a look.
$new = uthenga_table_exists('login_alerts') ? dbQuery('SELECT l.id, l.ip_address, l.user_agent, l.is_read, l.created_at, u.name, u.role FROM login_alerts l INNER JOIN users u ON u.id = l.user_id WHERE u.role IN (?, ?) ORDER BY l.is_read, l.id DESC LIMIT 20', [ROLE_ADMIN, ROLE_SUPER_ADMIN]) : [];
$unseen = array_values(array_filter($new, static fn(array $l): bool => !$l['is_read']));
$tries = static fn(string $since): int => dbCount('SELECT COUNT(*) FROM audit_logs WHERE action IN ' . WRONG_SIGN_IN . " AND created_at > DATE_SUB(NOW(), INTERVAL $since)");
$places = [];
foreach (dbQuery('SELECT user_name, details, created_at FROM audit_logs WHERE action IN ' . WRONG_SIGN_IN . ' AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY) ORDER BY id DESC LIMIT 2000') as $row) {
    $from = preg_match('/\bip[=:] ?([0-9a-f.:]+)/i', (string) $row['details'], $m) ? $m[1] : '';
    $places[$from] ??= ['n' => 0, 'last' => $row['created_at'], 'who' => []];
    $places[$from]['n']++;
    if ($row['user_name'] !== 'Unknown') $places[$from]['who'][$row['user_name']] = true;
}
uasort($places, static fn(array $a, array $b): int => $b['n'] <=> $a['n']);
$stop = dbQuery('SELECT name, role, two_factor_enabled FROM users WHERE role IN (?, ?) AND is_approved = 1', [ROLE_ADMIN, ROLE_SUPER_ADMIN]);
$without = array_filter($stop, static fn(array $u): bool => !$u['two_factor_enabled']);
$may = adminHasPermission('security.manage');
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
require_once __DIR__ . '/includes/admin_header.php';
?>
<div class="page-header"><div><h1 class="page-title">Security</h1><p class="text-muted">Who has tried to get into this office, and payments that look wrong.</p></div></div>
<?php if ($notice !== ''): ?><div class="alert alert-success" role="status"><?= e($notice) ?></div><?php endif; if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<dl class="vw-figures">
  <div><dt>Wrong staff sign-ins today</dt><dd><?= number_format($tries('1 DAY')) ?></dd><p><?= number_format($tries('30 DAY')) ?> in the last 30 days</p></div>
  <div><dt>Staff on a new device</dt><dd><?= count($unseen) ?></dd><p>Not looked at yet</p></div>
  <div><dt>Payments that look wrong</dt><dd><?= count($odd) ?></dd></div>
</dl>
<?php if ($odd): ?><section><h2>Payments that look wrong</h2><div class="ws-scroll"><table class="ws-table"><thead><tr><th>What</th><th>Who</th><th>Booking</th><th>When</th><th><span class="sr-only">Decide</span></th></tr></thead><tbody><?php foreach ($odd as $f): ?><tr><td><strong><?= e(ucfirst(str_replace('_', ' ', (string) $f['alert_type']))) ?></strong><?= $f['details'] ? '<br>' . e($f['details']) : '' ?></td><td><?= e($f['person'] ?? 'Someone not signed in') ?></td><td><?= $f['booking_code'] ? '<a href="' . BASE_URL . 'admin/bookings.php?id=' . rawurlencode((string) $f['booking_code']) . '">' . e($f['booking_code']) . '</a>' : 'None' ?></td><td><?= e(office_when($f['created_at'])) ?><?= $f['status'] === 'escalated' ? '<br><span class="badge badge-pending">Being looked at</span>' : '' ?></td><td><?php if ($may): ?><form method="post"><?= $csrf ?><input type="hidden" name="odd" value="<?= (int) $f['id'] ?>"><button class="btn btn-secondary btn-sm" name="is" value="fine">It is fine</button><?php if ($f['status'] === 'open'): ?> <button class="btn btn-secondary btn-sm" name="is" value="look">Keep looking at it</button><?php endif; ?></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
<section><div class="ws-head"><h2>Staff on a new device</h2><?php if ($unseen && $may): ?><form method="post"><?= $csrf ?><button class="btn btn-secondary btn-sm" name="seen" value="<?= (int) max(array_column($unseen, 'id')) ?>">I have seen these</button></form><?php endif; ?></div>
<?php if (!$new): ?><p class="cx-none">Nobody on the staff has used a new device.</p><?php else: ?><p class="text-muted">If one of these was not you or your staff, give that person a new password under Staff accounts straight away. It signs everyone out of that account.</p>
<table class="ws-table"><thead><tr><th>Who</th><th>Device</th><th>Internet address</th><th>When</th></tr></thead><tbody><?php foreach ($new as $l): ?><tr><td><?= $l['is_read'] ? e($l['name']) : '<strong>' . e($l['name']) . '</strong> <span class="badge badge-pending">New</span>' ?></td><td><?= e(uthenga_device_name((string) $l['user_agent'])['device_name']) ?></td><td><?= e($l['ip_address']) ?></td><td><?= e(office_when($l['created_at'])) ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></section>
<section><h2>Wrong staff sign-ins, last 30 days</h2>
<?php if (!$places): ?><p class="cx-none">None.</p><?php else: ?><p class="text-muted">After 8 wrong tries on one account, or 40 from one place, sign-in stops for <?= UthengaAuthThrottle::WINDOW_MINUTES ?> minutes.</p>
<table class="ws-table"><thead><tr><th>Internet address</th><th class="num">Wrong tries</th><th>Whose account</th><th>Last try</th></tr></thead><tbody><?php foreach (array_slice($places, 0, 20, true) as $from => $p): ?><tr><td><?= $from !== '' ? e((string) $from) : 'Not written down' ?></td><td class="num"><?= number_format($p['n']) ?></td><td><?= $p['who'] ? e(implode(', ', array_keys($p['who']))) : 'An email that is not on the staff' ?></td><td><?= e(office_when($p['last'])) ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></section>
<section><h2>A code as well as a password</h2><p><?php if (!$without): ?>Every member of staff needs a code from their phone to sign in.<?php else: ?><strong><?= e(implode(', ', array_column($without, 'name'))) ?></strong> <?= count($without) === 1 ? 'signs' : 'sign' ?> in with only a password. Each person can turn on a code from their phone under <a href="<?= BASE_URL ?>admin/profile.php#code">My profile</a>.<?php endif; ?></p><p><a href="<?= BASE_URL ?>admin/logs.php">Everything staff have done is in the audit log</a></p></section>
<?php require_once __DIR__ . '/includes/admin_footer.php';
