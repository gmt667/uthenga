<?php
/** Coach companies that sell by phone: what they charge, when they leave and where from. */

/** Fares, cheapest first. Either end may be left open. */
function uthenga_coach_fares(string $from = '', string $to = '', string $coach = ''): array
{
    if (!uthenga_table_exists('uthenga_coach_fares')) return [];
    $sql = 'SELECT f.*, w.title AS company, w.phone, o.phone AS office_phone, o.place AS office FROM uthenga_coach_fares f INNER JOIN uthenga_whats_on w ON w.id = f.coach_id AND w.is_active = 1 LEFT JOIN uthenga_coach_offices o ON o.coach_id = f.coach_id AND o.town = f.town_from WHERE 1 = 1';
    $args = [];
    foreach (['f.town_from' => $from, 'f.town_to' => $to] as $column => $town) if (trim($town) !== '') { $sql .= " AND LOWER({$column}) = ?"; $args[] = mb_strtolower(trim($town)); }
    if ($coach !== '') { $sql .= ' AND f.coach_id = ?'; $args[] = $coach; }
    return dbQuery($sql . ' ORDER BY f.fare, w.title, f.id LIMIT 200', $args);
}

/** "07:00 and 13:00", or nothing when the company has not said. */
function uthenga_coach_leaves(string $coach, string $from, string $to): string
{
    static $all = null;
    if ($all === null) { $all = []; if (uthenga_table_exists('uthenga_coach_times')) foreach (dbQuery('SELECT * FROM uthenga_coach_times ORDER BY leaves') as $t) $all[$t['coach_id']][$t['town_from']][$t['town_to']][] = substr($t['leaves'], 0, 5); }
    return implode(' and ', $all[$coach][$from][$to] ?? []);
}

/** Coaches on a route, for the pages that search buses. */
function ut_coach_routes(string $from, string $to, int $limit = 12): string
{
    if (!$from && !$to) return '';
    $rows = array_slice(uthenga_coach_fares($from, $to), 0, $limit);
    if (!$rows) return '';
    $html = '<section class="co"><h2>Coaches you book by phone</h2><p>Ring the company for a seat. Fares can change, so check when you call.</p><ul>';
    foreach ($rows as $r) {
        $phone = $r['office_phone'] ?: $r['phone'];
        $leaves = uthenga_coach_leaves($r['coach_id'], $r['town_from'], $r['town_to']);
        $html .= '<li><div><strong>' . e($r['town_from'] . ' to ' . $r['town_to']) . '</strong><a href="' . BASE_URL . 'whats-on.php?id=' . rawurlencode($r['coach_id']) . '">' . e($r['company']) . '</a>' . ($leaves ? '<span>Leaves at ' . e($leaves) . '</span>' : '') . '</div><div><b>' . formatMWK((float) $r['fare']) . '</b>' . ($r['child'] !== null ? '<span>Child ' . formatMWK((float) $r['child']) . '</span>' : '') . '</div>'
            . '<a class="btn btn-secondary" href="tel:' . e(preg_replace('/[^0-9+]/', '', (string) $phone)) . '">Call ' . e((string) $phone) . '</a></li>';
    }
    return $html . '</ul></section>';
}
