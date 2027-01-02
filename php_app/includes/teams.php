<?php
/**
 * Malawian clubs and national sides, for sports events.
 * A team shows the logo the office uploaded. Until then it gets a badge drawn from two colours
 * and its initials, which is ours and not a copy of the club's crest.
 */

/** Which teams suit which kind of event. */
const UTHENGA_TEAM_SPORTS = ['Football Games' => 'football', 'Netball Games' => 'netball', 'Basketball Games' => 'basketball', 'Sports Matches' => ''];

/** Active teams by id, in league order. */
function uthenga_teams(): array
{
    static $teams = null;
    if ($teams === null) $teams = uthenga_table_exists('uthenga_teams') ? array_column(dbQuery('SELECT * FROM uthenga_teams WHERE is_active = 1 ORDER BY sort_order, name'), null, 'id') : [];
    return $teams;
}

/** A team by the name written in a fixture. */
function uthenga_team_named(string $name): ?array
{
    static $byName = null;
    $byName ??= array_change_key_case(array_column(uthenga_teams(), null, 'name'));
    return $byName[mb_strtolower(trim($name))] ?? null;
}

/** Shield for football, disc for netball, square for the rest. */
function ut_team_badge(array $team, string $class = ''): string
{
    $name = e((string) ($team['name'] ?? ''));
    if (!empty($team['logo_url'])) return '<img class="tb ' . e($class) . '" src="' . e(uthenga_shop_asset_url((string) $team['logo_url'])) . '" alt="' . $name . '">';
    $hex = static fn($c, string $or): string => preg_match('/^#[0-9a-f]{6}$/i', (string) $c) ? (string) $c : $or;
    [$a, $b] = [$hex($team['colour_a'] ?? '', '#1f2a44'), $hex($team['colour_b'] ?? '', '#ffffff')];
    $initials = (string) ($team['initials'] ?? '') ?: uthenga_team_initials((string) ($team['name'] ?? ''));
    $shape = ['football' => 'M8 10h84v44c0 24-18 36-42 48C26 90 8 78 8 54z', 'netball' => 'M50 5a45 45 0 1 1 0 90 45 45 0 0 1 0-90z'][$team['sport'] ?? ''] ?? 'M18 8h64a10 10 0 0 1 10 10v64a10 10 0 0 1-10 10H18A10 10 0 0 1 8 82V18A10 10 0 0 1 18 8z';
    if (strtolower($b) === '#ffffff') $b = '#dfe8f0'; // a white band has to show on a white page
    static $n = 0; $id = 'tb' . ++$n . substr(md5($a . $b . $shape), 0, 6); // each its own, or one in a hidden card empties the rest
    return '<svg class="tb ' . e($class) . '" viewBox="0 0 100 106" role="img" aria-label="' . $name . '"><clipPath id="' . $id . '"><path d="' . $shape . '"/></clipPath><g clip-path="url(#' . $id . ')"><path fill="' . $a . '" d="M0 0h100v106H0z"/><path fill="' . $b . '" d="M0 0h100v26H0z"/></g>'
        . '<path d="' . $shape . '" fill="none" stroke="#fff" stroke-width="5"/><path d="' . $shape . '" fill="none" stroke="#06283d" stroke-opacity=".28" stroke-width="1.5"/><text x="50" y="66" text-anchor="middle" font-family="Bricolage Grotesque, Figtree, sans-serif" font-weight="800" font-size="' . (mb_strlen($initials) > 2 ? 28 : 36) . '" fill="' . ut_readable($a) . '">' . e($initials) . '</text></svg>';
}

/** White or ink, whichever can be read on this colour. */
function ut_readable(string $hex): string
{
    [$r, $g, $b] = array_map('hexdec', str_split(substr($hex, 1), 2));
    return ($r * 299 + $g * 587 + $b * 114) / 1000 > 150 ? '#06283d' : '#ffffff';
}

function uthenga_team_initials(string $name): string
{
    $words = array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', $name)));
    return mb_strtoupper(count($words) > 1 ? implode('', array_map(static fn(string $w): string => mb_substr($w, 0, 1), array_slice($words, 0, 3))) : mb_substr($words[0] ?? '?', 0, 3));
}

/**
 * The two sides a vendor chose, checked. A side is one of our teams, or a visitor typed by name.
 * @return array{home:array,away:array}|null null when no match was set
 */
function uthenga_match_from_input(mixed $input, string $category, ?array $before = null): ?array
{
    if (!isset(UTHENGA_TEAM_SPORTS[$category]) || !is_array($input)) return null;
    $teams = uthenga_teams();
    $match = [];
    foreach (['home', 'away'] as $side) {
        $in = is_array($input[$side] ?? null) ? $input[$side] : [];
        $id = (string) ($in['id'] ?? '');
        $name = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($in['name'] ?? ''))));
        if (isset($teams[$id])) $match[$side] = ['id' => $id, 'name' => $teams[$id]['name']];
        elseif ($name !== '') $match[$side] = ['id' => '', 'name' => mb_substr($name, 0, 80)];
        else return null;
        // A logo is set by its own upload, never by an address in this request.
        $kept = $before[$side] ?? [];
        if (($kept['name'] ?? '') === $match[$side]['name'] && !empty($kept['logo'])) $match[$side]['logo'] = $kept['logo'];
    }
    return $match['home']['name'] === $match['away']['name'] ? null : $match;
}

/** The two sides ready to draw: our record of the team, plus any logo added for this event. */
function uthenga_match_teams(mixed $match, string $category = ''): ?array
{
    if (is_string($match)) $match = json_decode($match, true);
    if (empty($match['home']['name']) || empty($match['away']['name'])) return null;
    $teams = uthenga_teams();
    return array_map(static fn(array $side): array => array_filter(['logo_url' => $side['logo'] ?? '']) + ($teams[$side['id'] ?? ''] ?? ['id' => '', 'name' => $side['name'], 'sport' => UTHENGA_TEAM_SPORTS[$category] ?? 'football', 'logo_url' => '']), ['home' => $match['home'], 'away' => $match['away']]);
}

function ut_match(array $sides): string
{
    return '<div class="mt"><span>' . ut_team_badge($sides['home']) . '<b>' . e($sides['home']['name']) . '</b></span><i>v</i><span>' . ut_team_badge($sides['away']) . '<b>' . e($sides['away']['name']) . '</b></span></div>';
}
