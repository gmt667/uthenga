<?php
/**
 * Uthenga Payment Engine — Core Subsystem & Financial Ledger State Machine
 * Handles Payment Intents, Revenue Fee Calculation, 3 Ledgers Postings,
 * and Business Event Dispatching.
 *
 * This is the one authoritative Uthenga Payment Engine per the platform
 * payment architecture: admin controls commission via the settings-backed
 * uthenga_finance_* functions (includes/functions.php), every service
 * integrates into this engine rather than implementing payment on its own.
 *
 * Bus keeps its own proven, real PayChangu direct-charge purchase/verify/webhook
 * flow (BusOperations::purchaseTicket()/reconcilePayment()) rather than being
 * replatformed onto createIntent()/verifyAndPostLedgers() — it posts into this
 * engine's shared revenue/vendor-payable ledgers via postExternalLedgers()
 * instead, so its real revenue is visible platform-wide without risking a
 * working, tested, real-money code path.
 */

require_once __DIR__ . '/money.php';
require_once __DIR__ . '/ride_requests.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/payment_schema.php';
require_once __DIR__ . '/payment_provider.php';
require_once __DIR__ . '/tie/bootstrap.php';
require_once __DIR__ . '/shop_helpers.php';
require_once __DIR__ . '/financial_controls.php';

/** A payment request the customer can understand and act on; safe to show verbatim. */
class UthengaPaymentRejected extends RuntimeException {}

require_once __DIR__ . '/scan_to_pay.php';

class UthengaPaymentEngine {

    /**
     * uthenga_payment_intents.status lifecycle (plain VARCHAR, no ENUM —
     * enforced here in code, not the schema):
     *
     *   CREATED ─────────┐
     *   PAYMENT_PENDING ─┼─→ PROCESSING ─→ CONFIRMED ─→ SETTLED
     *                    │        │
     *                    │        ├─→ FAILED      (provider declined/unverified)
     *                    │        ├─→ EXPIRED     (abandoned past expires_at — lazy-checked in verifyAndPostLedgers())
     *                    │        └─→ CANCELLED   (customer explicitly cancelled — cancelIntent())
     *   SETTLED ─────────┴─→ REFUNDED | PARTIALLY_REFUNDED (via refundIntent()) | DISPUTED
     *
     * DISPUTED remains reserved vocabulary only — no dispute/chargeback
     * pipeline exists yet.
     */

    /**
     * Maps this engine's plural/legacy service_type spellings onto the
     * canonical listing-type keys uthenga_finance_* functions expect.
     */
    private static function normalizedServiceType(string $serviceCategory): string {
        return match (strtolower(trim($serviceCategory))) {
            'events', 'event' => 'event',
            'tours', 'tour' => 'tour',
            default => strtolower(trim($serviceCategory)),
        };
    }

    /**
     * Fee Engine — Commission Rates by Service Category.
     * Sourced from the admin-owned settings table (uthenga_finance_commission_rate),
     * not a hardcoded table, so this always matches what admin configures in
     * the Payment Revenue Rules UI. Categories with no dedicated rate key
     * (e.g. "shop") fall back to the global commission_rate setting.
     */
    public static function getCategoryCommissionRate(string $serviceCategory): float {
        return uthenga_finance_commission_rate(self::normalizedServiceType($serviceCategory));
    }

    /**
     * Calculate financial split for gross amount based on category policy
     */
    public static function calculateSplit(float $grossAmount, string $serviceCategory): array {
        $rule = uthenga_finance_active_fee_rule(self::normalizedServiceType($serviceCategory));
        $rate = self::getCategoryCommissionRate($serviceCategory);
        $platformFee = round(($grossAmount * ($rate / 100.0)), 2);
        $vendorAmount = round(($grossAmount - $platformFee), 2);

        return [
            'gross_amount'    => $grossAmount,
            'commission_rate' => $rate,
            'platform_fee'    => $platformFee,
            'vendor_amount'   => $vendorAmount,
            'policy_version'  => 'v1.0',
            'fee_rule_id'     => $rule['id'] ?? null,
        ];
    }

    /**
     * Records real revenue collected by a service that keeps its own payment
     * collection (currently: Bus) into the shared platform revenue and vendor
     * payable ledgers, without requiring a uthenga_payment_intents row. The
     * caller's own idempotency guard (e.g. BusOperations::reconcilePayment()'s
     * "already Paid" early-return) is what prevents this from double-posting —
     * this method itself performs no dedup.
     */
    public static function postExternalLedgers(array $params): void {
        global $pdo;
        $grossAmount = (float) $params['gross_amount'];
        // Prefer whatever rate the caller froze at charge-creation time (e.g.
        // Bus/Quick Taxi stash this in their own transaction's metadata at
        // purchase time) — only compute a fresh split if none was supplied.
        if (isset($params['commission_rate'])) {
            $rate = (float) $params['commission_rate'];
            $platformFee = round($grossAmount * $rate / 100.0, 2);
            $split = [
                'gross_amount'    => $grossAmount,
                'commission_rate' => $rate,
                'platform_fee'    => $platformFee,
                'vendor_amount'   => round($grossAmount - $platformFee, 2),
                'policy_version'  => 'v1.0',
                'fee_rule_id'     => $params['fee_rule_id'] ?? null,
            ];
        } else {
            $split = self::calculateSplit($grossAmount, (string) $params['service_category']);
        }

        // Nesting-safe: callers like BusOperations::reconcilePayment() invoke this
        // from inside their own already-open transaction on the same connection.
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            dbExecute("
                INSERT INTO uthenga_revenue_ledger
                  (payment_intent_id, intent_ref, service_category, gross_amount, commission_rate, platform_fee, provider_fee, net_revenue, policy_version)
                VALUES
                  (?, ?, ?, ?, ?, ?, 0.00, ?, ?)
            ", [
                (string) $params['payment_intent_id'],
                (string) $params['intent_ref'],
                (string) $params['service_category'],
                $split['gross_amount'],
                $split['commission_rate'],
                $split['platform_fee'],
                $split['platform_fee'],
                $split['policy_version'],
            ]);

            dbExecute("
                INSERT INTO uthenga_vendor_payable_ledger
                  (vendor_id, payment_intent_id, intent_ref, service_category, gross_amount, commission_fee, net_payable, payout_status)
                VALUES
                  (?, ?, ?, ?, ?, ?, ?, 'PENDING')
            ", [
                (string) $params['vendor_id'],
                (string) $params['payment_intent_id'],
                (string) $params['intent_ref'],
                (string) $params['service_category'],
                $split['gross_amount'],
                $split['platform_fee'],
                $split['vendor_amount'],
            ]);

            if ($ownsTransaction) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Resolve what a customer owes for one of their own unpaid orders.
     *
     * @return array{service_id:string,amount:float,currency:string}
     */
    public static function resolvePayable(string $customerId, string $serviceType, string $bookingId): array {
        if ($customerId === '' || $customerId === 'guest' || $bookingId === '') {
            throw new UthengaPaymentRejected('Sign in and start from your booking to pay.');
        }

        if ($serviceType === 'shop') {
            $order = dbQueryOne('SELECT * FROM shop_orders WHERE order_number = ? OR id = ? LIMIT 1', [$bookingId, $bookingId]);
            if (!$order || (string) $order['user_id'] !== $customerId) {
                throw new UthengaPaymentRejected('Order not found.');
            }
            if (strtolower((string) $order['payment_status']) === 'paid' || strtolower((string) $order['order_status']) === 'cancelled') {
                throw new UthengaPaymentRejected('This order can no longer be paid.');
            }
            return ['service_id' => 'uthenga-retail-org', 'amount' => (float) $order['total_amount'], 'currency' => 'MWK'];
        }

        if ($serviceType === 'request') {
            $request = UthengaScanToPay::claim($bookingId, $customerId);
            return ['service_id' => (string) $request['vendor_id'], 'amount' => (float) $request['amount'], 'currency' => (string) $request['currency'], 'fee_category' => (string) $request['fee_category']];
        }

        if (in_array($serviceType, ['airport', 'car'], true)) {
            $ride = dbQueryOne('SELECT * FROM bookings WHERE id = ? AND customer_id = ? LIMIT 1', [$bookingId, $customerId]);
            if (!$ride) throw new UthengaPaymentRejected('Booking not found.');
            return UthengaRides::payable($ride);
        }

        if (!in_array($serviceType, ['accommodation', 'event', 'tour'], true)) {
            throw new UthengaPaymentRejected('This service cannot be paid through this checkout.');
        }
        $booking = dbQueryOne('SELECT * FROM bookings WHERE id = ? LIMIT 1', [$bookingId]);
        if (!$booking || (string) $booking['customer_id'] !== $customerId || (string) $booking['listing_type'] !== $serviceType) {
            throw new UthengaPaymentRejected('Booking not found.');
        }
        if (uthenga_is_unsellable_sample((string) (dbQueryOne('SELECT vendor_id FROM listings WHERE id = ?', [$booking['listing_id']])['vendor_id'] ?? ''))) {
            throw new UthengaPaymentRejected('This is a sample listing, so it cannot be paid for.');
        }
        $isBalance = $serviceType === 'accommodation' && strtolower((string) $booking['payment_status']) === 'paid';
        if (!$isBalance && (strtolower((string) $booking['payment_status']) !== 'pending' || strtolower((string) $booking['booking_status']) === 'cancelled')) {
            throw new UthengaPaymentRejected('This booking can no longer be paid. Please start a new booking.');
        }
        if ($serviceType === 'tour') {
            // An unpaid place is only held for 15 minutes; after that it may be gone.
            $listing = dbQueryOne('SELECT * FROM listings WHERE id = ?', [$booking['listing_id']]) ?: [];
            $date = (string) (json_decode((string) $booking['details'], true)['tour_date'] ?? '');
            $held = strtotime((string) dbQueryOne('SELECT NOW() AS n')['n']) - strtotime((string) $booking['created_at']) < 900;
            if (!in_array($date, uthenga_tour_open_dates($listing), true) || (!$held && uthenga_tour_places_left($listing, $date) < (int) $booking['quantity'])) {
                throw new UthengaPaymentRejected('There is no longer room on that date. Please book another one.');
            }
        }
        $amount = (float) $booking['total_price'];
        if ($isBalance) {
            // Deposit already captured: only the outstanding balance is payable.
            $reservation = uthenga_table_exists('tie_accommodation_reservations')
                ? dbQueryOne('SELECT balance_due FROM tie_accommodation_reservations WHERE booking_id = ? LIMIT 1', [$bookingId]) : null;
            $amount = (float) ($reservation['balance_due'] ?? 0);
        }
        return ['service_id' => (string) $booking['listing_id'], 'amount' => $amount, 'currency' => (string) ($booking['currency'] ?: 'MWK')];
    }

    /** An intent belongs to exactly one customer; nobody else may read, charge or cancel it. */
    public static function customerOwnsIntent(string $intentRef, string $customerId): bool {
        if ($customerId === '') return false;
        $intent = dbQueryOne('SELECT customer_id FROM uthenga_payment_intents WHERE intent_ref = ?', [$intentRef]);
        return $intent && hash_equals((string) $intent['customer_id'], $customerId);
    }

    /** The company that handles this payment. */
    private static function providerFor(array $intent): PaymentProviderInterface { return ($intent['provider_name'] ?? '') === 'onekhusa' ? new OneKhusaProvider() : new PayChanguProvider(); }

    /**
     * A provider "success" only settles an intent when it is for the same money.
     * An absent amount is treated as a mismatch: it cannot be proven correct.
     */
    public static function providerAmountMatches(array $intent, array $verification): bool {
        $data = is_array($verification['data'] ?? null) ? $verification['data'] : [];
        $amount = $data['amount'] ?? null;
        $dollars = ($intent['charge_currency'] ?? '') === 'USD';
        $due = $dollars ? (float) $intent['charge_amount'] : (float) $intent['gross_amount'];
        if (!is_numeric($amount) || abs((float) $amount - $due) > 0.009) return false;
        $currency = strtoupper(trim((string) ($data['currency'] ?? '')));
        if ($dollars) return $currency === 'USD';
        return $currency === '' || $currency === strtoupper((string) $intent['currency']);
    }

    /**
     * Create a new Payment Intent with Idempotency Protection
     */
    public static function createIntent(array $params): array {
        uthenga_init_payment_schema();

        $customerId      = trim((string)($params['customer_id'] ?? ($_SESSION['user_id'] ?? 'guest')));
        $serviceType     = strtolower(trim((string)($params['service_type'] ?? 'accommodation')));
        $serviceId       = trim((string)($params['service_id'] ?? ''));
        $bookingId       = trim((string)($params['booking_id'] ?? ''));
        $grossAmount     = (float)($params['amount'] ?? 0);
        $currency        = strtoupper(trim((string)($params['currency'] ?? 'MWK')));
        $idempotencyKey  = trim((string)($params['idempotency_key'] ?? ''));

        // The browser says *what* it wants to pay for; the server decides *how
        // much*. Amount, currency and service all come from the stored order.
        $payable = self::resolvePayable($customerId, $serviceType, $bookingId);
        $serviceId   = $payable['service_id'];
        $currency    = $payable['currency'];
        $grossAmount = !empty($params['balance_payment']) ? $grossAmount : $payable['amount'];

        if ($grossAmount <= 0) {
            throw new InvalidArgumentException('Payment intent amount must be greater than zero.');
        }

        // Idempotency check: if intent exists for this key, return it directly
        if ($idempotencyKey !== '') {
            $existing = dbQueryOne(
                'SELECT * FROM uthenga_payment_intents WHERE idempotency_key = ? AND customer_id = ? AND booking_id = ?',
                [$idempotencyKey, $customerId, $bookingId]
            );
            if ($existing) {
                return [
                    'success' => true,
                    'intent'  => $existing,
                    'is_existing' => true
                ];
            }
        }

        // The same order opened on a computer and a phone is one payment, not two.
        if (empty($params['balance_payment'])) {
            $live = dbQueryOne(
                "SELECT * FROM uthenga_payment_intents WHERE customer_id = ? AND service_type = ? AND booking_id = ? AND gross_amount = ?
                 AND status IN ('CREATED', 'PAYMENT_PENDING', 'PROCESSING') AND expires_at > ? ORDER BY created_at DESC LIMIT 1",
                [$customerId, $serviceType, $bookingId, $grossAmount, date('Y-m-d H:i:s')]
            );
            if ($live) return ['success' => true, 'intent' => $live, 'is_existing' => true];
        }

        $split = self::calculateSplit($grossAmount, $payable['fee_category'] ?? $serviceType);
        $intentId  = 'pi_' . bin2hex(random_bytes(16));
        $intentRef = 'UTH-' . strtoupper(bin2hex(random_bytes(4)));
        // Event seats are swept after 15 minutes (sweepStaleEventBookings), so the
        // payment window must not outlive the seats it is paying for.
        $expiresAt = date('Y-m-d H:i:s', strtotime($serviceType === 'event' ? '+15 minutes' : '+60 minutes'));

        dbExecute("
            INSERT INTO uthenga_payment_intents
              (id, intent_ref, customer_id, service_type, service_id, booking_id,
               gross_amount, platform_fee, vendor_amount, currency, status,
               idempotency_key, policy_version, fee_rule_id, commission_rate, expires_at)
            VALUES
              (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'CREATED', ?, ?, ?, ?, ?)
        ", [
            $intentId,
            $intentRef,
            $customerId,
            $serviceType,
            $serviceId,
            $bookingId,
            $split['gross_amount'],
            $split['platform_fee'],
            $split['vendor_amount'],
            $currency,
            $idempotencyKey ?: null,
            $split['policy_version'],
            $split['fee_rule_id'],
            $split['commission_rate'],
            $expiresAt
        ]);

        $intent = dbQueryOne('SELECT * FROM uthenga_payment_intents WHERE id = ?', [$intentId]);
        self::auditLog($intentRef, $customerId, 'create_intent', 'customer', null, 'CREATED', $serviceType . ':' . $serviceId);

        return [
            'success' => true,
            'intent'  => $intent,
            'is_existing' => false
        ];
    }

    /**
     * Select Payment Method (Airtel Money, TNM Mpamba, Bank Transfer, Card)
     */
    public static function selectMethod(string $intentRef, string $method, ?string $phone = null, string $payIn = 'MWK'): array {
        $intent = dbQueryOne('SELECT * FROM uthenga_payment_intents WHERE intent_ref = ?', [$intentRef]);
        if (!$intent) {
            return ['success' => false, 'error' => 'Payment intent not found.'];
        }

        if (in_array($intent['status'], ['CONFIRMED', 'SETTLED', 'PAID'], true)) {
            return ['success' => true, 'intent' => $intent, 'already_paid' => true];
        }

        // Never take money that cannot be confirmed: while the confirmation gate
        // is closed a successful charge would leave the booking unpaid forever.
        if (!uthenga_financial_callback_commit_allowed()) {
            uthenga_financial_callback_block('charge_initiation');
            return ['success' => false, 'unavailable' => true, 'error' => 'Online payment is temporarily unavailable. You have not been charged.'];
        }
        // Dollars are by card on PayChangu's own page; mobile money only moves kwacha.
        $dollars = strtoupper($payIn) === 'USD';
        if ($dollars && ($method !== 'card' || uthenga_usd_rate() <= 0 || $intent['currency'] !== 'MWK')) {
            return ['success' => false, 'error' => 'Dollar payments are by card only.'];
        }
        if ($method === 'onekhusa') { require_once __DIR__ . '/payment_services.php'; if (!service_onekhusa_in()) return ['success' => false, 'error' => 'That way of paying is not switched on. Please choose another.']; }
        $charge = $dollars ? uthenga_usd_from_mwk((float) $intent['gross_amount']) : (float) $intent['gross_amount'];
        // One charge per intent. A second call must not send a second prompt.
        $claimed = dbExecuteAffected("
            UPDATE uthenga_payment_intents
            SET payment_method = ?, provider_name = ?, phone_number = ?, status = 'PAYMENT_PENDING', charge_currency = ?, charge_amount = ?
            WHERE intent_ref = ? AND status = 'CREATED' AND (expires_at IS NULL OR expires_at > ?)
        ", [$method, $method === 'onekhusa' ? 'onekhusa' : 'paychangu', $phone, $dollars ? 'USD' : null, $dollars ? $charge : null, $intentRef, date('Y-m-d H:i:s')]);
        if ($claimed !== 1) {
            return ['success' => false, 'error' => 'This payment has already been started or has expired.', 'intent' => $intent];
        }

        $provider = self::providerFor(['provider_name' => $method === 'onekhusa' ? 'onekhusa' : 'paychangu']);
        $user = dbQueryOne('SELECT name, email FROM users WHERE id = ?', [$intent['customer_id']]) ?: [];

        $chargeResult = $provider->initiateCharge([
            'method'   => $method,
            'amount'   => $charge,
            'currency' => $dollars ? 'USD' : $intent['currency'],
            'tx_ref'   => $intentRef,
            'phone'    => $phone,
            'email'    => $user['email'] ?? 'customer@uthenga.mw',
            'name'     => $user['name'] ?? 'Uthenga Customer',
        ]);

        if (($chargeResult['status'] ?? '') !== 'success') {
            // The provider refused before any prompt was sent, so allow a retry.
            dbExecute("UPDATE uthenga_payment_intents SET status = 'CREATED' WHERE intent_ref = ? AND status = 'PAYMENT_PENDING'", [$intentRef]);
            self::auditLog($intentRef, (string) $intent['customer_id'], 'select_method_failed', 'customer', $intent['status'], 'CREATED', 'method=' . $method);
            return ['success' => false, 'error' => 'The payment request could not be sent. You have not been charged; please try again or choose another method.'];
        }

        dbExecute("
            UPDATE uthenga_payment_intents
            SET status = 'PROCESSING', provider_tx_ref = ?
            WHERE intent_ref = ?
        ", [$chargeResult['data']['tx_ref'] ?? $intentRef, $intentRef]);

        $updated = dbQueryOne('SELECT * FROM uthenga_payment_intents WHERE intent_ref = ?', [$intentRef]);
        self::auditLog($intentRef, (string) $intent['customer_id'], 'select_method', 'customer', $intent['status'], 'PROCESSING', 'method=' . $method);

        return [
            'success'        => true,
            'intent'         => $updated,
            'charge_details' => $chargeResult,
        ];
    }

    /**
     * Explicit customer cancellation — only while the intent hasn't reached the
     * provider-confirmed state yet. Releases whatever hold/inventory the
     * underlying booking reserved, same as an expired or failed payment would.
     */
    public static function cancelIntent(string $intentRef): array {
        $intent = dbQueryOne('SELECT * FROM uthenga_payment_intents WHERE intent_ref = ?', [$intentRef]);
        if (!$intent) {
            return ['success' => false, 'error' => 'Payment intent not found.'];
        }
        if (!in_array($intent['status'], ['CREATED', 'PAYMENT_PENDING', 'PROCESSING'], true)) {
            return ['success' => false, 'error' => 'This payment can no longer be cancelled.', 'intent' => $intent];
        }
        // PROCESSING means a prompt is already on the customer's phone and may
        // still be approved, so ask the provider before giving the seat away.
        if ($intent['status'] === 'PROCESSING') {
            $live = self::providerFor($intent)->verifyCharge($intent['provider_tx_ref'] ?: $intent['intent_ref']);
            if (strtolower((string) ($live['status'] ?? '')) === 'success') {
                return ['success' => false, 'error' => 'This payment has already gone through and is being confirmed.', 'intent' => $intent];
            }
        }
        $changed = dbExecuteAffected("UPDATE uthenga_payment_intents SET status = 'CANCELLED' WHERE id = ? AND status = ?", [$intent['id'], $intent['status']]);
        if ($changed !== 1) {
            return ['success' => false, 'error' => 'This payment can no longer be cancelled.'];
        }
        self::releaseReservedInventory($intent, 'CANCELLED');
        self::auditLog($intentRef, (string) $intent['customer_id'], 'cancel', 'customer', $intent['status'], 'CANCELLED');
        $updated = dbQueryOne('SELECT * FROM uthenga_payment_intents WHERE id = ?', [$intent['id']]);
        return ['success' => true, 'intent' => $updated];
    }

    /**
     * The one canonical refund entry point — reverses the 3 ledgers with real
     * negative entries (never `balance -= amount`), tracked against
     * uthenga_refund_ledger so "how much has already been refunded" is always
     * derived from a sum, not inferred. Scoped to money/intent-state only —
     * booking/reservation/ticket status flips are the calling vertical's job,
     * mirroring verifyAndPostLedgers() -> confirmUnderlyingBooking()'s split.
     */
    public static function refundIntent(string $intentRef, float $amount, string $reason, string $actorId, string $sourceType, ?string $sourceRequestId = null): array {
        error_log('[Financial controls] Blocked legacy refund execution for intent ' . $intentRef);
        return ['success' => false, 'error' => 'Refund execution is temporarily unavailable while the financial-control workflow is deployed.'];
        $intent = dbQueryOne('SELECT * FROM uthenga_payment_intents WHERE intent_ref = ?', [$intentRef]);
        if (!$intent) {
            return ['success' => false, 'error' => 'Payment intent not found.'];
        }
        if (!in_array($intent['status'], ['SETTLED', 'PARTIALLY_REFUNDED'], true)) {
            return ['success' => false, 'error' => 'This payment is not in a refundable state (' . $intent['status'] . ').'];
        }
        if ($amount <= 0) {
            return ['success' => false, 'error' => 'Refund amount must be greater than zero.'];
        }

        $alreadyRefunded = (float) (dbQueryOne('SELECT COALESCE(SUM(amount), 0) t FROM uthenga_refund_ledger WHERE intent_ref = ?', [$intentRef])['t'] ?? 0);
        $grossAmount = (float) $intent['gross_amount'];
        $refundable = round($grossAmount - $alreadyRefunded, 2);
        if ($amount > $refundable + 0.01) {
            return ['success' => false, 'error' => 'Refund amount exceeds refundable balance (MWK ' . number_format($refundable, 2) . ' remaining).'];
        }

        global $pdo;
        $ratio = $grossAmount > 0 ? ($amount / $grossAmount) : 0;
        $feeReversal = round(((float) $intent['platform_fee']) * $ratio, 2);
        $vendorReversal = round(((float) $intent['vendor_amount']) * $ratio, 2);
        $refundId = 'rfd_' . bin2hex(random_bytes(16));
        $receiptNo = 'UTH-RFD-' . date('Ymd') . '-' . strtoupper(substr(md5($refundId), 0, 5));
        $vendorId = self::resolveVendorIdForService($intent['service_type'], $intent['service_id']);

        $pdo->beginTransaction();
        try {
            dbExecute("
                INSERT INTO uthenga_refund_ledger (id, intent_ref, amount, reason, actor_id, source_type, source_request_id, receipt_number)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ", [$refundId, $intentRef, $amount, $reason, $actorId, $sourceType, $sourceRequestId, $receiptNo]);

            dbExecute("
                INSERT INTO uthenga_customer_ledger
                  (payment_intent_id, intent_ref, customer_id, amount, currency, payment_method, status, receipt_number)
                VALUES
                  (?, ?, ?, ?, ?, ?, 'REFUNDED', ?)
            ", [
                $intent['id'], $intentRef, $intent['customer_id'], -$amount,
                $intent['currency'], $intent['payment_method'] ?: 'refund', $receiptNo
            ]);

            dbExecute("
                INSERT INTO uthenga_revenue_ledger
                  (payment_intent_id, intent_ref, service_category, gross_amount, commission_rate, platform_fee, provider_fee, net_revenue, policy_version)
                VALUES
                  (?, ?, ?, ?, ?, ?, 0.00, ?, ?)
            ", [
                $intent['id'], $intentRef, $intent['service_type'], -$amount,
                $intent['commission_rate'], -$feeReversal, -$feeReversal, $intent['policy_version']
            ]);

            dbExecute("
                INSERT INTO uthenga_vendor_payable_ledger
                  (vendor_id, payment_intent_id, intent_ref, service_category, gross_amount, commission_fee, net_payable, payout_status)
                VALUES
                  (?, ?, ?, ?, ?, ?, ?, 'PENDING')
            ", [
                $vendorId, $intent['id'], $intentRef, $intent['service_type'],
                -$amount, -$feeReversal, -$vendorReversal
            ]);

            $newStatus = ($amount + $alreadyRefunded >= $grossAmount - 0.01) ? 'REFUNDED' : 'PARTIALLY_REFUNDED';
            dbExecute("UPDATE uthenga_payment_intents SET status = ? WHERE id = ?", [$newStatus, $intent['id']]);
            self::auditLog($intentRef, $actorId, 'refund', $sourceType, $intent['status'], $newStatus, 'amount=' . $amount . ' receipt=' . $receiptNo);

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        if (function_exists('uthenga_notify_user')) {
            $noun = $newStatus === 'REFUNDED' ? 'fully refunded' : 'partially refunded';
            uthenga_notify_user((string) $intent['customer_id'], $intent['service_type'], 'Refund processed', 'MWK ' . number_format($amount, 2) . ' has been ' . $noun . ' for your ' . $intent['service_type'] . '.');
            if ($vendorId !== 'uthenga-platform-vendor' && $vendorId !== 'uthenga-retail-org') {
                uthenga_notify_user($vendorId, $intent['service_type'], 'Refund issued', 'MWK ' . number_format($amount, 2) . ' was refunded to a customer against intent ' . $intentRef . '. Your payable balance has been adjusted.');
            }
        }

        return [
            'success'        => true,
            'refund_id'      => $refundId,
            'receipt_number' => $receiptNo,
            'amount'         => $amount,
            'intent_status'  => $newStatus,
        ];
    }

    /**
     * Mandatory Double-Check Verification & Posting to the 3 Ledgers
     */
    public static function verifyAndPostLedgers(string $intentRef, array $providerPayload = []): array {
        if (!uthenga_financial_callback_commit_allowed()) {
            uthenga_financial_callback_block('legacy_payment_engine');
            return ['success' => false, 'error' => 'Payment confirmation is temporarily unavailable. Your payment remains pending.'];
        }
        $intent = dbQueryOne('SELECT * FROM uthenga_payment_intents WHERE intent_ref = ? OR provider_tx_ref = ?', [$intentRef, $intentRef]);
        if (!$intent) {
            return ['success' => false, 'error' => 'Payment intent not found for verification.'];
        }

        // Idempotency: If already verified, do not post to ledgers again
        if (in_array($intent['status'], ['CONFIRMED', 'SETTLED'], true)) {
            return self::alreadyPaid($intent);
        }

        // Terminal states never re-enter provider verification or release logic —
        // without this guard, repeated client polling of an already-FAILED intent
        // would re-run releaseReservedInventory() on each poll and double-restore
        // the inventory it already released.
        if (in_array($intent['status'], ['FAILED', 'EXPIRED', 'CANCELLED', 'REFUNDED', 'PARTIALLY_REFUNDED'], true)) {
            // Someone can approve on their phone after the booking has closed. The money is real, so the office must hear of it.
            if (in_array($intent['status'], ['FAILED', 'EXPIRED', 'CANCELLED'], true) && (string) $intent['provider_tx_ref'] !== '') {
                $late = self::providerFor($intent)->verifyCharge((string) $intent['provider_tx_ref']);
                if (($late['status'] ?? '') === 'success') {
                    self::flagOnce($intent, 'paid_after_close', 'PayChangu took MK ' . number_format((float) ($late['data']['amount'] ?? 0)) . ' after the booking had closed. Give it back in PayChangu.');
                    return ['success' => false, 'needs_review' => true, 'error' => 'Your payment came in after the booking had closed. Our team has been told and will give your money back. Your payment number is ' . $intent['intent_ref'] . '.', 'intent' => $intent];
                }
            }
            return ['success' => false, 'error' => 'This payment session is no longer active.', 'intent' => $intent];
        }

        // Mandatory Re-Query to Provider API
        $provider = self::providerFor($intent);
        $verification = $provider->verifyCharge($intent['provider_tx_ref'] ?: $intent['intent_ref']);
        $providerStatus = strtolower((string) ($verification['status'] ?? ($verification['data']['status'] ?? '')));

        $isVerified = $providerStatus === 'success' || !empty($providerPayload['demo']);

        if (!$isVerified) {
            // Expiry is decided only after asking the provider: a customer who
            // approved the prompt in the last seconds has really paid. No cron
            // sweep exists, so an abandoned checkout is released here instead.
            if (!empty($intent['expires_at']) && strtotime((string) $intent['expires_at']) < time()) {
                if (dbExecuteAffected("UPDATE uthenga_payment_intents SET status = 'EXPIRED' WHERE id = ? AND status = ?", [$intent['id'], $intent['status']]) === 1) {
                    self::releaseReservedInventory($intent, 'EXPIRED');
                    self::auditLog($intentRef, 'system', 'expire', 'system', $intent['status'], 'EXPIRED');
                }
                return ['success' => false, 'error' => 'Payment session expired.', 'expired' => true];
            }
            // PayChangu's real status for an in-flight mobile-money charge is
            // "pending" (the customer hasn't approved the prompt on their phone
            // yet) — that is NOT a failure. Only an explicit failure status ends
            // the attempt; anything else (pending, or no status yet) must leave
            // the intent PROCESSING and let the client keep polling. Getting
            // this wrong would release a real customer's hold seconds after
            // selectMethod(), before they've had a chance to approve the charge.
            // Nothing has been charged on a CREATED intent, so the provider not
            // knowing it is expected and must not cancel the booking.
            $definitivelyFailed = $intent['status'] !== 'CREATED' && in_array($providerStatus, ['failed', 'declined', 'cancelled', 'canceled', 'error', 'reversed', 'expired'], true);
            if (!$definitivelyFailed) {
                return ['success' => false, 'error' => 'Payment not yet completed.', 'pending' => true, 'intent' => $intent];
            }
            dbExecute("UPDATE uthenga_payment_intents SET status = 'FAILED' WHERE id = ?", [$intent['id']]);
            self::releaseReservedInventory($intent, 'FAILED');
            self::auditLog($intentRef, 'system', 'verify_failed', 'system', $intent['status'], 'FAILED', 'provider_status=' . $providerStatus);
            return ['success' => false, 'error' => 'Provider verification failed or unpaid.'];
        }

        if (empty($providerPayload['demo']) && !self::providerAmountMatches($intent, $verification)) {
            self::flagOnce($intent, 'verify_amount_mismatch', 'PayChangu says ' . (strtoupper((string) ($verification['data']['currency'] ?? '')) === 'USD' ? 'US$' : 'MK ') . number_format((float) ($verification['data']['amount'] ?? 0), 2) . ' was paid, not MK ' . number_format((float) $intent['gross_amount'], 2) . '.');
            error_log('[UthengaPaymentEngine] Amount/currency mismatch for intent ' . $intentRef . ' — not settled.');
            return ['success' => false, 'error' => 'We have your payment, but the amount is not the same as the booking. Our team has been told and will contact you. Your payment number is ' . $intent['intent_ref'] . '.', 'needs_review' => true, 'intent' => $intent];
        }

        // ─── POSTING TO THE 3 LEDGERS (transactional: all-or-nothing) ──────
        global $pdo;
        $receiptNo = 'UTH-RCP-' . date('Ymd') . '-' . strtoupper(substr(md5($intent['id']), 0, 8));
        $statusBeforeVerify = $intent['status'];
        $pdo->beginTransaction();
        try {
            // The browser poll and the provider webhook race each other here.
            // Only the caller that wins this conditional update posts ledgers.
            $won = dbExecuteAffected("
                UPDATE uthenga_payment_intents
                SET status = 'CONFIRMED', verification = ?
                WHERE id = ? AND status IN ('CREATED', 'PAYMENT_PENDING', 'PROCESSING')
            ", [json_encode($verification), $intent['id']]);
            if ($won !== 1) {
                $pdo->rollBack();
                $current = dbQueryOne('SELECT * FROM uthenga_payment_intents WHERE id = ?', [$intent['id']]);
                return in_array($current['status'] ?? '', ['CONFIRMED', 'SETTLED'], true) ? self::alreadyPaid($current) : ['success' => false, 'error' => 'This payment session is no longer active.', 'intent' => $current];
            }

            // 1. Customer Transaction Ledger
            dbExecute("
                INSERT INTO uthenga_customer_ledger
                  (payment_intent_id, intent_ref, customer_id, amount, currency, payment_method, status, receipt_number)
                VALUES
                  (?, ?, ?, ?, ?, ?, 'PAID', ?)
            ", [
                $intent['id'],
                $intent['intent_ref'],
                $intent['customer_id'],
                $intent['gross_amount'],
                $intent['currency'],
                $intent['payment_method'] ?: 'mobile_money',
                $receiptNo
            ]);

            // 2. Uthenga Platform Revenue Ledger
            dbExecute("
                INSERT INTO uthenga_revenue_ledger
                  (payment_intent_id, intent_ref, service_category, gross_amount, commission_rate, platform_fee, provider_fee, net_revenue, policy_version)
                VALUES
                  (?, ?, ?, ?, ?, ?, 0.00, ?, ?)
            ", [
                $intent['id'],
                $intent['intent_ref'],
                $intent['service_type'],
                $intent['gross_amount'],
                // Frozen at createIntent() time — never re-derived here, so a
                // rate change between intent creation and verification can't
                // make this row disagree with the platform_fee actually charged.
                $intent['commission_rate'] ?? self::getCategoryCommissionRate($intent['service_type']),
                $intent['platform_fee'],
                $intent['platform_fee'], // Net revenue
                $intent['policy_version']
            ]);

            // 3. Vendor Payable Ledger
            $vendorId = self::resolveVendorIdForService($intent['service_type'], $intent['service_id']);
            dbExecute("
                INSERT INTO uthenga_vendor_payable_ledger
                  (vendor_id, payment_intent_id, intent_ref, service_category, gross_amount, commission_fee, net_payable, payout_status)
                VALUES
                  (?, ?, ?, ?, ?, ?, ?, 'PENDING')
            ", [
                $vendorId,
                $intent['id'],
                $intent['intent_ref'],
                $intent['service_type'],
                $intent['gross_amount'],
                $intent['platform_fee'],
                $intent['vendor_amount']
            ]);

            // Mark Intent as SETTLED
            dbExecute("UPDATE uthenga_payment_intents SET status = 'SETTLED' WHERE id = ?", [$intent['id']]);
            self::auditLog($intentRef, 'system', 'verify_success', 'system', $statusBeforeVerify, 'SETTLED', 'receipt=' . $receiptNo);

            $pdo->commit();
        } catch (Throwable $ledgerError) {
            $pdo->rollBack();
            throw $ledgerError;
        }

        // ─── DISPATCH BUSINESS EVENT (CONFIRM BOOKING / RIDE / ORDER) ──────
        self::confirmUnderlyingBooking($intent, $receiptNo);

        $verifiedIntent = dbQueryOne('SELECT * FROM uthenga_payment_intents WHERE id = ?', [$intent['id']]);

        return [
            'success'        => true,
            'intent'         => $verifiedIntent,
            'receipt_number' => $receiptNo,
        ];
    }

    /** Paid before this call. Names the real receipt, and finishes a booking that was left unconfirmed when something broke straight after the money was written down. */
    private static function alreadyPaid(array $intent): array {
        $receipt = (string) (dbQueryOne('SELECT receipt_number FROM uthenga_customer_ledger WHERE intent_ref = ? AND amount > 0 ORDER BY id LIMIT 1', [$intent['intent_ref']])['receipt_number'] ?? '');
        if ($receipt !== '' && (string) $intent['booking_id'] !== '' && strtotime((string) $intent['updated_at']) < time() - 60
            && dbQueryOne("SELECT id FROM bookings WHERE id = ? AND payment_status = 'Pending'", [$intent['booking_id']])) {
            try { self::confirmUnderlyingBooking($intent, $receipt); self::auditLog($intent['intent_ref'], 'system', 'confirm_again', 'system', $intent['status'], $intent['status']); }
            catch (Throwable $e) { error_log('[UthengaPaymentEngine] could not finish ' . $intent['intent_ref'] . ': ' . $e->getMessage()); }
        }
        return ['success' => true, 'intent' => $intent, 'already_verified' => true, 'receipt_number' => $receipt];
    }

    /** Puts a payment that needs a person on the office's list, once. */
    private static function flagOnce(array $intent, string $what, string $note): void {
        if (!dbQueryOne('SELECT id FROM uthenga_payment_audit_log WHERE intent_ref = ? AND action = ? LIMIT 1', [$intent['intent_ref'], $what]))
            self::auditLog((string) $intent['intent_ref'], 'system', $what, 'system', $intent['status'], $intent['status'], $note);
    }

    /** Payments a person still has to look at. */
    public const NEEDS_A_PERSON = "SELECT a.intent_ref, i.service_type, i.gross_amount, a.created_at AS at, a.note FROM uthenga_payment_audit_log a INNER JOIN uthenga_payment_intents i ON i.intent_ref = a.intent_ref WHERE a.action IN ('verify_amount_mismatch', 'paid_after_close') AND NOT EXISTS (SELECT 1 FROM uthenga_payment_audit_log d WHERE d.intent_ref = a.intent_ref AND d.action = 'dealt_with' AND d.id > a.id)";

    /** Staff have given the money back or agreed it with the customer. */
    public static function dealtWith(string $intentRef, string $by, string $how): void {
        if (!dbQueryOne(self::NEEDS_A_PERSON . ' AND a.intent_ref = ? LIMIT 1', [$intentRef])) throw new RuntimeException('That payment is not waiting for anyone.');
        self::auditLog($intentRef, $by, 'dealt_with', 'admin', null, null, $how);
    }

    /**
     * Structured payment audit trail — one row per state-changing action:
     * actor, timestamp, intent (transaction) reference, source, old/new state.
     * Never throws — an audit-log failure must not break the payment action
     * it's recording.
     */
    private static function auditLog(string $intentRef, string $actorId, string $action, string $source, ?string $fromStatus, ?string $toStatus, string $note = ''): void {
        try {
            dbExecute("
                INSERT INTO uthenga_payment_audit_log (intent_ref, actor_id, action, source, from_status, to_status, note)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ", [$intentRef, $actorId !== '' ? $actorId : 'system', $action, $source, $fromStatus, $toStatus, $note !== '' ? $note : null]);
        } catch (Throwable $e) {
            error_log('[UthengaPaymentEngine] auditLog failed: ' . $e->getMessage());
        }
    }

    /**
     * Resolve vendor ID for service
     */
    private static function resolveVendorIdForService(string $serviceType, string $serviceId): string {
        try {
            if ($serviceType === 'shop') return 'uthenga-retail-org';
            if ($serviceType === 'request') return $serviceId;
            $listing = dbQueryOne('SELECT vendor_id FROM listings WHERE id = ?', [$serviceId]);
            if ($listing && !empty($listing['vendor_id'])) return (string)$listing['vendor_id'];
        } catch (Throwable $e) {}
        return 'uthenga-platform-vendor';
    }

    /**
     * Releases whatever hold/inventory the underlying booking reserved and
     * notifies the customer — shared by the FAILED, EXPIRED and CANCELLED
     * transitions so a booking abandoned any of those three ways is released
     * exactly once, the same way.
     */
    private static function releaseReservedInventory(array $intent, string $reason): void {
        if ($intent['service_type'] === 'request') {
            UthengaScanToPay::release((string) $intent['booking_id'], (string) $intent['customer_id']);
            return;
        }
        if ($intent['service_type'] === 'accommodation' && (string) $intent['booking_id'] !== '' && class_exists('UthengaAccommodationCheckout')) {
            try {
                UthengaAccommodationCheckout::releaseFromFailedPayment($intent);
            } catch (Throwable $e) {
                error_log('[UthengaPaymentEngine] releaseFromFailedPayment failed for intent ' . $intent['id'] . ': ' . $e->getMessage());
            }
        }
        if ($intent['service_type'] === 'shop' && (string) $intent['booking_id'] !== '' && function_exists('uthenga_shop_restore_stock')) {
            try {
                $shopOrder = dbQueryOne('SELECT * FROM shop_orders WHERE id = ? OR order_number = ?', [$intent['booking_id'], $intent['booking_id']]);
                // An order the customer already cancelled has put its drinks back.
                if ($shopOrder && dbExecuteAffected("UPDATE shop_orders SET order_status = 'cancelled', payment_status = 'failed', updated_at = NOW() WHERE id = ? AND order_status <> 'cancelled' AND payment_status <> 'paid'", [$shopOrder['id']]) === 1) {
                    uthenga_shop_restore_stock((int) $shopOrder['id']);
                    dbExecute("UPDATE shop_payments SET payment_status = 'failed', updated_at = NOW() WHERE order_id = ?", [$shopOrder['id']]);
                }
            } catch (Throwable $e) {
                error_log('[UthengaPaymentEngine] shop stock restore failed for intent ' . $intent['id'] . ': ' . $e->getMessage());
            }
        }
        if ($intent['service_type'] === 'event' && (string) $intent['booking_id'] !== '') {
            try {
                self::releaseEventInventory((string) $intent['booking_id']);
            } catch (Throwable $e) {
                error_log('[UthengaPaymentEngine] event inventory release failed for intent ' . $intent['id'] . ': ' . $e->getMessage());
            }
        }
        if (in_array($intent['service_type'], ['accommodation', 'event'], true) && (string) $intent['booking_id'] !== '' && function_exists('uthenga_notify_user')) {
            $booking = dbQueryOne('SELECT customer_id, listing_title FROM bookings WHERE id = ? OR booking_code = ?', [$intent['booking_id'], $intent['booking_id']]);
            if ($booking && !empty($booking['customer_id'])) {
                $listingTitle = $booking['listing_title'] ?? 'your order';
                [$title, $message] = match ($reason) {
                    'EXPIRED' => ['Payment session expired', "Your payment session for {$listingTitle} expired before payment was completed. You have not been charged."],
                    'CANCELLED' => ['Payment cancelled', "Your payment for {$listingTitle} was cancelled. You have not been charged."],
                    default => ['Payment could not be verified', "Your payment for {$listingTitle} could not be confirmed. You have not been charged."],
                };
                uthenga_notify_user((string) $booking['customer_id'], $intent['service_type'], $title, $message);
            }
        }
    }

    /**
     * Lazily releases stale Pending event bookings for a listing — the same
     * "sweep on next attempt" pattern AccommodationCheckout uses for room
     * holds, since no cron/scheduled sweep exists anywhere in this codebase.
     * Call this before decrementing further inventory for the same listing.
     */
    public static function sweepStaleEventBookings(string $listingId): void {
        $stale = dbQuery(
            "SELECT id FROM bookings WHERE listing_id = ? AND listing_type = 'event' AND payment_status = 'Pending' AND created_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE)
               AND id NOT IN (SELECT booking_id FROM uthenga_payment_intents WHERE service_type = 'event' AND booking_id IS NOT NULL AND status IN ('PAYMENT_PENDING', 'PROCESSING'))",
            [$listingId]
        );
        foreach ($stale as $row) {
            try {
                self::releaseEventInventory((string) $row['id']);
            } catch (Throwable $e) {
                error_log('[UthengaPaymentEngine] sweepStaleEventBookings failed for booking ' . $row['id'] . ': ' . $e->getMessage());
            }
        }
    }

    /**
     * Restores whichever event ticket inventory a failed payment's booking had
     * reserved at creation time — request_api.php's create_booking decrements
     * either the real ticket_types row (when a real ticket_type_id was
     * submitted) or the legacy listings.meta JSON counters (vipAvailable /
     * standardAvailable), so this mirrors both paths.
     */
    public static function releaseEventInventory(string $bookingId): void {
        $booking = dbQueryOne('SELECT * FROM bookings WHERE id = ? OR booking_code = ?', [$bookingId, $bookingId]);
        if (!$booking || $booking['payment_status'] === 'Paid') {
            return;
        }
        // Claim the release first: expiry, cancel and the stale sweep can all
        // reach here, and stock must be returned exactly once.
        if (dbExecuteAffected("UPDATE bookings SET booking_status = 'cancelled', payment_status = 'Failed', cancelled_at = NOW(), updated_at = NOW() WHERE id = ? AND payment_status = 'Pending' AND booking_status <> 'cancelled'", [$booking['id']]) !== 1) {
            return;
        }
        $details = json_decode((string) ($booking['details'] ?? '{}'), true) ?: [];
        $quantity = max(1, (int) ($details['quantity'] ?? $booking['quantity'] ?? 1));
        $ticketTypeId = (int) ($details['ticket_type_id'] ?? 0);

        if ($ticketTypeId > 0 && uthenga_table_exists('ticket_types')) {
            dbExecute('UPDATE ticket_types SET remaining_quantity = remaining_quantity + ? WHERE id = ?', [$quantity, $ticketTypeId]);
        } else {
            $listing = dbQueryOne('SELECT meta FROM listings WHERE id = ?', [$booking['listing_id']]);
            if ($listing) {
                $meta = json_decode((string) ($listing['meta'] ?? '{}'), true) ?: [];
                $ticketType = strtolower((string) ($details['ticket_type'] ?? 'standard'));
                $key = $ticketType === 'vip' ? 'vipAvailable' : 'standardAvailable';
                $meta[$key] = (int) ($meta[$key] ?? 0) + $quantity;
                dbExecute('UPDATE listings SET meta = ? WHERE id = ?', [json_encode($meta), $booking['listing_id']]);
            }
        }
    }

    /** Notifies the customer and the resolved vendor once a booking/ticket is confirmed. */
    private static function notifyBookingConfirmed(array $intent, string $noun): void {
        if (!function_exists('uthenga_notify_user')) {
            return;
        }
        $booking = dbQueryOne('SELECT customer_id, listing_title FROM bookings WHERE id = ? OR booking_code = ?', [$intent['booking_id'], $intent['booking_id']]);
        $listingTitle = $booking['listing_title'] ?? 'your order';
        if ($booking && !empty($booking['customer_id'])) {
            uthenga_notify_user((string) $booking['customer_id'], $intent['service_type'], 'Payment confirmed', "Your {$noun} for {$listingTitle} is confirmed.");
        }
        $vendorId = self::resolveVendorIdForService($intent['service_type'], $intent['service_id']);
        if ($vendorId !== 'uthenga-platform-vendor' && $vendorId !== 'uthenga-retail-org') {
            uthenga_notify_user($vendorId, $intent['service_type'], 'New confirmed booking', "New confirmed {$noun}: {$listingTitle}.");
        }
    }

    /**
     * Confirm underlying booking, ticket, ride session or shop order upon payment verification
     */
    private static function confirmUnderlyingBooking(array $intent, string $receiptNo): void {
        global $pdo;
        $bookingId = $intent['booking_id'];
        $intentRef = $intent['intent_ref'];
        if ($intent['service_type'] === 'request') {
            UthengaScanToPay::settle((string) $bookingId, (string) $intent['customer_id'], $receiptNo);
            return;
        }

        // Confirm standard booking — 'Paid'/'confirmed' matches the live bookings
        // table's real convention (see admin/pages/reports.php, transport.php),
        // not the lowercase 'paid' this used to write.
        if ($bookingId !== '' && uthenga_table_exists('bookings')) {
            // Tickets that are gone by the time the money arrives: the money goes back instead.
            $late = false;
            if (in_array($intent['service_type'], ['event', 'tour'], true) && ($was = dbQueryOne('SELECT * FROM bookings WHERE id = ? OR booking_code = ?', [$bookingId, $bookingId]))) { require_once __DIR__ . '/event_desk.php'; $late = event_late_money($was); }
            if (!$late) dbExecute("
                UPDATE bookings
                SET booking_status = 'confirmed', payment_status = 'Paid', updated_at = NOW()
                WHERE id = ? OR booking_code = ?
            ", [$bookingId, $bookingId]);

            if (uthenga_table_exists('transactions')) {
                $booking = dbQueryOne('SELECT id, customer_id, customer_name FROM bookings WHERE id = ? OR booking_code = ?', [$bookingId, $bookingId]);
                if ($booking) {
                    dbExecute("
                        INSERT INTO transactions (id, booking_id, customer_id, customer_name, amount, gateway, status, receipt_number, vendor_id)
                        VALUES (?, ?, ?, ?, ?, ?, 'Success', ?, ?)
                    ", [
                        $intentRef,
                        $booking['id'],
                        $booking['customer_id'],
                        $booking['customer_name'],
                        $intent['gross_amount'],
                        $intent['payment_method'] ?: 'mobile_money',
                        $receiptNo,
                        self::resolveVendorIdForService($intent['service_type'], $intent['service_id']),
                    ]);
                }
            }
        }

        // Confirm Accommodation reservation — finalize the room hold (held→confirmed
        // inventory, real tie_accommodation_reservations row) now that money has
        // actually cleared. Wrapped defensively: the payment is already captured and
        // the booking already flipped to Paid above, so a failure here must not undo
        // that — it's logged for manual reconciliation instead (see AccommodationCheckout).
        if ($intent['service_type'] === 'accommodation' && $bookingId !== '' && class_exists('UthengaAccommodationCheckout')) {
            try {
                UthengaAccommodationCheckout::confirmFromPayment($intent);
            } catch (Throwable $e) {
                error_log('[UthengaPaymentEngine] confirmFromPayment failed for booking ' . $bookingId . ': ' . $e->getMessage());
            }
            self::notifyBookingConfirmed($intent, 'accommodation booking');
        }

        // Confirm Event ticket issuance — real per-ticket rows (QR/check-in) now
        // that money has actually cleared. Wrapped defensively for the same
        // reason as the accommodation branch above: the payment is already
        // captured and the booking already Paid, so a failure here is logged
        // for manual follow-up rather than allowed to undo the payment.
        if (!empty($late)) return;
        if (in_array($intent['service_type'], ['event', 'tour', 'accommodation'], true) && $bookingId !== '' && class_exists('UthengaTicketsService')) {
            try {
                UthengaTicketsService::issueOnCommit($pdo, $bookingId);
            } catch (Throwable $e) {
                error_log('[UthengaPaymentEngine] issueOnCommit failed for booking ' . $bookingId . ': ' . $e->getMessage());
            }
            if ($intent['service_type'] === 'event') self::notifyBookingConfirmed($intent, 'event ticket');
        }

        if (in_array($intent['service_type'], ['airport', 'car'], true)) self::notifyBookingConfirmed($intent, $intent['service_type'] === 'car' ? 'car' : 'airport driver');

        if ($intent['service_type'] === 'tour' && $bookingId !== '') {
            self::notifyBookingConfirmed($intent, 'tour booking');
        }

        // Confirm Shop Order — reuses the real, existing confirm helper (also
        // syncs shop_payments and sends the customer/admin notifications) rather
        // than duplicating its logic here.
        if ($intent['service_type'] === 'shop' && $bookingId !== '' && uthenga_table_exists('shop_orders')) {
            $shopOrder = dbQueryOne('SELECT * FROM shop_orders WHERE id = ? OR order_number = ?', [$bookingId, $bookingId]);
            if ($shopOrder) {
                $shopPayment = uthenga_shop_payment_by_order_id((int) $shopOrder['id']) ?? [];
                uthenga_shop_confirm_payment($shopOrder, $shopPayment, ['engine_intent_ref' => $intent['intent_ref']]);
            }
        }

        // Confirm Quick Travel Ride Session
        if ($intent['service_type'] === 'transport' && uthenga_table_exists('tie_transport_sessions')) {
            dbExecute("
                UPDATE tie_transport_sessions
                SET state = 'SEARCHING_DRIVER', updated_at = NOW()
                WHERE id = ? OR session_code = ?
            ", [$bookingId, $bookingId]);
        }
    }
}
