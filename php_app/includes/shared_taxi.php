<?php
/**
 * Shared taxis: a driver posts a trip, customers take seats, the driver boards
 * them. The fare is paid to the driver in the car. Every change locks the trip
 * first, so seats taken can never pass seats offered.
 */
require_once __DIR__ . '/tell.php';

final class UthengaTaxi
{
    public static function trip(string $id): ?array { return dbQueryOne('SELECT * FROM ride_sharing_trips WHERE id = ?', [$id]) ?: null; }

    public static function passengers(string $tripId): array { return dbQuery("SELECT * FROM ride_sharing_bookings WHERE trip_id = ? AND status <> 'cancelled' ORDER BY created_at", [$tripId]); }

    public static function name(array $t): string { return $t['pickup_location'] . ' to ' . $t['destination']; }

    public static function car(array $t): string { return trim(preg_replace('/\s+/', ' ', strtolower((string) $t['vehicle_color']) . ' ' . $t['vehicle_make'] . ' ' . $t['vehicle_model'])); }

    /** What the seat's QR code holds. The last part cannot be made without the site's secret. */
    public static function code(array $booking): string { return 'UTHENGA:' . $booking['booking_code'] . ':' . self::seal((string) $booking['id']); }

    private static function seal(string $id): string { return strtoupper(substr(hash_hmac('sha256', 'taxi|' . $id, (string) uthenga_env('UTHENGA_TICKET_SIGNATURE_SECRET', DB_PASS . DB_NAME)), 0, 16)); }

    /** @return string the new trip's id */
    public static function post(array $driver, array $in, string $photo): string
    {
        $text = static fn(string $k, int $max): string => mb_substr(trim((string) ($in[$k] ?? '')), 0, $max);
        [$from, $to] = [$text('from', 120), $text('to', 120)];
        $at = strtotime($text('date', 10) . ' ' . $text('time', 5));
        $seats = (int) ($in['seats'] ?? 0);
        $fare = round((float) str_replace([',', ' '], '', (string) ($in['fare'] ?? '')), 2);
        if ($from === '' || $to === '' || strcasecmp($from, $to) === 0) throw new RuntimeException('Enter where the trip starts and where it ends.');
        if (!$at || $at < uthenga_malawi_now() + 600) throw new RuntimeException('Choose a time at least ten minutes from now.');
        if ($at > uthenga_malawi_now() + 60 * 86400) throw new RuntimeException('You can post trips up to 60 days ahead.');
        if ($seats < 1 || $seats > 30) throw new RuntimeException('Enter how many seats you are offering, from 1 to 30.');
        if ($fare <= 0 || $fare > 1000000) throw new RuntimeException('Enter the fare for one seat.');
        if ($text('plate', 30) === '' || $text('car', 80) === '') throw new RuntimeException('Enter the car and its number plate, so passengers can find you.');
        if (trim((string) $driver['phone']) === '') throw new RuntimeException('Add your phone number to your account first. Passengers need it on the day.');
        if (dbQueryOne("SELECT id FROM ride_sharing_trips WHERE driver_id = ? AND status IN ('open', 'full') AND departure_datetime = ?", [$driver['id'], date('Y-m-d H:i:s', $at)])) throw new RuntimeException('You already have a trip at that time.');
        $id = 'TX' . strtoupper(bin2hex(random_bytes(6)));
        dbExecute("INSERT INTO ride_sharing_trips (id, driver_id, driver_name, driver_phone, pickup_location, destination, departure_datetime, available_seats, booked_seats, price_per_seat, vehicle_make, vehicle_model, vehicle_color, vehicle_reg, description, image_url, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, '', ?, ?, ?, ?, 'open')",
            [$id, $driver['id'], $driver['name'], $driver['phone'], $from, $to, date('Y-m-d H:i:s', $at), $seats, $fare, $text('car', 80), $text('colour', 50), strtoupper($text('plate', 30)), $text('note', 500), $photo ?: null]);
        return $id;
    }

    /** @return string the booking's id */
    public static function book(string $tripId, array $customer, int $seats, string $note): string
    {
        return self::locked($tripId, static function (array $trip) use ($customer, $seats, $note): string {
            if (uthenga_is_unsellable_sample((string) $trip['driver_id'])) throw new RuntimeException('This is a sample trip, so it cannot be booked.');
            if ($trip['driver_id'] === $customer['id']) throw new RuntimeException('This is your own trip.');
            if (!in_array($trip['status'], ['open', 'full'], true) || strtotime($trip['departure_datetime']) <= uthenga_malawi_now()) throw new RuntimeException('This trip is no longer taking passengers.');
            if (dbQueryOne("SELECT id FROM ride_sharing_bookings WHERE trip_id = ? AND passenger_id = ? AND status <> 'cancelled'", [$trip['id'], $customer['id']])) throw new RuntimeException('You already have seats on this trip. Cancel them first to change the number.');
            $free = (int) $trip['available_seats'] - (int) $trip['booked_seats'];
            if ($seats < 1 || $seats > $free) throw new RuntimeException($free < 1 ? 'Someone has just taken the last seat.' : "Only $free " . ($free === 1 ? 'seat is' : 'seats are') . ' left.');
            $id = generateId('RSB');
            dbExecute("INSERT INTO ride_sharing_bookings (id, trip_id, passenger_id, passenger_name, passenger_phone, seats_booked, total_price, status, booking_code, notes) VALUES (?, ?, ?, ?, ?, ?, ?, 'confirmed', ?, ?)",
                [$id, $trip['id'], $customer['id'], $customer['name'], $customer['phone'], $seats, $seats * (float) $trip['price_per_seat'], 'TX-' . strtoupper(bin2hex(random_bytes(4))), mb_substr($note, 0, 500)]);
            self::count($trip);
            uthenga_tell((string) $trip['driver_id'], 'transport', $customer['name'] . ' booked ' . $seats . ($seats === 1 ? ' seat' : ' seats'), self::name($trip) . ', ' . date('j F, H:i', strtotime($trip['departure_datetime'])) . '.', 'vendor/taxi.php?trip=' . rawurlencode($trip['id']));
            return $id;
        });
    }

    public static function cancelSeats(string $bookingId, string $customerId): void
    {
        $booking = dbQueryOne('SELECT trip_id FROM ride_sharing_bookings WHERE id = ? AND passenger_id = ?', [$bookingId, $customerId]);
        if (!$booking) throw new RuntimeException('That booking was not found.');
        self::locked((string) $booking['trip_id'], static function (array $trip) use ($bookingId): void {
            if (strtotime($trip['departure_datetime']) <= uthenga_malawi_now()) throw new RuntimeException('This trip has already left.');
            if (dbExecuteAffected("UPDATE ride_sharing_bookings SET status = 'cancelled' WHERE id = ? AND status <> 'cancelled' AND boarded_at IS NULL", [$bookingId]) !== 1) throw new RuntimeException('Those seats can no longer be cancelled.');
            self::count($trip);
            $b = dbQueryOne('SELECT passenger_name, seats_booked FROM ride_sharing_bookings WHERE id = ?', [$bookingId]);
            uthenga_tell((string) $trip['driver_id'], 'transport', $b['passenger_name'] . ' cancelled', self::name($trip) . ', ' . date('j F, H:i', strtotime($trip['departure_datetime'])) . '. ' . $b['seats_booked'] . ' back on sale.', 'vendor/taxi.php?trip=' . rawurlencode($trip['id']));
        });
    }

    /** $driverId null means staff are doing it. */
    public static function cancelTrip(string $tripId, ?string $driverId, string $why): void
    {
        self::locked($tripId, static function (array $trip) use ($driverId, $why): void {
            if ($driverId !== null && $trip['driver_id'] !== $driverId) throw new RuntimeException('That trip was not found.');
            if (!in_array($trip['status'], ['open', 'full'], true)) throw new RuntimeException('This trip is already closed.');
            foreach (self::passengers($trip['id']) as $p) uthenga_tell((string) $p['passenger_id'], 'transport', 'Your taxi was cancelled', self::name($trip) . ', ' . date('j F, H:i', strtotime($trip['departure_datetime'])) . '. ' . ($why !== '' ? $why . ' ' : '') . 'You have not been charged. Look for another trip.', 'mbanda/index.php?pickup=' . rawurlencode($trip['pickup_location']) . '&destination=' . rawurlencode($trip['destination']));
            dbExecute("UPDATE ride_sharing_trips SET status = 'cancelled' WHERE id = ?", [$trip['id']]);
            dbExecute("UPDATE ride_sharing_bookings SET status = 'cancelled' WHERE trip_id = ?", [$trip['id']]);
            if ($driverId === null) uthenga_tell((string) $trip['driver_id'], 'transport', 'The office cancelled your trip', self::name($trip) . ', ' . date('j F, H:i', strtotime($trip['departure_datetime'])) . '. ' . ($why !== '' ? $why . ' ' : '') . 'Write to us if you do not know why.', 'mbanda/index.php');
        });
    }

    public static function finish(string $tripId, string $driverId): void
    {
        self::locked($tripId, static function (array $trip) use ($driverId): void {
            if ($trip['driver_id'] !== $driverId || !in_array($trip['status'], ['open', 'full'], true)) throw new RuntimeException('This trip is already closed.');
            if (strtotime($trip['departure_datetime']) > uthenga_malawi_now() + 1800) throw new RuntimeException('This trip has not left yet.');
            dbExecute("UPDATE ride_sharing_trips SET status = 'completed' WHERE id = ?", [$trip['id']]);
        });
    }

    /** @return array the booking, now on board. Throws with the reason when it cannot be. */
    public static function board(string $tripId, string $driverId, string $code, bool $practice = false): array
    {
        $parts = preg_split('/[|:]/', strtoupper(trim($code)));
        [$number, $seal] = $parts[0] === 'UTHENGA' ? [$parts[1] ?? '', $parts[2] ?? ''] : [$parts[0], null];
        return self::locked($tripId, static function (array $trip) use ($driverId, $number, $seal, $practice): array {
            if ($trip['driver_id'] !== $driverId) throw new RuntimeException('That trip was not found.');
            $b = dbQueryOne('SELECT * FROM ride_sharing_bookings WHERE booking_code = ?', [$number]);
            if (!$b || ($seal !== null && !hash_equals(self::seal((string) $b['id']), $seal))) throw new RuntimeException('Not a valid ticket');
            if ($b['trip_id'] !== $trip['id']) throw new RuntimeException('This ticket is for another trip');
            if ($b['status'] === 'cancelled') throw new RuntimeException('Cancelled ticket');
            if ($b['boarded_at']) throw new RuntimeException('Already used');
            if (!$practice) dbExecute('UPDATE ride_sharing_bookings SET boarded_at = NOW(), boarded_by = ? WHERE id = ?', [$driverId, $b['id']]);
            return $b;
        });
    }

    /** The seats taken are always counted again from the bookings, never added up by hand. */
    private static function count(array $trip): void
    {
        $taken = (int) dbQueryOne("SELECT COALESCE(SUM(seats_booked), 0) AS n FROM ride_sharing_bookings WHERE trip_id = ? AND status <> 'cancelled'", [$trip['id']])['n'];
        dbExecute('UPDATE ride_sharing_trips SET booked_seats = ?, status = ? WHERE id = ?', [$taken, $taken >= (int) $trip['available_seats'] ? 'full' : 'open', $trip['id']]);
    }

    private static function locked(string $tripId, callable $do): mixed
    {
        global $pdo;
        $pdo->beginTransaction();
        try {
            $trip = dbQueryOne('SELECT * FROM ride_sharing_trips WHERE id = ? FOR UPDATE', [$tripId]);
            if (!$trip) throw new RuntimeException('That trip was not found.');
            $result = $do($trip);
            $pdo->commit();
            return $result;
        } catch (Throwable $error) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $error; }
    }
}
