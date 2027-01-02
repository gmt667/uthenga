<?php
/**
 * Places of some kinds. What the owner chose decides; older listings that never said are judged by their words.
 * A place that sells beds in a dorm is a hostel too, whatever else it is.
 */
function uthenga_stays_like(array $words, array $kinds): array
{
    $chosen = $dorm = [];
    foreach (dbQuery("SELECT p.listing_id, p.property_type, EXISTS (SELECT 1 FROM room_types r WHERE r.property_id = p.id AND r.is_active = 1 AND r.sold_by = 'bed') AS dorm FROM tie_accommodation_properties p WHERE p.status IN ('ACTIVE', 'PUBLISHED')") as $p) {
        $chosen[$p['listing_id']] = $p['property_type'];
        if ($p['dorm']) $dorm[$p['listing_id']] = true;
    }
    return array_values(array_filter(marketplace_fetch_properties('', 0, false), static function (array $l) use ($words, $kinds, $chosen, $dorm): bool {
        $meta = json_decode((string) ($l['meta'] ?? ''), true) ?: [];
        if (in_array('HOSTEL', $kinds, true) && isset($dorm[$l['id']])) return true;
        if (isset($meta['propertyType'])) return in_array($meta['propertyType'], $kinds, true);
        $text = strtolower($l['title'] . ' ' . $l['description'] . ' ' . ($meta['category'] ?? '') . ' ' . implode(' ', array_column((array) ($meta['rooms'] ?? []), 'type')));
        foreach ($words as $word) if (str_contains($text, $word)) return true;
        return in_array($chosen[$l['id']] ?? '', $kinds, true);
    }));
}
