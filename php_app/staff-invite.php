<?php
/** An invitation to work on an organiser's events. Only the invited address can accept it. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/auth_shell.php';
require_once __DIR__ . '/includes/tie/bootstrap.php';
require_once __DIR__ . '/includes/tie/Staff.php';
require_once __DIR__ . '/includes/dashboard_shell.php';

$token = is_string($_REQUEST['token'] ?? null) ? $_REQUEST['token'] : '';
$staff = new UthengaStaffService($pdo);
$inv = $staff->invitationByToken($token);
$here = BASE_URL . 'staff-invite.php?token=' . rawurlencode($token);
$mine = $inv && isLoggedIn() ? dbQueryOne('SELECT id, name, email FROM users WHERE id = ?', [$_SESSION['user_id']]) : null;
$match = $mine && strcasecmp((string) $mine['email'], (string) $inv['email']) === 0;
$error = '';
if ($match && $inv['status'] === 'accepted') redirect(BASE_URL . 'gate-duty.php?for=' . rawurlencode((string) $inv['vendor_id']));
if ($match && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) $error = 'This page has been open a while. Please try again.';
    else try {
        $staff->invitationAccept($mine, ['vendor_id' => $inv['vendor_id'], 'token' => $token]);
        require_once __DIR__ . '/includes/tell.php';
        uthenga_tell((string) $inv['vendor_id'], 'staff', $mine['name'] . ' joined your event team', $mine['name'] . ' accepted your invitation as ' . $inv['role_name'] . '.', 'vendor/portal.php');
        redirect(BASE_URL . 'gate-duty.php?for=' . rawurlencode((string) $inv['vendor_id']));
    } catch (Throwable $problem) { error_log('[Staff invitation] ' . $problem->getMessage()); $error = 'The invitation could not be accepted. Ask for a new one.'; }
}
$business = $inv ? uthenga_vendor_business_name((string) $inv['vendor_id']) : '';
uthenga_auth_card($inv ? 'Join the team at ' . $business : 'This invitation no longer works');
if (!$inv): ?><p>It may have been used, withdrawn, or replaced by a newer one. Ask the organiser to send it again.</p><p><a class="btn btn-secondary" href="<?= BASE_URL ?>index.php">Go to Uthenga</a></p>
<?php else:
    if ($error) uthenga_auth_say($error); ?>
  <p>Hello <?= e((string) $inv['first_name']) ?>. <?= e($business) ?> wants you as <strong><?= e((string) $inv['role_name']) ?></strong>, for <?= $inv['events'] ? e(implode(', ', $inv['events'])) : 'all their events' ?>.</p>
  <?php if ($match): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><input type="hidden" name="token" value="<?= e($token) ?>"><button class="btn btn-primary">Join the team</button></form>
  <?php elseif ($mine): ?><p>It was sent to another email address than the one you are signed in with. Sign out, then open the link again and sign in with the address that got the email.</p><p><a class="btn btn-secondary" href="<?= BASE_URL ?>logout.php">Sign out</a></p>
  <?php else: ?><p>Sign in with the email address that received this invitation, or create an account with it.</p><p><a class="btn btn-primary" href="<?= BASE_URL ?>login.php?redirect=<?= rawurlencode($here) ?>">Sign in</a> <a class="btn btn-secondary" href="<?= BASE_URL ?>register.php?redirect=<?= rawurlencode($here) ?>">Create an account</a></p><?php endif; ?>
<?php endif;
uthenga_auth_end();
