<?php
/**
 * Gate control for every service: events, tours, stays and buses.
 *
 * One rule holds whatever is scanned, by however many phones at once: the
 * number of people let in can never pass the number of tickets sold. It is
 * kept per booking, under a row lock, so it also holds for the whole event.
 */
final class UthengaGate
{
    /**
     * Uses one ticket. Returns '' when the holder may enter, or a reason code.
     * Every check-in path calls this; nothing else may mark a ticket as used.
     */
    public static function admit(PDO $db, string $ticketId, string $actorId, string $gate, ?string $at = null): string
    {
        $own = !$db->inTransaction();
        if ($own) $db->beginTransaction();
        try {
            $reason = self::claim($db, $ticketId, $actorId, $gate, $at);
            if ($own) $reason === '' ? $db->commit() : $db->rollBack();
            return $reason;
        } catch (Throwable $error) {
            if ($own && $db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }

    private static function claim(PDO $db, string $ticketId, string $actorId, string $gate, ?string $at): string
    {
        $row = $db->prepare('SELECT booking_id FROM event_tickets WHERE id = ?');
        $row->execute([$ticketId]);
        $bookingId = $row->fetchColumn();
        if ($bookingId === false) return 'TICKET_NOT_FOUND';

        // Two scanners reading tickets of one booking take turns here.
        $lock = $db->prepare('SELECT quantity, payment_status, booking_status, payment_gateway FROM bookings WHERE id = ? FOR UPDATE');
        $lock->execute([$bookingId]);
        $booking = $lock->fetch(PDO::FETCH_ASSOC);
        if (!$booking) return 'TICKET_NOT_FOUND';
        // Given away, or sold by the organiser for cash: both may come in.
        $free = in_array(strtolower((string) $booking['payment_gateway']), ['complimentary', 'desk'], true);
        if (!$free && strtolower((string) $booking['payment_status']) !== 'paid') return strtolower((string) $booking['payment_status']) === 'refunded' ? 'TICKET_REFUNDED' : 'PAYMENT_PENDING';
        if (strtolower((string) $booking['booking_status']) === 'cancelled') return 'TICKET_CANCELLED';

        $count = $db->prepare('SELECT COUNT(*) FROM event_tickets WHERE booking_id = ? AND checked_in_at IS NOT NULL');
        $count->execute([$bookingId]);
        $used = (int) $count->fetchColumn();
        $sold = max(1, (int) $booking['quantity']);

        $use = $db->prepare("UPDATE event_tickets SET status = 'CHECKED_IN', checked_in_at = COALESCE(?, NOW()), checked_in_by = ?, checked_in_gate = ? WHERE id = ? AND checked_in_at IS NULL AND status NOT IN ('CANCELLED', 'REFUNDED', 'TRANSFERRED')");
        if ($used >= $sold) return 'ALREADY_CHECKED_IN';
        $use->execute([$at, $actorId, mb_substr($gate, 0, 40), $ticketId]);
        if ($use->rowCount() !== 1) return 'ALREADY_CHECKED_IN';
        $db->prepare("UPDATE bookings SET tickets_used = ?, ticket_status = ? WHERE id = ?")->execute([$used + 1, $used + 1 >= $sold ? 'fully_used' : 'partially_used', $bookingId]);
        return '';
    }

    /**
     * What the QR code holds. Capitals, digits and ":" only, which QR stores in
     * little more than half the space, so it scans from a cracked phone at night.
     */
    public static function code(string $ticketId, string $token): string
    {
        return strtoupper('UTHENGA:' . $ticketId . ':' . $token);
    }

    /** @return array{0:string,1:?string} ticket number and its secret (null when typed by hand) */
    public static function read(string $code): array
    {
        $code = trim($code);
        $parts = preg_split('/[|:]/', $code);
        if (strcasecmp($parts[0], 'UTHENGA') === 0) return [strtoupper(trim($parts[1] ?? '')), strtolower(trim($parts[2] ?? ''))];
        return [strtoupper($code), null];
    }

    /** What a vendor can open the gate for, soonest first. */
    public static function doors(string $vendorId): array
    {
        $today = uthenga_malawi('Y-m-d');
        $doors = [];
        foreach (dbQuery("SELECT l.*, e.start_date, COALESCE(e.end_date, e.start_date) AS end_date FROM listings l LEFT JOIN tie_events_events e ON e.listing_id = l.id WHERE l.vendor_id = ? AND l.listing_type IN ('event', 'tour', 'accommodation') AND (l.is_active = 1 OR EXISTS (SELECT 1 FROM event_tickets t WHERE t.listing_id = l.id))", [$vendorId]) as $l) {
            $meta = json_decode((string) $l['meta'], true) ?: [];
            if ($l['listing_type'] === 'event') {
                $from = (string) ($l['start_date'] ?: ($meta['date'] ?? ''));
                $to = (string) ($l['end_date'] ?: $from);
                if ($to !== '' && $to < uthenga_malawi('Y-m-d', '-1 day')) continue;
                $doors[] = ['id' => $l['id'], 'title' => $l['title'], 'kind' => 'event', 'when' => $from, 'open' => $from !== '' && $from <= $today && ($today <= $to || ($to === uthenga_malawi('Y-m-d', '-1 day') && (int) uthenga_malawi('G') < 6))]; // a show that runs past midnight keeps its gate
            } elseif ($l['listing_type'] === 'tour') {
                $days = (int) ($meta['durationDays'] ?? 1);
                foreach (uthenga_tour_dates($l, $today, uthenga_malawi('Y-m-d', '+30 days')) as $date) {
                    if ($date < $today || $date > uthenga_malawi('Y-m-d', '+30 days')) continue;
                    $doors[] = ['id' => $l['id'] . '@' . $date, 'title' => $l['title'], 'kind' => 'tour', 'when' => $date, 'open' => $date === $today];
                }
            } else {
                $doors[] = ['id' => $l['id'], 'title' => $l['title'], 'kind' => 'accommodation', 'when' => $today, 'open' => true];
            }
        }
        foreach (dbQuery("SELECT d.id, d.departure_at, l.title FROM tie_bus_departures d INNER JOIN listings l ON l.id = d.listing_id WHERE l.vendor_id = ? AND d.status IN ('scheduled', 'boarding') AND d.departure_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 6 HOUR) AND d.departure_at < DATE_ADD(UTC_TIMESTAMP(), INTERVAL 7 DAY) ORDER BY d.departure_at LIMIT 40", [$vendorId]) as $d) {
            $day = uthenga_local_time($d['departure_at'], 'Y-m-d');
            $doors[] = ['id' => 'bus:' . $d['id'], 'title' => $d['title'] . ', ' . uthenga_local_time($d['departure_at'], 'H:i'), 'kind' => 'transport', 'when' => $day, 'open' => $day === $today];
        }
        if (uthenga_column_exists('ride_sharing_bookings', 'boarded_at')) foreach (dbQuery("SELECT id, pickup_location, destination, departure_datetime FROM ride_sharing_trips WHERE driver_id = ? AND status IN ('open', 'full') AND departure_datetime > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 4 HOUR) AND departure_datetime < DATE_ADD(UTC_TIMESTAMP(), INTERVAL 7 DAY) LIMIT 40", [$vendorId]) as $t) {
            $day = substr((string) $t['departure_datetime'], 0, 10);
            $doors[] = ['id' => 'taxi:' . $t['id'], 'title' => $t['pickup_location'] . ' to ' . $t['destination'] . ', ' . substr((string) $t['departure_datetime'], 11, 5), 'kind' => 'transport', 'when' => $day, 'open' => $day === $today];
        }
        usort($doors, static fn(array $a, array $b): int => [$b['open'], $a['when']] <=> [$a['open'], $b['when']]);
        return $doors;
    }

    /** @return array{sold:int,in:int} */
    public static function count(string $doorId): array
    {
        if (str_starts_with($doorId, 'taxi:')) {
            $row = dbQueryOne("SELECT COALESCE(SUM(seats_booked), 0) AS sold, COALESCE(SUM(IF(boarded_at IS NULL, 0, seats_booked)), 0) AS used FROM ride_sharing_bookings WHERE trip_id = ? AND status <> 'cancelled'", [substr($doorId, 5)]);
        } elseif (str_starts_with($doorId, 'bus:')) {
            $row = dbQueryOne("SELECT COUNT(*) AS sold, SUM(status = 'boarded') AS used FROM tie_bus_tickets WHERE departure_id = ? AND status <> 'cancelled'", [substr($doorId, 4)]);
        } else {
            [$listingId, $date] = array_pad(explode('@', $doorId, 2), 2, null);
            $today = uthenga_malawi('Y-m-d');
            $row = dbQueryOne(
                "SELECT COUNT(*) AS sold, SUM(t.checked_in_at IS NOT NULL) AS used FROM event_tickets t INNER JOIN bookings b ON b.id = t.booking_id
                 WHERE t.listing_id = ? AND t.status NOT IN ('CANCELLED', 'REFUNDED') AND LOWER(b.booking_status) <> 'cancelled'
                   AND (? IS NULL OR JSON_UNQUOTE(JSON_EXTRACT(b.details, '$.tour_date')) = ?)
                   AND (b.listing_type <> 'accommodation' OR (JSON_UNQUOTE(JSON_EXTRACT(b.details, '$.check_in_date')) <= ? AND JSON_UNQUOTE(JSON_EXTRACT(b.details, '$.check_out_date')) > ?))",
                [$listingId, $date, $date, $today, $today]
            );
        }
        return ['sold' => (int) ($row['sold'] ?? 0), 'in' => (int) ($row['used'] ?? 0)];
    }

    /**
     * Checks a code at one door. In practice mode nothing is used up.
     * @return array{ok:bool,title:string,detail:string,holder:string,practice:bool,sold:int,in:int}
     */
    public static function scan(string $vendorId, string $doorId, string $code, string $gate, bool $practice): array
    {
        global $pdo;
        $door = array_values(array_filter(self::doors($vendorId), static fn(array $d): bool => $d['id'] === $doorId))[0] ?? null;
        $answer = static function (bool $ok, string $title, string $detail = '', string $holder = '') use ($doorId, $practice): array {
            return ['ok' => $ok, 'title' => $title, 'detail' => $detail, 'holder' => $holder, 'practice' => $practice] + self::count($doorId);
        };
        if (!$door) return ['ok' => false, 'title' => 'Choose what you are checking first', 'detail' => '', 'holder' => '', 'practice' => $practice, 'sold' => 0, 'in' => 0];
        if (!$door['open'] && !$practice) return $answer(false, 'Not open today', 'This is for ' . date('l j F', strtotime($door['when'])) . '. Turn on practice mode to test tickets before then.');
        $code = trim($code);
        if (str_starts_with($doorId, 'taxi:')) {
            require_once __DIR__ . '/shared_taxi.php';
            try {
                $seat = UthengaTaxi::board(substr($doorId, 5), $vendorId, $code, $practice);
                return $answer(true, $practice ? 'Valid ticket' : 'Let them on', $seat['seats_booked'] . ((int) $seat['seats_booked'] === 1 ? ' seat' : ' seats') . '. ' . ($practice ? 'Not used up: this was practice.' : 'Collect ' . formatMWK((float) $seat['total_price']) . '.'), (string) $seat['passenger_name']);
            } catch (PDOException $problem) { throw $problem; } catch (RuntimeException $problem) { return $answer(false, $problem->getMessage()); }
        }
        return str_starts_with($doorId, 'bus:') ? self::scanBus($pdo, $vendorId, substr($doorId, 4), $code, $practice, $answer) : self::scanTicket($pdo, $vendorId, $door, $code, $gate, $practice, $answer);
    }

    /** The person holding the scanner: the owner, or someone they put on the gate. */
    private static function who(string $vendorId): string
    {
        return (string) ($_SESSION['user_id'] ?? '') ?: $vendorId;
    }

    private static function scanTicket(PDO $db, string $vendorId, array $door, string $code, string $gate, bool $practice, callable $answer): array
    {
        [$listingId, $date] = array_pad(explode('@', $door['id'], 2), 2, null);
        [$id, $secret] = self::read($code);
        $t = dbQueryOne('SELECT t.*, b.details, b.listing_title, b.booking_status, b.payment_status, b.payment_gateway, b.total_price, b.quantity, tt.name AS type_name FROM event_tickets t INNER JOIN bookings b ON b.id = t.booking_id LEFT JOIN ticket_types tt ON tt.id = t.ticket_type_id WHERE t.id = ?', [$id]);
        $log = static function (string $decision, ?string $reason) use ($listingId, $id, $t, $gate, $vendorId, $practice): void {
            if ($practice) return;
            dbExecute("INSERT INTO checkin_scans (request_id, listing_id, ticket_id, booking_id, decision, reason_code, gate, operator_id, operator_name, source, details) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'scan', '{}')",
                [bin2hex(random_bytes(12)), $listingId, mb_substr($id, 0, 64), $t['booking_id'] ?? null, $decision, $reason, mb_substr($gate, 0, 40), self::who($vendorId), (string) ($_SESSION['user_name'] ?? '')]);
        };
        // A QR code has to carry the ticket's own secret, or it is a copy of a number.
        if (!$t || ($secret !== null && !hash_equals(strtolower((string) $t['qr_token']), $secret))) { $log('DENY', $t ? 'SIGNATURE_MISMATCH' : 'TICKET_NOT_FOUND'); return $answer(false, 'Not a valid ticket', $t ? 'The code does not match our records. It may be forged.' : 'We have no ticket with this code.'); }
        $holder = (string) $t['holder_name'];
        if ($t['listing_id'] !== $listingId) { $log('DENY', 'WRONG_EVENT'); return $answer(false, 'Wrong place', 'This ticket is for ' . $t['listing_title'] . '.', $holder); }
        $details = json_decode((string) $t['details'], true) ?: [];
        if ($date !== null && ($details['tour_date'] ?? '') !== $date) { $log('DENY', 'WRONG_DATE'); return $answer(false, 'Wrong date', 'This ticket is for ' . (empty($details['tour_date']) ? 'another date' : date('l j F', strtotime($details['tour_date']))) . '.', $holder); }
        if ($door['kind'] === 'accommodation' && !$practice) {
            $in = (string) ($details['check_in_date'] ?? ''); $out = (string) ($details['check_out_date'] ?? '');
            if ($in > uthenga_malawi('Y-m-d') || $out <= uthenga_malawi('Y-m-d')) { $log('DENY', 'WRONG_DATE'); return $answer(false, 'Wrong date', 'This stay is from ' . date('j F', strtotime($in)) . ' to ' . date('j F', strtotime($out)) . '.', $holder); }
        }
        $what = trim((string) ($t['type_name'] ?? '')) ?: ['tour' => 'Tour place', 'accommodation' => 'Room'][$door['kind']] ?? 'Ticket';
        if ($t['payment_gateway'] === 'desk' && in_array($door['kind'], ['event', 'tour'], true) && empty($details['desk']['paid'])) $what .= '. They still have to pay MK ' . number_format((float) $t['total_price'] / max(1, (int) $t['quantity']));
        $used = static fn(array $row): string => 'Used at ' . uthenga_local_time((string) $row['checked_in_at'], 'H:i, j M') . ($row['checked_in_gate'] ? ', ' . $row['checked_in_gate'] : '') . '.';
        if ($practice) {
            if (in_array(strtoupper((string) $t['status']), ['CANCELLED', 'REFUNDED'], true) || strtolower((string) $t['booking_status']) === 'cancelled') return $answer(false, 'Cancelled ticket', '', $holder);
            return $t['checked_in_at'] ? $answer(false, 'Already used', $used($t), $holder) : $answer(true, 'Valid ticket', $what . '. Not used up: this was practice.', $holder);
        }
        $reason = self::admit($db, $id, self::who($vendorId), $gate);
        $log($reason === '' ? 'ALLOW' : 'DENY', $reason === '' ? null : $reason);
        if ($reason === '' && $door['kind'] === 'accommodation') { require_once __DIR__ . '/stays.php'; return $answer(true, 'Welcome them in', stay_arrived((string) $t['booking_id'], self::who($vendorId)) ?: $what, $holder); }
        if ($reason === '') return $answer(true, 'Let them in', $what, $holder);
        $t = dbQueryOne('SELECT checked_in_at, checked_in_gate FROM event_tickets WHERE id = ?', [$id]);
        return $answer(false, ['ALREADY_CHECKED_IN' => 'Already used', 'TICKET_CANCELLED' => 'Cancelled ticket', 'TICKET_REFUNDED' => 'Refunded ticket', 'PAYMENT_PENDING' => 'Not paid for'][$reason] ?? 'Not valid', $t['checked_in_at'] ? $used($t) : '', $holder);
    }

    private static function scanBus(PDO $db, string $vendorId, string $departureId, string $code, bool $practice, callable $answer): array
    {
        [$id, $token] = array_pad(explode('.', $code, 2), 2, null);
        $find = $db->prepare('SELECT t.*, d.departure_at, l.vendor_id, l.title, s.price, b.payment_gateway, b.details FROM tie_bus_tickets t INNER JOIN tie_bus_departures d ON d.id = t.departure_id INNER JOIN listings l ON l.id = d.listing_id INNER JOIN tie_bus_departure_seats s ON s.id = t.departure_seat_id LEFT JOIN bookings b ON b.id = t.booking_id WHERE t.id = ?');
        $find->execute([strtoupper(trim($id))]);
        $t = $find->fetch(PDO::FETCH_ASSOC);
        if (!$t || $t['vendor_id'] !== $vendorId || ($token !== null && !hash_equals(strtolower((string) $t['qr_token']), strtolower($token)))) return $answer(false, 'Not a valid ticket', 'We have no ticket with this code on your buses.');
        if ($t['departure_id'] !== $departureId) return $answer(false, 'Wrong bus', 'This ticket is for ' . $t['title'] . ', ' . uthenga_local_time($t['departure_at'], 'l j F H:i') . '.', $t['passenger_name']);
        $seat = $t['seat_label'] ? 'Seat ' . $t['seat_label'] : 'Any seat';
        if ($t['payment_gateway'] === 'desk' && empty((json_decode((string) $t['details'], true) ?: [])['desk']['paid'])) $seat .= '. They still have to pay MK ' . number_format((float) $t['price']);
        if ($t['status'] === 'boarded') return $answer(false, 'Already used', 'Boarded at ' . uthenga_local_time((string) $t['boarded_at'], 'H:i') . '.', $t['passenger_name']);
        if ($t['status'] !== 'issued') return $answer(false, $t['status'] === 'cancelled' ? 'Cancelled ticket' : 'Marked as not travelling', '', $t['passenger_name']);
        if ($practice) return $answer(true, 'Valid ticket', $seat . '. Not used up: this was practice.', $t['passenger_name']);
        $use = $db->prepare("UPDATE tie_bus_tickets SET status = 'boarded', boarded_at = NOW(), boarded_by = ? WHERE id = ? AND status = 'issued'");
        $use->execute([$vendorId, $t['id']]);
        return $use->rowCount() === 1 ? $answer(true, 'Let them on', $seat, $t['passenger_name']) : $answer(false, 'Already used', '', $t['passenger_name']);
    }
}
