<?php
/** A business that was turned down or paused. One that is only waiting goes to its dashboard and gets ready there. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
if (!isLoggedIn()) redirect(BASE_URL . 'login.php');
if (!in_array($_SESSION['user_role'], VENDOR_ROLES, true)) redirect(BASE_URL . 'dashboard.php');
$vendorId = (string) $_SESSION['user_id'];
$standing = vendorStanding($vendorId);
if (!in_array($standing, ['rejected', 'suspended'], true)) redirect(BASE_URL . 'vendor/portal.php');
$profile = dbQueryOne('SELECT business_name, rejection_reason FROM vendor_profiles WHERE vendor_id = ?', [$vendorId]) ?: [];
$name = (string) ($profile['business_name'] ?? $_SESSION['user_name']);
$why = trim((string) ($profile['rejection_reason'] ?? ''));
require_once __DIR__ . '/../includes/auth_shell.php';
uthenga_auth_card($standing === 'suspended' ? 'Your business is paused' : 'We could not approve your business'); ?>
  <p><?= $standing === 'suspended' ? e($name) . ' cannot be booked for now. Tickets already sold still count.' : 'We looked at ' . e($name) . ' and could not approve it yet.' ?></p>
  <?php if ($why !== ''): ?><p><strong>The office wrote:</strong> <?= e($why) ?></p><?php endif; ?>
  <p><a class="btn btn-primary" href="<?= BASE_URL ?>support.php?tab=new">Write to us about it</a></p>
  <div class="ut-auth__alt"><a href="<?= BASE_URL ?>dashboard.php">My tickets and bookings</a><a href="<?= BASE_URL ?>logout.php">Sign out</a></div>
<?php uthenga_auth_end();
