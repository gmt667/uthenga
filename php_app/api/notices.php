<?php
/**
 * The bell. GET: how many notes are unread, the latest ones, and for staff how much is waiting.
 * POST do=read | on | off | try: mark as read, ring this device when Uthenga is closed, stop that, ring it now to hear it.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/notices.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$say = static function (int $status, array $body): never { http_response_code($status); echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
if (!isLoggedIn()) $say(401, ['ok' => false, 'error' => 'Please sign in.']);
$me = (string) $_SESSION['user_id']; $role = (string) ($_SESSION['user_role'] ?? '');
$device = preg_match('/^[a-f0-9]{32}$/', (string) ($_COOKIE[NOTICE_DEVICE_COOKIE] ?? '')) ? (string) $_COOKIE[NOTICE_DEVICE_COOKIE] : '';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Asking for news is not using the account, so it must not keep a forgotten session open.
    session_abort();
    $rows = dbQuery('SELECT id, type, title, message, path, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 12', [$me]);
    uthenga_notices_soon();
    $say(200, ['ok' => true, 'unread' => dbCount('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$me]), 'last' => (int) ($rows[0]['id'] ?? 0),
        'on' => $device !== '' && uthenga_table_exists('uthenga_push_devices') && dbCount('SELECT COUNT(*) FROM uthenga_push_devices WHERE device = ? AND BINARY user_id = BINARY ?', [$device, $me]) > 0,
        'items' => array_map(static fn(array $n): array => ['id' => (int) $n['id'], 'title' => (string) $n['title'], 'text' => mb_strimwidth((string) $n['message'], 0, 260, '…'), 'url' => BASE_URL . notice_path($n, $role), 'read' => (bool) $n['is_read'], 'when' => uthenga_local_time((string) $n['created_at'], date('Y-m-d') === substr((string) $n['created_at'], 0, 10) ? 'H:i' : 'j M, H:i')], $rows)]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') $say(405, ['ok' => false]);
$in = json_decode((string) file_get_contents('php://input'), true) ?: [];
if (empty($_SESSION['csrf_token']) || !hash_equals((string) $_SESSION['csrf_token'], (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) $say(403, ['ok' => false, 'error' => 'This page has been open a while. Refresh it and try again.']);
switch ((string) ($in['do'] ?? '')) {
    case 'read':
        $id = (int) ($in['id'] ?? 0);
        dbExecute('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0' . ($id ? ' AND id = ' . $id : ''), [$me]);
        $say(200, ['ok' => true, 'unread' => dbCount('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$me])]);
    case 'key':
        $key = notice_key();
        $key ? $say(200, ['ok' => true, 'key' => notice_b64($key['public'])]) : $say(503, ['ok' => false, 'error' => 'This is not ready on our side yet. The tone still plays while Uthenga is open.']);
    case 'on':
        $s = is_array($in['subscription'] ?? null) ? $in['subscription'] : []; $url = (string) ($s['endpoint'] ?? ''); $point = (string) ($s['keys']['p256dh'] ?? ''); $auth = (string) ($s['keys']['auth'] ?? '');
        if (strlen($url) > 900 || !notice_service_ok($url) || strlen(notice_raw($point)) !== 65 || notice_raw($point)[0] !== "\x04" || strlen(notice_raw($auth)) !== 16) $say(422, ['ok' => false, 'error' => 'This browser cannot be rung while it is closed. The tone still plays while Uthenga is open.']);
        if ($device === '') { $device = bin2hex(random_bytes(16)); setcookie(NOTICE_DEVICE_COOKIE, $device, ['expires' => time() + 63072000, 'path' => '/', 'secure' => uthenga_is_https(), 'httponly' => true, 'samesite' => 'Lax']); }
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $label = (preg_match('/iPhone|iPad|Android|Windows|Mac OS|CrOS|Linux/', $ua, $m) ? ['Mac OS' => 'Mac', 'CrOS' => 'Chromebook'][$m[0]] ?? $m[0] : 'A device');
        dbExecute('INSERT INTO uthenga_push_devices (user_id, endpoint, endpoint_hash, p256dh, auth, device, label) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), p256dh = VALUES(p256dh), auth = VALUES(auth), device = VALUES(device), label = VALUES(label), fails = 0', [$me, $url, hash('sha256', $url), $point, $auth, $device, $label]);
        // One browser is one device, and ten devices are plenty.
        dbExecute('DELETE FROM uthenga_push_devices WHERE device = ? AND endpoint_hash <> ?', [$device, hash('sha256', $url)]);
        foreach (array_slice(array_column(dbQuery('SELECT id FROM uthenga_push_devices WHERE BINARY user_id = BINARY ? ORDER BY id DESC', [$me]), 'id'), 10) as $old) dbExecute('DELETE FROM uthenga_push_devices WHERE id = ?', [$old]);
        $say(200, ['ok' => true]);
    case 'off':
        if ($device !== '') dbExecute('DELETE FROM uthenga_push_devices WHERE device = ? AND BINARY user_id = BINARY ?', [$device, $me]);
        $say(200, ['ok' => true]);
    case 'try':
        $tries = array_filter((array) ($_SESSION['notice_tries'] ?? []), static fn($t): bool => $t > time() - 600);
        if (count($tries) >= 6) $say(429, ['ok' => false, 'error' => 'You have tried it a few times. Wait ten minutes.']);
        $_SESSION['notice_tries'] = [...$tries, time()];
        $mine = $device !== '' ? dbQuery('SELECT * FROM uthenga_push_devices WHERE device = ? AND BINARY user_id = BINARY ?', [$device, $me]) : [];
        session_write_close();
        $say(200, ['ok' => notice_send($mine, ['id' => 0, 'title' => 'This is how Uthenga rings', 'body' => 'You will hear from us like this, even when Uthenga is closed.', 'url' => PUBLIC_BASE_URL . notice_path(['type' => ''], $role)]) > 0]);
}
$say(400, ['ok' => false, 'error' => 'That did not work.']);
