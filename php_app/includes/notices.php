<?php
/**
 * Notes that ring. A note is a row in notifications; here it also reaches the phones and computers its owner
 * switched on, even with Uthenga closed. It goes straight from this server to the browser maker's delivery
 * service (Google, Apple, Mozilla or Microsoft), locked so that only that browser can read it (RFC 8291, 8292).
 */
const NOTICE_DEVICE_COOKIE = 'uthenga_device';
/** The delivery services browsers use. Nothing is ever sent to any other address. */
const NOTICE_SERVICES = '/^(?:fcm\.googleapis\.com|android\.googleapis\.com|jmt17\.google\.com|(?:[a-z0-9-]+\.)*push\.services\.mozilla\.com|(?:[a-z0-9-]+\.)*notify\.windows\.com|(?:[a-z0-9-]+\.)*push\.apple\.com)$/';

function notice_b64(string $raw): string { return rtrim(strtr(base64_encode($raw), '+/', '-_'), '='); }
function notice_raw(string $b64): string { return (string) base64_decode(strtr($b64, '-_', '+/'), false); }

/** This server's own signing key, made the first time it is needed and never shown. @return array{private:OpenSSLAsymmetricKey,public:string}|null */
function notice_key(): ?array
{
    static $key = null;
    if ($key !== null) return $key ?: null;
    $file = __DIR__ . '/../storage/push.key';
    if (!is_file($file)) {
        $new = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if (!$new || !openssl_pkey_export($new, $pem)) { error_log('[Notices] No key could be made.'); $key = false; return null; }
        // Two visitors at the same moment must not end up with two keys.
        $hand = @fopen($file, 'x');
        if ($hand) { chmod($file, 0600); fwrite($hand, $pem); fclose($hand); } else usleep(200000);
    }
    $private = openssl_pkey_get_private((string) @file_get_contents($file));
    if (!$private) { error_log('[Notices] The signing key cannot be read.'); $key = false; return null; }
    return $key = ['private' => $private, 'public' => notice_point($private)];
}

/** The public half as the 65 bytes browsers expect. */
function notice_point(OpenSSLAsymmetricKey $k): string
{
    $ec = openssl_pkey_get_details($k)['ec'];
    return "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
}

/** Proves to the delivery service that this server is the one the browser agreed to. */
function notice_pass(string $origin, array $key): string
{
    $say = notice_b64('{"typ":"JWT","alg":"ES256"}') . '.' . notice_b64(json_encode(['aud' => $origin, 'exp' => time() + 43200, 'sub' => 'mailto:' . SUPPORT_EMAIL], JSON_UNESCAPED_SLASHES));
    openssl_sign($say, $der, $key['private'], OPENSSL_ALGO_SHA256);
    // OpenSSL wraps the two numbers of the signature; the standard wants them bare.
    $at = 3; $n = ord($der[$at]); $r = substr($der, $at + 1, $n); $at += $n + 2; $s = substr($der, $at + 1, ord($der[$at]));
    $bare = static fn(string $x): string => str_pad(ltrim($x, "\0"), 32, "\0", STR_PAD_LEFT);
    return 'vapid t=' . $say . '.' . notice_b64($bare($r) . $bare($s)) . ', k=' . notice_b64($key['public']);
}

/** Locks a message so that only this one browser can open it. */
function notice_lock(string $text, string $theirPoint, string $auth): string
{
    $theirs = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $theirPoint), 64, "\n") . "-----END PUBLIC KEY-----\n");
    $mine = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    $shared = $theirs && $mine ? openssl_pkey_derive($theirs, $mine, 32) : false;
    if ($shared === false) throw new RuntimeException('That browser key does not work.');
    $point = notice_point($mine); $salt = random_bytes(16);
    $h = static fn(string $k, string $v): string => hash_hmac('sha256', $v, $k, true);
    $ikm = $h($h($auth, str_pad($shared, 32, "\0", STR_PAD_LEFT)), "WebPush: info\0" . $theirPoint . $point . "\x01");
    $prk = $h($salt, $ikm);
    $locked = openssl_encrypt($text . "\x02", 'aes-128-gcm', substr($h($prk, "Content-Encoding: aes128gcm\0\x01"), 0, 16), OPENSSL_RAW_DATA, substr($h($prk, "Content-Encoding: nonce\0\x01"), 0, 12), $tag);
    return $salt . pack('N', 4096) . chr(65) . $point . $locked . $tag;
}

/** Whether an address belongs to a browser maker's delivery service. */
function notice_service_ok(string $url): bool
{
    $p = parse_url($url);
    if (APP_ENV === 'development' && in_array($p['host'] ?? '', ['localhost', '127.0.0.1'], true)) return true;
    return ($p['scheme'] ?? '') === 'https' && empty($p['user']) && (empty($p['port']) || $p['port'] === 443) && preg_match(NOTICE_SERVICES, strtolower((string) ($p['host'] ?? ''))) === 1;
}

/** Sends one note to these devices, all at once, and forgets those that are gone. Returns how many took it. */
function notice_send(array $devices, array $note): int
{
    $key = notice_key();
    if (!$key || !$devices || !function_exists('curl_multi_init')) return 0;
    $text = json_encode($note, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    $all = curl_multi_init(); $calls = []; $took = 0;
    foreach ($devices as $d) {
        if (!notice_service_ok((string) $d['endpoint'])) continue;
        try { $body = notice_lock((string) $text, notice_raw((string) $d['p256dh']), notice_raw((string) $d['auth'])); } catch (Throwable) { dbExecute('DELETE FROM uthenga_push_devices WHERE id = ?', [$d['id']]); continue; }
        $p = parse_url((string) $d['endpoint']); $c = curl_init((string) $d['endpoint']);
        curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => ['Authorization: ' . notice_pass($p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : ''), $key), 'Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'TTL: 86400', 'Urgency: high', 'Expect:']]);
        curl_multi_add_handle($all, $c); $calls[] = [$c, $d];
    }
    do { $going = curl_multi_exec($all, $busy); if ($busy) curl_multi_select($all, 1.0); } while ($busy && $going === CURLM_OK);
    foreach ($calls as [$c, $d]) {
        $status = (int) curl_getinfo($c, CURLINFO_HTTP_CODE);
        if ($status >= 200 && $status < 300) { $took++; dbExecute('UPDATE uthenga_push_devices SET last_ok_at = NOW(), fails = 0 WHERE id = ?', [$d['id']]); }
        elseif (in_array($status, [404, 410], true) || (int) $d['fails'] >= 20) dbExecute('DELETE FROM uthenga_push_devices WHERE id = ?', [$d['id']]);
        else { dbExecute('UPDATE uthenga_push_devices SET fails = fails + 1 WHERE id = ?', [$d['id']]); error_log('[Notices] A delivery service answered ' . $status); }
        curl_multi_remove_handle($all, $c); curl_close($c);
    }
    curl_multi_close($all);
    return $took;
}

/** Where a note leads: its own page, or the first page of whoever it is for. */
function notice_path(array $n, string $role): string
{
    $path = (string) ($n['path'] ?? '');
    if ($path !== '' && preg_match('~^[a-z0-9_/-]+\.php(?:[?#][^\s"<>\\\\]*)?$~i', $path)) return $path;
    if (in_array($role, ADMIN_ROLES, true)) return ($n['type'] ?? '') === 'shop' ? 'admin/shop.php#orders' : 'admin/dashboard.php';
    return in_array($role, VENDOR_ROLES, true) ? 'vendor/portal.php' : ((($n['type'] ?? '') === 'shop') ? 'shop-orders.php' : 'dashboard.php');
}

/** Rings every note of the last quarter of an hour that has not rung yet. Each one rings once, whoever gets here first. */
function notices_ring(int $most = 40): void
{
    if (!uthenga_table_exists('uthenga_push_devices')) return;
    foreach (dbQuery('SELECT n.id, n.user_id, n.type, n.title, n.message, n.path, u.role FROM notifications n INNER JOIN users u ON u.id = n.user_id WHERE n.rung_at IS NULL AND n.created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE) ORDER BY n.id LIMIT ' . max(1, $most)) as $n) {
        if (dbExecuteAffected('UPDATE notifications SET rung_at = NOW() WHERE id = ? AND rung_at IS NULL', [$n['id']]) !== 1) continue;
        $devices = dbQuery('SELECT * FROM uthenga_push_devices WHERE BINARY user_id = BINARY ?', [$n['user_id']]);
        if (!$devices) continue;
        $office = in_array((string) $n['role'], ADMIN_ROLES, true) && UTHENGA_ADMIN_HOST !== '';
        notice_send($devices, ['id' => (int) $n['id'], 'title' => mb_strimwidth((string) $n['title'], 0, 90, '…'), 'body' => mb_strimwidth(preg_replace('/\s+/', ' ', ut_with_usd((string) $n['message'])), 0, 220, '…'), 'url' => ($office ? 'https://' . UTHENGA_ADMIN_HOST . '/' : PUBLIC_BASE_URL) . notice_path($n, (string) $n['role'])]);
    }
}

/** Tells the staff who can deal with it. */
function notice_office(string $permission, string $title, string $message, string $path): void
{
    try {
        foreach (dbQuery('SELECT u.id, u.role, p.permissions FROM users u LEFT JOIN admin_permissions p ON p.user_id = u.id WHERE u.role IN (?, ?) AND u.is_approved = 1', [ROLE_ADMIN, ROLE_SUPER_ADMIN]) as $a) {
            $may = json_decode((string) $a['permissions'], true);
            if ($a['role'] === ROLE_SUPER_ADMIN || (is_array($may) && in_array($permission, $may, true))) uthenga_notify_user((string) $a['id'], 'office', $title, $message, $path);
        }
    } catch (Throwable $e) { error_log('[Notices] ' . $e->getMessage()); }
}
