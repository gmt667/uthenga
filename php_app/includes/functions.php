<?php
/**
 * Uthenga — Shared Helper Functions
 * PHP 7.3+ compatible — no match(), never, or union types
 * Include this after config.php and db.php
 */

/**
 * Render star rating as Unicode characters
 */
if (!function_exists('renderStars')) {
    function renderStars($rating) {
        $rating = (float) $rating;
        $full   = (int) floor($rating);
        $half   = (($rating - $full) >= 0.5) ? 1 : 0;
        $empty  = 5 - $full - $half;
        return str_repeat('★', $full)
             . str_repeat('½', $half)
             . str_repeat('☆', $empty);
    }
}

/**
 * Get display price for an event listing
 */
if (!function_exists('getEventPrice')) {
    function getEventPrice($listing) {
        $meta = is_array($listing['meta']) ? $listing['meta'] : json_decode($listing['meta'], true);
        $std  = (float) ($meta['standardTicketPrice'] ?? 0);
        if ($std == 0) {
            return 'Free Event';
        }
        return 'From ' . formatMWK($std);
    }
}

/**
 * Get display price for any listing type (PHP 7.3 version of match())
 */
if (!function_exists('getListingPrice')) {
    function getListingPrice($listing) {
        $meta = is_array($listing['meta']) ? $listing['meta'] : json_decode($listing['meta'], true);
        $type = $listing['type'] ?? ($listing['listing_type'] ?? '');
        if ($type === 'event') {
            $p = (float) ($meta['standardTicketPrice'] ?? 0);
            return $p > 0 ? 'From ' . formatMWK($p) : 'Free';
        }
        if ($type === 'accommodation') {
            $rooms = $meta['rooms'] ?? [];
            $p     = (float) ($rooms[0]['pricePerNight'] ?? 0);
            return formatMWK($p) . '/night';
        }
        if ($type === 'tour') {
            $p = (float) ($meta['pricePerPerson'] ?? 0);
            return formatMWK($p) . '/person';
        }
        if ($type === 'transport') {
            $p = (float) ($meta['pricePerSeat'] ?? 0);
            return formatMWK($p) . '/seat';
        }
        return 'MK 0';
    }
}

/**
 * Format a date string for display
 */
if (!function_exists('formatDate')) {
    function formatDate($dateStr, $format = 'D, d M Y') {
        if (empty($dateStr)) {
            return 'TBC';
        }
        $ts = strtotime($dateStr);
        if ($ts === false) {
            return htmlspecialchars($dateStr, ENT_QUOTES, 'UTF-8');
        }
        return date($format, $ts);
    }
}

/**
 * Get the base booking price for a listing (PHP 7.3 compatible)
 */
if (!function_exists('getBasePrice')) {
    function getBasePrice($type, $meta) {
        if ($type === 'accommodation') {
            $type = 'property';
        }
        if ($type === 'event') {
            return (float) ($meta['standardTicketPrice'] ?? 0);
        }
        if ($type === 'property') {
            $rooms = $meta['rooms'] ?? [];
            return (float) ($rooms[0]['pricePerNight'] ?? 0);
        }
        if ($type === 'tour') {
            return (float) ($meta['pricePerPerson'] ?? 0);
        }
        if ($type === 'transport') {
            return (float) ($meta['pricePerSeat'] ?? 0);
        }
        return 0.0;
    }
}

/**
 * Get active advertisements for a placement slot
 */
if (!function_exists('getActiveAds')) {
    function getActiveAds($placement = 'banner', $limit = 5) {
        try {
            return dbQuery(
                "SELECT * FROM advertisements
                 WHERE status = 'active'
                   AND ad_type = ?
                   AND start_date <= CURDATE()
                   AND end_date >= CURDATE()
                 ORDER BY id DESC
                 LIMIT " . (int) $limit,
                [$placement]
            );
        } catch (Exception $e) {
            return [];
        }
    }
}

/**
 * Generate a unique gate session ID
 */
if (!function_exists('generateSessionId')) {
    function generateSessionId() {
        return 'GS-' . strtoupper(bin2hex(random_bytes(6)));
    }
}

/**
 * Get the active gate session for an event (if any)
 */
if (!function_exists('getActiveSession')) {
    function getActiveSession($listingId) {
        try {
            return dbQueryOne(
                "SELECT * FROM gate_sessions
                 WHERE listing_id = ? AND status IN ('active','paused')
                 ORDER BY started_at DESC LIMIT 1",
                [$listingId]
            );
        } catch (Exception $e) {
            return null;
        }
    }
}

if (!function_exists('uthenga_booking_btn_label')) {
    function uthenga_booking_btn_label(string $listingType, bool $immediate = false): string {
        $labels = [
            'event' => 'Buy Ticket',
            'accommodation' => 'Book Now',
            'property' => 'Book Now',
            'tour' => 'Book Tour',
            'transport' => 'Book Seat',
        ];

        $label = $labels[$listingType] ?? 'Book Now';
        if ($immediate) {
            return 'Book & Pay Now';
        }

        return $label;
    }
}

if (!function_exists('uthenga_finance_normalize_listing_type')) {
    function uthenga_finance_normalize_listing_type(string $listingType): string {
        $listingType = strtolower(trim($listingType));
        if (in_array($listingType, ['property', 'accommodation', 'hotel', 'lodging', 'stay'], true)) {
            return 'accommodation';
        }
        if (in_array($listingType, ['event', 'tour', 'transport'], true)) {
            return $listingType;
        }
        return 'event';
    }
}

if (!function_exists('uthenga_finance_commission_rate_key')) {
    function uthenga_finance_commission_rate_key(string $listingType): string {
        switch (uthenga_finance_normalize_listing_type($listingType)) {
            case 'accommodation':
                return 'commission_rate_accommodation';
            case 'tour':
                return 'commission_rate_tour';
            case 'transport':
                return 'commission_rate_transport';
            case 'event':
            default:
                return 'commission_rate_event';
        }
    }
}

if (!function_exists('uthenga_finance_service_fee_key')) {
    function uthenga_finance_service_fee_key(string $listingType): string {
        switch (uthenga_finance_normalize_listing_type($listingType)) {
            case 'accommodation':
                return 'service_fee_accommodation';
            case 'tour':
                return 'service_fee_tour';
            case 'transport':
                return 'service_fee_transport';
            case 'event':
            default:
                return 'service_fee_event';
        }
    }
}

if (!function_exists('uthenga_finance_active_fee_rule')) {
    // The one place a rate is actually looked up "as of now". Everything that
    // needs a rate frozen for a specific transaction should capture this
    // result once and store it (fee_rule_id + commission_rate), not call this
    // again later — a rate change here must never retroactively affect a
    // transaction that already captured a rule.
    function uthenga_finance_active_fee_rule(string $listingType): ?array {
        if (!uthenga_table_exists('uthenga_fee_rules')) {
            return null;
        }
        $category = uthenga_finance_normalize_listing_type($listingType);
        return dbQueryOne(
            "SELECT * FROM uthenga_fee_rules
             WHERE service_category = ? AND effective_from <= NOW() AND (effective_to IS NULL OR effective_to > NOW())
             ORDER BY effective_from DESC LIMIT 1",
            [$category]
        ) ?: null;
    }
}

if (!function_exists('uthenga_finance_save_fee_rule')) {
    // Never overwrites a rate in place — closes whatever is currently active
    // (or scheduled in the future) for this category, then inserts a fresh row.
    function uthenga_finance_save_fee_rule(string $listingType, float $rate, float $serviceFee, ?int $updatedBy = null, ?string $effectiveFrom = null): array {
        throw new RuntimeException('Fee-rule activation is unavailable until the Phase D financial-control workflow is deployed.');
        global $pdo;
        $category = uthenga_finance_normalize_listing_type($listingType);
        $effectiveFrom = $effectiveFrom !== null && $effectiveFrom !== '' ? $effectiveFrom : date('Y-m-d H:i:s');

        $randomBytes = random_bytes(16);
        $randomBytes[6] = chr((ord($randomBytes[6]) & 0x0f) | 0x40);
        $randomBytes[8] = chr((ord($randomBytes[8]) & 0x3f) | 0x80);
        $id = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($randomBytes), 4));

        // Atomic: closing the old rule and inserting the new one must not be
        // allowed to half-succeed — that would leave the category with no
        // active rule at all.
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            dbExecute(
                "UPDATE uthenga_fee_rules SET effective_to = ?
                 WHERE service_category = ? AND (effective_to IS NULL OR effective_from > NOW())",
                [$effectiveFrom, $category]
            );
            dbExecute(
                "INSERT INTO uthenga_fee_rules (id, service_category, commission_rate, service_fee, effective_from, created_by, created_by_user_id, created_by_legacy)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [$id, $category, max(0.0, $rate), max(0.0, $serviceFee), $effectiveFrom, $updatedBy === null ? null : (string) $updatedBy, $updatedBy, $updatedBy === null ? null : (string) $updatedBy]
            );
            if ($ownsTransaction) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return ['id' => $id, 'service_category' => $category, 'commission_rate' => $rate, 'service_fee' => $serviceFee, 'effective_from' => $effectiveFrom];
    }
}

if (!function_exists('uthenga_finance_commission_rate')) {
    function uthenga_finance_commission_rate(string $listingType): float {
        $rule = uthenga_finance_active_fee_rule($listingType);
        if ($rule !== null) {
            // Everything taken from a sale: the platform fee and the tax.
            return max(0.0, (float) $rule['commission_rate'] + (float) ($rule['tax_rate'] ?? 0));
        }
        // Defensive fallback only — every real category is seeded by migration 075.
        $rate = getSetting(uthenga_finance_commission_rate_key($listingType), null);
        if ($rate === null || $rate === '') {
            $rate = getSetting('commission_rate', COMMISSION_RATE);
        }
        return max(0.0, (float) $rate);
    }
}

if (!function_exists('uthenga_finance_service_fee')) {
    function uthenga_finance_service_fee(string $listingType): float {
        $rule = uthenga_finance_active_fee_rule($listingType);
        if ($rule !== null) {
            return max(0.0, (float) $rule['service_fee']);
        }
        $fee = getSetting(uthenga_finance_service_fee_key($listingType), null);
        if ($fee === null || $fee === '') {
            $fee = getSetting('service_fee', 0);
        }
        return max(0.0, (float) $fee);
    }
}

if (!function_exists('uthenga_finance_split_amounts')) {
    function uthenga_finance_split_amounts(float $grossAmount, string $listingType): array {
        $grossAmount = max(0.0, round($grossAmount, 2));
        $rule = uthenga_finance_active_fee_rule($listingType);
        $commissionRate = uthenga_finance_commission_rate($listingType);
        $taxRate = (float) ($rule['tax_rate'] ?? 0);
        $serviceFee = $rule !== null ? (float) $rule['service_fee'] : uthenga_finance_service_fee($listingType);
        $commissionAmount = round(($grossAmount * $commissionRate) / 100, 2);
        $vendorNetAmount = round(max(0.0, $grossAmount - $commissionAmount), 2);
        $taxAmount = round(($grossAmount * $taxRate) / 100, 2);
        $platformRevenue = round($commissionAmount - $taxAmount + $serviceFee, 2);

        return [
            'gross_amount' => $grossAmount,
            'commission_rate' => $commissionRate,
            'commission_amount' => $commissionAmount,
            'sales_tax_amount' => $taxAmount,
            'service_fee' => $serviceFee,
            'vendor_net_amount' => $vendorNetAmount,
            'platform_revenue' => $platformRevenue,
            'customer_total' => round($grossAmount + $serviceFee, 2),
            'fee_rule_id' => $rule['id'] ?? null,
        ];
    }
}

/** The bell at the top of a signed-in page. assets/js/app.js fills it. */
if (!function_exists('ut_bell')) {
function ut_bell(): string
{
    if (!isLoggedIn()) return '';
    return '<div class="nt" data-notices="' . e(substr(hash('sha256', 'notices|' . $_SESSION['user_id']), 0, 12)) . '"><button type="button" class="nt-bell" aria-label="Notifications" aria-expanded="false" aria-controls="nt-box"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 16.5V11a6 6 0 0 1 12 0v5.500l1.500 2H4.500zM10 21h4"/></svg><b hidden></b></button><div class="nt-box" id="nt-box" hidden></div></div>';
}
}

/** What makes a page installable. $office is for staff pages, which install as an app of their own. */
if (!function_exists('uthenga_vendor_business_name')) {
function uthenga_vendor_business_name(string $vendorId): string
{
    static $names = [];
    return $names[$vendorId] ??= (string) (dbQueryOne("SELECT COALESCE(NULLIF(p.business_name, ''), u.name) AS n FROM users u LEFT JOIN vendor_profiles p ON p.vendor_id = u.id WHERE u.id = ?", [$vendorId])['n'] ?? '');
}
}

/** Dollars beside every kwacha price. Pages with a head of their own ask for the styles too. */
if (!function_exists('ut_dollars')) {
function ut_dollars(bool $styles = false): string
{
    $rate = (float) getSetting('usd_mwk_rate', 0);
    if ($rate <= 0) return '';
    return ($styles ? '<link rel="stylesheet" href="' . BASE_URL . 'assets/css/app.css?v=' . uthenga_asset_version('assets/css/app.css') . '">' : '')
        . '<script src="' . BASE_URL . 'assets/js/dollars.js?v=' . uthenga_asset_version('assets/js/dollars.js') . '" data-rate="' . $rate . '" defer></script>';
}
}

if (!function_exists('ut_app_head')) {
function ut_app_head(bool $office = false): string
{
    $v = static fn(string $f): string => BASE_URL . $f . '?v=' . uthenga_asset_version($f); $k = $office ? 'office-' : '';
    return '<link rel="manifest" href="' . BASE_URL . ($office ? 'admin/office.webmanifest' : 'app.webmanifest') . '"><link rel="apple-touch-icon" href="' . $v('assets/images/app/' . $k . 'apple-180.png') . '"><meta name="apple-mobile-web-app-title" content="' . ($office ? 'Uthenga office' : 'Uthenga') . '"><meta name="mobile-web-app-capable" content="yes"><link rel="stylesheet" href="' . $v('assets/css/app.css') . '"><script src="' . $v('assets/js/app.js') . '" data-worker="' . BASE_URL . 'sw.js" defer></script>'
        . ut_dollars();
}
}

/** Staff who may deal with something hear about it. A failure here never undoes what was done. */
if (!function_exists('uthenga_office_notice')) {
function uthenga_office_notice(string $permission, string $title, string $message, string $path): void {
    try { require_once __DIR__ . '/notices.php'; notice_office($permission, $title, $message, $path); } catch (Throwable $e) { error_log('[Notices] ' . $e->getMessage()); }
}
}

/** Rings new notes on people's phones and computers once the page has been sent, so that nobody waits for it. */
if (!function_exists('uthenga_notices_soon')) {
function uthenga_notices_soon(): void {
    static $set = false;
    if ($set || PHP_SAPI === 'cli') return;
    $set = true;
    register_shutdown_function(static function (): void {
        try {
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            // Whichever way this server has of sending the page off first.
            foreach (['fastcgi_finish_request', 'litespeed_finish_request'] as $send) if (function_exists($send)) { $send(); break; }
            require_once __DIR__ . '/notices.php';
            notices_ring();
        } catch (Throwable $e) { error_log('[Notices] ' . $e->getMessage()); }
    });
}
}

if (!function_exists('uthenga_notify_user')) {
    // Generic notification insert — same shape as shop_helpers.php's
    // uthenga_shop_notify_user(), but not shop-specific; a shared home for
    // any part of the app (e.g. the payment engine) that needs to notify a
    // customer or vendor without pulling in shop's own helper by name.
    function uthenga_notify_user(string $userId, string $type, string $title, string $message, string $path = ''): void {
        if ($userId === '' || !uthenga_table_exists('notifications')) {
            return;
        }
        try {
            dbExecute(
                'INSERT INTO notifications (user_id, type, title, message, path, is_read, created_at) VALUES (?, ?, ?, ?, ?, 0, NOW())',
                [$userId, $type, $title, $message, mb_substr($path, 0, 200)]
            );
            uthenga_notices_soon();
        } catch (Throwable $e) {
            try {
                dbExecute(
                    'INSERT INTO notifications (user_id, message, is_read, created_at) VALUES (?, ?, 0, NOW())',
                    [$userId, $title . ': ' . $message]
                );
            } catch (Throwable $e2) {}
        }
    }
}

if (!function_exists('uthenga_vendor_record_for_user')) {
    function uthenga_vendor_record_for_user(string $userId) {
        if ($userId === '') {
            return null;
        }

        if (!uthenga_table_exists('vendors')) {
            return null;
        }

        return dbQueryOne('SELECT * FROM vendors WHERE user_id = ? LIMIT 1', [$userId]) ?: null;
    }
}

if (!function_exists('uthenga_balance_words')) {
    /** A business's balance as a label and an amount. After refunds it can owe Uthenga, and "MK -50,000" explains nothing. */
    function uthenga_balance_words(float $unpaid): array {
        return $unpaid < 0 ? ['You owe Uthenga', formatMWK(-$unpaid)] : ['Owed to you', formatMWK($unpaid)];
    }
}

if (!function_exists('uthenga_vendor_payable_summary')) {
    /**
     * What Uthenga owes a vendor, from the payable ledger every confirmed
     * payment posts to. This is the only source of vendor earnings figures.
     *
     * @return array{unpaid:float,paid:float}
     */
    function uthenga_vendor_payable_summary(string $vendorUserId): array {
        if ($vendorUserId === '' || !uthenga_table_exists('uthenga_vendor_payable_ledger')) {
            return ['unpaid' => 0.0, 'paid' => 0.0];
        }
        $row = dbQueryOne(
            "SELECT COALESCE(SUM(CASE WHEN payout_status = 'PENDING' THEN net_payable ELSE 0 END), 0) AS unpaid,
                    COALESCE(SUM(CASE WHEN payout_status <> 'PENDING' THEN net_payable ELSE 0 END), 0) AS paid
             FROM uthenga_vendor_payable_ledger WHERE vendor_id = ?",
            [$vendorUserId]
        ) ?: [];
        return ['unpaid' => (float)($row['unpaid'] ?? 0), 'paid' => (float)($row['paid'] ?? 0)];
    }
}

if (!function_exists('uthenga_finance_ensure_vendor_wallet')) {
    function uthenga_finance_ensure_vendor_wallet(string $vendorId, string $currency = 'MWK') {
        if ($vendorId === '' || !uthenga_table_exists('vendor_wallets')) {
            return null;
        }

        $wallet = dbQueryOne('SELECT * FROM vendor_wallets WHERE vendor_id = ? LIMIT 1', [$vendorId]);
        if (!$wallet) {
            dbExecute(
                'INSERT INTO vendor_wallets (vendor_id, currency, balance, pending_balance, created_at, updated_at)
                 VALUES (?, ?, 0, 0, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE currency = VALUES(currency), updated_at = NOW()',
                [$vendorId, $currency]
            );
            $wallet = dbQueryOne('SELECT * FROM vendor_wallets WHERE vendor_id = ? LIMIT 1', [$vendorId]);
        }

        return $wallet ?: null;
    }
}

if (!function_exists('uthenga_finance_record_commission')) {
    function uthenga_finance_record_commission(array $data): bool {
        if (!uthenga_table_exists('commissions')) {
            return false;
        }

        $bookingId = (string)($data['booking_id'] ?? '');
        $vendorId = (string)($data['vendor_id'] ?? '');
        if ($bookingId === '' || $vendorId === '') {
            return false;
        }

        $existing = dbQueryOne('SELECT id FROM commissions WHERE booking_id = ? AND vendor_id = ? LIMIT 1', [$bookingId, $vendorId]);
        $payload = [
            $bookingId,
            $vendorId,
            (float)($data['gross_amount'] ?? 0),
            (float)($data['commission_rate'] ?? 0),
            (float)($data['commission_amount'] ?? 0),
            (float)($data['net_vendor_amount'] ?? 0),
            $data['settlement_status'] ?? 'pending',
            $data['settled_at'] ?? null,
        ];

        try {
            if ($existing) {
                dbExecute(
                    'UPDATE commissions
                     SET gross_amount = ?, commission_rate = ?, commission_amount = ?, net_vendor_amount = ?,
                         settlement_status = ?, settled_at = ?, created_at = created_at
                     WHERE id = ?',
                    [
                        $payload[2],
                        $payload[3],
                        $payload[4],
                        $payload[5],
                        $payload[6],
                        $payload[7],
                        $existing['id'],
                    ]
                );
                return true;
            }

            dbExecute(
                'INSERT INTO commissions
                    (booking_id, vendor_id, gross_amount, commission_rate, commission_amount, net_vendor_amount, settlement_status, settled_at, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())',
                $payload
            );
            return true;
        } catch (Throwable $e) {
            error_log('[Uthenga finance commission] ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('uthenga_finance_credit_vendor_wallet')) {
    function uthenga_finance_credit_vendor_wallet(string $vendorId, float $amount, string $currency = 'MWK', string $bucket = 'pending'): bool {
        if ($vendorId === '' || $amount <= 0 || !uthenga_table_exists('vendor_wallets')) {
            return false;
        }

        uthenga_finance_ensure_vendor_wallet($vendorId, $currency);
        $amount = round($amount, 2);
        $bucket = strtolower(trim($bucket));

        if ($bucket === 'available') {
            return dbExecute(
                'UPDATE vendor_wallets SET balance = balance + ?, currency = ?, updated_at = NOW() WHERE vendor_id = ?',
                [$amount, $currency, $vendorId]
            );
        }

        return dbExecute(
            'UPDATE vendor_wallets SET pending_balance = pending_balance + ?, currency = ?, updated_at = NOW() WHERE vendor_id = ?',
            [$amount, $currency, $vendorId]
        );
    }
}

if (!function_exists('uthenga_finance_reverse_vendor_wallet')) {
    function uthenga_finance_reverse_vendor_wallet(string $vendorId, float $amount, string $currency = 'MWK', string $bucket = 'pending'): bool {
        if ($vendorId === '' || $amount <= 0 || !uthenga_table_exists('vendor_wallets')) {
            return false;
        }

        $amount = round($amount, 2);
        $bucket = strtolower(trim($bucket));

        if ($bucket === 'available') {
            return dbExecute(
                'UPDATE vendor_wallets SET balance = GREATEST(0, balance - ?), currency = ?, updated_at = NOW() WHERE vendor_id = ?',
                [$amount, $currency, $vendorId]
            );
        }

        return dbExecute(
            'UPDATE vendor_wallets SET pending_balance = GREATEST(0, pending_balance - ?), currency = ?, updated_at = NOW() WHERE vendor_id = ?',
            [$amount, $currency, $vendorId]
        );
    }
}

if (!function_exists('uthenga_finance_record_sale')) {
    function uthenga_finance_record_sale(array $context): array {
        $bookingId = (string)($context['booking_id'] ?? '');
        $vendorId = (string)($context['vendor_id'] ?? '');
        $listingType = uthenga_finance_normalize_listing_type((string)($context['listing_type'] ?? 'event'));
        $currency = trim((string)($context['currency'] ?? 'MWK')) ?: 'MWK';
        $grossAmount = max(0.0, (float)($context['gross_amount'] ?? 0));
        $discountAmount = max(0.0, (float)($context['discount_amount'] ?? 0));
        $netAmount = max(0.0, round($grossAmount - $discountAmount, 2));
        $split = uthenga_finance_split_amounts($netAmount, $listingType);
        $serviceFee = (float)$split['service_fee'];
        $customerTotal = round($netAmount + $serviceFee, 2);
        $transactionReference = trim((string)($context['transaction_reference'] ?? ''));
        $transactionId = trim((string)($context['transaction_id'] ?? ''));
        $status = strtolower(trim((string)($context['status'] ?? 'pending')));
        $walletBucket = strtolower(trim((string)($context['wallet_bucket'] ?? 'pending')));
        $isCompleted = in_array($status, ['success', 'paid', 'completed'], true);

        if (!in_array($walletBucket, ['available', 'pending'], true)) {
            $walletBucket = $isCompleted ? 'available' : 'pending';
        }

        if ($bookingId === '' || $vendorId === '') {
            return [
                'success' => false,
                'message' => 'Missing booking or vendor reference.',
            ];
        }

        $existing = uthenga_table_exists('commissions')
            ? dbQueryOne('SELECT * FROM commissions WHERE booking_id = ? AND vendor_id = ? LIMIT 1', [$bookingId, $vendorId])
            : null;

        if ($existing) {
            return [
                'success' => true,
                'already_recorded' => true,
                'commission' => $existing,
                'wallet_bucket' => $walletBucket,
                'customer_total' => $customerTotal,
                'platform_revenue' => (float)($existing['commission_amount'] ?? 0) + $serviceFee,
            ];
        }

        uthenga_finance_ensure_vendor_wallet($vendorId, $currency);

        uthenga_finance_record_commission([
            'booking_id' => $bookingId,
            'vendor_id' => $vendorId,
            'gross_amount' => $netAmount,
            'commission_rate' => $split['commission_rate'],
            'commission_amount' => $split['commission_amount'],
            'net_vendor_amount' => $split['vendor_net_amount'],
            'settlement_status' => $isCompleted ? 'settled' : 'pending',
            'settled_at' => $isCompleted ? date('Y-m-d H:i:s') : null,
        ]);

        uthenga_finance_credit_vendor_wallet($vendorId, (float)$split['vendor_net_amount'], $currency, $walletBucket);

        if ($transactionReference !== '' && uthenga_table_exists('transactions')) {
            $metadata = [
                'booking_id' => $bookingId,
                'vendor_id' => $vendorId,
                'listing_type' => $listingType,
                'gross_amount' => $netAmount,
                'discount_amount' => $discountAmount,
                'service_fee' => $serviceFee,
                'commission_rate' => $split['commission_rate'],
                'commission_amount' => $split['commission_amount'],
                'vendor_net_amount' => $split['vendor_net_amount'],
                'platform_revenue' => $split['platform_revenue'],
                'customer_total' => $customerTotal,
                'status' => $status,
            ];

            dbExecute(
                'UPDATE transactions
                 SET vendor_id = ?, amount = ?, metadata = ?, updated_at = NOW()
                 WHERE transaction_reference = ? OR id = ?',
                [
                    $vendorId,
                    $customerTotal,
                    json_encode($metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    $transactionReference,
                    $transactionId,
                ]
            );
        }

        return [
            'success' => true,
            'already_recorded' => false,
            'commission_rate' => $split['commission_rate'],
            'commission_amount' => $split['commission_amount'],
            'service_fee' => $serviceFee,
            'vendor_net_amount' => $split['vendor_net_amount'],
            'customer_total' => $customerTotal,
            'platform_revenue' => $split['platform_revenue'],
        ];
    }
}

if (!function_exists('uthenga_finance_context_from_booking')) {
    function uthenga_finance_context_from_booking(array $transaction): array {
        $bookingId = (string)($transaction['booking_id'] ?? '');
        if ($bookingId === '') {
            return [];
        }

        $booking = dbQueryOne('SELECT * FROM bookings WHERE id = ? LIMIT 1', [$bookingId]);
        if (!$booking) {
            return [];
        }

        $item = null;
        if (uthenga_table_exists('booking_items')) {
            $item = dbQueryOne('SELECT * FROM booking_items WHERE booking_id = ? ORDER BY id ASC LIMIT 1', [$bookingId]) ?: null;
        }

        $itemType = (string)($item['item_type'] ?? '');
        $listingType = 'event';
        if ($itemType === 'property_room') {
            $listingType = 'accommodation';
        } elseif ($itemType === 'transport_seat') {
            $listingType = 'transport';
        } elseif ($itemType === 'tour_package') {
            $listingType = 'tour';
        } elseif ($itemType === 'vendor_service') {
            $listingType = 'event';
        }

        $vendorId = (string)($item['vendor_id'] ?? '');
        $details = json_decode((string)($booking['details'] ?? '{}'), true);
        $details = is_array($details) ? $details : [];

        return [
            'booking_id' => $bookingId,
            'vendor_id' => $vendorId,
            'listing_type' => $listingType,
            'currency' => (string)($booking['currency'] ?? $transaction['currency'] ?? 'MWK'),
            'gross_amount' => (float)($booking['total_amount'] ?? $booking['grand_total'] ?? $transaction['amount'] ?? 0),
            'discount_amount' => (float)($booking['discount_amount'] ?? 0),
            'service_fee' => (float)($booking['tax_amount'] ?? 0),
            'transaction_reference' => (string)($transaction['transaction_reference'] ?? $transaction['id'] ?? ''),
            'transaction_id' => (string)($transaction['id'] ?? ''),
            'status' => (string)($transaction['status'] ?? 'success'),
            'details' => $details,
            'booking' => $booking,
            'item' => $item,
        ];
    }
}

if (!function_exists('uthenga_finance_reverse_sale')) {
    function uthenga_finance_reverse_sale(array $booking, array $commission = null): bool {
        $bookingId = (string)($booking['id'] ?? '');
        if ($bookingId === '' || !uthenga_table_exists('commissions')) {
            return false;
        }

        $commissionRow = $commission ?: dbQueryOne('SELECT * FROM commissions WHERE booking_id = ? LIMIT 1', [$bookingId]);
        if (!$commissionRow) {
            return false;
        }

        $vendorId = (string)($commissionRow['vendor_id'] ?? '');
        $amount = (float)($commissionRow['net_vendor_amount'] ?? 0);
        if ($vendorId !== '' && $amount > 0) {
            $bucket = strtolower((string)($commissionRow['settlement_status'] ?? 'pending')) === 'settled' ? 'available' : 'pending';
            uthenga_finance_reverse_vendor_wallet($vendorId, $amount, (string)($booking['currency'] ?? 'MWK'), $bucket);
        }

        dbExecute(
            "UPDATE commissions
             SET settlement_status = 'reversed',
                 settled_at = NULL
             WHERE booking_id = ?",
            [$bookingId]
        );

        return true;
    }
}

if (!function_exists('uthenga_finance_generate_reference')) {
    function uthenga_finance_generate_reference(string $prefix): string {
        $prefix = strtoupper(preg_replace('/[^A-Z0-9]/', '', strtoupper($prefix)));
        if ($prefix === '') {
            $prefix = 'REF';
        }

        try {
            $suffix = strtoupper(bin2hex(random_bytes(4)));
        } catch (Throwable $e) {
            $suffix = strtoupper(substr(md5(uniqid((string) mt_rand(), true)), 0, 8));
        }

        return $prefix . '-' . date('YmdHis') . '-' . $suffix;
    }
}

if (!function_exists('uthenga_finance_request_withdrawal')) {
    function uthenga_finance_request_withdrawal(array $data): array {
        error_log('[Financial controls] Blocked legacy withdrawal submission.');
        return ['success' => false, 'message' => 'Withdrawals are temporarily unavailable while the financial-control workflow is deployed.'];
        if (!uthenga_table_exists('vendor_wallets') || !uthenga_table_exists('withdrawal_requests')) {
            return [
                'success' => false,
                'message' => 'Withdrawal tables are not available yet.',
            ];
        }

        $vendorId = (string)($data['vendor_id'] ?? '');
        $amount = round((float)($data['amount'] ?? 0), 2);
        $currency = trim((string)($data['currency'] ?? 'MWK')) ?: 'MWK';
        $requestMethod = trim((string)($data['request_method'] ?? ''));
        $destination = trim((string)($data['destination'] ?? ''));

        if ($vendorId === '') {
            return ['success' => false, 'message' => 'Missing vendor reference.'];
        }
        if ($amount <= 0) {
            return ['success' => false, 'message' => 'Please enter a withdrawal amount greater than zero.'];
        }
        if ($requestMethod === '') {
            return ['success' => false, 'message' => 'Please choose a withdrawal method.'];
        }

        uthenga_finance_ensure_vendor_wallet($vendorId, $currency);
        $wallet = dbQueryOne('SELECT * FROM vendor_wallets WHERE vendor_id = ? LIMIT 1', [$vendorId]);
        if (!$wallet) {
            return ['success' => false, 'message' => 'Unable to load the vendor wallet.'];
        }

        $availableBalance = (float)($wallet['balance'] ?? 0);
        if ($availableBalance < $amount) {
            return [
                'success' => false,
                'message' => 'Withdrawal amount exceeds the available wallet balance.',
            ];
        }

        $pdo = $GLOBALS['pdo'] ?? null;
        $requestRef = uthenga_finance_generate_reference('WDR');
        $walletId = (int)($wallet['id'] ?? 0);

        try {
            if ($pdo instanceof PDO && !$pdo->inTransaction()) {
                $pdo->beginTransaction();
            }

            dbExecute(
                'UPDATE vendor_wallets
                 SET balance = GREATEST(0, balance - ?), pending_balance = pending_balance + ?, currency = ?, updated_at = NOW()
                 WHERE vendor_id = ?',
                [$amount, $amount, $currency, $vendorId]
            );

            $columns = ['vendor_id', 'wallet_id', 'amount', 'currency', 'request_method', 'destination', 'status', 'created_at', 'updated_at'];
            $placeholders = ['?', '?', '?', '?', '?', '?', "'pending'", 'NOW()', 'NOW()'];
            $params = [$vendorId, $walletId ?: null, $amount, $currency, $requestMethod, $destination !== '' ? $destination : null];

            if (uthenga_column_exists('withdrawal_requests', 'request_reference')) {
                $columns[] = 'request_reference';
                $placeholders[] = '?';
                $params[] = $requestRef;
            }

            if (uthenga_column_exists('withdrawal_requests', 'charges')) {
                $columns[] = 'charges';
                $placeholders[] = '?';
                $params[] = 0.00;
            }

            dbExecute(
                'INSERT INTO withdrawal_requests (' . implode(', ', $columns) . ')
                 VALUES (' . implode(', ', $placeholders) . ')',
                $params
            );

            if ($pdo instanceof PDO && $pdo->inTransaction()) {
                $pdo->commit();
            }

            return [
                'success' => true,
                'message' => 'Withdrawal request submitted for approval.',
                'request_reference' => $requestRef,
                'wallet' => dbQueryOne('SELECT * FROM vendor_wallets WHERE vendor_id = ? LIMIT 1', [$vendorId]) ?: $wallet,
            ];
        } catch (Throwable $e) {
            if ($pdo instanceof PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('[Uthenga finance withdrawal request] ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'We could not save the withdrawal request right now.',
            ];
        }
    }
}

if (!function_exists('uthenga_finance_review_withdrawal_request')) {
    function uthenga_finance_review_withdrawal_request(int $requestId, string $reviewerId, string $decision = 'approve', array $meta = []): array {
        error_log('[Financial controls] Blocked legacy withdrawal review.');
        return ['success' => false, 'message' => 'Withdrawal approval and payout execution require the financial-control workflow.'];
        if ($requestId <= 0 || $reviewerId === '') {
            return ['success' => false, 'message' => 'Missing review context.'];
        }

        if (!uthenga_table_exists('withdrawal_requests') || !uthenga_table_exists('vendor_wallets')) {
            return ['success' => false, 'message' => 'Withdrawal tables are not available yet.'];
        }

        $request = dbQueryOne(
            'SELECT wr.*, vw.balance AS wallet_balance, vw.pending_balance AS wallet_pending_balance, vw.currency AS wallet_currency
             FROM withdrawal_requests wr
             LEFT JOIN vendor_wallets vw ON vw.id = wr.wallet_id
             WHERE wr.id = ? LIMIT 1',
            [$requestId]
        );

        if (!$request) {
            return ['success' => false, 'message' => 'Withdrawal request not found.'];
        }

        $status = strtolower(trim((string)($request['status'] ?? 'pending')));
        if (!in_array($status, ['pending', 'approved'], true)) {
            return ['success' => false, 'message' => 'This withdrawal request has already been handled.'];
        }

        $amount = round((float)($request['amount'] ?? 0), 2);
        $walletId = (int)($request['wallet_id'] ?? 0);
        $vendorId = (string)($request['vendor_id'] ?? '');
        $currency = trim((string)($request['currency'] ?? 'MWK')) ?: 'MWK';
        $requestMethod = trim((string)($request['request_method'] ?? ''));
        $destination = trim((string)($request['destination'] ?? ''));
        $decision = strtolower(trim($decision));
        $decision = in_array($decision, ['approve', 'reject'], true) ? $decision : 'approve';

        $pdo = $GLOBALS['pdo'] ?? null;
        try {
            if ($pdo instanceof PDO && !$pdo->inTransaction()) {
                $pdo->beginTransaction();
            }

            if ($decision === 'reject') {
                dbExecute(
                    'UPDATE vendor_wallets
                     SET balance = balance + ?, pending_balance = GREATEST(0, pending_balance - ?), currency = ?, updated_at = NOW()
                     WHERE id = ?',
                    [$amount, $amount, $currency, $walletId]
                );

                dbExecute(
                    'UPDATE withdrawal_requests
                     SET status = ?, reviewed_by = ?, reviewed_at = NOW(), updated_at = NOW()
                     WHERE id = ?',
                    ['rejected', $reviewerId, $requestId]
                );

                if ($pdo instanceof PDO && $pdo->inTransaction()) {
                    $pdo->commit();
                }

                return [
                    'success' => true,
                    'message' => 'Withdrawal request rejected and funds restored to the wallet.',
                    'status' => 'rejected',
                ];
            }

            $wallet = dbQueryOne('SELECT * FROM vendor_wallets WHERE id = ? LIMIT 1', [$walletId]);
            if (!$wallet) {
                throw new RuntimeException('Vendor wallet not found.');
            }

            $available = (float)($wallet['pending_balance'] ?? 0);
            if ($available < $amount) {
                throw new RuntimeException('The wallet no longer has enough reserved funds for this payout.');
            }

            $payoutReference = uthenga_finance_generate_reference('PAYOUT');
            $payoutMethod = $requestMethod;
            $charges = (float)($meta['charges'] ?? 0);
            $processedAt = date('Y-m-d H:i:s');

            dbExecute(
                'UPDATE vendor_wallets
                 SET pending_balance = GREATEST(0, pending_balance - ?), currency = ?, updated_at = NOW()
                 WHERE id = ?',
                [$amount, $currency, $walletId]
            );

            $payoutColumns = ['vendor_id', 'wallet_id', 'amount', 'currency', 'status', 'payout_method', 'transaction_reference', 'processed_at', 'created_at', 'updated_at'];
            $payoutValues = [$vendorId, $walletId ?: null, $amount, $currency, 'processed', $payoutMethod !== '' ? $payoutMethod : null, $payoutReference, $processedAt];
            $payoutPlaceholders = ['?', '?', '?', '?', '?', '?', '?', '?', 'NOW()', 'NOW()'];

            if (uthenga_column_exists('vendor_payouts', 'charges')) {
                $payoutColumns[] = 'charges';
                $payoutValues[] = $charges;
                $payoutPlaceholders[] = '?';
            }

            dbExecute(
                'INSERT INTO vendor_payouts (' . implode(', ', $payoutColumns) . ')
                 VALUES (' . implode(', ', $payoutPlaceholders) . ')',
                $payoutValues
            );

            dbExecute(
                'UPDATE withdrawal_requests
                 SET status = ?, reviewed_by = ?, reviewed_at = NOW(), updated_at = NOW()
                 WHERE id = ?',
                ['processed', $reviewerId, $requestId]
            );

            if ($pdo instanceof PDO && $pdo->inTransaction()) {
                $pdo->commit();
            }

            return [
                'success' => true,
                'message' => 'Withdrawal approved and payout recorded.',
                'status' => 'processed',
                'payout_reference' => $payoutReference,
            ];
        } catch (Throwable $e) {
            if ($pdo instanceof PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('[Uthenga finance withdrawal review] ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'We could not complete that settlement action.',
            ];
        }
    }
}

if (!function_exists('uthenga_record_transaction_analytics')) {
    function uthenga_record_transaction_analytics(array $txn, string $eventType = 'created'): bool {
        if (!uthenga_table_exists('transaction_analytics')) {
            return false;
        }

        $transactionReference = trim((string)($txn['transaction_reference'] ?? $txn['id'] ?? ''));
        if ($transactionReference === '') {
            return false;
        }

        $status = strtolower(trim((string)($txn['status'] ?? 'pending')));
        if ($status === '') {
            $status = 'pending';
        }

        $paymentMethod = trim((string)($txn['gateway'] ?? $txn['gateway_name'] ?? $txn['payment_gateway'] ?? ''));
        if ($paymentMethod === '') {
            $paymentMethod = 'unknown';
        }

        $amount = (float)($txn['amount'] ?? 0);
        $bookingId = $txn['booking_id'] ?? null;
        $userId = $txn['user_id'] ?? null;
        $recordedAt = $txn['created_at'] ?? date('Y-m-d H:i:s');
        $recordDate = substr((string)$recordedAt, 0, 10);
        $recordMonth = substr((string)$recordedAt, 0, 7);
        $bookingCount = !empty($bookingId) ? 1 : 0;

        try {
            dbExecute(
                'INSERT INTO transaction_analytics
                    (transaction_reference, booking_id, user_id, payment_method, payment_status, amount, booking_count, event_type, event_timestamp, event_date, event_month, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE
                    booking_id = VALUES(booking_id),
                    user_id = VALUES(user_id),
                    payment_method = VALUES(payment_method),
                    payment_status = VALUES(payment_status),
                    amount = VALUES(amount),
                    booking_count = VALUES(booking_count),
                    event_type = VALUES(event_type),
                    event_timestamp = VALUES(event_timestamp),
                    event_date = VALUES(event_date),
                    event_month = VALUES(event_month),
                    updated_at = NOW()',
                [
                    $transactionReference,
                    $bookingId,
                    $userId,
                    $paymentMethod,
                    $status,
                    $amount,
                    $bookingCount,
                    $eventType,
                    $recordedAt,
                    $recordDate,
                    $recordMonth,
                ]
            );
            return true;
        } catch (Throwable $e) {
            error_log('[Uthenga analytics] ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('uthenga_transaction_status_summary')) {
    function uthenga_transaction_status_summary(int $days = 30): array {
        $days = max(1, $days);
        $summary = [
            'total_transactions' => 0,
            'successful_payments' => 0,
            'failed_payments' => 0,
            'pending_payments' => 0,
            'revenue' => 0.0,
            'booking_count' => 0,
            'daily' => [],
            'monthly' => [],
            'by_method' => [],
        ];

        if (!uthenga_table_exists('transaction_analytics')) {
            return $summary;
        }

        try {
            $row = dbQueryOne(
                "SELECT
                    COUNT(*) AS total_transactions,
                    COALESCE(SUM(CASE WHEN LOWER(payment_status) IN ('success','paid') THEN 1 ELSE 0 END), 0) AS successful_payments,
                    COALESCE(SUM(CASE WHEN LOWER(payment_status) = 'failed' THEN 1 ELSE 0 END), 0) AS failed_payments,
                    COALESCE(SUM(CASE WHEN LOWER(payment_status) = 'pending' THEN 1 ELSE 0 END), 0) AS pending_payments,
                    COALESCE(SUM(CASE WHEN LOWER(payment_status) IN ('success','paid') THEN amount ELSE 0 END), 0) AS revenue,
                    COALESCE(SUM(booking_count), 0) AS booking_count
                 FROM transaction_analytics"
            );
            if ($row) {
                $summary['total_transactions'] = (int)($row['total_transactions'] ?? 0);
                $summary['successful_payments'] = (int)($row['successful_payments'] ?? 0);
                $summary['failed_payments'] = (int)($row['failed_payments'] ?? 0);
                $summary['pending_payments'] = (int)($row['pending_payments'] ?? 0);
                $summary['revenue'] = (float)($row['revenue'] ?? 0);
                $summary['booking_count'] = (int)($row['booking_count'] ?? 0);
            }

            $summary['daily'] = dbQuery(
                "SELECT event_date, COUNT(*) AS total_transactions,
                        COALESCE(SUM(CASE WHEN LOWER(payment_status) IN ('success','paid') THEN 1 ELSE 0 END), 0) AS successful_payments,
                        COALESCE(SUM(CASE WHEN LOWER(payment_status) = 'failed' THEN 1 ELSE 0 END), 0) AS failed_payments,
                        COALESCE(SUM(CASE WHEN LOWER(payment_status) = 'pending' THEN 1 ELSE 0 END), 0) AS pending_payments,
                        COALESCE(SUM(CASE WHEN LOWER(payment_status) IN ('success','paid') THEN amount ELSE 0 END), 0) AS revenue,
                        COALESCE(SUM(booking_count), 0) AS booking_count
                 FROM transaction_analytics
                 WHERE event_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
                 GROUP BY event_date
                 ORDER BY event_date ASC",
                [$days]
            ) ?: [];

            $summary['monthly'] = dbQuery(
                "SELECT event_month, COUNT(*) AS total_transactions,
                        COALESCE(SUM(CASE WHEN LOWER(payment_status) IN ('success','paid') THEN amount ELSE 0 END), 0) AS revenue,
                        COALESCE(SUM(booking_count), 0) AS booking_count
                 FROM transaction_analytics
                 GROUP BY event_month
                 ORDER BY event_month DESC
                 LIMIT 12"
            ) ?: [];

            $summary['by_method'] = dbQuery(
                "SELECT payment_method, COUNT(*) AS total_transactions,
                        COALESCE(SUM(CASE WHEN LOWER(payment_status) IN ('success','paid') THEN 1 ELSE 0 END), 0) AS successful_payments,
                        COALESCE(SUM(CASE WHEN LOWER(payment_status) = 'failed' THEN 1 ELSE 0 END), 0) AS failed_payments,
                        COALESCE(SUM(CASE WHEN LOWER(payment_status) = 'pending' THEN 1 ELSE 0 END), 0) AS pending_payments,
                        COALESCE(SUM(CASE WHEN LOWER(payment_status) IN ('success','paid') THEN amount ELSE 0 END), 0) AS revenue
                 FROM transaction_analytics
                 GROUP BY payment_method
                 ORDER BY revenue DESC, total_transactions DESC"
            ) ?: [];
        } catch (Throwable $e) {
            error_log('[Uthenga analytics summary] ' . $e->getMessage());
        }

        return $summary;
    }
}

if (!function_exists('uthenga_create_refund_ticket')) {
    /** Opens (once per booking) the support ticket that starts a refund review. */
    function uthenga_create_refund_ticket(array $booking, string $reason): array {
        $bookingId = (string) $booking['id'];
        $existing = dbQueryOne(
            "SELECT id FROM support_tickets WHERE customer_id = ? AND subject LIKE ? AND LOWER(status) NOT IN ('resolved', 'closed')",
            [(string) $booking['customer_id'], 'REFUND-' . $bookingId . ' %']
        );
        if ($existing) {
            return ['created' => false, 'ticket_id' => (string) $existing['id']];
        }
        $ticketId = generateId('TKT');
        dbExecute(
            "INSERT INTO support_tickets (id, customer_id, customer_name, customer_email, subject, category, status, priority, message)
             VALUES (?, ?, ?, ?, ?, 'billing', 'open', 'high', ?)",
            [
                $ticketId,
                (string) $booking['customer_id'],
                (string) $booking['customer_name'],
                (string) $booking['customer_email'],
                'REFUND-' . $bookingId . ' - Refund Request',
                "Booking: {$bookingId} ({$booking['listing_title']})\nAmount paid: " . formatMWK((float) $booking['total_price']) . "\n\nReason:\n{$reason}",
            ]
        );
        uthenga_office_notice('support.view', 'Someone asked for a refund', $booking['customer_name'] . ', ' . $booking['listing_title'] . ', ' . formatMWK((float) $booking['total_price']) . '.', 'admin/support.php');
        return ['created' => true, 'ticket_id' => $ticketId];
    }
}
