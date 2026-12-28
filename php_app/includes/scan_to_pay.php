<?php
/**
 * Scan to pay: one amount, owed to one business, carried by a QR code.
 *
 * The QR code only holds a link to this website. The amount and the payee are
 * always read from the database, so a changed or copied link cannot move money
 * to someone else, and nothing is ever paid to an account number in an image.
 */
final class UthengaScanToPay
{
    public const MIN = 100;
    public const MAX = 5000000;

    public static function url(string $query): string
    {
        return rtrim(PUBLIC_BASE_URL, '/') . '/pay.php?' . $query;
    }

    /** Only an approved, active business can be paid. */
    public static function vendor(string $vendorId): ?array
    {
        $marks = implode(',', array_fill(0, count(VENDOR_ROLES), '?'));
        return dbQueryOne(
            "SELECT u.id, u.role, COALESCE(NULLIF(p.business_name, ''), u.name) AS name, p.city FROM users u LEFT JOIN vendor_profiles p ON p.vendor_id = u.id
             WHERE u.id = ? AND u.is_approved = 1 AND u.role IN ($marks)", [$vendorId, ...VENDOR_ROLES]
        ) ?: null;
    }

    /** @throws UthengaPaymentRejected */
    public static function create(string $vendorId, float $amount, string $description, string $source = 'vendor', ?string $customerId = null): string
    {
        $vendor = uthenga_is_unsellable_sample($vendorId) ? null : self::vendor($vendorId);
        $amount = round($amount, 2);
        $description = mb_substr(trim($description), 0, 200);
        if (!$vendor) throw new UthengaPaymentRejected('This business cannot take payments right now.');
        if ($amount < self::MIN || $amount > self::MAX) throw new UthengaPaymentRejected('Enter an amount between ' . formatMWK(self::MIN) . ' and ' . formatMWK(self::MAX) . '.');
        if ($description === '') throw new UthengaPaymentRejected('Say what the payment is for.');
        if ($customerId !== null && dbCount('SELECT COUNT(*) FROM payment_requests WHERE claimed_by = ? AND source = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)', [$customerId, 'counter']) >= 20) {
            throw new UthengaPaymentRejected('You have started many payments in the last hour. Please wait a little.');
        }
        $category = match ($vendor['role']) { ROLE_HOTEL_MGR => 'accommodation', ROLE_TOUR_OP => 'tour', ROLE_TRANSPORT => 'transport', default => 'event' };
        $token = bin2hex(random_bytes(12));
        dbExecute(
            'INSERT INTO payment_requests (token, vendor_id, amount, description, source, fee_category, claimed_by, claimed_at, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, IF(? IS NULL, NULL, NOW()), DATE_ADD(NOW(), INTERVAL ' . ($customerId === null ? '1 DAY' : '1 HOUR') . '))',
            [$token, $vendorId, $amount, $description, $source, $category, $customerId, $customerId]
        );
        return $token;
    }

    public static function find(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{24}$/', $token)) return null;
        return dbQueryOne("SELECT *, (status = 'open' AND expires_at <= NOW()) AS is_expired FROM payment_requests WHERE token = ?", [$token]) ?: null;
    }

    /** Plain state for screens: open, paid, cancelled or expired. */
    public static function state(array $request): string
    {
        return $request['is_expired'] ? 'expired' : $request['status'];
    }

    /**
     * Reserves the request for one payer, so two people who scan the same code
     * cannot both pay it. The hold lasts as long as a payment session.
     * @throws UthengaPaymentRejected
     */
    public static function claim(string $token, string $customerId): array
    {
        $request = self::find($token);
        if (!$request) throw new UthengaPaymentRejected('This payment code is not valid.');
        if ($request['vendor_id'] === $customerId) throw new UthengaPaymentRejected('You cannot pay your own business.');
        dbExecute(
            "UPDATE payment_requests SET claimed_by = ?, claimed_at = NOW() WHERE token = ? AND status = 'open' AND expires_at > NOW()
             AND (claimed_by IS NULL OR claimed_by = ? OR claimed_at < DATE_SUB(NOW(), INTERVAL 60 MINUTE))", [$customerId, $token, $customerId]
        );
        $request = self::find($token);
        if (self::state($request) !== 'open') throw new UthengaPaymentRejected(['paid' => 'This has already been paid.', 'cancelled' => 'The business cancelled this payment.', 'expired' => 'This code has expired. Ask the business for a new one.'][self::state($request)]);
        if ($request['claimed_by'] !== $customerId) throw new UthengaPaymentRejected('Someone else is paying this right now.');
        if (!self::vendor($request['vendor_id'])) throw new UthengaPaymentRejected('This business cannot take payments right now.');
        return $request;
    }

    public static function release(string $token, string $customerId): void
    {
        dbExecute("UPDATE payment_requests SET claimed_by = NULL, claimed_at = NULL WHERE token = ? AND status = 'open' AND claimed_by = ? AND source = 'vendor'", [$token, $customerId]);
    }

    /** Called only after the payment engine has verified the money. */
    public static function settle(string $token, string $customerId, string $receiptNumber): void
    {
        $won = dbExecuteAffected("UPDATE payment_requests SET status = 'paid', paid_by = ?, paid_at = NOW(), receipt_number = ? WHERE token = ? AND status <> 'paid'", [$customerId, $receiptNumber, $token]);
        $request = self::find($token);
        if ($won !== 1 || !$request) {
            error_log('[Scan to pay] Verified payment for a request that was already settled: ' . $token . ' receipt ' . $receiptNumber);
            return;
        }
        $vendor = self::vendor($request['vendor_id']);
        $payer = (string) (dbQueryOne('SELECT name FROM users WHERE id = ?', [$customerId])['name'] ?? 'A customer');
        uthenga_notify_user($customerId, 'payment', 'Payment confirmed', 'You paid ' . formatMWK((float) $request['amount']) . ' to ' . ($vendor['name'] ?? 'the business') . ' for ' . $request['description'] . '.');
        uthenga_notify_user($request['vendor_id'], 'payment', 'You have been paid', $payer . ' paid ' . formatMWK((float) $request['amount']) . ' for ' . $request['description'] . '.');
    }

    public static function cancel(string $token, string $vendorId): bool
    {
        // Not while a customer has a live prompt on their phone.
        return dbExecuteAffected(
            "UPDATE payment_requests r SET r.status = 'cancelled' WHERE r.token = ? AND r.vendor_id = ? AND r.status = 'open'
             AND NOT EXISTS (SELECT 1 FROM uthenga_payment_intents i WHERE i.service_type = 'request' AND i.booking_id = r.token AND i.status IN ('PAYMENT_PENDING', 'PROCESSING'))", [$token, $vendorId]
        ) === 1;
    }

    public static function counterCode(string $vendorId): string
    {
        $row = dbQueryOne('SELECT code FROM vendor_counter_codes WHERE vendor_id = ?', [$vendorId]);
        if ($row) return (string) $row['code'];
        dbExecute('INSERT IGNORE INTO vendor_counter_codes (vendor_id, code) VALUES (?, ?)', [$vendorId, strtoupper(bin2hex(random_bytes(6)))]);
        return (string) dbQueryOne('SELECT code FROM vendor_counter_codes WHERE vendor_id = ?', [$vendorId])['code'];
    }

    /** A new code makes every printed copy of the old one stop working. */
    public static function replaceCounterCode(string $vendorId): void
    {
        dbExecute('UPDATE vendor_counter_codes SET code = ? WHERE vendor_id = ?', [strtoupper(bin2hex(random_bytes(6))), $vendorId]);
    }

    public static function vendorByCounterCode(string $code): ?array
    {
        $row = preg_match('/^[A-F0-9]{12}$/', $code) ? dbQueryOne('SELECT vendor_id FROM vendor_counter_codes WHERE code = ? AND is_active = 1', [$code]) : null;
        return $row ? self::vendor((string) $row['vendor_id']) : null;
    }
}
