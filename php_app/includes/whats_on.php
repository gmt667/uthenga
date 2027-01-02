<?php
/**
 * Events, matches and coaches in Malawi that Uthenga lists but does not sell. The organiser's own
 * poster shows when the office has it; otherwise one is drawn. Who sells it and where the facts
 * came from are notes for staff and never shown to visitors.
 */
require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/teams.php';

/** kind => name, the category that puts it under the right filter, three colours. */
const UTHENGA_WHATS_ON_KINDS = [
    'football' => ['Football', 'Football Games', [['#0b7a3b', '#ffffff', '#ffd23f'], ['#0a3d91', '#ffffff', '#7fd1ff'], ['#c4161c', '#ffffff', '#ffd9a0'], ['#1f2a44', '#ffffff', '#ff8a3d']]],
    'gospel' => ['Gospel', 'Gospel Concerts', [['#ffb81c', '#3b1a05', '#d5101f'], ['#5b2a86', '#ffffff', '#ffcf5c'], ['#0f6e84', '#ffffff', '#ffe08a']]],
    'music' => ['Music', 'Music Shows', [['#e4002b', '#ffffff', '#ffd400'], ['#111f6b', '#ffffff', '#ff4f8b'], ['#ff6a13', '#2a0f00', '#fff1d6'], ['#00796b', '#ffffff', '#ffe14d']]],
    'netball' => ['Netball', 'Netball Games', [['#c2185b', '#ffffff', '#ffd23f'], ['#0f6e84', '#ffffff', '#ffe08a']]],
    'food' => ['Food and drink', 'Food Festivals', [['#6d0f34', '#ffffff', '#f7a8c4']]],
    'festival' => ['Festival', 'Cultural Festivals', [['#0b6e4f', '#ffffff', '#ffd23f'], ['#7a1f5c', '#ffffff', '#ffb3c7']]],
    'dance' => ['Dance', 'Dance Shows', [['#3b1a78', '#ffffff', '#ff7ac6'], ['#a3311b', '#ffffff', '#ffd9a0']]],
    'comedy' => ['Comedy and arts', 'Comedy Shows', [['#1f2a44', '#ffffff', '#ffd23f']]],
    'bus' => ['Coaches', '', [['#5cb8fa', '#06283d', '#d5101f'], ['#ffd23f', '#06283d', '#0a66a8']]],
];
/** Towns people search by. A listing's address is matched to the first one it mentions. */
const UTHENGA_TOWNS = ['Lilongwe', 'Blantyre', 'Mzuzu', 'Zomba', 'Mangochi', 'Salima', 'Karonga', 'Kasungu', 'Dedza', 'Mulanje', 'Nkhata Bay', 'Nkhotakota', 'Likoma', 'Rumphi', 'Nyika', 'Chitipa', 'Mchinji', 'Mwanza', 'Dowa', 'Balaka', 'Liwonde', 'Machinga', 'Ntcheu', 'Mzimba', 'Thyolo', 'Chikwawa', 'Nsanje', 'Phalombe', 'Chiradzulu', 'Neno', 'Ntchisi', 'Cape Maclear', 'Monkey Bay', 'Limbe'];

function uthenga_town(string $address): string
{
    foreach (UTHENGA_TOWNS as $town) if (stripos($address, $town) !== false) return $town;
    return '';
}

/** Towns that have something in this list, for a "Where" menu. */
function uthenga_towns_in(array $items): array
{
    $towns = array_values(array_unique(array_filter(array_map(static fn(array $i): string => uthenga_town((string) ($i['location'] ?? '')), $items))));
    sort($towns);
    return $towns;
}

/** The column that says when something is over: the last day of a festival, or the only day. */
function uthenga_whats_on_last(): string
{
    return uthenga_column_exists('uthenga_whats_on', 'ends_on') ? 'COALESCE(ends_on, starts_on)' : 'starts_on';
}

/** "Friday 30 April", or "30 April to 2 May" when it goes on for days. */
function uthenga_days_say(string $from, ?string $to = null, bool $year = false): string
{
    $a = strtotime($from); $b = $to ? strtotime($to) : $a;
    if ($b <= $a) return date('l j F' . ($year ? ' Y' : ''), $a);
    return date(date('Y-m', $a) === date('Y-m', $b) ? 'j' : 'j F', $a) . ' to ' . date('j F' . ($year ? ' Y' : ''), $b);
}

/** Shows that have just been, with the organiser's poster to remember them by. */
function uthenga_whats_been(int $limit = 4): array
{
    if (!uthenga_table_exists('uthenga_whats_on')) return [];
    return dbQuery("SELECT * FROM uthenga_whats_on WHERE is_active = 1 AND " . uthenga_whats_on_last() . " < ? AND starts_on >= DATE_SUB(?, INTERVAL 120 DAY) AND image_url IS NOT NULL AND image_url <> '' ORDER BY starts_on DESC LIMIT " . max(1, $limit), [uthenga_malawi('Y-m-d'), uthenga_malawi('Y-m-d')]);
}

/** What is still to come, soonest first; coaches run all year and follow after. */
function uthenga_whats_on(array $where = [], int $limit = 200): array
{
    if (!uthenga_table_exists('uthenga_whats_on')) return [];
    // A match is over two hours after it starts; anything else is on until its day, or its last day, has passed.
    $sql = "is_active = 1 AND (starts_on IS NULL OR " . uthenga_whats_on_last() . " >= ?) AND NOT (versus IS NOT NULL AND versus <> '' AND starts_at IS NOT NULL AND TIMESTAMP(starts_on, starts_at) < ?)";
    if (!empty($where['hero'])) $sql .= ' AND on_hero = 1';
    if (!empty($where['dated'])) $sql .= ' AND starts_on IS NOT NULL';
    return dbQuery("SELECT * FROM uthenga_whats_on WHERE {$sql} ORDER BY starts_on IS NULL, starts_on, starts_at IS NULL, starts_at, id LIMIT " . max(1, $limit), [uthenga_malawi('Y-m-d'), uthenga_malawi('Y-m-d H:i:s', '-2 hours')]);
}

function uthenga_whats_on_title(array $w): string
{
    return $w['title'] . ((string) $w['versus'] !== '' ? ' v ' . $w['versus'] : '');
}

function uthenga_whats_on_url(array $w): string
{
    return BASE_URL . 'whats-on.php?id=' . rawurlencode((string) $w['id']);
}

/** The same shape as an event of ours, so both sit in one list and answer to the same filters. */
function uthenga_whats_on_as_event(array $w): array
{
    [, $category] = UTHENGA_WHATS_ON_KINDS[$w['kind']] ?? UTHENGA_WHATS_ON_KINDS['music'];
    require_once __DIR__ . '/event_kinds.php';
    return uthenga_event_sorted([
        'id' => $w['id'], 'elsewhere' => $w, 'title' => uthenga_whats_on_title($w), 'description' => (string) $w['about'], 'location' => implode(', ', array_filter([$w['venue'], stripos((string) $w['venue'], (string) $w['city']) === false ? $w['city'] : ''])),
        'date' => (string) $w['starts_on'], 'until' => (string) ($w['ends_on'] ?? ''), 'time' => substr((string) $w['starts_at'], 0, 5), 'category' => $category, 'image' => '', 'detail_url' => uthenga_whats_on_url($w),
        'price_amount' => $w['price_from'] === null ? null : (float) $w['price_from'], 'price_label' => $w['price_from'] === null ? 'Price not given' : 'From ' . formatMWK((float) $w['price_from']),
    ]);
}

/** A poster drawn from the facts: colour and drawing by kind, type as large as the name allows. */
function ut_poster(array $w, bool $small = false): string
{
    $kind = isset(UTHENGA_WHATS_ON_KINDS[$w['kind']]) ? $w['kind'] : 'music';
    $sets = UTHENGA_WHATS_ON_KINDS[$kind][2];
    [$paper, $ink, $spot] = $sets[crc32((string) $w['id']) % count($sets)];
    $style = "--paper:{$paper};--ink:{$ink};--spot:{$spot}";
    $when = $w['starts_on'] ? strtotime((string) $w['starts_on']) : null;
    if ($small) return '<span class="ps ps--small ps--' . $kind . '" style="' . $style . '" aria-hidden="true">' . ut_poster_art($kind) . ($when ? '<b>' . date('j', $when) . '</b>' : '') . '</span>';
    $long = max(array_map('mb_strlen', preg_split('/\s+/', $w['title'] . ' ' . $w['versus'])));
    $all = mb_strlen($w['title']);
    $size = min($long > 11 ? 11.5 : ($long > 8 ? 14 : 17), $all > 30 ? 11.5 : ($all > 18 ? 14 : 17), $w['versus'] ? 13 : 17);
    $sides = in_array($kind, ['football', 'netball'], true) && (string) $w['versus'] !== '' ? array_filter([uthenga_team_named((string) $w['title']), uthenga_team_named((string) $w['versus'])]) : [];
    $html = '<span class="ps ps--' . $kind . (count($sides) === 2 ? ' ps--match' : '') . '" style="' . $style . ';--size:' . (count($sides) === 2 ? min($size, 10.5) : $size) . '">' . ut_poster_art(count($sides) === 2 ? 'match' : $kind);
    $html .= '<span class="ps__top">' . ($when ? '<b>' . date('j', $when) . '</b><span>' . date('F', $when) . '<br>' . ($w['ends_on'] ?? '' ? 'to ' . date('j F', strtotime((string) $w['ends_on'])) : date('l', $when)) . ($w['starts_at'] ? ', ' . substr((string) $w['starts_at'], 0, 5) : '') . '</span>' : '<span>Every week</span>') . '</span>';
    if (count($sides) === 2) $html .= '<span class="ps__teams">' . ut_team_badge($sides[0]) . ut_team_badge($sides[1]) . '</span>';
    $html .= '<span class="ps__name">' . e((string) $w['title']) . ((string) $w['versus'] !== '' ? '<i>v</i>' . e((string) $w['versus']) : '') . '</span>';
    $html .= '<span class="ps__foot"><span>' . e(implode(', ', array_filter([$w['venue'], $kind === 'bus' || stripos((string) $w['venue'], (string) $w['city']) !== false ? '' : $w['city']]))) . '</span>' . ($w['price_from'] !== null ? '<strong>From ' . formatMWK((float) $w['price_from']) . '</strong>' : ($w['phone'] ? '<strong>' . e((string) $w['phone']) . '</strong>' : '')) . '</span>';
    return $html . '</span>';
}

function ut_poster_art(string $kind): string
{
    $rays = '';
    for ($a = 0; $a < 360; $a += 20) $rays .= '<path d="M200 150 L' . round(200 + 420 * cos(deg2rad($a))) . ' ' . round(150 + 420 * sin(deg2rad($a))) . ' L' . round(200 + 420 * cos(deg2rad($a + 9))) . ' ' . round(150 + 420 * sin(deg2rad($a + 9))) . 'Z"/>';
    $arcs = '';
    for ($r = 40; $r <= 330; $r += 29) $arcs .= '<circle cx="330" cy="130" r="' . $r . '"/>';
    $drawings = [
        'match' => '<g fill="none" stroke="var(--ink)" stroke-width="4" opacity=".2"><path d="M-10 250H410"/><circle cx="200" cy="250" r="78"/><path d="M90-10V78H310V-10M145-10V32H255V-10M90 510V422H310V510"/></g>',
        'football' => '<g fill="none" stroke="var(--ink)" stroke-width="4" opacity=".28"><path d="M-10 250H410"/><circle cx="200" cy="250" r="78"/><path d="M90-10V78H310V-10M145-10V32H255V-10M90 510V422H310V510"/><path d="M160 78a42 42 0 0 0 80 0M160 422a42 42 0 0 1 80 0"/></g><g transform="translate(318 168) rotate(18)"><circle r="50" fill="var(--ink)"/><path d="M0-19 18-6 11 15H-11L-18-6zM0-50V-19M47-15 18-6M29 40 11 15M-29 40-11 15M-47-15-18-6" fill="var(--paper)" stroke="var(--paper)" stroke-width="4"/></g>',
        'gospel' => '<g fill="var(--spot)" opacity=".55">' . $rays . '</g><circle cx="200" cy="150" r="58" fill="var(--spot)"/>',
        'music' => '<g fill="none" stroke="var(--spot)" stroke-width="9">' . $arcs . '</g><circle cx="330" cy="130" r="16" fill="var(--spot)"/>',
        'netball' => '<g fill="none" stroke="var(--ink)" stroke-width="4" opacity=".28"><path d="M-10 250H410M-10 90H410M-10 410H410"/><circle cx="200" cy="250" r="34"/></g><g transform="translate(318 60)" fill="none" stroke="var(--spot)" stroke-width="9"><ellipse rx="42" ry="12"/><path d="M42 0H64V460M-36 6l12 56M0 12v56M36 6 24 62M-24 62h48"/></g>',
        'festival' => '<g fill="var(--spot)"><path d="M0 60Q200 150 400 60V66Q200 156 0 66z"/>' . implode('', array_map(static fn(int $i): string => '<path d="M' . (18 + $i * 54) . ' ' . round(70 + 40 * sin(M_PI * (18 + $i * 54) / 400)) . 'h38l-19 46z" opacity="' . ($i % 2 ? '.55' : '1') . '"/>', range(0, 6))) . '</g>',
        'dance' => '<g fill="none" stroke="var(--spot)" stroke-width="14" stroke-linecap="round" stroke-linejoin="round" transform="translate(268 30)"><circle cx="0" cy="26" r="20" fill="var(--spot)"/><path d="M4 62 -10 138M4 70-58 40M4 70 62 30M-10 138l64 42-10 76M-10 138l-58 34-40 62"/></g>',
        'comedy' => '<g transform="translate(300 70) rotate(18)"><rect x="-34" y="-46" width="68" height="104" rx="34" fill="var(--spot)"/><path d="M-34-4H34M-34 18H34M-34-26H34" stroke="var(--paper)" stroke-width="6"/><path d="M-10 66h20l8 190h-36z" fill="var(--spot)" opacity=".7"/></g>',
        'food' => '<g transform="translate(262 40) rotate(14)" fill="none" stroke="var(--spot)" stroke-width="7" stroke-linejoin="round"><path d="M-62 0h124c6 86-14 140-62 140S-68 86-62 0zM0 140v116M-46 260h92"/><path d="M-60 56c40-16 80 16 120 0 2 48-18 76-60 76s-62-28-60-76z" fill="var(--spot)"/></g>',
        'bus' => '<path d="M120 500 188 60h24l68 440z" fill="var(--ink)"/><path d="M200 78v26M200 128v34M200 196v44M200 284v58M200 396v80" stroke="var(--paper)" stroke-width="9"/><g transform="translate(200 172)"><path d="M-62-96h124a14 14 0 0 1 14 14V60H-76V-82a14 14 0 0 1 14-14z" fill="var(--spot)"/><path d="M-60-68H60V-6H-60z" fill="var(--paper)"/><path d="M-58 60v20M58 60v20" stroke="var(--ink)" stroke-width="16"/><circle cx="-48" cy="28" r="9" fill="var(--paper)"/><circle cx="48" cy="28" r="9" fill="var(--paper)"/></g>',
    ];
    return '<svg viewBox="0 0 400 500" preserveAspectRatio="xMidYMin slice" aria-hidden="true">' . $drawings[$kind] . '</svg>';
}
