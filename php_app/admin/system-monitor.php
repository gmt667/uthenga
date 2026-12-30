<?php
/** Health: is everything the website needs working, in words the owner can act on. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/mailer.php';
requireAdminPermission('platform_health.view');
$pageTitle = 'Health';
$activeNav = 'admin-system-monitor';
$size = static fn(float $bytes): string => $bytes >= 1073741824 ? number_format($bytes / 1073741824, 1) . ' GB' : ($bytes >= 1048576 ? number_format($bytes / 1048576, 1) . ' MB' : number_format(max(1, $bytes / 1024)) . ' KB');
$started = microtime(true);
$db = dbQueryOne('SELECT COALESCE(SUM(data_length + index_length), 0) AS size FROM information_schema.tables WHERE table_schema = DATABASE()');
$took = (microtime(true) - $started) * 1000;
$checks = []; // good or not, name, what we found, what to do
$checks[] = [$took < 2000, 'Database', 'Answering. It holds ' . $size((float) $db['size']) . '.', 'It is slow just now. If this lasts, ask the hosting company.'];

$mailSet = uthenga_env('UTHENGA_SMTP_HOST', '') !== '';
$checks[] = [$mailSet, 'Email', 'Sent through ' . (str_contains((string) uthenga_env('UTHENGA_SMTP_HOST', ''), 'brevo') ? 'Brevo' : 'your email service') . '.', 'No email service is set, so sign-up codes may not arrive. Run scripts/set_mail.php in the cPanel Terminal.'];
$codes = uthenga_table_exists('account_verification_codes') ? dbQueryOne('SELECT COUNT(DISTINCT c.user_id) AS sent, COUNT(DISTINCT CASE WHEN u.email_verified_at IS NOT NULL OR u.phone_verified_at IS NOT NULL THEN c.user_id END) AS done FROM account_verification_codes c INNER JOIN users u ON u.id = c.user_id WHERE c.created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)') : ['sent' => 0, 'done' => 0];
$checks[] = [(int) $codes['sent'] < 4 || (int) $codes['done'] * 2 >= (int) $codes['sent'], 'Sign-up codes', (int) $codes['sent'] === 0 ? 'Nobody has signed up in the last 7 days.' : number_format((int) $codes['done']) . ' of ' . number_format((int) $codes['sent']) . ' people who were sent a code this week finished signing up.', 'Only ' . (int) $codes['done'] . ' of ' . (int) $codes['sent'] . ' people who were sent a code this week finished. See Waiting for a code.'];

$uploads = [];
foreach (['uploads', 'cache'] as $folder) if (is_dir(dirname(__DIR__) . '/' . $folder) && !is_writable(dirname(__DIR__) . '/' . $folder)) $uploads[] = $folder;
$checks[] = [!$uploads, 'Photos and files', 'New photos can be saved. The largest file is ' . ini_get('upload_max_filesize') . '.', 'New photos cannot be saved. In cPanel File Manager, set the folder “' . implode('” and “', $uploads) . '” to 755.'];
$free = @disk_free_space(__DIR__); $total = @disk_total_space(__DIR__);
if ($free !== false && $total) $checks[] = [$free > 5368709120, 'Room on the server', $size((float) $free) . ' free of ' . $size((float) $total) . '. The server is shared with other websites.', 'Only ' . $size((float) $free) . ' is left on the server, which is shared with other websites. Tell the hosting company.'];
// Written by scripts/backup.sh, which cPanel runs every night.
$copy = json_decode((string) getSetting('last_backup', ''), true) ?: [];
$copyAt = (int) ($copy['at'] ?? 0);
$checks[] = [$copyAt > time() - 30 * 3600 && !empty($copy['ok']), 'Daily backup', 'Last made ' . ($copyAt ? date('j F, H:i', strtotime(uthenga_local_time(gmdate('Y-m-d H:i:s', $copyAt), 'Y-m-d H:i:s'))) : '') . '. ' . (int) ($copy['kept'] ?? 0) . ' kept, each about ' . $size((float) ($copy['bytes'] ?? 0)) . '. Download one now and then from the folder backups/daily in cPanel File Manager, so that a copy lives somewhere else.', $copyAt ? 'The last good backup is from ' . uthenga_local_time(gmdate('Y-m-d H:i:s', $copyAt), 'j F, H:i') . '. ' . ($copy['why'] ?? 'Check Cron Jobs in cPanel.') : 'No daily backup has been made yet.'];
$secure = str_starts_with((string) PUBLIC_BASE_URL, 'https://');
$checks[] = [$secure || APP_ENV === 'development', 'Safe address', 'People reach the site through https.', 'The site address is not https. Turn on AutoSSL in cPanel.'];
require_once __DIR__ . '/../includes/financial_controls.php';
$checks[] = [uthenga_financial_callback_commit_allowed(), 'Online payment', 'On.', 'Switched off until PayChangu has been tested. Shop orders are paid in cash on delivery.'];
$checks[] = [version_compare(PHP_VERSION, '8.1', '>='), 'Software', 'PHP ' . PHP_VERSION . '.', 'PHP ' . PHP_VERSION . ' is too old. Choose 8.3 in cPanel under Select PHP Version.'];
$wrong = array_values(array_filter($checks, static fn(array $c): bool => !$c[0]));
$on = static fn(string $since): int => uthenga_table_exists('device_sessions') ? dbCount("SELECT COUNT(DISTINCT user_id) FROM device_sessions WHERE last_active_at > DATE_SUB(NOW(), INTERVAL $since)") : 0;
require_once __DIR__ . '/includes/admin_header.php';
?>
<div class="page-header"><div><h1 class="page-title">Health</h1><p class="text-muted"><?= !$wrong ? 'Everything the website needs is working.' : (count($wrong) === 1 ? 'One thing needs you. The rest is working.' : count($wrong) . ' things need you. The rest is working.') ?></p></div></div>
<table class="ws-table health"><thead><tr><th>What</th><th>Now</th><th>State</th></tr></thead><tbody><?php foreach ([...$wrong, ...array_filter($checks, static fn(array $c): bool => $c[0])] as [$good, $name, $fine, $fix]): ?><tr><td><strong><?= e($name) ?></strong></td><td><?= e($good ? $fine : $fix) ?></td><td><span class="badge <?= $good ? 'badge-approved' : 'badge-pending' ?>"><?= $good ? 'Working' : 'Needs you' ?></span></td></tr><?php endforeach; ?></tbody></table>
<section><h2>People using the site</h2><dl class="vw-figures"><div><dt>Signed in today</dt><dd><?= number_format($on('1 DAY')) ?></dd></div><div><dt>In the last 7 days</dt><dd><?= number_format($on('7 DAY')) ?></dd></div><div><dt>In the last 30 days</dt><dd><?= number_format($on('30 DAY')) ?></dd></div></dl></section>
<?php require_once __DIR__ . '/includes/admin_footer.php';
