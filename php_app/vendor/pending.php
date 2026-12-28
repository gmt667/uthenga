<?php
/**
 * Uthenga — Vendor Pending Approval Page
 * Shown after vendor registration until admin approves the account.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';

// Must be logged in as a vendor role to see this page
if (!isLoggedIn()) redirect(BASE_URL . 'login.php');

$role = $_SESSION['user_role'];
if (!in_array($role, VENDOR_ROLES)) redirect(BASE_URL . 'dashboard.php');

$user = dbQueryOne('SELECT * FROM users WHERE id = ?', [$_SESSION['user_id']]);

// Already approved → go to portal
if ($user && $user['is_approved']) redirect(BASE_URL . 'vendor/dashboard.php');

$profile = dbQueryOne('SELECT * FROM vendor_profiles WHERE vendor_id = ?', [$_SESSION['user_id']]);
require_once __DIR__ . '/../includes/auth_shell.php';
uthenga_auth_card('We are checking your business'); ?>
  <p>Thank you, <?= e(explode(' ', (string) $user['name'])[0]) ?>. Someone on our team looks at every new business before it can sell. We will email <?= e($user['email']) ?> when yours is approved.</p>
  <dl class="ut-facts"><div><dt>Business</dt><dd><?= e((string) ($profile['business_name'] ?? $user['name'])) ?></dd></div><div><dt>Type</dt><dd><?= e(ucfirst(str_replace('_', ' ', (string) ($profile['category'] ?? str_replace('_vendor', '', (string) $role))))) ?></dd></div></dl>
  <?php if ($profile && empty($profile['id_number_enc'])): ?><p><a class="btn btn-primary" href="<?= BASE_URL ?>vendor/identity.php">Add your ID details</a></p><p>We cannot approve a business without them.</p><?php endif; ?>
  <p>While you wait, gather your photos, prices and opening times. You will need them for your first listing.</p>
  <div class="ut-auth__alt"><a href="<?= BASE_URL ?>dashboard.php">My tickets and bookings</a><a href="<?= BASE_URL ?>support.php?tab=new">Ask us something</a><a href="<?= BASE_URL ?>logout.php">Sign out</a></div>
<?php uthenga_auth_end();
