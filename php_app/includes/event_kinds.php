<?php
/**
 * What kind of event something is: the kind, the narrower kind inside it, and for sport the league or cup.
 * Every list of events asks here, so a filter shows the same things everywhere.
 */
require_once __DIR__ . '/teams.php';

/** kind => name, and the narrower kinds: key => [name, words that mark it]. The first without words takes what is left. */
const UTHENGA_EVENT_KINDS = [
    'sports' => ['Sports', ['football' => ['Football', 'football|soccer|flames|scorchers'], 'netball' => ['Netball', 'netball'], 'basketball' => ['Basketball', 'basketball'], 'volleyball' => ['Volleyball', 'volleyball'], 'boxing' => ['Boxing', 'boxing|boxer|title fight'], 'running' => ['Running and cycling', 'runs?|running|race|races|marathon|trail|relay|cycling|bike'], 'more' => ['Other sport', '']]],
    'festivals' => ['Festivals', ['music' => ['Music festivals', 'music|sessions?|lake of stars'], 'food' => ['Food festivals', 'food|wine|beer|braai|gin'], 'dance' => ['Dance festivals', 'dance|drums|ingoma|gule'], 'gospel' => ['Gospel festivals', 'gospel|praise|worship|choirs?|kwaya'], 'culture' => ['Cultural festivals', 'cultur\w*|heritage|umthetho|umhlangano|kulamba|mulhako|gonapamuhanya'], 'more' => ['Other festivals', '']]],
    'music' => ['Music shows', ['festivals' => ['Music festivals', 'festivals?|fest|lake of stars'], 'hiphop' => ['Hip hop', 'hip ?hop|rap|cypher'], 'reggae' => ['Reggae and dancehall', 'reggae|dancehall|ragga'], 'parties' => ['Parties', 'party|bash|pool|new year|christmas|day out'], 'awards' => ['Awards and fashion', 'awards?|fashion|gala|miss|pageant'], 'concerts' => ['Live shows', '']]],
    'gospel' => ['Gospel', ['concerts' => ['Gospel concerts', ''], 'choirs' => ['Choirs', 'choirs?|kwaya|a ?cappella'], 'worship' => ['Praise and worship', 'worship|praise|prayers?|crossover|night of|revival'], 'church' => ['Church gatherings', 'gatherings?|conference|crusade|convention|camp']]],
    'food' => ['Food and drink', ['fest' => ['Food festivals', 'fest|festivals?'], 'drinks' => ['Wine and beer', 'wine|beer|gin|cocktails?|whisky'], 'food' => ['Food days', '']]],
    'dance' => ['Dance', ['fest' => ['Dance festivals', 'fest|festivals?'], 'tradition' => ['Traditional dance', 'traditional|gule|ingoma|drums|vimbuza|malipenga|beni|tchopa|cultur\w*'], 'shows' => ['Dance shows', '']]],
    'comedy' => ['Comedy and arts', ['comedy' => ['Comedy', 'comedy|comedian|laugh\w*|seka'], 'film' => ['Film', 'film|films|movie|cinema'], 'arts' => ['Theatre and arts', '']]],
    'conference' => ['Conferences', ['expos' => ['Expos and trade fairs', 'expos?|exhibitions?|trade fairs?|fairs?'], 'workshops' => ['Workshops', 'workshops?|training|masterclass'], 'conferences' => ['Conferences', '']]],
    'outdoors' => ['Outdoors', ['hikes' => ['Hikes and walks', 'hik\w*|walk|climb'], 'family' => ['Family days', 'family|kids|children|fun day'], 'nature' => ['Nature and lake', '']]],
];
/** Leagues and cups played in Malawi in the 2026/27 season. key => [name, sport, other ways it is written] */
const UTHENGA_COMPETITIONS = [
    'fdh' => ['FDH Bank Premiership', 'football', 'fdh (?:bank )?premiership|super league'],
    'airtel' => ['Airtel Top 8', 'football', 'airtel top ?(?:8|eight)|top ?8 cup'],
    'facup' => ['Presidential FA Cup', 'football', 'fa cup'],
    'ndl' => ['National Division League', 'football', 'national division|\bndl\b'],
    'women' => ["Women's Premiership", 'football', 'women.?s premiership'],
    'netball' => ['FDH Premier Netball League', 'netball', 'premier netball|netball (?:premier )?league'],
    'international' => ['National teams', '', 'international|friendly|flames|scorchers|malawi queens|afcon|cosafa|qualifiers?'],
];

/** The sport of a listed thing's kind or a category. */
function uthenga_event_is(string $category, string $title, string $about): array
{
    $c = mb_strtolower($category);
    $has = static fn(string $words): bool => preg_match('/\b(?:' . $words . ')\b/iu', $title) === 1;
    $kinds = [];
    if (preg_match('/football|netball|basketball|volleyball|boxing|sport|\braces?\b|\bruns?\b/', $c)) $kinds[] = 'sports';
    if (preg_match('/gospel|religious/', $c)) $kinds[] = 'gospel';
    if (preg_match('/music|entertainment|concert(?! hall)/', $c) && !$kinds) $kinds[] = 'music';
    if (str_contains($c, 'festival') || $has('festivals?|fest')) $kinds[] = 'festivals';
    if (str_contains($c, 'food') || (in_array('festivals', $kinds, true) && $has('food|wine|beer'))) $kinds[] = 'food';
    if (str_contains($c, 'dance') || (preg_match('/cultur/', $c) && preg_match('/\b(?:dances?|dancing|drums|gule wamkulu|ingoma|vimbuza)\b/iu', $title . ' ' . $about)) || (!in_array('sports', $kinds, true) && $has('dances?|gule wamkulu|ingoma'))) $kinds[] = 'dance';
    if (preg_match('/comedy|theatre|arts|film/', $c)) $kinds[] = 'comedy';
    if (preg_match('/conference|expo|workshop/', $c) && !in_array('gospel', $kinds, true)) $kinds[] = 'conference';
    if (preg_match('/touris|outdoor|family/', $c)) $kinds[] = 'outdoors';
    return array_values(array_unique($kinds ?: ['music']));
}

/**
 * An event with its kinds worked out.
 * Adds: groups (kinds), subs (kind => narrower kind), sport, league and, for a match, sides.
 */
function uthenga_event_sorted(array $event): array
{
    $meta = json_decode((string) ($event['meta'] ?? ''), true) ?: [];
    $w = $event['elsewhere'] ?? null;
    $title = (string) $event['title'];
    $about = (string) ($event['description'] ?? '');
    $category = trim((string) ($event['category'] ?? $meta['category'] ?? ''));
    $groups = uthenga_event_is($category, $title, $about);
    $subs = [];
    foreach ($groups as $kind) {
        $rest = '';
        foreach (UTHENGA_EVENT_KINDS[$kind][1] as $key => [, $words]) {
            if ($words === '') { $rest = $key; continue; }
            // The name of the event says most; its category decides when the name does not.
            if (preg_match('/\b(?:' . $words . ')\b/iu', $kind === 'sports' ? $category . ' ' . $title : $title)) { $subs[$kind] = $key; break; }
        }
        if (!isset($subs[$kind]) && $kind !== 'sports') foreach (UTHENGA_EVENT_KINDS[$kind][1] as $key => [, $words]) if ($words !== '' && preg_match('/\b(?:' . $words . ')\b/iu', $category)) { $subs[$kind] = $key; break; }
        if (!isset($subs[$kind]) && $rest !== '') $subs[$kind] = $rest;
    }
    $sides = null;
    if ($w && (string) ($w['versus'] ?? '') !== '') $sides = ['home' => uthenga_side((string) $w['title'], (string) $w['kind']), 'away' => uthenga_side((string) $w['versus'], (string) $w['kind'])];
    elseif (!empty($meta['teams']) && ($mine = uthenga_match_teams($meta['teams'], $category))) $sides = array_map(static fn(array $s): array => $s + uthenga_side((string) $s['name'], (string) ($s['sport'] ?? '')), $mine);
    if ($sides && ($subs['sports'] ?? 'more') === 'more' && isset(UTHENGA_EVENT_KINDS['sports'][1][$sides['home']['sport'] ?? ''])) $subs['sports'] = $sides['home']['sport'];
    $league = '';
    if (in_array('sports', $groups, true)) {
        $league = (string) ($w['competition'] ?? $meta['competition'] ?? '');
        if (!isset(UTHENGA_COMPETITIONS[$league])) {
            $league = '';
            foreach (UTHENGA_COMPETITIONS as $key => [, $sport, $words]) if (($sport === '' || $sport === ($subs['sports'] ?? '')) && preg_match('/' . $words . '/iu', $title)) { $league = $key; break; }
        }
    }
    return array_merge($event, ['category' => $category, 'groups' => $groups, 'subs' => $subs, 'sides' => $sides, 'league' => $league]);
}

/** A side of a match: our record of the team, or a plain one for a team we do not know. */
function uthenga_side(string $name, string $sport): array
{
    $colours = ['#0a3d91', '#0b7a3b', '#c4161c', '#5b2a86', '#0f6e84', '#1f2a44', '#b3540e'];
    return uthenga_team_named($name) ?? ['id' => '', 'name' => $name, 'sport' => $sport ?: 'football', 'logo_url' => '', 'colour_a' => $colours[crc32(mb_strtolower($name)) % count($colours)], 'colour_b' => '#ffffff'];
}

/** The two teams on their own colours. */
function ut_match_art(array $sides, bool $tall = false): string
{
    $colour = static fn(array $t): string => preg_match('/^#[0-9a-f]{6}$/i', (string) ($t['colour_a'] ?? '')) ? (string) $t['colour_a'] : '#1f2a44';
    return '<span class="ma' . ($tall ? ' ma--tall' : '') . '" style="--a:' . $colour($sides['home']) . ';--b:' . $colour($sides['away']) . '" aria-hidden="true"><span>' . ut_team_badge($sides['home']) . '</span><i>v</i><span>' . ut_team_badge($sides['away']) . '</span></span>';
}

/** What it costs and what is left, or nothing when nobody has said. */
function ut_event_cost(array $event): string
{
    if (isset($event['elsewhere'])) return $event['price_amount'] === null ? '' : '<b>' . e($event['price_label']) . '</b>';
    $html = '<b>' . e($event['price_label']) . '</b>';
    if ((string) $event['date'] >= uthenga_malawi('Y-m-d') && ($live = uthenga_places_left($event))['items']) $html .= ut_left($live['total'], $live['unit'], $event['id'] . ':total', $live['when']);
    return $html;
}

function uthenga_event_time(array $event): string
{
    $time = (string) ($event['time'] ?? (json_decode((string) ($event['meta'] ?? ''), true)['time'] ?? ''));
    $at = preg_match('/^\s*\d{1,2}[:.]\d{2}\s*(?:[ap]\.?m\.?)?/i', $time, $m) ? strtotime(str_replace('.', ':', trim($m[0]))) : false;
    return $at ? date('H:i', $at) : '';
}

/** One event as a poster with its facts under it. A match is drawn from its two teams. */
function ut_event_card(array $event, bool $past = false): void
{
    $day = strtotime((string) $event['date']); $w = $event['elsewhere'] ?? null; $time = uthenga_event_time($event);
    $picture = $w ? (!empty($w['image_url']) ? uthenga_shop_asset_url((string) $w['image_url']) : '') : (string) $event['image'];
    ?>
    <li class="ev" data-groups="<?= e(implode(' ', $event['groups'])) ?>"<?= !empty($event['extra']) ? ' data-extra' : '' ?>><a href="<?= e($event['detail_url']) ?>">
      <span class="ev__pic"><?= !empty($event['sides']) && $picture === '' ? ut_match_art($event['sides'], true) : ($picture !== '' ? '<img src="' . e($picture) . '" alt="" loading="lazy">' : ut_poster($w)) ?><?php if ($picture !== '' || !empty($event['sides'])): ?><time datetime="<?= e($event['date']) ?>"><b><?= date('j', $day) ?></b><?= date('M', $day) ?></time><?php endif; ?></span>
      <strong><?= e($event['title']) ?></strong>
      <span class="ev__at"><?= !empty($event['until']) ? uthenga_days_say($event['date'], $event['until']) : date($picture !== '' || !empty($event['sides']) ? 'l' : 'l j F', $day) ?><?= $time !== '' ? ', ' . e($time) : '' ?></span>
      <span class="ev__at"><?= e($event['location']) ?></span>
      <?php if (!$past && ($cost = ut_event_cost($event)) !== ''): ?><span class="ev__cost"><?= $cost ?></span><?php endif; ?>
    </a></li>
    <?php
}

/** One match in a fixture list. */
function ut_match_card(array $event, bool $league = true): void
{
    $time = uthenga_event_time($event); $cost = ut_event_cost($event);
    ?>
    <li class="mc"><a href="<?= e($event['detail_url']) ?>">
      <?= ut_match_art($event['sides']) ?>
      <span class="mc__teams"><strong><?= e($event['sides']['home']['name']) ?></strong><span class="sr-only"> against </span><strong><?= e($event['sides']['away']['name']) ?></strong></span>
      <span class="mc__at"><?php if ($time !== '' && $event['date'] === uthenga_malawi('Y-m-d') && $time <= uthenga_malawi('H:i')): ?><b class="mc__now">On now</b> since <?= e($time) ?>, <?php else: ?><?= $time !== '' ? '<b>' . e($time) . '</b> ' : '' ?><?php endif; ?><?= e($event['location']) ?></span>
      <?php if ($league && $event['league'] !== ''): ?><span class="mc__at"><?= e(UTHENGA_COMPETITIONS[$event['league']][0]) ?></span><?php endif; ?>
      <?php if ($cost !== ''): ?><span class="ev__cost"><?= $cost ?></span><?php endif; ?>
    </a></li>
    <?php
}

/** Matches under the day they are played. */
function ut_fixtures(array $matches, bool $league = true, string $level = 'h3'): void
{
    $days = [];
    foreach ($matches as $m) $days[$m['date']][] = $m;
    $near = [uthenga_malawi('Y-m-d') => 'Today, ', uthenga_malawi('Y-m-d', '+1 day') => 'Tomorrow, '];
    foreach ($days as $day => $list) {
        echo "<{$level} class=\"mc-day\">" . ($near[$day] ?? '') . date('l j F', strtotime($day)) . "</{$level}><ul class=\"mc-list\">";
        foreach ($list as $m) ut_match_card($m, $league);
        echo '</ul>';
    }
}
