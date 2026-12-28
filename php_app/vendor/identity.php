<?php
/** A business owner who signed up before ID details were asked for adds them here. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/identity.php';
require_once __DIR__ . '/../includes/auth_shell.php';
requireLogin(VENDOR_ROLES);

$vendorId = (string) $_SESSION['user_id'];
$profile = dbQueryOne('SELECT * FROM vendor_profiles WHERE vendor_id = ?', [$vendorId]);
if (!$profile) redirect(BASE_URL . 'vendor/pending.php');
// Once checked, ID details are changed by asking the office, not by the account itself.
$locked = !empty($profile['id_number_enc']);
$errors = [];
$old = $profile;
if (!$locked && $_SERVER['REQUEST_METHOD'] === 'POST') {
    [$old, $errors] = uthenga_identity_input($_POST);
    if (!validateCsrf()) $errors = ['Please refresh the page and try again.'];
    if (!$errors) {
        try {
            uthenga_identity_save($vendorId, $old);
            redirect(BASE_URL . 'vendor/identity.php');
        } catch (RuntimeException $problem) { $errors[] = $problem->getMessage(); }
    }
}
uthenga_auth_card('Your ID details'); ?>
<?php if ($locked): ?>
  <p>We have your <?= e(strtolower(UTHENGA_ID_TYPES[$profile['id_type']] ?? 'ID')) ?> ending <?= e((string) $profile['id_last4']) ?>. To change it, <a href="<?= BASE_URL ?>support.php?tab=new">ask us</a>.</p>
<?php else: ?>
  <p>We need to know who is selling before money can be paid out. Only our review team sees these.</p>
  <?php foreach ($errors as $message): ?><div class="alert alert-error" role="alert"><?= e($message) ?></div><?php endforeach; ?>
  <form class="ut-auth__form" method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><?php uthenga_identity_fields($old); ?><button class="btn btn-primary">Save my details</button></form>
<?php endif; ?>
  <div class="ut-auth__alt"><a href="<?= BASE_URL ?>vendor/portal.php">Back</a><a href="<?= BASE_URL ?>logout.php">Sign out</a></div>
<?php uthenga_auth_end();
