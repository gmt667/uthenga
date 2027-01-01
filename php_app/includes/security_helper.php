<?php
/**
 * Uthenga — Security Helper
 * Contains utility functions for device fingerprinting, session management, and login alerts.
 */

require_once __DIR__ . '/../db.php';

/** What someone is using, in words. Every browser also claims to be the ones before it, so the order matters. */
function uthenga_device_name(string $ua): array
{
    $first = static function (array $names, string $else) use ($ua): string { foreach ($names as $pattern => $name) if (preg_match($pattern, $ua)) return $name; return $else; };
    $os = $first(['/iphone|ipod/i' => 'iPhone', '/ipad/i' => 'iPad', '/android/i' => 'Android', '/windows|win32/i' => 'Windows', '/macintosh|mac os x/i' => 'Mac', '/cros/i' => 'Chromebook', '/linux/i' => 'Linux'], 'a device we do not know');
    $browser = $first(['/opera mini/i' => 'Opera Mini', '/opr\/|opera/i' => 'Opera', '/edg(e|a|ios)?\//i' => 'Edge', '/samsungbrowser/i' => 'Samsung Internet', '/firefox|fxios/i' => 'Firefox', '/chrome|crios/i' => 'Chrome', '/safari/i' => 'Safari', '/msie|trident/i' => 'Internet Explorer'], 'A browser');
    return ['device_name' => "$browser on $os", 'device_type' => $os === 'iPad' ? 'tablet' : (in_array($os, ['iPhone', 'Android'], true) ? 'mobile' : 'desktop'), 'browser' => $browser, 'os' => $os];
}

function getDeviceFingerprint(): array {
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown');
    return uthenga_device_name($ua) + ['ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown', 'user_agent' => mb_substr($ua, 0, 500)];
}

/**
 * Registers a new device session in database and checks for login alerts.
 */
function registerDeviceSession(string $userId): void {
    if (!uthenga_table_exists('device_sessions')) {
        return;
    }

    $fingerprint = getDeviceFingerprint();
    $sessionToken = bin2hex(random_bytes(32));

    // Clear current flag for previous sessions of this user
    dbExecute('UPDATE device_sessions SET is_current = 0 WHERE user_id = ?', [$userId]);

    // Insert new session
    dbExecute("
        INSERT INTO device_sessions 
        (user_id, session_token, device_name, device_type, browser, os, ip_address, is_current, last_active_at, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW(), NOW())
    ", [
        $userId,
        $sessionToken,
        $fingerprint['device_name'],
        $fingerprint['device_type'],
        $fingerprint['browser'],
        $fingerprint['os'],
        $fingerprint['ip_address']
    ]);

    $_SESSION['device_session_token'] = $sessionToken;

    // Phones here change address many times a day, so for most people only the device counts. For staff the network counts too.
    $ip = (string) $fingerprint['ip_address'];
    $near = !in_array($_SESSION['user_role'] ?? '', ADMIN_ROLES, true) ? '' : (str_contains($ip, ':') ? implode(':', array_slice(explode(':', $ip), 0, 2)) . ':' : implode('.', array_slice(explode('.', $ip), 0, 2)) . '.');
    $exists = dbQueryOne('SELECT id FROM device_sessions WHERE user_id = ? AND browser = ? AND os = ? AND ip_address LIKE ? AND session_token <> ? LIMIT 1', [$userId, $fingerprint['browser'], $fingerprint['os'], $near . '%', $sessionToken]);

    if (!$exists) {
        if (!uthenga_table_exists('login_alerts')) {
            return;
        }

        // This is a new device login! Trigger alert/log
        dbExecute("
            INSERT INTO login_alerts (user_id, alert_type, ip_address, user_agent, details, is_read, created_at)
            VALUES (?, 'new_device', ?, ?, ?, 0, NOW())
        ", [
            $userId,
            $fingerprint['ip_address'],
            $fingerprint['user_agent'],
            json_encode(['device' => $fingerprint['device_name']])
        ]);

        // Add a notification for user
        try {
            dbExecute("
                INSERT INTO notifications (user_id, type, title, message, is_read, created_at)
                VALUES (?, 'security', 'Signed in on a new device', ?, 0, NOW())
            ", [
                $userId,
                "Your account was used on " . $fingerprint['device_name'] . ". If that was not you, change your password now."
            ]);
            if (function_exists('uthenga_notices_soon')) uthenga_notices_soon();
            // By email too, because whoever got in can read the note here. Not for the very first sign-in.
            $who = dbQueryOne('SELECT email, login_alert_email FROM users WHERE id = ?', [$userId]);
            if (PHP_SAPI !== 'cli' && !empty($who['email']) && (int) ($who['login_alert_email'] ?? 1) === 1 && dbCount('SELECT COUNT(*) FROM device_sessions WHERE user_id = ?', [$userId]) > 1) {
                register_shutdown_function(static function () use ($who, $fingerprint): void {
                    try {
                        require_once __DIR__ . '/tell.php';
                        uthenga_mail_note((string) $who['email'], 'New sign-in to your Uthenga account', 'Your account was used on ' . $fingerprint['device_name'] . ' at ' . uthenga_local_time(date('Y-m-d H:i:s'), 'H:i, j F Y') . ".\n\nIf that was you, there is nothing to do. If not, change your password now.", 'forgot-password.php');
                    } catch (Throwable $e) { error_log('[Sign-in alert] ' . $e->getMessage()); }
                });
            }
        } catch (Throwable $e) {
            // Try inserting without type or title in case schema differs, but catch errors to prevent login blocking
            try {
                dbExecute("
                    INSERT INTO notifications (user_id, message, is_read, created_at)
                    VALUES (?, ?, 0, NOW())
                ", [
                    $userId,
                    "New Login Alert: A login was detected on " . $fingerprint['device_name'] . " from IP " . $fingerprint['ip_address']
                ]);
            } catch (Throwable $e2) {
                // Log notification failure instead of crashing the login flow
                try {
                    dbExecute("
                        INSERT INTO audit_logs (user_id, user_name, user_role, action, details)
                        VALUES (?, 'System', 'System', 'Notification Error', ?)
                    ", [
                        $userId,
                        "Failed to insert login alert notification: " . $e2->getMessage()
                    ]);
                } catch (Throwable $e3) {
                    // Do nothing if everything fails
                }
            }
        }
    }
}
