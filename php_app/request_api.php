<?php
/**
 * Uthenga — Central API Endpoint
 * All AJAX/API requests route through here
 * Always returns JSON
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/tie/bootstrap.php';
require_once __DIR__ . '/includes/payment_engine.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// Only accept POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

if (!function_exists('uthenga_restore_booking_inventory')) {
    function uthenga_restore_booking_inventory(array $booking): void {
        $listingType  = strtolower((string)($booking['listing_type'] ?? ''));
        $listingId    = (string)($booking['listing_id'] ?? '');
        $details      = json_decode((string)($booking['details'] ?? '{}'), true);
        $details      = is_array($details) ? $details : [];
        $qty          = max(1, (int)($booking['quantity'] ?? ($details['quantity'] ?? 1)));
        $ticketTypeId = (int)($booking['ticket_type_id'] ?? ($details['ticket_type_id'] ?? 0));
        $seatClassId  = (int)($booking['seat_class_id'] ?? ($details['seat_class_id'] ?? 0));
        $roomTypeId   = (int)($booking['room_type_id'] ?? ($details['room_type_id'] ?? 0));

        if ($listingType === 'event') {
            if ($ticketTypeId > 0) {
                dbExecute(
                    "UPDATE ticket_types SET remaining_quantity = remaining_quantity + ? WHERE id = ? AND listing_id = ? AND is_active = 1",
                    [$qty, $ticketTypeId, $listingId]
                );
                return;
            }

            $listing = dbQueryOne('SELECT meta FROM listings WHERE id = ?', [$listingId]);
            if (!$listing) {
                return;
            }

            $meta = json_decode((string)($listing['meta'] ?? '{}'), true);
            $meta = is_array($meta) ? $meta : [];
            $ticketType = strtoupper((string)($details['ticket_type'] ?? 'Standard'));
            if ($ticketType === 'VIP') {
                $meta['vipAvailable'] = (int)($meta['vipAvailable'] ?? 0) + $qty;
            } else {
                $meta['standardAvailable'] = (int)($meta['standardAvailable'] ?? 0) + $qty;
            }
            dbExecute('UPDATE listings SET meta = ? WHERE id = ?', [json_encode($meta), $listingId]);
            return;
        }

        if ($listingType === 'transport' && $seatClassId > 0) {
            dbExecute(
                "UPDATE seat_classes SET remaining_seats = remaining_seats + ? WHERE id = ? AND listing_id = ? AND is_active = 1",
                [$qty, $seatClassId, $listingId]
            );
            return;
        }

        if ($listingType === 'accommodation' && $roomTypeId > 0) {
            if (UthengaTieFeatureFlags::enabled('accommodation_v2')) return;
            dbExecute(
                "UPDATE room_types SET available_rooms = available_rooms + 1 WHERE id = ? AND listing_id = ? AND is_active = 1",
                [$roomTypeId, $listingId]
            );
        }
    }
}

// CSRF validation for state-changing actions
$stateChanging = ['create_booking','cancel_booking','admin_update_booking',
                  'toggle_user_status','refund_booking','reply_ticket','create_listing','toggle_wishlist',
                  'create_support_ticket', 'customer_reply_ticket', 'create_blog_post', 'update_blog_post', 'delete_blog_post',
                  'update_settings', 'create_coupon', 'toggle_coupon', 'delete_coupon'];
$action = $_POST['action'] ?? '';

if (in_array($action, $stateChanging) && !validateCsrf()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid security token.']);
    exit;
}

// ─── Route ────────────────────────────────────────────────────────────────────
try {
    switch ($action) {

        // ── Get Listings ─────────────────────────────────────────────────────
        case 'get_listings':
            $type   = $_POST['type'] ?? 'all';
            $search = trim($_POST['q'] ?? '');
            if ($type === 'event') {
                $rows = marketplace_fetch_events($search, 0, false);
            } elseif ($type === 'property') {
                $rows = marketplace_fetch_properties($search, 0, false);
            } elseif ($type === 'tour') {
                $rows = marketplace_fetch_tours($search, 0, false);
            } elseif ($type === 'transport') {
                $rows = marketplace_fetch_transport_routes($search, 0, false);
            } else {
                $rows = marketplace_fetch_home_feed($search, 0);
            }
            echo json_encode(['success' => true, 'data' => $rows]);
            break;

        // ── Create Booking ────────────────────────────────────────────────────
        case 'create_booking':
            if (!isLoggedIn() || !hasRole([ROLE_CUSTOMER])) {
                echo json_encode(['success' => false, 'message' => 'Please sign in to book.']);
                break;
            }

            $listingId    = trim($_POST['listing_id']   ?? '');
            $listingType  = trim($_POST['listing_type'] ?? '');
            $gatewayInput = trim($_POST['gateway']      ?? '');
            $couponCode   = strtoupper(trim($_POST['coupon_code'] ?? ''));
            $qty          = max(1, (int)($_POST['quantity'] ?? $_POST['seats'] ?? 1));
            $ticketTypeId = (int)($_POST['ticket_type_id'] ?? 0);
            $seatClassId  = (int)($_POST['seat_class_id']  ?? 0);
            $roomTypeId   = (int)($_POST['room_type_id']   ?? 0);
            $ticketType   = strtolower(trim($_POST['ticket_type'] ?? '')) === 'vip' ? 'VIP' : 'Standard';

            $gatewayMap = [
                'airtel' => 'Airtel Money',
                'airtel money' => 'Airtel Money',
                'tnm' => 'TNM Mpamba',
                'tnm mpamba' => 'TNM Mpamba',
                'card' => 'Bank Card',
                'bank card' => 'Bank Card',
                'direct nbs transfer' => 'Direct NBS Transfer',
                'uthenga pay' => 'Uthenga Pay',
            ];
            $gatewayKey = strtolower($gatewayInput);
            $gatewayLabel = $gatewayMap[$gatewayKey] ?? $gatewayInput;
            $gatewayLabel = trim($gatewayLabel);
            $allowedGateways = ['Airtel Money', 'TNM Mpamba', 'Bank Card', 'Direct NBS Transfer', 'Uthenga Pay'];

            // Validate listing exists
            $listing = dbQueryOne('SELECT * FROM listings WHERE id = ? AND is_active = 1', [$listingId]);
            if (!$listing) {
                echo json_encode(['success' => false, 'message' => 'Listing not found.']);
                break;
            }
            $listingType = $listing['listing_type'];
            if (uthenga_is_unsellable_sample((string) $listing['vendor_id'])) {
                echo json_encode(['success' => false, 'message' => 'This is a sample listing, so it cannot be booked.']);
                break;
            }

            if ($listingType === 'accommodation' && class_exists('UthengaTieFeatureFlags') && UthengaTieFeatureFlags::enabled('accommodation_v2')) {
                echo json_encode(['success' => false, 'message' => 'This property now requires date-safe Uthenga checkout. Return to the property page, select verified dates and use the secure payment flow.']);
                break;
            }

            if ((string) (dbQueryOne('SELECT vendor_id FROM listings WHERE id = ?', [$listingId])['vendor_id'] ?? '') === (string) $_SESSION['user_id']) {
                echo json_encode(['success' => false, 'message' => 'This is your own listing. To hold places for yourself, change how many are on sale.']);
                break;
            }
            // Bus seats are sold per departure with a verified charge. This route
            // has no payment step for transport and must never issue a paid ticket.
            if ($listingType === 'transport') {
                echo json_encode([
                    'success' => false,
                    'message' => 'Bus tickets are booked by departure. Choose your trip on the Bus Tickets page.',
                    'redirect' => BASE_URL . 'bus-tickets.php',
                ]);
                break;
            }

            if ($gatewayLabel === '') $gatewayLabel = 'Uthenga Pay'; // How to pay is chosen on the payment page.
            if (!in_array($gatewayLabel, $allowedGateways, true)) {
                echo json_encode(['success' => false, 'message' => 'Please select a valid payment method.']);
                break;
            }

            $unitPrice = 0.0;
            if ($listingType === 'event' && $ticketTypeId === 0) {
                // Older forms name the ticket instead of sending its id. Stock and
                // gate checks both live on the ticket type, so resolve it here.
                $ticketTypeId = (int) (dbQueryOne('SELECT id FROM ticket_types WHERE listing_id = ? AND is_active = 1 AND UPPER(name) = UPPER(?) LIMIT 1', [$listingId, $ticketType])['id'] ?? 0);
            }
            if ($ticketTypeId > 0 && $listingType === 'event') {
                $ticketRule = dbQueryOne('SELECT name, max_per_customer, min_qty, sale_start, sale_end, (sale_start IS NOT NULL AND sale_start > DATE_ADD(UTC_TIMESTAMP(), INTERVAL 2 HOUR)) AS too_early, (sale_end IS NOT NULL AND sale_end < DATE_ADD(UTC_TIMESTAMP(), INTERVAL 2 HOUR)) AS too_late FROM ticket_types WHERE id = ? AND listing_id = ? AND is_active = 1', [$ticketTypeId, $listingId]);
                $problem = '';
                if (!$ticketRule) $problem = 'That ticket is no longer on sale.';
                elseif ($ticketRule['too_early']) $problem = 'Sales for this ticket have not opened yet.';
                elseif ($ticketRule['too_late']) $problem = 'Sales for this ticket have closed.';
                elseif ((int) $ticketRule['min_qty'] > $qty) $problem = 'This ticket is sold in groups of at least ' . (int) $ticketRule['min_qty'] . '.';
                elseif ((int) $ticketRule['max_per_customer'] > 0) {
                    $held = (int) (dbQueryOne("SELECT COALESCE(SUM(quantity),0) AS n FROM bookings WHERE customer_id = ? AND ticket_type_id = ? AND LOWER(payment_status) = 'paid' AND LOWER(booking_status) <> 'cancelled'", [$_SESSION['user_id'], $ticketTypeId])['n'] ?? 0);
                    if ($held + $qty > (int) $ticketRule['max_per_customer']) $problem = 'You can buy up to ' . (int) $ticketRule['max_per_customer'] . ' of this ticket' . ($held ? ", and you already have $held." : '.');
                }
                if ($problem !== '') { echo json_encode(['success' => false, 'message' => $problem]); break; }
                $ticketType = (string) $ticketRule['name'];
            }
            if ($listingType === 'event') {
                if ($ticketTypeId > 0) {
                    $ticketRow = dbQueryOne('SELECT price FROM ticket_types WHERE id = ? AND listing_id = ? AND is_active = 1', [$ticketTypeId, $listingId]);
                    $unitPrice = (float)($ticketRow['price'] ?? 0);
                }
                if ($unitPrice <= 0) {
                    $meta = json_decode($listing['meta'], true) ?? [];
                    $unitPrice = strtolower($ticketType) === 'vip'
                        ? (float)($meta['vipTicketPrice'] ?? 0)
                        : (float)($meta['standardTicketPrice'] ?? 0);
                }
            } elseif ($listingType === 'transport') {
                if ($seatClassId > 0) {
                    $seatRow = dbQueryOne('SELECT price FROM seat_classes WHERE id = ? AND listing_id = ? AND is_active = 1', [$seatClassId, $listingId]);
                    $unitPrice = (float)($seatRow['price'] ?? 0);
                }
                if ($unitPrice <= 0) {
                    $meta = json_decode($listing['meta'], true) ?? [];
                    $unitPrice = (float)($meta['pricePerSeat'] ?? $meta['baseFare'] ?? 0);
                }
            } elseif ($listingType === 'accommodation') {
                if ($roomTypeId > 0) {
                    $roomRow = dbQueryOne('SELECT price_per_night FROM room_types WHERE id = ? AND listing_id = ? AND is_active = 1', [$roomTypeId, $listingId]);
                    $unitPrice = (float)($roomRow['price_per_night'] ?? 0);
                }
                if ($unitPrice <= 0) {
                    $meta = json_decode($listing['meta'], true) ?? [];
                    $rooms = $meta['rooms'] ?? [];
                    $unitPrice = (float)($rooms[0]['pricePerNight'] ?? 0);
                }
            } elseif ($listingType === 'tour') {
                $meta = json_decode($listing['meta'], true) ?? [];
                $unitPrice = (float)($meta['pricePerPerson'] ?? $meta['base_price'] ?? 0);
            }

            // The date and the group limit are the organiser's, so the server decides.
            $tourDate = '';
            if ($listingType === 'event') {
                $lastDay = (string) (json_decode((string) $listing['meta'], true)['date'] ?? '');
                if (uthenga_table_exists('tie_events_events')) {
                    $lastDay = (string) (dbQueryOne('SELECT COALESCE(end_date, start_date) AS d FROM tie_events_events WHERE listing_id = ? LIMIT 1', [$listingId])['d'] ?? $lastDay);
                }
                if ($lastDay !== '' && strtotime($lastDay) !== false && date('Y-m-d', strtotime($lastDay)) < date('Y-m-d')) {
                    echo json_encode(['success' => false, 'message' => 'This event has already taken place.']);
                    break;
                }
            }
            if ($listingType === 'tour') {
                $tourDate = trim((string) ($_POST['tour_date'] ?? ''));
                if (!in_array($tourDate, uthenga_tour_open_dates($listing), true)) {
                    echo json_encode(['success' => false, 'message' => 'Please choose one of the dates this tour runs on.']);
                    break;
                }
            }

            // Accommodation is priced per night — a stay of N nights must charge N times
            // the nightly rate, not just the room quantity, as this used to.
            $nights = 1;
            if ($listingType === 'accommodation') {
                $checkInRaw  = trim((string)($_POST['check_in_date']  ?? ''));
                $checkOutRaw = trim((string)($_POST['check_out_date'] ?? ''));
                if ($checkInRaw !== '' && $checkOutRaw !== '') {
                    $checkInTs  = strtotime($checkInRaw);
                    $checkOutTs = strtotime($checkOutRaw);
                    if ($checkInTs !== false && $checkOutTs !== false && $checkOutTs > $checkInTs) {
                        $nights = max(1, (int)ceil(($checkOutTs - $checkInTs) / 86400));
                    }
                }
            }

            // An organiser may give tickets away; nothing else is ever free by accident.
            $freeTicket = $listingType === 'event' && $ticketTypeId > 0 && isset($ticketRow['price']) && (float) $ticketRow['price'] === 0.0;
            if ($freeTicket) $unitPrice = 0.0;
            if ($freeTicket && $qty > 10) { echo json_encode(['success' => false, 'message' => 'You can take up to 10 free tickets.']); break; }
            if ($unitPrice <= 0 && !$freeTicket) {
                echo json_encode(['success' => false, 'message' => 'Unable to determine booking price.']);
                break;
            }

            $grossTotal = round($unitPrice * $qty * $nights, 2);
            $listingMeta = json_decode((string)($listing['meta'] ?? '{}'), true);
            $listingMeta = is_array($listingMeta) ? $listingMeta : [];
            $isModernSchema = uthenga_column_exists('bookings', 'booking_channel');

            // Apply coupon discount
            $discount = 0;
            $promo = null;
            if ($couponCode !== '') {
                require_once __DIR__ . '/includes/promo.php';
                try { $promo = UthengaPromo::price($couponCode, $listing, $grossTotal); } catch (RuntimeException $problem) {
                    echo json_encode(['success' => false, 'message' => $problem->getMessage()]);
                    break;
                }
                $discount = $promo['discount'];
            }

            $netAmount = max(0, round($grossTotal - $discount, 2));
            $split = uthenga_finance_split_amounts($netAmount, $listingType);
            $commission = (float)($split['commission_amount'] ?? 0);
            $serviceFee = (float)($split['service_fee'] ?? 0);
            $vendorNet = (float)($split['vendor_net_amount'] ?? 0);
            $totalPrice = $netAmount > 0 ? (float)($split['customer_total'] ?? $netAmount) : 0.0;
            $bookingRef   = 'BKG-' . strtoupper(bin2hex(random_bytes(3)));
            $txnRef       = 'TXN-' . strtoupper(bin2hex(random_bytes(4)));
            $receiptNum   = 'REC-CT-' . rand(1000000, 9999999);
            $customerId   = $_SESSION['user_id'];
            $customerName = $_SESSION['user_name'];
            $customerEmail= $_SESSION['user_email'];
            $typeShort    = strtoupper(substr($listingType, 0, 2));
            $qrCode       = "UTHENGA-$typeShort-$bookingRef-" . strtoupper(explode(' ', $customerName)[0]);

            // Release any of this listing's own abandoned pending event bookings
            // before reserving more inventory — the only expiry mechanism this
            // codebase has anywhere is this "sweep on next attempt" pattern.
            // Re-fetch $listing afterward: the legacy meta-JSON fallback below
            // reads from this PHP variable, not a fresh query, so a stale
            // pre-sweep snapshot would silently clobber the sweep's own restore.
            if ($listingType === 'event' && class_exists('UthengaPaymentEngine')) {
                UthengaPaymentEngine::sweepStaleEventBookings($listingId);
                $listing = dbQueryOne('SELECT * FROM listings WHERE id = ? AND is_active = 1', [$listingId]) ?: $listing;
            }

            $pdo->beginTransaction();
            if (!empty($promo['own'])) {
                try { UthengaPromo::claim($promo['code'], (string) $listing['vendor_id']); } catch (RuntimeException $problem) {
                    $pdo->rollBack();
                    echo json_encode(['success' => false, 'message' => $problem->getMessage()]);
                    break;
                }
            }

            // ── Inventory Decrement (atomic — prevents overselling) ─────────────
            if ($listingType === 'event') {
                if ($ticketTypeId > 0) {
                    // New Phase 2: ticket_types table
                    $rows = dbExecuteAffected(
                        "UPDATE ticket_types SET remaining_quantity = remaining_quantity - ?
                         WHERE id = ? AND listing_id = ? AND remaining_quantity >= ? AND is_active = 1",
                        [$qty, $ticketTypeId, $listingId, $qty]
                    );
                    if ($rows === 0) {
                        $tt = dbQueryOne("SELECT name, remaining_quantity FROM ticket_types WHERE id=?", [$ticketTypeId]);
                        $left = $tt ? (int)$tt['remaining_quantity'] : 0;
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        echo json_encode(['success' => false, 'message' => $left === 0
                            ? "Sorry, that ticket type is sold out."
                            : "Only $left tickets remaining. Please reduce your quantity."]);
                        break;
                    }
                } else {
                    // Legacy fallback: JSON meta field
                    $meta = json_decode($listing['meta'], true) ?? [];
                    if ($ticketType === 'VIP') {
                        $available = (int)($meta['vipAvailable'] ?? 0);
                        if ($available < $qty) {
                            $pdo->rollBack();
                            echo json_encode(['success' => false, 'message' => "Only $available VIP tickets left."]);
                            break;
                        }
                        $meta['vipAvailable'] = max(0, $available - $qty);
                    } else {
                        $available = (int)($meta['standardAvailable'] ?? 0);
                        if ($available < $qty) {
                            $pdo->rollBack();
                            echo json_encode(['success' => false, 'message' => "Only $available Standard tickets left."]);
                            break;
                        }
                        $meta['standardAvailable'] = max(0, $available - $qty);
                    }
                    dbExecute('UPDATE listings SET meta = ? WHERE id = ?', [json_encode($meta), $listingId]);
                }
            } elseif ($listingType === 'tour') {
                // The row lock makes two people booking the last place take turns.
                $locked = dbQueryOne('SELECT * FROM listings WHERE id = ? FOR UPDATE', [$listingId]);
                $left = uthenga_tour_places_left($locked, $tourDate);
                if ($left < $qty) {
                    $pdo->rollBack();
                    echo json_encode(['success' => false, 'message' => $left < 1 ? 'That date is full. Please choose another.' : "Only $left " . ($left === 1 ? 'place is' : 'places are') . ' left on that date.']);
                    break;
                }
            } elseif ($listingType === 'transport' && $seatClassId > 0) {
                $rows = dbExecuteAffected(
                    "UPDATE seat_classes SET remaining_seats = remaining_seats - ?
                     WHERE id = ? AND listing_id = ? AND remaining_seats >= ? AND is_active = 1",
                    [$qty, $seatClassId, $listingId, $qty]
                );
                if ($rows === 0) {
                    $sc = dbQueryOne("SELECT class_name, remaining_seats FROM seat_classes WHERE id=?", [$seatClassId]);
                    $left = $sc ? (int)$sc['remaining_seats'] : 0;
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    echo json_encode(['success' => false, 'message' => $left === 0
                        ? "Sorry, this seat class is fully booked."
                        : "Only $left seats remaining."]);
                    break;
                }
            } elseif ($listingType === 'accommodation' && $roomTypeId > 0) {
                $rows = dbExecuteAffected(
                    "UPDATE room_types SET available_rooms = available_rooms - 1
                     WHERE id = ? AND listing_id = ? AND available_rooms >= 1 AND is_active = 1",
                    [$roomTypeId, $listingId]
                );
                if ($rows === 0) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    echo json_encode(['success' => false, 'message' => "Sorry, no rooms of that type are currently available."]);
                    break;
                }
            }

            // Build details JSON
            $ticketFormat = strtolower(trim((string) (
                $listingMeta['ticket_code_format']
                ?? $listingMeta['ticketCodeFormat']
                ?? $listingMeta['scan_format']
                ?? $listingMeta['scanFormat']
                ?? 'qr'
            )));
            if (!in_array($ticketFormat, ['qr', 'barcode', 'code'], true)) {
                $ticketFormat = 'qr';
            }

            $details = [
                'quantity'       => $qty,
                'ticket_type'    => $ticketType,
                'ticket_type_id' => $ticketTypeId ?: null,
                'seat_class_id'  => $seatClassId  ?: null,
                'room_type_id'   => $roomTypeId   ?: null,
                'ticket_format'  => $ticketFormat,
                'check_in_date'  => $_POST['check_in_date']  ?? null,
                'check_out_date' => $_POST['check_out_date'] ?? null,
                'tour_date'      => $tourDate !== '' ? $tourDate : null,
                'seats'          => $_POST['seats']          ?? null,
                'gateway'        => $gatewayLabel,
            ];
            $details = array_filter($details, function($v) { return $v !== null && $v !== ''; });

            $bookingInsertId = $bookingRef;
            $bookingNumericId = 0;
            $isPaymentEnginePending = false;
            if ($isModernSchema) {
                $bookingCode = 'BK-' . strtoupper(bin2hex(random_bytes(4)));
                dbExecute(
                    'INSERT INTO bookings (
                        booking_code, customer_id, booking_channel, booking_status, payment_status, currency,
                        total_amount, discount_amount, tax_amount, commission_amount, grand_total,
                        reference_name, customer_notes, vendor_notes, booked_at, confirmed_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
                    [
                        $bookingCode,
                        $customerId,
                        'web',
                        'confirmed',
                        'paid',
                        APP_CURRENCY,
                        $netAmount,
                        $discount,
                        $serviceFee,
                        $commission,
                        $totalPrice,
                        $listing['title'],
                        null,
                        null,
                    ]
                );
                $bookingInsertId = (string)dbLastId();
                $bookingNumericId = (int) $bookingInsertId;
            } else {
                $ttIdParam = $ticketTypeId ?: null;
                $scIdParam = $seatClassId  ?: null;
                $rtIdParam = $roomTypeId   ?: null;
                // Accommodation, Events and Tours go through the real Uthenga Payment
                // Engine — the booking starts Pending and is only flipped to
                // Paid/confirmed once payment is actually verified (see
                // UthengaPaymentEngine::confirmUnderlyingBooking()). Transport (bus)
                // has its own separate, already-proven direct-charge flow
                // (BusOperations::purchaseTicket()) and never reaches this branch.
                $isPaymentEnginePending = in_array($listingType, ['accommodation', 'event', 'tour'], true);
                dbExecute(
                    'INSERT INTO bookings (
                        id, listing_id, listing_title, listing_image, listing_type,
                        customer_id, customer_name, customer_email, details, total_price, commission_paid,
                        payment_status, booking_status, transaction_id, qr_code, quantity,
                        ticket_type_id, seat_class_id, room_type_id
                    ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                    [
                        $bookingRef,
                        $listingId,
                        $listing['title'],
                        $listing['image'],
                        $listingType,
                        $customerId,
                        $customerName,
                        $customerEmail,
                        json_encode($details),
                        $totalPrice,
                        $commission,
                        $isPaymentEnginePending ? 'Pending' : 'Paid',
                        $isPaymentEnginePending ? 'pending' : 'confirmed',
                        $isPaymentEnginePending ? null : $txnRef,
                        $qrCode,
                        $qty,
                        $ttIdParam,
                        $scIdParam,
                        $rtIdParam,
                    ]
                );
                $details['ticket_type_id'] = $ttIdParam;
                $details['seat_class_id'] = $scIdParam;
                $details['room_type_id'] = $rtIdParam;
            }

            $transactionReference = $isModernSchema ? $txnRef : $txnRef;
            if ($isModernSchema) {
                if ($bookingNumericId > 0 && uthenga_table_exists('booking_items')) {
                    $serviceDate = $details['check_in_date'] ?? ($details['travel_date'] ?? ($details['tour_date'] ?? null));
                    $itemTypeMap = [
                        'event' => 'event_ticket',
                        'accommodation' => 'property_room',
                        'property' => 'property_room',
                        'tour' => 'tour_package',
                        'transport' => 'transport_seat',
                    ];
                    $itemType = $itemTypeMap[$listingType] ?? 'vendor_service';
                    dbExecute(
                        'INSERT INTO booking_items (booking_id, vendor_id, item_type, reference_id, item_name, quantity, unit_price, subtotal, service_date, metadata)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        [
                            $bookingNumericId,
                            (int)($listing['vendor_id'] ?? 0) ?: null,
                            $itemType,
                            $listingId,
                            $listing['title'],
                            $qty,
                            $unitPrice,
                            $netAmount,
                            $serviceDate,
                            json_encode([
                                'discount_amount' => $discount,
                                'service_fee' => $serviceFee,
                                'commission_amount' => $commission,
                                'vendor_net_amount' => $vendorNet,
                                'transaction_reference' => $txnRef,
                            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                        ]
                    );
                }

                dbExecute(
                    'INSERT INTO transactions (
                        transaction_reference, booking_id, user_id, vendor_id, amount, currency,
                        gateway_name, transaction_type, status, metadata, created_at, updated_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
                    [
                        $transactionReference,
                        $bookingNumericId,
                        $customerId,
                        (int)($listing['vendor_id'] ?? 0) ?: null,
                        $totalPrice,
                        APP_CURRENCY,
                        $gatewayLabel,
                        'booking_payment',
                        'success',
                        json_encode([
                            'source' => 'booking',
                            'booking_id' => $bookingNumericId,
                            'booking_reference' => $bookingRef,
                            'receipt_number' => $receiptNum,
                            'listing_id' => $listingId,
                            'listing_type' => $listingType,
                            'gross_amount' => $grossTotal,
                            'discount_amount' => $discount,
                            'service_fee' => $serviceFee,
                            'commission_rate' => $split['commission_rate'],
                            'commission_amount' => $commission,
                            'vendor_net_amount' => $vendorNet,
                            'platform_revenue' => $split['platform_revenue'],
                            'customer_total' => $totalPrice,
                            'gateway' => $gatewayLabel,
                            'details' => $details,
                        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    ]
                );
                uthenga_finance_record_sale([
                    'booking_id' => $bookingNumericId,
                    'vendor_id' => (int)($listing['vendor_id'] ?? 0),
                    'listing_type' => $listingType,
                    'currency' => APP_CURRENCY,
                    'gross_amount' => $grossTotal,
                    'discount_amount' => $discount,
                    'transaction_reference' => $txnRef,
                    'transaction_id' => $txnRef,
                    'status' => 'success',
                    'wallet_bucket' => 'available',
                ]);
            } elseif (!$isPaymentEnginePending) {
                dbExecute(
                    'INSERT INTO transactions (id, booking_id, customer_id, customer_name, amount, gateway, status, receipt_number)
                     VALUES (?,?,?,?,?,?,?,?)',
                    [$txnRef, $bookingRef, $customerId, $customerName, $totalPrice, $gatewayLabel, 'Success', $receiptNum]
                );
            }
            // else: accommodation is Pending — no transaction exists yet. The
            // Payment Engine writes both the transaction and the audit log once
            // a real payment is verified.

            if (!$isPaymentEnginePending) {
                logAction('Authorized Payment', "Paid " . formatMWK($totalPrice) . " via $gatewayLabel for {$listing['title']}. Ref: $bookingRef");
            }

            if ($promo) dbExecute('UPDATE bookings SET promo_code = ?, discount_amount = ? WHERE id = ?', [$promo['code'], $discount, $bookingInsertId]);
            $nothingToPay = $isPaymentEnginePending && $totalPrice <= 0 && in_array($listingType, ['event', 'tour'], true);
            if ($nothingToPay) dbExecute("UPDATE bookings SET payment_status = 'Paid', booking_status = 'confirmed', confirmed_at = NOW() WHERE id = ?", [$bookingInsertId]);

            // Commit before answering: the client starts payment on this response.
            $pdo->commit();
            if ($nothingToPay) {
                require_once __DIR__ . '/includes/tie/bootstrap.php';
                try { UthengaTicketsService::issueOnCommit($pdo, (string) $bookingInsertId); } catch (Throwable $error) { error_log('[Booking] ' . $error->getMessage()); }
                $isPaymentEnginePending = false;
            }
            uthenga_cache_invalidate();
            echo json_encode([
                'success' => true,
                'message' => $isPaymentEnginePending ? 'Booking created — complete payment to confirm.' : 'Booking confirmed!',
                'booking' => [
                    'id'           => $bookingInsertId,
                    'booking_id'   => $bookingInsertId,
                    'booking_code' => $bookingRef,
                    'ticket_id'    => $bookingInsertId,
                    'listing_id'   => $listingId,
                    'listing_title'=> $listing['title'],
                    'listing_type' => $listingType,
                    'quantity'     => $qty,
                    'qr_code'      => $qrCode,
                    'ticket_format'=> $ticketFormat,
                    'total_price'  => $totalPrice,
                    'transaction_id' => $isPaymentEnginePending ? null : $txnRef,
                    'transaction_reference' => $isPaymentEnginePending ? null : $transactionReference,
                    'receipt_number' => $receiptNum,
                    'gateway' => $gatewayLabel,
                    'requires_payment' => $isPaymentEnginePending,
                ]
            ]);
            break;

        // ── Cancel Booking ────────────────────────────────────────────────────
        case 'cancel_booking':
            if (!isLoggedIn()) {
                echo json_encode(['success' => false, 'message' => 'Please sign in first.']);
                break;
            }
            $bookingId = trim($_POST['booking_id'] ?? '');
            $booking   = dbQueryOne('SELECT * FROM bookings WHERE id = ?', [$bookingId]);
            if (!$booking) {
                echo json_encode(['success' => false, 'message' => 'Booking not found.']);
                break;
            }
            $currentStatus = strtolower(trim((string)($booking['booking_status'] ?? '')));
            $paymentStatus = strtolower(trim((string)($booking['payment_status'] ?? '')));
            if ($currentStatus === 'cancelled' || $paymentStatus === 'refunded') {
                echo json_encode(['success' => true, 'message' => 'Booking is already cancelled.']);
                break;
            }
            // Customer can only cancel their own; admin can cancel any
            if ($booking['customer_id'] !== $_SESSION['user_id'] && !hasRole(ADMIN_ROLES)) {
                echo json_encode(['success' => false, 'message' => 'Permission denied.']);
                break;
            }
            // A bus seat belongs to a dated departure, which only the operator can release.
            if (($booking['listing_type'] ?? '') === 'transport') {
                echo json_encode(['success' => false, 'message' => $paymentStatus !== 'paid' ? 'You have not paid for this seat, so it is released automatically.' : 'Bus tickets are changed or cancelled by the bus company. Send us a message from Help and we will pass it on.']);
                break;
            }
            if (dbCount('SELECT COUNT(*) FROM event_tickets WHERE booking_id = ? AND checked_in_at IS NOT NULL', [$bookingId]) > 0) {
                echo json_encode(['success' => false, 'message' => 'A ticket on this booking has already been used, so it cannot be cancelled.']);
                break;
            }
            // Cancelling does not move money. A paid booking stays Paid and opens a
            // refund request; it becomes Refunded only when a refund is recorded.
            $wasPaid = $paymentStatus === 'paid';
            $pdo->beginTransaction();
            $claimed = dbExecuteAffected(
                "UPDATE bookings SET booking_status = 'cancelled', payment_status = ?, cancelled_at = NOW() WHERE id = ? AND LOWER(booking_status) <> 'cancelled'",
                [$wasPaid ? $booking['payment_status'] : 'Failed', $bookingId]
            );
            if ($claimed !== 1) {
                $pdo->rollBack();
                echo json_encode(['success' => true, 'message' => 'Booking is already cancelled.']);
                break;
            }
            uthenga_restore_booking_inventory($booking);
            dbExecute("UPDATE event_tickets SET status = 'CANCELLED' WHERE booking_id = ?", [$bookingId]);
            if ($wasPaid) {
                uthenga_create_refund_ticket($booking, 'Booking cancelled by ' . (hasRole(ADMIN_ROLES) ? 'an administrator' : 'the customer') . '.');
            }
            logAction('Cancelled Booking', "Booking $bookingId cancelled." . ($wasPaid ? ' Refund requested: ' . formatMWK($booking['total_price']) : ''));
            $pdo->commit();
            uthenga_cache_invalidate();
            require_once __DIR__ . '/includes/connect.php';
            uthenga_tell_booking($booking, 'cancelled', (string) $_SESSION['user_id']);
            echo json_encode(['success' => true, 'refund_requested' => $wasPaid, 'message' => $wasPaid
                ? 'Booking cancelled. Your refund request has been sent to our team.'
                : 'Booking cancelled. You had not been charged.']);
            break;

        // ── Admin: Update Booking ─────────────────────────────────────────────
        case 'admin_update_booking':
            $bookingId = trim($_POST['booking_id'] ?? '');
            $field     = (string)($_POST['field'] ?? '');
            $value     = trim((string)($_POST['value'] ?? ''));
            $allowed   = [
                'booking_status' => ['pending', 'confirmed', 'completed', 'cancelled'],
                'payment_status' => ['Pending', 'Paid', 'Failed'], // money given back has its own button, which also corrects the books
            ];
            // Declaring money received or returned is a finance decision.
            requireAdminPermission($field === 'payment_status' ? 'finance.manage' : 'bookings.view');
            if (!isset($allowed[$field]) || !in_array($value, $allowed[$field], true)) {
                echo json_encode(['success' => false, 'message' => 'Invalid field or value.']);
                break;
            }
            $booking = dbQueryOne('SELECT * FROM bookings WHERE id = ?', [$bookingId]);
            if (!$booking) { echo json_encode(['success' => false, 'message' => 'That booking does not exist.']); break; }
            $was = strtolower((string) $booking['booking_status']);
            if ($field === 'booking_status' && $was === 'cancelled' && $value !== 'cancelled') {
                echo json_encode(['success' => false, 'message' => 'A cancelled booking cannot be opened again. Its places are back on sale, so the customer needs to book again.']);
                break;
            }
            if ($field === 'booking_status' && preg_match('/^(AP|CR)-/', $bookingId)) { echo json_encode(['success' => false, 'message' => 'Answer driver and car requests under Drivers and cars, so the customer gets the driver’s name.']); break; }
            $cancels = $field === 'booking_status' && $value === 'cancelled' && $was !== 'cancelled';
            if ($cancels && ($booking['listing_type'] ?? '') === 'transport') { echo json_encode(['success' => false, 'message' => 'A bus seat is released by the bus company, from its own departures.']); break; }
            $pdo->beginTransaction();
            $changed = dbExecuteAffected("UPDATE bookings SET $field = ?" . ($cancels ? ', cancelled_at = NOW()' : '') . " WHERE id = ? AND $field <> ?", [$value, $bookingId, $value]);
            if ($cancels && $changed === 1) {
                // The same as when a customer cancels: places back, tickets stop working, a refund to handle.
                uthenga_restore_booking_inventory($booking);
                dbExecute("UPDATE event_tickets SET status = 'CANCELLED' WHERE booking_id = ? AND checked_in_at IS NULL", [$bookingId]);
                if (strtolower((string) $booking['payment_status']) === 'paid' && (float) $booking['total_price'] > 0) uthenga_create_refund_ticket($booking, 'Booking cancelled by the office.');
            }
            $pdo->commit();
            uthenga_cache_invalidate();
            logAction('Admin Booking Update', "Updated $field to '$value' for booking $bookingId");
            if ($changed === 1 && $field === 'booking_status') { require_once __DIR__ . '/includes/connect.php'; uthenga_tell_booking($booking, $value, (string) $_SESSION['user_id']); }
            echo json_encode(['success' => true]);
            break;

        // ── Refund Booking ────────────────────────────────────────────────────
        case 'refund_booking':
            requireAdminPermission('refunds.manage');
            $bookingId = trim($_POST['booking_id'] ?? '');
            require_once __DIR__ . '/includes/payouts.php';
            $pdo->beginTransaction();
            $booking = dbQueryOne('SELECT * FROM bookings WHERE id = ? FOR UPDATE', [$bookingId]);
            $open = $booking && strtolower((string) $booking['booking_status']) !== 'cancelled';
            $pay = strtolower(trim((string) ($booking['payment_status'] ?? '')));
            $no = !$booking ? 'That booking does not exist.' : ($pay === 'refunded' ? 'This refund is already written down.' : ($pay !== 'paid' ? 'Nobody has paid for this booking, so there is nothing to give back.'
                : ($open && $booking['listing_type'] === 'transport' ? 'The bus company has to release the seat first. Ask them to cancel it, then come back here.' : '')));
            if ($no !== '') { $pdo->rollBack(); echo json_encode(['success' => false, 'message' => $no]); break; }
            // A customer who cancels a paid booking stays Paid until this. Their places went back on sale when they cancelled.
            dbExecute("UPDATE bookings SET payment_status = 'refunded', booking_status = 'cancelled', cancelled_at = COALESCE(cancelled_at, NOW()) WHERE id = ?", [$bookingId]);
            if ($open) uthenga_restore_booking_inventory($booking);
            uthenga_finance_reverse_sale($booking);
            payout_refund($bookingId, (string) $_SESSION['user_id']);
            dbExecute("UPDATE event_tickets SET status = 'REFUNDED' WHERE booking_id = ?", [$bookingId]);
            logAction('Money given back', formatMWK((float) $booking['total_price']) . " to {$booking['customer_name']} for booking $bookingId");
            $pdo->commit();
            uthenga_cache_invalidate();
            require_once __DIR__ . '/includes/connect.php';
            uthenga_tell_booking($booking, 'refunded', (string) $_SESSION['user_id']);
            echo json_encode(['success' => true]);
            break;

        // ── Support Tickets ──────────────────────────────────────────────────
        case 'create_support_ticket':
            if (!isLoggedIn() || !hasRole([ROLE_CUSTOMER])) {
                echo json_encode(['success' => false, 'message' => 'Please sign in first.']);
                break;
            }
            $subject  = trim($_POST['subject']  ?? '');
            $message  = trim($_POST['ticket_message'] ?? $_POST['message'] ?? '');
            $category = trim($_POST['category'] ?? '');
            $validCats = ['Billing','Booking issue','Vendor help','Technical'];
            if (empty($subject) || empty($message) || !in_array($category, $validCats)) {
                echo json_encode(['success' => false, 'message' => 'All fields are required. Please select a valid category.']);
                break;
            }
            if (mb_strlen($subject) > 200 || mb_strlen($message) > 5000) {
                echo json_encode(['success' => false, 'message' => 'Please shorten your message to under 5,000 characters.']);
                break;
            }
            $userId = $_SESSION['user_id'];
            if (dbCount('SELECT COUNT(*) FROM support_tickets WHERE customer_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)', [$userId]) >= 5) {
                echo json_encode(['success' => false, 'message' => 'You have sent several requests in the last hour. Please reply on one of them instead.']);
                break;
            }
            $user   = dbQueryOne('SELECT name, email FROM users WHERE id = ?', [$userId]);
            $ticketId = 'TCK-' . strtoupper(bin2hex(random_bytes(4)));
            dbExecute(
                'INSERT INTO support_tickets (id, customer_id, customer_name, customer_email, subject, message, category) VALUES (?,?,?,?,?,?,?)',
                [$ticketId, $userId, $user['name'], $user['email'], $subject, $message, $category]
            );
            uthenga_office_notice('support.view', 'A new question for support', $user['name'] . ': ' . $subject, 'admin/support.php');
            logAction('Created Support Ticket', "Customer submitted ticket: \"$subject\" (Category: $category)");
            echo json_encode(['success' => true, 'ticket_id' => $ticketId, 'message' => 'Support ticket submitted successfully.']);
            break;

        // ── Blog CRUD ────────────────────────────────────────────────────────
        case 'create_blog_post':
            requireAdminPermission('marketing.manage');
            $title    = trim($_POST['title'] ?? '');
            $excerpt  = trim($_POST['excerpt'] ?? '');
            $content  = trim($_POST['content'] ?? '');
            $image    = trim($_POST['image'] ?? '');
            $author   = trim($_POST['author'] ?? '');
            $category = $_POST['category'] ?? 'Tips';
            
            if (empty($title) || empty($excerpt) || empty($content) || empty($image) || empty($author)) {
                echo json_encode(['success' => false, 'message' => 'All fields are required to create a blog post.']);
                break;
            }
            $postId = 'POST-' . rand(1000, 9999);
            dbExecute(
                "INSERT INTO blog_posts (id, title, excerpt, content, image, author, category, post_date) VALUES (?, ?, ?, ?, ?, ?, ?, CURDATE())",
                [$postId, $title, $excerpt, $content, $image, $author, $category]
            );
            logAction('Created Blog Post', "Admin created blog post: \"$title\"");
            echo json_encode(['success' => true, 'post_id' => $postId, 'message' => 'Blog post published successfully.']);
            break;

        case 'update_blog_post':
            requireAdminPermission('marketing.manage');
            $postId   = $_POST['post_id'] ?? '';
            $title    = trim($_POST['title'] ?? '');
            $excerpt  = trim($_POST['excerpt'] ?? '');
            $content  = trim($_POST['content'] ?? '');
            $image    = trim($_POST['image'] ?? '');
            $author   = trim($_POST['author'] ?? '');
            $category = $_POST['category'] ?? 'Tips';
            
            if (empty($postId) || empty($title) || empty($excerpt) || empty($content) || empty($image) || empty($author)) {
                echo json_encode(['success' => false, 'message' => 'All fields are required to update a blog post.']);
                break;
            }
            dbExecute(
                "UPDATE blog_posts SET title = ?, excerpt = ?, content = ?, image = ?, author = ?, category = ? WHERE id = ?",
                [$title, $excerpt, $content, $image, $author, $category, $postId]
            );
            logAction('Updated Blog Post', "Admin updated blog post: $postId");
            echo json_encode(['success' => true, 'message' => 'Blog post updated successfully.']);
            break;

        case 'delete_blog_post':
            requireAdminPermission('marketing.manage');
            $postId = $_POST['post_id'] ?? '';
            if (empty($postId)) {
                echo json_encode(['success' => false, 'message' => 'Post ID is required.']);
                break;
            }
            dbExecute("DELETE FROM blog_posts WHERE id = ?", [$postId]);
            logAction('Deleted Blog Post', "Admin deleted blog post: $postId");
            echo json_encode(['success' => true, 'message' => 'Blog post deleted successfully.']);
            break;

        // ── Platform Settings ────────────────────────────────────────────────
        case 'update_settings':
            requireAdminPermission('settings.manage');
            $pName   = trim($_POST['platform_name'] ?? '');
            $pEmail  = trim($_POST['platform_email'] ?? '');
            $vReg    = isset($_POST['allow_vendor_registration']) ? ($_POST['allow_vendor_registration'] ? '1' : '0') : '0';
            
            if (empty($pName) || empty($pEmail)) {
                echo json_encode(['success' => false, 'message' => 'Platform name and email are required.']);
                break;
            }
            setSetting('platform_name', $pName, $_SESSION['user_id'] ?? null);
            setSetting('platform_email', $pEmail, $_SESSION['user_id'] ?? null);
            setSetting('allow_vendor_registration', $vReg, $_SESSION['user_id'] ?? null);
            
            logAction('Updated Platform Settings', "Admin updated site configurations via API");
            echo json_encode(['success' => true, 'message' => 'Platform settings updated successfully.']);
            break;

        // ── Coupon CRUD ──────────────────────────────────────────────────────
        case 'create_coupon':
            requireAdminPermission('marketing.manage');
            $code      = strtoupper(trim($_POST['code'] ?? ''));
            $type      = $_POST['discount_type'] ?? 'percentage';
            $val       = (float)($_POST['value'] ?? 0);
            $minSpend  = !empty($_POST['min_spend']) ? (float)$_POST['min_spend'] : null;
            $expiry    = $_POST['expiry_date'] ?? '';
            
            if (empty($code) || $val <= 0 || empty($expiry)) {
                echo json_encode(['success' => false, 'message' => 'Coupon code, value, and expiry date are required.']);
                break;
            }
            $exists = dbCount("SELECT COUNT(*) FROM coupons WHERE code = ?", [$code]);
            if ($exists > 0) {
                echo json_encode(['success' => false, 'message' => "Coupon code '$code' already exists."]);
                break;
            }
            dbExecute(
                "INSERT INTO coupons (code, discount_type, value, min_spend, expiry_date, is_active) VALUES (?, ?, ?, ?, ?, 1)",
                [$code, $type, $val, $minSpend, $expiry]
            );
            logAction('Created Coupon Code', "Admin created coupon: $code");
            echo json_encode(['success' => true, 'message' => "Coupon code '$code' created successfully."]);
            break;

        case 'toggle_coupon':
            requireAdminPermission('marketing.manage');
            $code = $_POST['coupon_code'] ?? '';
            $state = isset($_POST['state']) ? (int)$_POST['state'] : 0;
            if (empty($code)) {
                echo json_encode(['success' => false, 'message' => 'Coupon code is required.']);
                break;
            }
            dbExecute("UPDATE coupons SET is_active = ? WHERE code = ?", [$state, $code]);
            logAction('Toggled Coupon', "Admin toggled coupon status for: $code to $state");
            echo json_encode(['success' => true, 'message' => 'Coupon status updated.']);
            break;

        case 'delete_coupon':
            requireAdminPermission('marketing.manage');
            $code = $_POST['coupon_code'] ?? '';
            if (empty($code)) {
                echo json_encode(['success' => false, 'message' => 'Coupon code is required.']);
                break;
            }
            dbExecute("DELETE FROM coupons WHERE code = ?", [$code]);
            logAction('Deleted Coupon', "Admin deleted coupon: $code");
            echo json_encode(['success' => true, 'message' => 'Coupon code deleted successfully.']);
            break;


        // ── Reply Support Ticket ──────────────────────────────────────────────
        case 'reply_ticket':
            requireAdminPermission('support.manage');
            $ticketId = trim($_POST['ticket_id'] ?? '');
            $message  = trim($_POST['message']   ?? '');
            if (empty($message)) { echo json_encode(['success' => false, 'message' => 'Reply cannot be empty.']); break; }
            require_once __DIR__ . '/includes/support_desk.php';
            support_answer($ticketId, mb_substr($message, 0, 5000));
            echo json_encode(['success' => true]);
            break;

        // ── Customer answers on their own support ticket ─────────────────────
        case 'customer_reply_ticket':
            if (!isLoggedIn() || !hasRole([ROLE_CUSTOMER])) { echo json_encode(['success' => false, 'message' => 'Please log in first.']); break; }
            $ticketId = trim($_POST['ticket_id'] ?? '');
            $message  = trim($_POST['message'] ?? '');
            if ($message === '' || mb_strlen($message) > 5000) { echo json_encode(['success' => false, 'message' => 'Write a reply of up to 5,000 characters.']); break; }
            if (!dbQueryOne('SELECT id FROM support_tickets WHERE id = ? AND COALESCE(customer_id, requester_user_id) = ? AND deleted_at IS NULL', [$ticketId, $_SESSION['user_id']])) {
                echo json_encode(['success' => false, 'message' => 'Request not found.']);
                break;
            }
            dbExecute('INSERT INTO ticket_responses (ticket_id, sender, message) VALUES (?, ?, ?)', [$ticketId, $_SESSION['user_name'], $message]);
            dbExecute("UPDATE support_tickets SET status = 'open', closed_at = NULL WHERE id = ?", [$ticketId]);
            echo json_encode(['success' => true, 'message' => 'Reply sent.']);
            break;

        // ── Toggle Wishlist Item ─────────────────────────────────────────────
        case 'toggle_wishlist':
            if (!isLoggedIn() || !hasRole([ROLE_CUSTOMER])) {
                echo json_encode(['success' => false, 'message' => 'Please sign in to save things.']);
                break;
            }
            $listingId = trim($_POST['listing_id'] ?? '');
            if (empty($listingId)) {
                echo json_encode(['success' => false, 'message' => 'Item ID is required.']);
                break;
            }
            $userId = $_SESSION['user_id'];
            $favoritesTable = uthenga_first_existing_table(['favorites', 'wishlist']);
            if ($favoritesTable === '') {
                echo json_encode(['success' => false, 'message' => 'Wishlist storage is unavailable.']);
                break;
            }

            if ($favoritesTable === 'favorites') {
                $itemType = trim($_POST['listing_type'] ?? 'listing');
                if ($itemType === 'accommodation') {
                    $itemType = 'property';
                }
                $exists = dbCount(
                    "SELECT COUNT(*) FROM favorites WHERE user_id = ? AND reference_id = ? AND favorite_type = ?",
                    [$userId, $listingId, $itemType]
                );
                if ($exists > 0) {
                    dbExecute(
                        "DELETE FROM favorites WHERE user_id = ? AND reference_id = ? AND favorite_type = ?",
                        [$userId, $listingId, $itemType]
                    );
                    uthenga_cache_invalidate();
                    echo json_encode(['success' => true, 'added' => false, 'message' => 'Removed from wishlist.']);
                } else {
                    dbExecute(
                        "INSERT INTO favorites (user_id, favorite_type, reference_id, created_at) VALUES (?, ?, ?, NOW())",
                        [$userId, $itemType, $listingId]
                    );
                    uthenga_cache_invalidate();
                    echo json_encode(['success' => true, 'added' => true, 'message' => 'Added to wishlist!']);
                }
            } else {
                $exists = dbCount("SELECT COUNT(*) FROM wishlist WHERE user_id = ? AND listing_id = ?", [$userId, $listingId]);
                if ($exists > 0) {
                    dbExecute("DELETE FROM wishlist WHERE user_id = ? AND listing_id = ?", [$userId, $listingId]);
                    uthenga_cache_invalidate();
                    echo json_encode(['success' => true, 'added' => false, 'message' => 'Removed from wishlist.']);
                } else {
                    dbExecute("INSERT INTO wishlist (user_id, listing_id) VALUES (?, ?)", [$userId, $listingId]);
                    uthenga_cache_invalidate();
                    echo json_encode(['success' => true, 'added' => true, 'message' => 'Added to wishlist!']);
                }
            }
            break;

        // ── Toggle User Status (Admin) ─────────────────────────────────────────
        case 'toggle_user_status':
            requireAdmin();
            $userId = trim($_POST['user_id'] ?? '');
            if (empty($userId)) {
                echo json_encode(['success' => false, 'message' => 'User ID is required.']);
                break;
            }
            if ($userId === $_SESSION['user_id']) {
                echo json_encode(['success' => false, 'message' => 'You cannot suspend your own admin account.']);
                break;
            }
            $user = dbQueryOne("SELECT is_approved, name, role FROM users WHERE id = ?", [$userId]);
            if (!$user) {
                echo json_encode(['success' => false, 'message' => 'User not found.']);
                break;
            }
            // Vendors, administrators and customers each need the matching right;
            // only a Super Administrator may touch another Super Administrator.
            if ($user['role'] === ROLE_SUPER_ADMIN) requireSuperAdmin();
            requireAdminPermission(in_array($user['role'], VENDOR_ROLES, true) ? 'vendors.manage' : 'admins.manage');
            $newStatus = $user['is_approved'] ? 0 : 1;
            dbExecute("UPDATE users SET is_approved = ? WHERE id = ?", [$newStatus, $userId]);
            
            $act = $newStatus ? 'Activated User' : 'Suspended User';
            logAction($act, "Admin toggled status of user: {$user['name']} ({$user['role']}) to " . ($newStatus ? 'Active' : 'Suspended'));
            
            echo json_encode(['success' => true, 'is_approved' => $newStatus]);
            break;

        // ── Get User Bookings (JSON for AJAX) ──────────────────────────────────
        case 'get_my_bookings':
            if (!isLoggedIn() || !hasRole([ROLE_CUSTOMER])) { echo json_encode(['success' => false]); break; }
            $rows = dbQuery('SELECT * FROM bookings WHERE customer_id = ? ORDER BY created_at DESC', [$_SESSION['user_id']]);
            echo json_encode(['success' => true, 'data' => $rows]);
            break;

        // ── Create Listing (Vendor) ────────────────────────────────────────────
        case 'create_listing':
            requireVendor();
            $title       = trim($_POST['title']       ?? '');
            $description = trim($_POST['description'] ?? '');
            $location    = trim($_POST['location']    ?? '');
            require_once __DIR__ . '/includes/pictures.php';
            $image       = ut_own_picture((string) ($_POST['image'] ?? ''));
            $listingType = trim($_POST['listing_type'] ?? '');

            if (empty($title) || empty($description) || empty($location) || empty($image)) {
                echo json_encode(['success' => false, 'message' => 'All fields are required.']);
                break;
            }

            $validListingTypes = ['event','accommodation','tour','transport'];
            if (!in_array($listingType, $validListingTypes)) {
                echo json_encode(['success' => false, 'message' => 'Invalid listing type.']);
                break;
            }

            // Build meta from POST
            $meta = [];
            switch ($listingType) {
                case 'event':
                    $meta = [
                        'date'                  => $_POST['event_date'] ?? '',
                        'time'                  => $_POST['event_time'] ?? '',
                        'category'              => $_POST['event_category'] ?? 'Festival',
                        'vipTicketPrice'        => (int)($_POST['vip_price'] ?? 0),
                        'standardTicketPrice'   => (int)($_POST['std_price'] ?? 0),
                        'vipAvailable'          => (int)($_POST['vip_seats'] ?? 0),
                        'standardAvailable'     => (int)($_POST['std_seats'] ?? 0),
                        'vipTotal'              => (int)($_POST['vip_seats'] ?? 0),
                        'standardTotal'         => (int)($_POST['std_seats'] ?? 0),
                        'venueCapacity'         => (int)($_POST['capacity'] ?? 0),
                    ];
                    break;
                case 'accommodation':
                    $meta = [
                        'category'    => $_POST['accom_category'] ?? 'Hotel',
                        'amenities'   => array_filter(array_map('trim', explode(',', $_POST['amenities'] ?? ''))),
                        'rooms'       => [[
                            'id'            => 'room-' . bin2hex(random_bytes(3)),
                            'name'          => $_POST['room_name']  ?? 'Standard Room',
                            'pricePerNight' => (int)($_POST['price_per_night'] ?? 0),
                            'capacity'      => (int)($_POST['room_capacity'] ?? 2),
                            'availableRooms'=> (int)($_POST['available_rooms'] ?? 5),
                        ]],
                    ];
                    break;
                case 'tour':
                    $meta = [
                        'durationDays'   => (int)($_POST['duration_days'] ?? 1),
                        'maxGroupSize'   => (int)($_POST['max_group']     ?? 10),
                        'pricePerPerson' => (int)($_POST['price_per_person'] ?? 0),
                        'datesAvailable' => array_filter(array_map('trim', explode(',', $_POST['dates_available'] ?? ''))),
                        'itinerary'      => [],
                    ];
                    break;
                case 'transport':
                    $meta = [
                        'vehicleType'    => $_POST['vehicle_type']  ?? 'Coach Bus',
                        'routeFrom'      => $_POST['route_from']    ?? '',
                        'routeTo'        => $_POST['route_to']      ?? '',
                        'departureTime'  => $_POST['depart_time']   ?? '',
                        'arrivalTime'    => $_POST['arrive_time']   ?? '',
                        'pricePerSeat'   => (int)($_POST['price_per_seat'] ?? 0),
                        'totalSeats'     => (int)($_POST['total_seats'] ?? 0),
                        'availableSeats' => (int)($_POST['total_seats'] ?? 0),
                        'scheduleDays'   => array_filter(array_map('trim', explode(',', $_POST['schedule_days'] ?? ''))),
                    ];
                    break;
            }

            $listingId = strtolower(substr($listingType, 0, 3)) . '-' . strtolower(bin2hex(random_bytes(3)));
            dbExecute(
                'INSERT INTO listings (id, listing_type, title, description, location, image, vendor_id, vendor_name, meta)
                 VALUES (?,?,?,?,?,?,?,?,?)',
                [
                    $listingId, $listingType, $title, $description, $location, $image,
                    $_SESSION['user_id'], $_SESSION['user_name'],
                    json_encode($meta)
                ]
            );
            logAction('Created Listing', "Vendor created new $listingType listing: \"$title\" (ID: $listingId)");
            echo json_encode(['success' => true, 'listing_id' => $listingId, 'message' => 'Listing created successfully!']);
            break;

        // ── Unknown action ─────────────────────────────────────────────────────
        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => "Unknown action: " . e($action)]);
            break;
    }
} catch (PDOException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    $msg = APP_ENV === 'development' ? $e->getMessage() : 'A database error occurred.';
    echo json_encode(['success' => false, 'message' => $msg]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    $msg = APP_ENV === 'development' ? $e->getMessage() : 'A server error occurred.';
    echo json_encode(['success' => false, 'message' => $msg]);
}
