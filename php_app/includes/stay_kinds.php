<?php
/**
 * Kinds of place to stay. What the owner chose decides; older listings that never said are judged by their name.
 * A place can be of more than one kind: a resort on the beach is both, and one that sells beds in a dorm is a hostel too.
 */
/** key => [name, heading, types an owner can choose, words, whether its surroundings count as well] */
const UTHENGA_STAY_KINDS = [
    'hotel' => ['Hotels', 'Hotels', ['HOTEL'], 'hotels?', false],
    'resort' => ['Resorts', 'Resorts', ['RESORT'], 'resorts?', false],
    'beach' => ['Beach and lake', 'On the beach and by the lake', [], 'beach|lakeshore|lakeside|lake ?view|lakefront|lake malawi|waterfront|bay(?! town)|island|cape maclear|senga', true],
    'lodge' => ['Lodges', 'Lodges and cottages', ['LODGE'], 'lodges?|cottages?|chalets?', false],
    'guesthouse' => ['Guest houses', 'Guest houses', ['GUESTHOUSE'], 'guest ?houses?|b ?& ?b|bed and breakfast|motels?|rest ?house', false],
    'hostel' => ['Hostels', 'Hostels and backpackers', ['HOSTEL'], 'hostels?|dorms?|backpack\w*', false],
    'camp' => ['Camping', 'Camps and campsites', ['CAMP'], 'camps?|campsites?|camping|tented|tents?', false],
    'wild' => ['In the parks', 'In the parks and mountains', [], 'national park|wildlife|reserve|wilderness|safari|plateau|forest|mulanje|nyika', true],
    'home' => ['Apartments', 'Apartments and whole houses', ['SERVICED_APARTMENT'], 'apartments?|villas?|self.?catering|flats?|whole house', false],
];

/** Which kinds each of these listings is. @return array<string,list<string>> by listing id */
function uthenga_stay_kinds_of(array $listings): array
{
    $chosen = $dorm = [];
    foreach (dbQuery("SELECT p.listing_id, p.property_type, EXISTS (SELECT 1 FROM room_types r WHERE r.property_id = p.id AND r.is_active = 1 AND r.sold_by = 'bed') AS dorm FROM tie_accommodation_properties p WHERE p.status IN ('ACTIVE', 'PUBLISHED')") as $p) {
        $chosen[$p['listing_id']] = $p['property_type'];
        if ($p['dorm']) $dorm[$p['listing_id']] = true;
    }
    $out = [];
    foreach ($listings as $l) {
        $meta = json_decode((string) ($l['meta'] ?? ''), true) ?: [];
        $type = (string) ($meta['propertyType'] ?? '');
        $name = $l['title'] . ' ' . ($meta['category'] ?? '');
        $around = $l['title'] . ', ' . $l['location'] . ', ' . implode(', ', array_filter((array) ($meta['amenities'] ?? []), 'is_string'));
        $is = [];
        foreach (UTHENGA_STAY_KINDS as $key => [, , $types, $words, $place]) {
            if ($type !== '' && $types) { if (in_array($type, $types, true)) $is[] = $key; }
            elseif (preg_match('/\b(?:' . $words . ')\b/iu', $place ? $around : $name)) $is[] = $key;
        }
        if (isset($dorm[$l['id']]) && !in_array('hostel', $is, true)) $is[] = 'hostel';
        // Nothing in the name: what the set-up worked out for it.
        if (!array_diff($is, ['beach', 'wild'])) foreach (UTHENGA_STAY_KINDS as $key => [, , $types]) if (in_array($chosen[$l['id']] ?? '', $types, true)) $is[] = $key;
        $out[$l['id']] = $is;
    }
    return $out;
}
