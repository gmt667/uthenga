<?php
/** Whether this server can ring phones and computers. Shows no keys and sends nothing to anyone. */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../php_app/config.php'; require __DIR__ . '/../php_app/db.php'; require_once __DIR__ . '/../php_app/includes/functions.php'; require __DIR__ . '/../php_app/includes/notices.php';
$bad = 0; $say = static function (string $what, bool $good, string $more = '') use (&$bad): void { echo ($good ? 'ok    ' : 'WRONG ') . $what . ($more !== '' ? ': ' . $more : '') . "\n"; $bad += $good ? 0 : 1; };
$say('tables', uthenga_table_exists('uthenga_push_devices') && uthenga_column_exists('notifications', 'rung_at'));
$key = notice_key(); $say('signing key', $key !== null && strlen($key['public']) === 65, substr(sprintf('%o', (int) @fileperms(__DIR__ . '/../php_app/storage/push.key')), -3));
$them = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
try { $say('locking a message', strlen(notice_lock('try', notice_point($them), random_bytes(16))) === 106); } catch (Throwable $e) { $say('locking a message', false, $e->getMessage()); }
foreach (['https://fcm.googleapis.com/fcm/send/x' => 'Chrome, Edge on Android', 'https://updates.push.services.mozilla.com/wpush/v2/x' => 'Firefox', 'https://web.push.apple.com/x' => 'iPhone, Safari', 'https://wns2-par02p.notify.windows.com/w/?token=x' => 'Edge on Windows'] as $url => $who) {
    $c = curl_init($url); curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_HTTPHEADER => ['TTL: 0']]); curl_exec($c); $s = (int) curl_getinfo($c, CURLINFO_HTTP_CODE); curl_close($c); $say($who . ' can be reached', $s >= 200 && $s < 500, 'answered ' . $s);
}
$say('notes are sent after the page', PHP_SAPI === 'cli' || function_exists('fastcgi_finish_request'));
// Who in the office hears about what, and on how many of their devices.
$kinds = ['vendors.view' => 'new businesses', 'support.view' => 'questions and refunds', 'marketing.view' => 'posters', 'transport.view' => 'cars and airport'];
foreach (dbQuery('SELECT u.id, u.email, u.role, u.is_approved, p.permissions FROM users u LEFT JOIN admin_permissions p ON p.user_id = u.id WHERE u.role IN (?, ?) ORDER BY u.email', [ROLE_ADMIN, ROLE_SUPER_ADMIN]) as $a) {
    $may = json_decode((string) $a['permissions'], true) ?: []; $hears = [];
    foreach ($kinds as $need => $what) if ($a['role'] === ROLE_SUPER_ADMIN || in_array($need, $may, true)) $hears[] = $what;
    if (!(int) $a['is_approved']) $hears = [];
    echo '      ' . $a['email'] . ' (' . $a['role'] . ((int) $a['is_approved'] ? '' : ', paused') . ') hears about: ' . ($hears ? implode(', ', $hears) : 'NOTHING')
        . '; devices turned on: ' . dbCount('SELECT COUNT(*) FROM uthenga_push_devices WHERE user_id = ?', [$a['id']])
        . '; notes so far: ' . dbCount('SELECT COUNT(*) FROM notifications WHERE user_id = ?', [$a['id']]) . "\n";
}
$say('waiting to ring', true, (string) dbCount('SELECT COUNT(*) FROM notifications WHERE rung_at IS NULL AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)')); echo $bad ? "$bad WRONG\n" : "ALL FINE\n";
