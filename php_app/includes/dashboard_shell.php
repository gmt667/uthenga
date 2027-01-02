<?php
/**
 * The two signed-in workspaces.
 *
 * Customers stay on the public website: same header, plus one row of tabs.
 * Vendors get a separate console with a side menu and tables. The two are kept
 * different on purpose; each one is laid out for what that person came to do.
 */
require_once __DIR__ . '/restoration_helpers.php';
require_once __DIR__ . '/functions.php';

function dashboard_icon_svg(string $icon): string
{
    $paths = [
        'home' => 'M4 11 12 4l8 7v9h-5v-6H9v6H4z', 'calendar' => 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4',
        'ticket' => 'M3 7h18v4a2 2 0 0 0 0 4v3H3v-3a2 2 0 0 0 0-4zM14 7v11', 'wallet' => 'M3 6h15v3h3v10H3zM15 14h3',
        'heart' => 'M12 20 4 12a5 5 0 0 1 8-6 5 5 0 0 1 8 6z', 'settings' => 'M4 7h10M18 7h2M4 17h2M10 17h10M14 4v6M6 14v6',
        'list' => 'M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01', 'chart' => 'M4 20h16M7 16v-5M12 16V6M17 16v-8',
        'users' => 'M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM2.5 20a6.5 6.5 0 0 1 13 0M16 5a3 3 0 0 1 0 6M18 14a6 6 0 0 1 3.5 6',
        'vehicle' => 'M4 16V6h16v10zM4 11h16M7 16v3M17 16v3M7.5 13.5h.01M16.5 13.5h.01', 'store' => 'M4 10v10h16V10M3 10l2-6h14l2 6zM10 20v-6h4v6',
        'shield' => 'M12 3 5 6v5c0 5 3 8 7 10 4-2 7-5 7-10V6z', 'user' => 'M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21a8 8 0 0 1 16 0', 'star' => 'm12 4 2.5 5 5.5.8-4 3.900 1 5.500-5-2.700-5 2.700 1-5.500-4-3.900 5.500-.8z',
        'grid' => 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z',
        'image' => 'M4 4h16v16H4zM4 16l5-5 4 4 3-3 4 4M15 8.5h.01',
        'qr' => 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h2v2h-2zM18 18h2v2h-2zM18 14h2M14 18v2',
        'bed' => 'M3 18V6M3 14h18v4M21 14v-1a3 3 0 0 0-3-3h-7v4M7 11h.01', 'map' => 'M9 5 3 7v12l6-2 6 2 6-2V5l-6 2zM9 5v12M15 7v12',
    ];
    return '<svg class="dash-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . ($paths[$icon] ?? $paths['home']) . '"/></svg>';
}

/** Which services this vendor runs, from their account, profiles and listings. */
function dashboard_vendor_services(string $vendorId, string $role): array
{
    $all = [
        'event' => ['Events and tickets', 'calendar', 'vendor/events.php?go=new'],
        'accommodation' => ['Rooms and stays', 'bed', 'vendor/stays.php'],
        'tour' => ['Tours', 'map', 'vendor/tours.php?go=new'],
        'bus' => ['Buses', 'vehicle', 'vendor/trips.php?go=fleet'],
        'transport' => ['Taxi trips', 'vehicle', 'vendor/taxi.php'],
    ];
    $active = match ($role) {
        ROLE_EVENT_ORG => ['event'], ROLE_HOTEL_MGR => ['accommodation'], ROLE_TOUR_OP => ['tour'], ROLE_TRANSPORT => ['bus', 'transport'], default => [],
    };
    // Someone who signed up by themselves told us their trade on the form.
    if (!$active) $active = match (true) {
        !($trade = strtolower((string) (dbQueryOne('SELECT category FROM vendor_profiles WHERE vendor_id = ?', [$vendorId])['category'] ?? ''))) => [],
        str_contains($trade, 'taxi') => ['transport'],
        (bool) preg_match('/hotel|lodge|accom|guest|hostel/', $trade) => ['accommodation'],
        str_contains($trade, 'tour') => ['tour'],
        (bool) preg_match('/transport|bus|coach/', $trade) => ['bus', 'transport'],
        str_contains($trade, 'event') => ['event'],
        default => [],
    };
    foreach (dbQuery('SELECT DISTINCT listing_type FROM listings WHERE vendor_id = ?', [$vendorId]) as $row) $active[] = $row['listing_type'] === 'transport' ? 'bus' : $row['listing_type'];
    if (uthenga_table_exists('tie_vendor_service_profiles')) {
        foreach (dbQuery('SELECT DISTINCT profile_type FROM tie_vendor_service_profiles WHERE vendor_id = ?', [$vendorId]) as $row) $active[] = $row['profile_type'];
    }
    if (uthenga_table_exists('tie_bus_fleet_vehicles') && dbQueryOne('SELECT id FROM tie_bus_fleet_vehicles WHERE vendor_id = ? LIMIT 1', [$vendorId])) $active[] = 'bus';
    if (dbQueryOne('SELECT id FROM ride_sharing_trips WHERE driver_id = ? LIMIT 1', [$vendorId])) $active[] = 'transport';
    $mine = array_intersect_key($all, array_flip($active));
    return ['mine' => $mine, 'other' => array_diff_key($all, $mine)];
}

/** The kind of business this console is laid out for. Owners of several can switch. */
function dashboard_vendor_kind(string $vendorId, string $role): string
{
    $kinds = array_values(array_unique(array_map(static fn(string $k): string => $k === 'bus' ? 'transport' : $k, array_keys(dashboard_vendor_services($vendorId, $role)['mine'])))) ?: ['other'];
    $asked = (string) ($_GET['as'] ?? $_SESSION['vendor_kind'] ?? '');
    $home = [ROLE_EVENT_ORG => 'event', ROLE_HOTEL_MGR => 'accommodation', ROLE_TOUR_OP => 'tour', ROLE_TRANSPORT => 'transport'][$role] ?? $kinds[0];
    return $_SESSION['vendor_kind'] = in_array($asked, $kinds, true) ? $asked : $home;
}

/** The same places in the words each trade uses: home, its icon, listings, checking in, bookings, customers. */
function dashboard_vendor_words(string $kind): array
{
    return [
        'event' => ['Your events', 'calendar', 'Tickets', 'Scan at the gate', 'Orders', 'Ticket buyers'],
        'transport' => ['Today', 'vehicle', 'Routes and fares', 'Scan a ticket', 'Bookings', 'Passengers'],
        'accommodation' => ['Today', 'bed', 'Rooms and prices', 'Scan a ticket', 'Bookings', 'Guests'],
        'tour' => ['Your days', 'calendar', 'Tours and prices', 'Check people in', 'Bookings', 'Travellers'],
    ][$kind] ?? ['Home', 'grid', 'What you sell', 'Check people in', 'Bookings', 'Customers'];
}

function dashboard_customer_tabs(): array
{
    // Someone an organiser put on their team also gets the way to the gate.
    $works = uthenga_table_exists('tie_staff') && dbCount("SELECT COUNT(*) FROM tie_staff WHERE user_id = ? AND status = 'active'", [(string) ($_SESSION['user_id'] ?? '')]) > 0;
    return ['dashboard.php' => 'My tickets', 'dashboard.php?tab=payments' => 'Payments', 'shop-orders.php' => 'Cart and orders'] + ($works ? ['gate-duty.php' => 'Gate duty'] : []) + ['profile.php' => 'Account'];
}

/** @param array{title?:string,active?:string,actions?:string} $options */
function renderDashboardChromeStart(array $options = []): void
{
    $role = (string) ($_SESSION['user_role'] ?? '');
    $title = (string) ($options['title'] ?? 'Dashboard');
    $active = (string) ($options['active'] ?? '');
    if (!in_array($role, VENDOR_ROLES, true)) {
        global $pdo;
        $pageTitle = $title;
        $activeNav = 'dashboard';
        $pageStyles = ['assets/css/workspace.css'];
        $pageScripts = array_merge((array) ($options['scripts'] ?? []), ['assets/js/workspace.js']);
        require __DIR__ . '/header.php';
        echo '<nav class="cx-tabs" aria-label="Your account"><div class="ut-wrap">';
        foreach (dashboard_customer_tabs() as $href => $label) {
            echo '<a href="' . BASE_URL . e($href) . '"' . ($active === $href ? ' aria-current="page"' : '') . '>' . e($label) . '</a>';
        }
        echo '</div></nav>';
        return;
    }

    $vendorId = (string) ($_SESSION['user_id'] ?? '');
    $services = dashboard_vendor_services($vendorId, $role);
    $theme = uthenga_theme_preference();
    $kind = dashboard_vendor_kind($vendorId, $role);
    $words = dashboard_vendor_words($kind);
    $links = [
        'vendor/portal.php' => [$words[0], $words[1]], 'vendor/scan-tickets.php' => [$words[3], 'shield'], 'vendor/tickets.php' => [$words[2], 'ticket'],
        'vendor/portal.php?tab=bookings' => [$words[4], 'list'], 'vendor/portal.php?tab=customers' => [$words[5], 'users'],
        'vendor/get-paid.php' => ['Scan to pay', 'qr'], ...(in_array($kind, ['event', 'tour'], true) ? ['vendor/promo-codes.php' => ['Promo codes', 'star']] : []), 'vendor/poster.php' => ['Make a poster', 'image'], 'vendor/boost.php' => ['Boost a poster', 'star'], 'vendor/videos.php' => ['Videos', 'image'], 'vendor/portal.php?tab=money' => ['Money', 'wallet'], 'vendor/portal.php?tab=reviews' => ['Reviews', 'star'], 'vendor/uthenga-ai.php' => ['Teach Uthenga AI', 'users'],
    ];
    // A lodge runs on its own pages: who is coming, what is free, which room needs what. Selling more comes after.
    $after = [];
    if ($kind === 'accommodation') {
        $links = ['vendor/portal.php' => ['Today', 'bed'], 'vendor/stays.php?go=bookings' => ['Bookings', 'list'], 'vendor/stays.php?go=calendar' => ['Calendar', 'calendar'], 'vendor/stays.php?go=board' => ['Room board', 'grid'], 'vendor/stays.php?go=rooms' => ['Rooms and prices', 'ticket'], 'vendor/stays.php?go=place' => ['Your place', 'home'],
            'vendor/stays.php?go=guests' => ['Guests', 'users'], 'vendor/portal.php?tab=money' => ['Money', 'wallet'], 'vendor/portal.php?tab=reviews' => ['Reviews', 'star'], 'vendor/scan-tickets.php' => ['Scan a ticket', 'shield']];
        $after = ['Get more guests' => ['vendor/poster.php' => ['Make a poster', 'image'], 'vendor/boost.php' => ['Boost a poster', 'star'], 'vendor/videos.php' => ['Videos', 'image'], 'vendor/get-paid.php' => ['Scan to pay', 'qr'], 'vendor/uthenga-ai.php' => ['Teach Uthenga AI', 'users']]];
        unset($services['mine']['accommodation']);
    }
    // An organiser: the events, who is coming, who helps at the gate.
    if ($kind === 'event') {
        $links = ['vendor/portal.php' => ['Your events', 'calendar'], 'vendor/events.php?go=people' => ['Ticket buyers', 'users'], 'vendor/scan-tickets.php' => ['Scan at the gate', 'shield'], 'vendor/events.php?go=team' => ['Helpers at the gate', 'user'],
            'vendor/promo-codes.php' => ['Promo codes', 'ticket'], 'vendor/portal.php?tab=money' => ['Money', 'wallet'], 'vendor/portal.php?tab=reviews' => ['Reviews', 'star']];
        $after = ['Sell more tickets' => ['vendor/poster.php' => ['Make a poster', 'image'], 'vendor/boost.php' => ['Boost a poster', 'star'], 'vendor/videos.php' => ['Videos', 'image'], 'vendor/get-paid.php' => ['Scan to pay', 'qr'], 'vendor/uthenga-ai.php' => ['Teach Uthenga AI', 'users']]];
        unset($services['mine']['event']);
    }
    // A tour business: who comes on which day, and the tours themselves.
    if ($kind === 'tour') {
        $links = ['vendor/portal.php' => ['Your days', 'calendar'], 'vendor/tours.php?go=people' => ['Bookings', 'users'], 'vendor/tours.php?go=tours' => ['Tours and prices', 'map'], 'vendor/scan-tickets.php' => ['Check people in', 'shield'],
            'vendor/promo-codes.php' => ['Promo codes', 'ticket'], 'vendor/portal.php?tab=money' => ['Money', 'wallet'], 'vendor/portal.php?tab=reviews' => ['Reviews', 'star']];
        $after = ['Get more bookings' => ['vendor/poster.php' => ['Make a poster', 'image'], 'vendor/boost.php' => ['Boost a poster', 'star'], 'vendor/videos.php' => ['Videos', 'image'], 'vendor/get-paid.php' => ['Scan to pay', 'qr'], 'vendor/uthenga-ai.php' => ['Teach Uthenga AI', 'users']]];
        unset($services['mine']['tour']);
    }
    // A bus company: today's trips, when they run, who is on them. A taxi driver needs only the trips and the passengers.
    if ($kind === 'transport') {
        $taxi = isset($services['mine']['transport']) ? ['vendor/taxi.php' => ['Taxi trips', 'vehicle']] : [];
        $links = isset($services['mine']['bus']) ? ['vendor/portal.php' => ['Today', 'vehicle'], 'vendor/trips.php?go=timetable' => ['Timetable', 'calendar'], 'vendor/trips.php?go=passengers' => ['Passengers', 'users'], 'vendor/trips.php?go=routes' => ['Routes and fares', 'map'], 'vendor/trips.php?go=fleet' => ['Buses and drivers', 'vehicle'],
            'vendor/portal.php?tab=money' => ['Money', 'wallet'], 'vendor/portal.php?tab=reviews' => ['Reviews', 'star'], 'vendor/scan-tickets.php' => ['Scan a ticket', 'shield']] + $taxi
            : ['vendor/portal.php' => ['Today', 'vehicle']] + $taxi + ['vendor/scan-tickets.php' => ['Scan a ticket', 'shield'], 'vendor/portal.php?tab=money' => ['Money', 'wallet'], 'vendor/portal.php?tab=reviews' => ['Reviews', 'star']];
        $after = ['Get more passengers' => ['vendor/poster.php' => ['Make a poster', 'image'], 'vendor/boost.php' => ['Boost a poster', 'star'], 'vendor/videos.php' => ['Videos', 'image'], 'vendor/get-paid.php' => ['Scan to pay', 'qr'], 'vendor/uthenga-ai.php' => ['Teach Uthenga AI', 'users']]];
        unset($services['mine']['bus'], $services['mine']['transport']);
    }
    // A business still being checked sees only what works for it now.
    $waiting = vendorStanding($vendorId) === 'waiting';
    if ($waiting) { $links = ['vendor/portal.php' => ['Get ready', $words[1]]] + ($kind === 'tour' ? ['vendor/tours.php?go=tours' => ['Tours and prices', 'map']] : []) + ['vendor/poster.php' => ['Make a poster', 'image']]; $services = ['mine' => [], 'other' => []]; $after = []; }
    $others = array_diff(array_unique(array_map(static fn(string $k): string => $k === 'bus' ? 'transport' : $k, array_keys(dashboard_vendor_services($vendorId, $role)['mine']))), [$kind]);
    if ($waiting) $others = [];
    $link = static function (string $href, string $label, string $icon) use ($active): string {
        return '<a href="' . BASE_URL . e($href) . '"' . ($active === $href ? ' aria-current="page"' : '') . '>' . dashboard_icon_svg($icon) . '<span>' . e($label) . '</span></a>';
    };
    ?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= e($theme) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="base-url" content="<?= BASE_URL ?>">
  <meta name="csrf-token" content="<?= e($_SESSION['csrf_token'] ?? '') ?>">
  <link rel="icon" type="image/png" href="<?= BASE_URL ?>assets/images/favicon.png">
  <?= ut_app_head() ?>

  <title><?= e($title) ?> | <?= APP_NAME ?> for business</title>
  <script>try { var t = localStorage.getItem('uthenga-theme'); if (t === 'light' || t === 'dark') document.documentElement.dataset.theme = t; } catch (e) {}</script>
  <?php foreach (['style.css', 'site.css', 'workspace.css'] as $sheet): ?><link rel="stylesheet" href="<?= BASE_URL ?>assets/css/<?= $sheet ?>?v=<?= uthenga_asset_version('assets/css/' . $sheet) ?>">
  <?php endforeach; ?>
  <?php foreach ((array) ($options['pageStyles'] ?? []) as $sheet): ?><link rel="stylesheet" href="<?= BASE_URL . e(ltrim((string) $sheet, '/')) ?>"><?php endforeach; ?>
  <?php foreach ((array) ($options['scripts'] ?? []) as $script): ?><script src="<?= BASE_URL . e($script) ?>?v=<?= uthenga_asset_version($script) ?>" defer></script>
  <?php endforeach; ?><script src="<?= BASE_URL ?>assets/js/workspace.js?v=<?= uthenga_asset_version('assets/js/workspace.js') ?>" defer></script>
</head>
<body class="vw" data-app-bar>
  <a class="sr-only" href="#vw-main">Skip to content</a>
  <aside class="vw-side" id="vw-side">
    <a class="vw-brand" href="<?= BASE_URL ?>vendor/portal.php"><img src="<?= BASE_URL ?>assets/images/favicon.png" alt="" width="40" height="40"><span><?= e(uthenga_vendor_business_name($vendorId)) ?><?= $waiting ? '<small>Not open yet</small>' : '' ?></span></a>
    <?php if ($others): ?><p class="vw-switch">Also yours: <?php foreach ($others as $n => $o): ?><a href="<?= BASE_URL ?>vendor/portal.php?as=<?= e($o) ?>"><?= ['event' => 'events', 'transport' => 'transport', 'accommodation' => 'accommodation', 'tour' => 'tours'][$o] ?? e($o) ?></a> <?php endforeach; ?></p><?php endif; ?>
    <nav aria-label="Business">
      <?php foreach ($links as $href => [$label, $icon]) echo $link($href, $label, $icon); ?>
      <?php foreach ($after as $head => $set): ?><h2><?= e($head) ?></h2><?php foreach ($set as $href => [$label, $icon]) echo $link($href, $label, $icon); endforeach; ?>
      <?php if ($services['mine']): ?><h2>More tools</h2><?php foreach ($services['mine'] as [$label, $icon, $href]) echo $link($href, $label, $icon); endif; ?>
      <h2>Business</h2>
      <?= $link('vendor/payment-settings.php', 'Withdrawal accounts', 'wallet') . $link('profile.php', 'Account', 'user') . $link('support.php', 'Ask the office', 'list') ?>
      <?php if ($services['other']): ?><details><summary>Add a service</summary><?php foreach ($services['other'] as [$label, $icon, $href]) echo $link($href, $label, $icon); ?></details><?php endif; ?>
    </nav>
    <div class="vw-side__end"><a href="<?= BASE_URL ?>dashboard.php">My own tickets</a><a href="<?= BASE_URL ?>index.php">Uthenga website</a><a href="<?= BASE_URL ?>install.php" data-install>Get the app</a><a href="<?= BASE_URL ?>logout.php">Sign out</a></div>
  </aside>
  <?php require __DIR__ . '/side_keep.php'; ?>
  <div class="vw-page">
    <header class="vw-top">
      <button type="button" class="vw-burger" data-side-toggle aria-controls="vw-side" aria-expanded="false" aria-label="Menu"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button>
      <h1><?= e($title) ?></h1>
      <div class="vw-top__end"><?= $options['actions'] ?? '' ?><?= ut_bell() ?><button type="button" class="vw-theme" data-theme-switch>Dark mode</button></div>
    </header>
    <?= uthenga_print_head($title, uthenga_vendor_business_name($vendorId)) ?>
    <main id="vw-main">
    <?php
}

function renderDashboardChromeEnd(): void
{
    if (!in_array((string) ($_SESSION['user_role'] ?? ''), VENDOR_ROLES, true)) {
        global $pdo;
        require __DIR__ . '/footer.php';
        return;
    }
    echo '</main></div></body></html>';
}

