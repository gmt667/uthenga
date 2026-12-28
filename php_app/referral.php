<?php
/** Invite a friend: your link, and who has joined with it. Points are given when the friend confirms their account. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/auth_check.php';
requireLogin();
require_once __DIR__ . '/includes/dashboard_shell.php';

$userId = (string) $_SESSION['user_id'];
$mine = dbQueryOne('SELECT * FROM referral_codes WHERE user_id = ?', [$userId]);
for ($try = 0; !$mine && $try < 5; $try++) {
    $code = 'UTH' . strtoupper(bin2hex(random_bytes(3)));
    if (dbQueryOne('SELECT id FROM referral_codes WHERE code = ?', [$code])) continue;
    dbExecute("INSERT INTO referral_codes (id, user_id, code, reward_type, reward_value, uses_count, is_active, created_at) VALUES (?, ?, ?, 'loyalty_points', 500, 0, 1, NOW())", [generateId('REF'), $userId, $code]);
    dbExecute('UPDATE users SET referral_code = ? WHERE id = ?', [$code, $userId]);
    $mine = dbQueryOne('SELECT * FROM referral_codes WHERE user_id = ?', [$userId]);
}
$friends = $mine ? dbQuery('SELECT u.name, r.created_at, r.referrer_rewarded FROM referral_uses r INNER JOIN users u ON u.id = r.referred_user_id WHERE r.referral_code_id = ? ORDER BY r.created_at DESC', [$mine['id']]) : [];
$points = (int) dbQueryOne('SELECT loyalty_points FROM users WHERE id = ?', [$userId])['loyalty_points'];
$link = PUBLIC_BASE_URL . 'register.php?ref=' . rawurlencode((string) ($mine['code'] ?? ''));
renderDashboardChromeStart(['title' => 'Invite a friend', 'active' => 'profile.php', 'scripts' => ['assets/js/invite.js']]);
$inWebsite = !in_array((string) ($_SESSION['user_role'] ?? ''), VENDOR_ROLES, true);
if ($inWebsite) echo '<div class="ut-wrap cx-page"><div class="cx-head"><h1>Invite a friend</h1></div>';
?>
<section class="iv"><p>Send your link to a friend. When they join and confirm their account, you both get 500 points.</p>
  <label class="form-label" for="iv-link">Your link</label>
  <div class="gt-type"><input class="form-control" id="iv-link" value="<?= e($link) ?>" readonly><button type="button" class="btn btn-primary" id="iv-copy">Copy</button></div>
  <p class="iv-ways"><a class="btn btn-secondary" href="https://wa.me/?text=<?= rawurlencode('Join me on Uthenga for events, stays and travel in Malawi: ' . $link) ?>" target="_blank" rel="noopener">Send on WhatsApp</a> <span>Or tell them your code, <strong><?= e((string) ($mine['code'] ?? '')) ?></strong>.</span></p>
  <p role="status" id="iv-said"></p></section>
<section><h2>Who has joined</h2><p>You have <?= number_format($points) ?> <?= $points === 1 ? 'point' : 'points' ?>.</p>
  <?php if (!$friends): ?><p class="cx-none">Nobody has used your link yet.</p><?php else: ?>
  <ul class="cx-todo"><?php foreach ($friends as $f): ?><li><strong><?= e(explode(' ', trim((string) $f['name']))[0]) ?></strong> joined on <?= e(uthenga_local_time((string) $f['created_at'], 'j F Y')) ?><?= $f['referrer_rewarded'] ? '. You got 500 points.' : '.' ?></li><?php endforeach; ?></ul><?php endif; ?></section>
<?php if ($inWebsite) echo '</div>';
renderDashboardChromeEnd();
