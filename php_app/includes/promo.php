<?php
/**
 * Promo codes. Two kinds share one box at checkout: a code a business made for
 * its own events or tours, and a coupon Uthenga made for the whole site.
 */
final class UthengaPromo
{
    /** @return array{discount:float,code:string,own:bool} Throws RuntimeException with the reason when a code cannot be used. */
    public static function price(string $code, array $listing, float $gross): array
    {
        $own = self::own($code, (string) $listing['vendor_id']);
        if ($own) {
            if ($own['status'] !== 'Active' || ($own['ends_on'] !== null && $own['ends_on'] < date('Y-m-d'))) throw new RuntimeException('That code has ended.');
            if ($own['listing_id'] !== null && $own['listing_id'] !== '' && $own['listing_id'] !== $listing['id']) throw new RuntimeException('That code is for something else.');
            if (self::used($own['code']) >= (int) $own['usage_cap']) throw new RuntimeException('That code has been used up.');
            $off = $own['percent_off'] !== null ? $gross * (float) $own['percent_off'] / 100 : (float) $own['amount_off'];
            return ['discount' => round(min($gross, max(0, $off)), 2), 'code' => $own['code'], 'own' => true];
        }
        $coupon = dbQueryOne('SELECT * FROM coupons WHERE code = ? AND is_active = 1 AND expiry_date >= CURDATE()', [$code]);
        if (!$coupon) throw new RuntimeException('We do not know that code, or it has ended.');
        if ($coupon['min_spend'] !== null && $gross < (float) $coupon['min_spend']) throw new RuntimeException('This code needs a minimum spend of ' . formatMWK((float) $coupon['min_spend']) . '.');
        $off = $coupon['discount_type'] === 'percentage' ? $gross * (float) $coupon['value'] / 100 : (float) $coupon['value'];
        return ['discount' => round(min($gross, max(0, $off)), 2), 'code' => (string) $coupon['code'], 'own' => false];
    }

    /** Inside the booking transaction: the row lock makes two people taking the last use take turns. */
    public static function claim(string $code, string $vendorId): void
    {
        $row = dbQueryOne('SELECT code, usage_cap FROM events_marketing_promocodes WHERE code = ? AND vendor_id = ? FOR UPDATE', [$code, $vendorId]);
        if (!$row || self::used($code) >= (int) $row['usage_cap']) throw new RuntimeException('That code has just been used up.');
    }

    /** Counted from the bookings themselves, so a cancelled booking gives its use back. */
    public static function used(string $code): int
    {
        return dbCount("SELECT COUNT(*) FROM bookings WHERE promo_code = ? AND LOWER(booking_status) <> 'cancelled' AND (LOWER(payment_status) = 'paid' OR created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE))", [$code]);
    }

    private static function own(string $code, string $vendorId): ?array
    {
        return uthenga_table_exists('events_marketing_promocodes')
            ? (dbQueryOne('SELECT * FROM events_marketing_promocodes WHERE code = ? AND vendor_id = ? AND (percent_off IS NOT NULL OR amount_off IS NOT NULL)', [$code, $vendorId]) ?: null) : null;
    }
}
