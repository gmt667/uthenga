<?php
/** People who signed up and never entered their code. Staff can phone them and confirm the account by hand. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/account_verification.php';
requireAdminPermission('support.view');
$pageTitle = 'Waiting for a code';
$activeNav = 'admin-signups';
$mayEdit = adminHasPermission('support.manage');
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAdminPermission('support.manage');
    try {
        if (!validateCsrf()) throw new RuntimeException('Please refresh the page and try again.');
        $person = dbQueryOne('SELECT * FROM users WHERE id = ?', [(string) ($_POST['id'] ?? '')]);
        if (!$person || !UthengaAccountVerification::isRequired($person)) throw new RuntimeException('That account is already confirmed.');
        if (empty($_POST['spoke'])) throw new RuntimeException('Phone them first, then tick the box to say you spoke to them.');
        if (trim((string) $person['phone']) === '') throw new RuntimeException('There is no phone number on this account, so it cannot be confirmed by phone.');
        dbExecute('UPDATE users SET phone_verified_at = NOW() WHERE id = ? AND email_verified_at IS NULL AND phone_verified_at IS NULL', [$person['id']]);
        dbExecute('UPDATE account_verification_codes SET consumed_at = NOW() WHERE user_id = ? AND consumed_at IS NULL', [$person['id']]);
        logAction('Account confirmed by phone', $person['name'] . ' (' . $person['id'] . ') was confirmed by staff after a call.');
        $_SESSION['admin_notice'] = $person['name'] . ' is confirmed. They can sign in with the email and password they chose.';
        redirect(BASE_URL . 'admin/signups.php');
    } catch (RuntimeException $problem) { $error = $problem->getMessage(); }
}

$people = array_filter(
    dbQuery("SELECT u.*, (SELECT MAX(c.created_at) FROM account_verification_codes c WHERE c.user_id = u.id) AS last_code FROM users u
             WHERE u.email_verified_at IS NULL AND u.phone_verified_at IS NULL AND EXISTS (SELECT 1 FROM account_verification_codes c WHERE c.user_id = u.id)
             ORDER BY last_code DESC LIMIT 200"),
    static fn(array $u): bool => UthengaAccountVerification::isRequired($u) && !uthenga_mail_withheld((string) $u['email'])
);
$why = ['unknown' => 'This mailbox does not exist', 'refused' => 'Their mail service refused our message', '' => 'Sent. It may be in their spam folder'];
$notice = $_SESSION['admin_notice'] ?? '';
unset($_SESSION['admin_notice']);
require __DIR__ . '/includes/admin_header.php';
if ($error !== '') echo '<div class="alert alert-error" role="alert">' . e($error) . '</div>';
if ($notice !== '') echo '<div class="alert alert-success" role="status">' . e($notice) . '</div>';
?>
<p>These people signed up but have not entered their code. Phone them, check that they really signed up, then confirm the account here.</p>
<?php if (!$people): ?><p><b>Nobody is waiting.</b> Everyone who signed up has confirmed their account.</p><?php else: ?>
<div class="glass-panel"><div class="table-responsive"><table class="admin-table"><thead><tr><th>Name</th><th>Contact</th><th>Joining as</th><th>Last code</th><th>What happened</th><?php if ($mayEdit): ?><th>Confirm</th><?php endif; ?></tr></thead><tbody>
<?php foreach ($people as $u): $phone = trim((string) $u['phone']); ?><tr>
  <td><b><?= e($u['name']) ?></b></td>
  <td><?= $phone !== '' ? '<a href="tel:' . e(preg_replace('/[^\d+]/', '', $phone)) . '">' . e($phone) . '</a><br>' : '' ?><?= e($u['email']) ?></td>
  <td><?= $u['role'] === ROLE_CUSTOMER ? 'Customer' : 'Business' ?></td>
  <td><?= e(date('j M, H:i', strtotime((string) $u['last_code']))) ?></td>
  <td><?= e($why[uthenga_mail_returned((string) $u['email'], time() - 86400 * 3)]) ?></td>
  <?php if ($mayEdit): ?><td><?php if ($phone === ''): ?>No phone number<?php else: ?><form method="post" style="display:grid;gap:.5rem;justify-items:start"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><input type="hidden" name="id" value="<?= e($u['id']) ?>">
    <label style="display:flex;gap:.5rem;align-items:center;margin:0"><input type="checkbox" name="spoke" value="1" required style="margin:0;width:auto">I spoke to them</label><button class="btn btn-primary btn-sm">Confirm account</button></form><?php endif; ?></td><?php endif; ?>
</tr><?php endforeach; ?></tbody></table></div></div>
<?php endif;
require __DIR__ . '/includes/admin_footer.php';
