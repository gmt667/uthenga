<?php
/**
 * Account confirmation by one-time code, and guessing limits.
 *
 * Customers and vendors get no session until they have proved that they own the
 * email address (or phone) they signed up with. Accounts created before this
 * existed are asked for a code the next time they sign in.
 */
require_once __DIR__ . '/restoration_helpers.php';
require_once __DIR__ . '/security_helper.php';

/** A sign-up nobody ever confirmed or used. Trying again may start it over instead of being refused for ever. */
function uthenga_signup_unfinished(array $user): bool
{
    if (!in_array($user['role'] ?? '', [...VENDOR_ROLES, ROLE_CUSTOMER], true) || !UthengaAccountVerification::isRequired($user) || !empty($user['last_login_at'])) return false;
    $id = (string) $user['id'];
    foreach (['bookings' => 'customer_id', 'shop_orders' => 'user_id', 'listings' => 'vendor_id'] as $table => $column) if (uthenga_table_exists($table) && dbCount("SELECT COUNT(*) FROM {$table} WHERE {$column} = ?", [$id]) > 0) return false;
    return true;
}

final class UthengaAccountVerification
{
    public const CODE_LENGTH = 6;
    public const TTL_MINUTES = 10;
    public const MAX_ATTEMPTS = 5;
    public const RESEND_SECONDS = 60;
    public const MAX_CODES_PER_HOUR = 5;

    public static function isRequired(array $user): bool
    {
        return !in_array($user['role'] ?? '', ADMIN_ROLES, true)
            && empty($user['email_verified_at']) && empty($user['phone_verified_at']);
    }

    /** Remember who is being verified, without signing them in. */
    public static function begin(array $user, string $redirect = ''): void
    {
        session_regenerate_id(true);
        $_SESSION['verify_user_id'] = (string) $user['id'];
        $_SESSION['verify_redirect'] = $redirect;
        $_SESSION['verify_proof'] = self::proof((string) $user['id']);
    }

    /** Ties the code to the sign-up it was asked for. If the same email is signed up again elsewhere, this one no longer counts. */
    private static function proof(string $userId): string
    {
        return hash('sha256', $userId . '|' . (string) (dbQueryOne('SELECT password_hash FROM users WHERE id = ?', [$userId])['password_hash'] ?? ''));
    }

    public static function pendingUser(): ?array
    {
        $id = (string) ($_SESSION['verify_user_id'] ?? '');
        return $id === '' ? null : (dbQueryOne('SELECT * FROM users WHERE id = ?', [$id]) ?: null);
    }

    public static function smsAvailable(): bool
    {
        require_once __DIR__ . '/tie/bootstrap.php';
        return class_exists('UthengaTieHttpSmsNotificationAdapter') && (new UthengaTieHttpSmsNotificationAdapter())->health()['instrumented'] === true;
    }

    /** @return array{sent:bool,message:string,wait:int,dev_code?:string} */
    public static function send(array $user, string $channel = 'email', bool $newAddress = false): array
    {
        $userId = (string) $user['id'];
        // Ages are computed by the database so PHP and MySQL time zones cannot disagree.
        $recent = dbQueryOne(
            "SELECT COUNT(*) AS total, MIN(TIMESTAMPDIFF(SECOND, created_at, NOW())) AS newest_age
             FROM account_verification_codes WHERE user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)",
            [$userId]
        );
        if (!$newAddress && (int) $recent['total'] > 0 && (int) $recent['newest_age'] < self::RESEND_SECONDS) {
            return ['sent' => false, 'wait' => self::RESEND_SECONDS - (int) $recent['newest_age'], 'message' => 'A code was sent a moment ago. Please check your messages before asking for another.'];
        }
        if ((int) $recent['total'] >= self::MAX_CODES_PER_HOUR) {
            return ['sent' => false, 'wait' => 0, 'message' => 'You have asked for several codes. Please wait an hour, or contact ' . SUPPORT_EMAIL . '.'];
        }

        $channel = $channel === 'sms' && self::smsAvailable() && trim((string) $user['phone']) !== '' ? 'sms' : 'email';
        $code = str_pad((string) random_int(0, 10 ** self::CODE_LENGTH - 1), self::CODE_LENGTH, '0', STR_PAD_LEFT);

        // Only the latest code may work.
        dbExecute('UPDATE account_verification_codes SET consumed_at = NOW() WHERE user_id = ? AND consumed_at IS NULL', [$userId]);
        dbExecute(
            'INSERT INTO account_verification_codes (user_id, channel, code_hash, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ' . self::TTL_MINUTES . ' MINUTE))',
            [$userId, $channel, password_hash($code, PASSWORD_DEFAULT)]
        );

        $delivered = $channel === 'sms' ? self::sms($user, $code) : self::email($user, $code);
        $result = ['sent' => $delivered, 'wait' => self::RESEND_SECONDS, 'message' => $delivered
            ? 'We sent a ' . self::CODE_LENGTH . '-digit code to ' . self::mask($user, $channel) . '.'
            : 'We could not send your code just now. Please try again in a minute, or contact ' . SUPPORT_EMAIL . '.'];
        // Local machines rarely have a mail server. Never exposed in production.
        if (APP_ENV === 'development') $result['dev_code'] = $code;
        return $result;
    }

    /** Says why the last code did not arrive, or '' if nothing came back. */
    public static function undelivered(array $user): string
    {
        $last = dbQueryOne("SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age FROM account_verification_codes WHERE user_id = ? AND channel = 'email' AND consumed_at IS NULL ORDER BY id DESC LIMIT 1", [(string) $user['id']]);
        if (!$last || (int) $last['age'] > 3600) return '';
        return match (uthenga_mail_returned((string) $user['email'], time() - (int) $last['age'] - 2)) {
            'unknown' => 'There is no mailbox at ' . $user['email'] . '. Check the spelling and correct it below.',
            'refused' => 'The mail service for ' . $user['email'] . ' refused our message. Use a different email address below.',
            default => '',
        };
    }

    /** Only a sign-up nobody has confirmed or used can swap its address here. */
    public static function changeEmail(array $user, string $email): string
    {
        $email = strtolower(trim($email));
        if (!uthenga_signup_unfinished($user)) return 'This account is already in use. Contact ' . SUPPORT_EMAIL . ' to change its email address.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 180) return 'Enter a full email address, like name@gmail.com.';
        if (dbQueryOne('SELECT id FROM users WHERE email = ? AND id <> ?', [$email, (string) $user['id']])) return 'That email address already has an account. Sign in with it instead.';
        // A code sent to the old address must not confirm the new one.
        dbExecute('UPDATE account_verification_codes SET consumed_at = NOW() WHERE user_id = ? AND consumed_at IS NULL', [(string) $user['id']]);
        dbExecute('UPDATE users SET email = ? WHERE id = ?', [$email, (string) $user['id']]);
        dbExecute('UPDATE vendors SET business_email = ? WHERE user_id = ? AND business_email = ?', [$email, (string) $user['id'], (string) $user['email']]);
        return '';
    }

    /** @return array{verified:bool,message:string} */
    public static function verify(array $user, string $code): array
    {
        if (isset($_SESSION['verify_proof']) && !hash_equals((string) $_SESSION['verify_proof'], self::proof((string) $user['id']))) {
            return ['verified' => false, 'message' => 'Someone started this sign-up again with a different password. If that was you, use the newest page. If not, please sign up again.'];
        }
        $code = preg_replace('/\D/', '', $code);
        $row = dbQueryOne(
            'SELECT * FROM account_verification_codes WHERE user_id = ? AND consumed_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1',
            [(string) $user['id']]
        );
        if (!$row) return ['verified' => false, 'message' => 'That code has expired. Ask for a new one.'];

        // Spend an attempt before comparing, so parallel guesses cannot share one.
        $counted = dbExecuteAffected('UPDATE account_verification_codes SET attempts = attempts + 1 WHERE id = ? AND consumed_at IS NULL AND attempts < ?', [$row['id'], self::MAX_ATTEMPTS]);
        if ($counted !== 1) return ['verified' => false, 'message' => 'Too many incorrect attempts. Ask for a new code.'];
        if (strlen($code) !== self::CODE_LENGTH || !password_verify($code, (string) $row['code_hash'])) {
            $left = self::MAX_ATTEMPTS - 1 - (int) $row['attempts'];
            return ['verified' => false, 'message' => $left > 0
                ? 'That code is not right. You have ' . $left . ' ' . ($left === 1 ? 'try' : 'tries') . ' left.'
                : 'That code is not right. Ask for a new one.'];
        }
        if (dbExecuteAffected('UPDATE account_verification_codes SET consumed_at = NOW() WHERE id = ? AND consumed_at IS NULL', [$row['id']]) !== 1) {
            return ['verified' => false, 'message' => 'That code has already been used.'];
        }
        $column = $row['channel'] === 'sms' ? 'phone_verified_at' : 'email_verified_at';
        dbExecute("UPDATE users SET {$column} = NOW() WHERE id = ?", [(string) $user['id']]);
        self::rewardReferral((string) $user['id']);
        return ['verified' => true, 'message' => 'Your account is confirmed.'];
    }

    public static function mask(array $user, string $channel = 'email'): string
    {
        if ($channel === 'sms') return 'the phone number ending ' . substr(preg_replace('/\D/', '', (string) $user['phone']), -3);
        [$name, $domain] = array_pad(explode('@', (string) $user['email'], 2), 2, '');
        return mb_substr($name, 0, 2) . str_repeat('•', max(2, min(6, mb_strlen($name) - 2))) . '@' . $domain;
    }

    private static function email(array $user, string $code): bool
    {
        $html = '<div style="font-family:system-ui,-apple-system,sans-serif;max-width:480px;margin:auto;padding:32px;color:#16202e">'
            . '<p style="margin:0 0 16px">Hello ' . e($user['name']) . ',</p>'
            . '<p style="margin:0 0 20px">Use this code to confirm your Uthenga account:</p>'
            . '<p style="margin:0 0 20px;font-size:34px;font-weight:700;letter-spacing:8px">' . $code . '</p>'
            . '<p style="margin:0;color:#5b6676">It works for ' . self::TTL_MINUTES . ' minutes. Uthenga staff will never ask you for it. If you did not sign up, you can ignore this email.</p></div>';
        return uthenga_send_mail((string) $user['email'], $code . ' is your Uthenga code', $html);
    }

    private static function sms(array $user, string $code): bool
    {
        try {
            $result = (new UthengaTieHttpSmsNotificationAdapter())->send(
                ['id' => 'otp-' . bin2hex(random_bytes(8)), 'title' => 'Uthenga', 'body' => $code . ' is your Uthenga code. It works for ' . self::TTL_MINUTES . ' minutes. Never share it.'],
                ['phone' => (string) $user['phone']]
            );
            return in_array($result->outcome, [UthengaTieNotificationDeliveryResult::SENT, UthengaTieNotificationDeliveryResult::DELIVERED], true);
        } catch (Throwable $error) {
            error_log('[Uthenga verification] SMS delivery failed.');
            return false;
        }
    }

    /** Paid once, after verification, so throwaway sign-ups cannot farm points. */
    private static function rewardReferral(string $userId): void
    {
        global $pdo;
        $user = dbQueryOne('SELECT pending_referral_code FROM users WHERE id = ?', [$userId]);
        $code = (string) ($user['pending_referral_code'] ?? '');
        if ($code === '') return;
        try {
            $pdo->beginTransaction();
            if (dbExecuteAffected('UPDATE users SET pending_referral_code = NULL WHERE id = ? AND pending_referral_code = ?', [$userId, $code]) === 1) {
                $referral = dbQueryOne('SELECT * FROM referral_codes WHERE code = ? AND is_active = 1', [$code]);
                if ($referral && (string) $referral['user_id'] !== $userId) {
                    dbExecute('INSERT INTO referral_uses (id, referral_code_id, referred_user_id, referrer_rewarded, referee_rewarded, created_at) VALUES (?, ?, ?, 1, 1, NOW())', [generateId('RFU'), $referral['id'], $userId]);
                    foreach ([[(string) $referral['user_id'], 'referral', 'Referral bonus for inviting a friend'], [$userId, 'signup', 'Sign-up bonus using a referral code']] as [$who, $reason, $note]) {
                        dbExecute('UPDATE users SET loyalty_points = loyalty_points + 500 WHERE id = ?', [$who]);
                        dbExecute('INSERT INTO loyalty_transactions (user_id, points, reason, description, created_at) VALUES (?, 500, ?, ?, NOW())', [$who, $reason, $note]);
                    }
                    dbExecute('UPDATE referral_codes SET uses_count = uses_count + 1 WHERE id = ?', [$referral['id']]);
                }
            }
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[Uthenga verification] Referral reward failed: ' . $error->getMessage());
        }
    }
}

/** Counts failed guesses per account and per address in a rolling window. */
final class UthengaAuthThrottle
{
    public const WINDOW_MINUTES = 15;

    private static function bucket(string $kind, string $value): string
    {
        return hash('sha256', $kind . '|' . strtolower(trim($value)));
    }

    public static function blocked(string $email): bool
    {
        foreach ([[self::bucket('account', $email), 8], [self::bucket('ip', (string) ($_SERVER['REMOTE_ADDR'] ?? '')), 40]] as [$bucket, $limit]) {
            $row = dbQueryOne('SELECT failures FROM auth_throttle WHERE bucket = ? AND window_start > DATE_SUB(NOW(), INTERVAL ' . self::WINDOW_MINUTES . ' MINUTE)', [$bucket]);
            if ($row && (int) $row['failures'] >= $limit) return true;
        }
        return false;
    }

    public static function fail(string $email): void
    {
        foreach ([self::bucket('account', $email), self::bucket('ip', (string) ($_SERVER['REMOTE_ADDR'] ?? ''))] as $bucket) {
            dbExecute(
                'INSERT INTO auth_throttle (bucket, failures, window_start) VALUES (?, 1, NOW())
                 ON DUPLICATE KEY UPDATE failures = IF(window_start > DATE_SUB(NOW(), INTERVAL ' . self::WINDOW_MINUTES . ' MINUTE), failures + 1, 1),
                                         window_start = IF(failures = 1, NOW(), window_start)',
                [$bucket]
            );
        }
    }

    public static function clear(string $email): void
    {
        dbExecute('DELETE FROM auth_throttle WHERE bucket = ?', [self::bucket('account', $email)]);
    }
}
