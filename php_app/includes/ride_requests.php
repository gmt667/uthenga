<?php
require_once __DIR__ . '/tell.php';
/**
 * Airport drivers and hired cars. The customer asks, the office confirms who is
 * driving, and only then can the customer pay.
 */
final class UthengaRides
{
    /** The request behind a booking, or null when the booking is something else. */
    public static function find(string $bookingId): ?array
    {
        $a = dbQueryOne('SELECT * FROM airport_transfers WHERE booking_id = ? LIMIT 1', [$bookingId]);
        if ($a) {
            $words = ['arrival' => 'From', 'departure' => 'To', 'round_trip' => 'To and from'];
            return $a + ['kind' => 'airport', 'title' => ($words[$a['transfer_type']] ?? 'To') . ' ' . trim(preg_replace('/\s*\(.*\)/', '', $a['airport'])), 'from' => substr($a['pickup_datetime'], 0, 10), 'to' => substr($a['pickup_datetime'], 0, 10), 'time' => substr($a['pickup_datetime'], 11, 5), 'where' => $a['destination_address'], 'fare' => (float) $a['fare_mwk'], 'about' => (int) $a['passengers'] . ((int) $a['passengers'] === 1 ? ' person, ' : ' people, ') . (int) $a['luggage_count'] . ((int) $a['luggage_count'] === 1 ? ' bag, ' : ' bags, ') . str_replace(['suv', 'bus'], ['large 4x4', 'small bus'], $a['vehicle_type']), 'driven' => true];
        }
        $c = dbQueryOne('SELECT r.*, l.vehicle_name, l.location, l.with_driver, l.image_url, b.details FROM car_rental_bookings r JOIN bookings b ON b.id = r.booking_id LEFT JOIN car_rental_listings l ON l.id = r.car_id WHERE r.booking_id = ? LIMIT 1', [$bookingId]);
        if (!$c) return null;
        $driven = !empty($c['with_driver']) || !empty((json_decode((string) $c['details'], true) ?: [])['with_driver']);
        return $c + ['kind' => 'car', 'title' => (string) $c['vehicle_name'], 'from' => $c['pickup_date'], 'to' => $c['return_date'], 'time' => '', 'where' => $c['pickup_location'], 'fare' => (float) $c['total_fare'], 'about' => (int) $c['total_days'] . ((int) $c['total_days'] === 1 ? ' day' : ' days') . ($driven ? ', with a driver' : ', you drive'), 'driven' => $driven, 'notes' => ''];
    }

    private static function table(array $ride): string { return $ride['kind'] === 'airport' ? 'airport_transfers' : 'car_rental_bookings'; }

    /** What the customer sees: asked, confirmed, paid or closed. */
    public static function state(array $ride, array $booking): string
    {
        if (strtolower((string) $booking['booking_status']) === 'cancelled' || $ride['status'] === 'cancelled') return 'closed';
        if (strtolower((string) $booking['payment_status']) === 'paid') return 'paid';
        return $ride['status'] === 'confirmed' ? 'confirmed' : 'asked';
    }

    public static function confirm(string $bookingId, string $driver, string $phone, string $note): void
    {
        self::change($bookingId, static function (array $ride, array $booking) use ($driver, $phone, $note): void {
            if (self::state($ride, $booking) === 'closed') throw new RuntimeException('This request is already closed.');
            if ($ride['driven'] && ($driver === '' || $phone === '')) throw new RuntimeException('Enter the driver’s name and phone number.');
            dbExecute('UPDATE ' . self::table($ride) . " SET status = 'confirmed', driver_name = ?, driver_phone = ?, office_note = ? WHERE booking_id = ?", [$driver ?: null, $phone ?: null, $note ?: null, $ride['booking_id']]);
            if (strtolower((string) $booking['payment_status']) !== 'paid') uthenga_tell((string) $booking['customer_id'], 'transport', 'Your ' . ($ride['kind'] === 'car' ? 'car' : 'driver') . ' is confirmed', $ride['title'] . ' on ' . date('j F', strtotime($ride['from'])) . ' is yours once you pay. Open My tickets to pay.');
        });
    }

    public static function decline(string $bookingId, string $note): void
    {
        self::change($bookingId, static function (array $ride, array $booking) use ($note): void {
            if (strtolower((string) $booking['payment_status']) === 'paid') throw new RuntimeException('The customer has paid. Refund them before you cancel this.');
            dbExecute('UPDATE ' . self::table($ride) . " SET status = 'cancelled', office_note = ? WHERE booking_id = ?", [$note ?: null, $ride['booking_id']]);
            dbExecute("UPDATE bookings SET booking_status = 'cancelled', cancelled_at = NOW() WHERE id = ?", [$ride['booking_id']]);
            uthenga_tell((string) $booking['customer_id'], 'transport', 'We could not arrange your ' . ($ride['kind'] === 'car' ? 'car' : 'driver'), $ride['title'] . ' on ' . date('j F', strtotime($ride['from'])) . '. ' . ($note !== '' ? $note : 'You have not been charged.'));
        });
    }

    private static function change(string $bookingId, callable $do): void
    {
        global $pdo;
        $pdo->beginTransaction();
        try {
            $booking = dbQueryOne('SELECT * FROM bookings WHERE id = ? FOR UPDATE', [$bookingId]);
            $ride = $booking ? self::find($bookingId) : null;
            if (!$ride) throw new RuntimeException('That request could not be found.');
            $do($ride, $booking);
            $pdo->commit();
        } catch (Throwable $error) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $error; }
    }

    /** Called by the payment engine. Amount and permission come from here, never from the browser. */
    public static function payable(array $booking): array
    {
        $ride = self::find((string) $booking['id']);
        if (!$ride) throw new UthengaPaymentRejected('Booking not found.');
        $state = self::state($ride, $booking);
        if ($state === 'asked') throw new UthengaPaymentRejected('We are still confirming this. You can pay as soon as we do.');
        if ($state !== 'confirmed') throw new UthengaPaymentRejected($state === 'paid' ? 'You have already paid for this.' : 'This request was cancelled.');
        if ($ride['from'] < date('Y-m-d')) throw new UthengaPaymentRejected('That date has passed.');
        return ['service_id' => (string) $booking['listing_id'], 'amount' => (float) $booking['total_price'], 'currency' => 'MWK', 'fee_category' => 'transport'];
    }
}
