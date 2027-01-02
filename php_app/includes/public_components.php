<?php
require_once __DIR__ . '/event_kinds.php';
require_once __DIR__ . '/whats_on.php';
require_once __DIR__ . '/tie/bootstrap.php';
require_once __DIR__ . '/payment_engine.php';
require_once __DIR__ . '/availability.php';
/** Shared building blocks for the public website. */

/** The marketplace finder: one ticket, one tab for each thing Uthenga sells. */
function ut_finder(string $active = 'bus', array $places = [], array $values = []): void
{
    $modes = ['bus' => 'Bus', 'taxi' => 'Taxi', 'events' => 'Events', 'stay' => 'Stay', 'tours' => 'Tours', 'shop' => 'Drinks', 'ask' => 'Uthenga AI'];
    $value = static fn(string $key): string => e((string) ($values[$key] ?? ''));
    ?>
    <div class="ut-finder" data-finder>
      <div class="ut-finder__tabs" role="tablist" aria-label="What are you looking for?">
        <?php foreach ($modes as $key => $label): ?>
          <button type="button" role="tab" id="finder-tab-<?= $key ?>" aria-controls="finder-<?= $key ?>" aria-selected="<?= $key === $active ? 'true' : 'false' ?>" tabindex="<?= $key === $active ? '0' : '-1' ?>"><?= e($label) ?></button>
        <?php endforeach; ?>
      </div>

      <form class="ut-ticket" role="tabpanel" id="finder-bus" aria-labelledby="finder-tab-bus" action="<?= BASE_URL ?>bus-tickets.php" <?= $active === 'bus' ? '' : 'hidden' ?>>
        <div class="ut-ticket__fields">
          <label class="ut-field"><span>From</span><input name="from" list="ut-places" autocomplete="off" placeholder="Lilongwe" value="<?= $value('from') ?>"></label>
          <label class="ut-field"><span>To</span><input name="to" list="ut-places" autocomplete="off" placeholder="Blantyre" value="<?= $value('to') ?>"></label>
          <label class="ut-field"><span>Date</span><input name="date" type="date" min="<?= date('Y-m-d') ?>" value="<?= $value('date') ?>"></label>
          <label class="ut-field ut-field--small"><span>Seats</span><select name="passengers"><?php for ($n = 1; $n <= 6; $n++): ?><option><?= $n ?></option><?php endfor; ?></select></label>
        </div>
        <button class="ut-ticket__stub" type="submit">Find a bus</button>
      </form>

      <form class="ut-ticket" role="tabpanel" id="finder-taxi" aria-labelledby="finder-tab-taxi" action="<?= BASE_URL ?>mbanda/index.php" <?= $active === 'taxi' ? '' : 'hidden' ?>>
        <div class="ut-ticket__fields">
          <label class="ut-field"><span>Pick me up in</span><input name="pickup" list="ut-places" autocomplete="off" placeholder="Area 25, Lilongwe"></label>
          <label class="ut-field"><span>Take me to</span><input name="destination" list="ut-places" autocomplete="off" placeholder="City Centre"></label>
        </div>
        <button class="ut-ticket__stub" type="submit">Find a ride</button>
      </form>

      <form class="ut-ticket" role="tabpanel" id="finder-events" aria-labelledby="finder-tab-events" action="<?= BASE_URL ?>events.php" <?= $active === 'events' ? '' : 'hidden' ?>>
        <div class="ut-ticket__fields">
          <label class="ut-field"><span>What do you feel like?</span><select name="group"><option value="">Anything</option><?php foreach (UTHENGA_EVENT_KINDS as $key => [$label, $kinds]): ?><optgroup label="<?= e($label) ?>"><option value="<?= e($key) ?>">All <?= e(mb_strtolower($label)) ?></option><?php foreach ($kinds as $k => [$name]): if ($k === 'more') continue; ?><option value="<?= e($key . '.' . $k) ?>"><?= e($name) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?></select></label>
          <label class="ut-field"><span>When?</span><select name="date_preset"><option value="">Any date</option><option value="today">Today</option><option value="this_week">This week</option><option value="this_month">This month</option></select></label>
          <label class="ut-field"><span>Artist, team or venue</span><input name="q" type="search" placeholder="Optional"></label>
        </div>
        <button class="ut-ticket__stub" type="submit">See events</button>
      </form>

      <form class="ut-ticket" role="tabpanel" id="finder-stay" aria-labelledby="finder-tab-stay" action="<?= BASE_URL ?>hotels.php" <?= $active === 'stay' ? '' : 'hidden' ?>>
        <div class="ut-ticket__fields">
          <label class="ut-field"><span>Where?</span><input name="q" list="ut-places" autocomplete="off" placeholder="Mangochi, Zomba, a lodge name"></label>
          <label class="ut-field"><span>What kind?</span><select name="kind"><option value="">Any kind</option><?php require_once __DIR__ . '/stay_kinds.php'; foreach (UTHENGA_STAY_KINDS as $k => [$label]): ?><option value="<?= $k ?>"><?= e($label) ?></option><?php endforeach; ?></select></label>
          <label class="ut-field"><span>Rated at least</span><select name="rating"><option value="">Any rating</option><option value="3">3 stars</option><option value="4">4 stars</option><option value="4.5">4.5 stars</option></select></label>
        </div>
        <button class="ut-ticket__stub" type="submit">Find a room</button>
      </form>

      <form class="ut-ticket" role="tabpanel" id="finder-tours" aria-labelledby="finder-tab-tours" action="<?= BASE_URL ?>tours.php" <?= $active === 'tours' ? '' : 'hidden' ?>>
        <div class="ut-ticket__fields">
          <label class="ut-field"><span>Where, or what would you like to do?</span><input name="q" autocomplete="off" placeholder="Nyika, a boat trip, hippos"></label>
          <label class="ut-field"><span>Up to</span><select name="budget"><option value="">Any price</option><?php foreach ([50000, 100000, 150000, 250000] as $b): ?><option value="<?= $b ?>"><?= formatMWK($b) ?></option><?php endforeach; ?></select></label>
        </div>
        <button class="ut-ticket__stub" type="submit">Find a tour</button>
      </form>

      <form class="ut-ticket" role="tabpanel" id="finder-shop" aria-labelledby="finder-tab-shop" action="<?= BASE_URL ?>shop.php" <?= $active === 'shop' ? '' : 'hidden' ?>>
        <div class="ut-ticket__fields">
          <label class="ut-field"><span>What are you drinking?</span><input name="q" type="search" placeholder="Water, Coca-Cola, Kuche Kuche"></label>
        </div>
        <button class="ut-ticket__stub" type="submit">See drinks</button>
      </form>

      <form class="ut-ticket" role="tabpanel" id="finder-ask" aria-labelledby="finder-tab-ask" action="<?= BASE_URL ?>ai/chat.php" <?= $active === 'ask' ? '' : 'hidden' ?>>
        <div class="ut-ticket__fields">
          <label class="ut-field"><span>Tell Uthenga AI what you need</span><input name="q" required placeholder="Three days in Mangochi for two people, under MK 300,000"></label>
        </div>
        <button class="ut-ticket__stub" type="submit">Uthenga AI</button>
      </form>

      <datalist id="ut-places"><?php foreach ($places as $place): ?><option value="<?= e($place) ?>"></option><?php endforeach; ?></datalist>
    </div>
    <?php
}

/** Real departures that still have seats, soonest first. */
function ut_next_departures(int $limit): array
{
    require_once __DIR__ . '/tie/bootstrap.php';
    if (!UthengaTieFeatureFlags::enabled('bus_operations') || !uthenga_table_exists('tie_bus_departures')) return [];
    $found = [];
    try {
        foreach ((new UthengaTieKernel())->busOperations->searchDepartures([])['departures'] as $departure) {
            $seats = array_sum(array_column($departure['seat_classes'], 'remaining_seats'));
            if ($seats > 0) $found[] = $departure + ['seats' => $seats, 'fare' => min(array_column($departure['seat_classes'], 'price'))];
            if (count($found) === $limit) break;
        }
    } catch (Throwable $error) {
        error_log('[Uthenga] Departures unavailable: ' . $error->getMessage());
    }
    return $found;
}

function ut_departure_board(array $departures): void
{
    ?>
    <table>
      <thead><tr><th scope="col">Leaves</th><th scope="col">To</th><th scope="col">From</th><th scope="col">Company</th><th scope="col">Seats</th><th scope="col">Fare</th></tr></thead>
      <tbody>
      <?php foreach ($departures as $d): $at = (new DateTimeImmutable($d['departure_at']))->setTimezone(new DateTimeZone('Africa/Blantyre')); ?>
        <tr>
          <td><b><?= $at->format('H:i') ?></b> <?= $at->format('D j M') ?></td>
          <td><a href="<?= BASE_URL ?>bus-tickets.php?from=<?= rawurlencode($d['origin']) ?>&amp;to=<?= rawurlencode($d['destination']) ?>&amp;date=<?= $at->format('Y-m-d') ?>"><?= e($d['destination']) ?></a></td>
          <td><?= e($d['origin']) ?></td><td><?= e($d['operator']) ?></td><td><?= ut_left((int) $d['seats'], 'seat', 'bus.' . $d['departure_id'] . ':total') ?></td><td><?= e(formatMWK((float) $d['fare'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php
}

/**
 * A page that lists places or tours: search on the ticket, then the results.
 * @param array{title:string,items:array,empty:string,action:string,unit:string,extra?:callable} $page
 */
function ut_directory(array $page): void
{
    $search = trim((string) ($_GET['q'] ?? ''));
    $where = trim((string) ($_GET['location'] ?? ''));
    $budget = max(0, (int) ($_GET['budget'] ?? 0));
    $sort = (string) ($_GET['sort'] ?? '');
    $kind = (string) ($page['kind'] ?? '');
    $stars = max(0, min(5, (float) ($_GET['rating'] ?? 0)));
    $locations = uthenga_towns_in($page['items']);
    $items = array_values(array_filter($page['items'], static function (array $i) use ($search, $where, $budget, $stars): bool {
        if ($stars > 0 && (float) $i['rating'] < $stars) return false;
        if ($search !== '' && stripos($i['title'] . ' ' . $i['description'] . ' ' . $i['location'], $search) === false) return false;
        if ($where !== '' && stripos((string) $i['location'], $where) === false) return false;
        return $budget === 0 || (uthenga_from_price($i) > 0 && uthenga_from_price($i) <= $budget);
    }));
    // How many of each kind fit the search, then only the kind that was chosen.
    $everything = count($items);
    $counts = isset($page['kinds']) ? array_count_values(array_merge([], ...array_map(static fn(array $i): array => $page['kinds_of'][$i['id']] ?? [], $items))) : [];
    if ($kind !== '') $items = array_values(array_filter($items, static fn(array $i): bool => in_array($kind, $page['kinds_of'][$i['id']] ?? [], true)));
    $keep = array_filter(['q' => $search, 'location' => $where, 'budget' => $budget ?: '', 'sort' => $sort, 'rating' => $stars ?: ''], static fn($v): bool => (string) $v !== '');
    $to = static fn(array $more = []): string => BASE_URL . $page['action'] . (($q = http_build_query($keep + $more)) !== '' ? '?' . $q : '');
    $self = BASE_URL . $page['action'] . ($kind !== '' ? '?kind=' . rawurlencode($kind) : '');
    if ($sort === 'price') usort($items, static fn(array $a, array $b): int => uthenga_from_price($a) <=> uthenga_from_price($b));
    if ($sort === 'rating') usort($items, static fn(array $a, array $b): int => (float) $b['rating'] <=> (float) $a['rating']);
    $open = count(uthenga_open_first($items, true)); $items = uthenga_open_first($items);
    ?>
    <section class="ut-lead"><div class="ut-wrap">
      <h1><?= e($page['title']) ?></h1>
      <form class="ut-ticket ev-find" method="get" action="<?= BASE_URL . e($page['action']) ?>" data-filter>
        <?php if ($kind !== ''): ?><input type="hidden" name="kind" value="<?= e($kind) ?>"><?php endif; ?>
        <div class="ut-ticket__fields">
          <label class="ut-field"><span>Name or place</span><input type="search" name="q" value="<?= e($search) ?>" placeholder="Anything"></label>
          <label class="ut-field"><span>Where</span><select name="location"><option value="">Anywhere</option><?php foreach ($locations as $l): ?><option <?= $l === $where ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
          <label class="ut-field"><span>Up to</span><select name="budget"><option value="0">Any price</option><?php foreach ($page['budgets'] ?? [50000, 100000, 150000, 250000] as $b): ?><option value="<?= $b ?>" <?= $budget === $b ? 'selected' : '' ?>><?= formatMWK($b) ?></option><?php endforeach; ?></select></label>
          <label class="ut-field"><span>Order by</span><select name="sort"><option value="">Picks</option><option value="price" <?= $sort === 'price' ? 'selected' : '' ?>>Lowest price</option><option value="rating" <?= $sort === 'rating' ? 'selected' : '' ?>>Best rated</option></select></label>
        </div><button class="ut-ticket__stub">Search</button>
      </form>
    </div></section>
    <?php if (isset($page['kinds'])): ?><div class="ev-kinds"><nav class="ut-wrap" aria-label="Kinds of place">
      <a href="<?= e($to()) ?>"<?= $kind === '' ? ' aria-current="page"' : '' ?>>Everywhere <small><?= $everything ?></small></a>
      <?php foreach ($page['kinds'] as $key => $label): ?><a href="<?= e($to(['kind' => $key])) ?>"<?= $kind === $key ? ' aria-current="page"' : '' ?><?= empty($counts[$key]) ? ' class="is-none"' : '' ?>><?= e($label) ?> <small><?= $counts[$key] ?? 0 ?></small></a><?php endforeach; ?>
    </nav></div><?php endif; ?>
    <div class="ut-wrap ut-dir">
      <p class="ut-count" role="status"><?= $items && $open === count($items) ? $open . ' to book' : ($open ? $open . ' to book now, and ' . (count($items) - $open) . ' not on sale yet' : ($items ? 'None of these can be booked yet' : ($keep ? 'Nothing found' : 'None here yet'))) ?><?php if ($search . $where !== '' || $budget || $stars): ?>. <a href="<?= e($self) ?>">Clear filters</a><?php endif; ?></p>
      <?php if (!$items): ?><p class="ut-empty"><?php if ($kind !== '' && !$keep): ?>Nothing of this kind is listed yet. <a href="<?= BASE_URL . e($page['action']) ?>">See everywhere to stay</a>. Is one yours? <a href="<?= BASE_URL ?>vendor/register.php">List it on Uthenga</a>.<?php else: ?><?= e($page['empty']) ?> <a href="<?= e($self) ?>">Clear the search</a><?php endif; ?></p><?php endif; ?>
      <ul><?php foreach ($items as $i): $rated = (float) $i['rating'] > 0; ?>
        <li><a href="<?= BASE_URL . e($i['detail_url']) ?>"><img src="<?= e($i['image']) ?>" alt="" loading="lazy">
          <span class="ut-dir__name"><strong><?= e($i['title']) ?></strong><?php if ($rated): ?><span><svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="m12 2 3 6.500 7 .8-5.200 4.800 1.400 7L12 17.600 5.800 21.100l1.400-7L2 9.300l7-.8z"/></svg> <?= number_format((float) $i['rating'], 1) ?><span class="sr-only"> out of 5</span></span><?php endif; ?></span>
          <span><?= e($i['location']) ?></span>
          <?php if (isset($page['extra']) && ($line = ($page['extra'])($i)) !== ''): ?><span><?= e($line) ?></span><?php endif; ?>
          <span class="ut-dir__price"><?php $price = uthenga_from_price($i); ?><?= $price > 0 ? '<b>' . formatMWK($price) . '</b> ' . e($page['unit']) : 'Ask for a price' ?></span>
          <?php $live = uthenga_places_left($i); echo $live['items'] ? ut_left($live['total'], $live['unit'], $i['id'] . ':total', $live['when']) : '<small class="ut-shut">' . uthenga_shut_words((string) $i['listing_type']) . '</small>'; ?></a></li><?php endforeach; ?></ul>
    </div>
    <?php
}

/**
 * National Geographic's Best of the World 2027: 25 places, two of them in Africa. Checked on nationalgeographic.com, published 20 October 2026.
 * The sun has one ray for each place. It goes when 2027 is over.
 */
function ut_best_2027(): void
{
    if (uthenga_malawi('Y') > '2027') return;
    $rays = '';
    for ($i = 0; $i < 25; $i++) {
        $turn = -84 + 7 * $i;
        $ours = $i === 17 ? ' class="is-malawi"' : ($i === 7 ? ' class="is-egypt"' : '');
        $rays .= '<path' . $ours . ' transform="rotate(' . $turn . ' 300 330)" d="M' . ($ours ? '294.5 176L298 52h4l3.5 124z' : '296 176L298.6 98h2.8L304 176z') . '"/>';
    }
    ?>
<section class="ut-best" aria-labelledby="best-title"><div class="ut-wrap">
  <div>
    <h2 id="best-title">Malawi is one of 25 places to see in 2027</h2>
    <p>National Geographic chose 25 places for its Best of the World 2027 list. Only two are in Africa: Malawi, and Luxor in Egypt. It calls Malawi “Africa’s best-kept secret”.</p>
    <p>You may know us as the Warm Heart of Africa. Until independence in 1964 the country was called Nyasaland.</p>
    <p class="ut-best__go">See the places it names: <?php foreach (['liwonde-national-park' => 'Liwonde', 'majete-wildlife-reserve' => 'Majete', 'lake-malawi-national-park' => 'Lake Malawi', 'mount-mulanje' => 'Mount Mulanje'] as $id => $name): ?><a href="<?= BASE_URL ?>place.php?p=<?= $id ?>"><?= $name ?></a> <?php endforeach; ?></p>
    <p class="ut-best__from"><a href="https://www.nationalgeographic.com/travel/article/best-of-the-world-2027" target="_blank" rel="noopener">Read the list on National Geographic</a></p>
  </div>
  <svg viewBox="62 36 476 294" role="img" aria-label="A rising sun with 25 rays, one for each place. Two are lit: Malawi, and Luxor in Egypt."><g><?= $rays ?></g><path class="ut-best__sun" d="M165 330a135 135 0 0 1 270 0z"/><text class="is-egypt" x="118" y="64" text-anchor="middle">Luxor, Egypt</text><text x="470" y="64" text-anchor="middle">Malawi</text></svg>
</div></section>
    <?php
}
