<?php
/**
 * What one side does, the other side hears about: a note in their account and an email.
 * A failure to tell never undoes the thing that was done.
 */
require_once __DIR__ . '/tell.php';

function uthenga_say(string $userId, string $type, string $title, string $message, string $path): void
{
    if ($userId === '') return;
    try { uthenga_tell($userId, $type, $title, $message, $path); }
    catch (Throwable $e) { error_log('[Uthenga connect] ' . $e->getMessage()); }
}

/** Office to business: the application, the account and the payout details. */
function uthenga_tell_vendor(string $vendorId, string $event, string $reason = ''): void
{
    $why = $reason !== '' ? ' The office wrote: ' . $reason : '';
    [$title, $text, $path] = [
        'approve' => ['Your business is open', 'Welcome to Uthenga. You can add what you sell now. Pictures are checked before customers see them.', 'vendor/portal.php'],
        'reject' => ['Your application was not approved', 'We could not approve your business.' . $why . ' You can correct your details and write to us.', 'vendor/pending.php'],
        'suspend' => ['Your business account is paused', 'Your listings cannot be booked for now.' . $why, 'vendor/pending.php'],
        'reactivate' => ['Your business account is open again', 'Your listings can be booked again.', 'vendor/portal.php'],
        'verify_payment_profile' => ['Your payout details are checked', 'What you earn will be sent there.', 'vendor/payment-settings.php'],
        'reject_payment_profile' => ['We could not confirm your payout details', 'Please check them and save them again.' . $why, 'vendor/payment-settings.php'],
        'poster_on' => ['Your poster is on the home page', 'Its price was taken off what we owe you. People who tap it go straight to booking.', 'vendor/boost.php'],
        'poster_off' => ['Your poster was not accepted', 'Nothing was charged.' . $why . ' You can send another.', 'vendor/boost.php'],
    ][$event];
    uthenga_say($vendorId, 'vendor', $title, $text, $path);
}

/** A booking changed: the customer and the business both hear, except whoever did it. */
function uthenga_tell_booking(array $booking, string $what, string $doneBy = ''): void
{
    $vendor = (string) (dbQueryOne('SELECT vendor_id FROM listings WHERE id = ?', [$booking['listing_id'] ?? ''])['vendor_id'] ?? '');
    $name = (string) $booking['listing_title'];
    $who = (string) $booking['customer_name'];
    $paid = strtolower((string) $booking['payment_status']) === 'paid';
    $say = [
        'cancelled' => ['Booking cancelled', "Your booking for {$name} was cancelled." . ($paid ? ' You had paid, so our team is arranging your refund.' : ' You had not been charged.'), $who . ' no longer has a booking for ' . $name . '. The places are back on sale.'],
        'confirmed' => ['Booking confirmed', "Your booking for {$name} is confirmed.", $who . '\'s booking for ' . $name . ' is confirmed.'],
        'completed' => ['Thank you for booking with us', "Your booking for {$name} is complete. You can leave a review from your account.", $who . '\'s booking for ' . $name . ' is marked as completed.'],
        'refunded' => ['Your refund', 'We have recorded a refund of ' . formatMWK((float) $booking['total_price']) . " for {$name}.", $who . ' was refunded ' . formatMWK((float) $booking['total_price']) . ' for ' . $name . '. The places are back on sale.'],
    ][$what] ?? null;
    if (!$say) return;
    if ((string) $booking['customer_id'] !== $doneBy) uthenga_say((string) $booking['customer_id'], 'booking', $say[0], $say[1], 'dashboard.php');
    if ($vendor !== '' && $vendor !== $doneBy && $vendor !== (string) $booking['customer_id']) uthenga_say($vendor, 'booking', ['refunded' => 'A refund was made', 'completed' => 'Booking completed'][$what] ?? $say[0], $say[2], 'vendor/portal.php?tab=bookings&id=' . rawurlencode((string) $booking['id']));
}
