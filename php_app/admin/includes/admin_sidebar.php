<?php
/**
 * Uthenga - Admin Dashboard Sidebar
 * Expects $activeNav to determine highlighted option
 */
$activeNav = $activeNav ?? 'admin-dashboard';
$isSuperAdmin = ($_SESSION['user_role'] ?? '') === ROLE_SUPER_ADMIN;
require_once __DIR__ . '/admin_icons.php';

// One menu for every administrator; each person sees what their permissions allow.
// A menu entry can hold several pages. They show as tabs at the top of each other.
$officeMenu = [
    '' => [
        ['Overview', 'grid', [['admin-dashboard', 'Overview', 'dashboard.php']]],
        ['Bookings', 'file', [['admin-bookings', 'Bookings', 'bookings.php']]],
        ['Businesses', 'store', [['admin-vendors', 'Businesses', 'vendors.php'], ['admin-pictures', 'Pictures to check', 'pictures.php'], ['admin-flagged', 'Reported pages', 'flagged.php']]],
        ['Support', 'help', [['admin-support', 'Questions', 'support.php'], ['admin-signups', 'Waiting for a code', 'signups.php'], ['admin-ai', 'Uthenga AI', 'uthenga-ai.php']]],
    ],
    'On the website' => [
        ['Events', 'calendar', [['admin-events', 'Events', 'listings.php?type=event'], ['admin-teams', 'Teams and logos', 'teams.php']]],
        ['Accommodation', 'home', [['admin-stays', 'Accommodation', 'listings.php?type=accommodation']]],
        ['Transport', 'transport', [['admin-transport', 'Bus routes', 'listings.php?type=transport'], ['admin-rides', 'Drivers, cars and taxis', 'rides.php']]],
        ['Tourism', 'map', [['admin-tours', 'Tourism', 'listings.php?type=tour']]],
        ['Shop', 'cart', [['admin-shop', 'Shop', 'shop.php']]],
        ['Home page and news', 'announcement', [['admin-whatson', 'Posters', 'whats-on.php'], ['admin-promotions', 'Notice', 'popup_manager.php'], ['admin-marketing', 'News by email', 'marketing.php']]],
    ],
    'Money' => [
        ['Money', 'wallet', [['admin-income', 'Income', 'income.php'], ['admin-settlements', 'Paying businesses', 'finance/settlements.php'], ['admin-services', 'Accounts and services', 'payment-services.php'], ['admin-payments', 'Payments', 'payments.php'], ['admin-transactions', 'Transactions', 'transactions.php'], ['admin-reconciliation', 'Reconciliation', 'reconciliation.php'], ['admin-terms', 'Charges and boosts', 'money-terms.php']]],
        ['Reports', 'chart', [['admin-reports', 'Reports', 'reports.php'], ['admin-transaction-stats', 'Transaction figures', 'transaction-stats.php'], ['event-analytics', 'Event figures', 'event-organizer-analytics.php']]],
    ],
    'System' => [
        ['Staff and safety', 'shield', [['admin-users', 'Staff accounts', 'users.php'], ['admin-security', 'Security', 'security.php'], ['admin-logs', 'Audit log', 'logs.php'], ['admin-system-monitor', 'Health', 'system-monitor.php']]],
        ['Settings', 'settings', [['admin-settings', 'Settings', 'settings.php']]],
        ['My profile', 'user', [['admin-profile', 'My profile', 'profile.php']]],
    ],
];
if ($activeNav === 'admin-shop-global') $activeNav = 'admin-shop';

$itemPermissions = [
    'super-dashboard' => 'overview.view', 'admin-dashboard' => 'overview.view', 'admin-users' => 'admins.view',
    'admin-vendors' => 'vendors.view', 'admin-events' => 'events.view', 'admin-tours' => 'events.view', 'admin-stays' => 'stays.view',
    'admin-transport' => 'transport.view', 'admin-rides' => 'transport.view', 'admin-shop' => 'shop.view', 'admin-shop-global' => 'shop.view',
    'admin-bookings' => 'bookings.view', 'admin-transactions' => 'payments.view', 'admin-payments' => 'payments.view', 'admin-income' => 'payments.view',
    'admin-reconciliation' => 'payments.view', 'admin-terms' => 'marketing.view', 'admin-settlements' => 'settlements.review', 'admin-services' => 'finance.manage', 'admin-transaction-stats' => 'reports.view',
    'admin-promotions' => 'marketing.view', 'admin-whatson' => 'marketing.view', 'admin-teams' => 'marketing.view', 'admin-marketing' => 'marketing.view', 'admin-reports' => 'reports.view', 'event-analytics' => 'reports.view',
    'admin-pictures' => 'marketing.view', 'admin-flagged' => 'support.view',
    'admin-support' => 'support.view', 'admin-ai' => 'support.view', 'admin-signups' => 'support.view', 'admin-logs' => 'audit.view', 'admin-security' => 'security.view',
    'admin-system-monitor' => 'platform_health.view', 'admin-settings' => 'settings.view', 'admin-profile' => null,
];
/** How many things wait behind a page. */
function office_count(string $key): int { $n = 0; foreach (OFFICE_MENU_COUNTS[$key] ?? [] as $k) $n += office_queue()[$k][0] ?? 0; return $n; }
/** The menu this person may see, and the pages beside the open one. Kept inside a function: the page that includes this file has its own names. */
function office_menu(array $menu, array $rights, string $open): array
{
    $tabs = []; $group = ''; $mine = [];
    foreach ($menu as $title => $entries) foreach ($entries as [$label, $icon, $pages]) {
        $first = $pages[0][0];
        $pages = array_values(array_filter(array_map(static fn(array $p): array => ['key' => $p[0], 'label' => $p[1], 'href' => 'admin/' . $p[2]], $pages), static fn(array $p): bool => ($rights[$p['key']] ?? null) === null || adminHasPermission($rights[$p['key']])));
        if (!$pages) continue;
        if (count($pages) === 1 && $pages[0]['key'] !== $first) $label = $pages[0]['label']; // the only page they may see names the entry
        $on = in_array($open, array_column($pages, 'key'), true); if ($on) { $tabs = $pages; $group = $label; }
        $mine[$title][] = ['label' => $label, 'icon' => $icon, 'href' => $pages[0]['href'], 'on' => $on, 'count' => array_sum(array_map(static fn(array $p): int => office_count($p['key']), $pages))];
    }
    return [$mine, $tabs, $group];
}
[$officeMenu, $officeTabs, $officeGroup] = office_menu($officeMenu, $itemPermissions, $activeNav);
$menuIcons = ['grid' => 'home', 'file' => 'list', 'store' => 'wallet', 'help' => 'users', 'calendar' => 'calendar', 'home' => 'bed', 'transport' => 'vehicle', 'cart' => 'list', 'map' => 'map', 'announcement' => 'star', 'credit-card' => 'wallet', 'wallet' => 'wallet', 'activity' => 'chart', 'chart' => 'chart', 'users' => 'users', 'shield' => 'shield', 'settings' => 'settings', 'user' => 'user'];
?>
<aside class="vw-side" id="vw-side">
  <a class="vw-brand" href="<?= BASE_URL ?>admin/dashboard.php"><img src="<?= BASE_URL ?>assets/images/favicon.png" alt="" width="40" height="40"><span>Uthenga office<small><?= $isSuperAdmin ? 'Super admin' : 'Admin' ?></small></span></a>
  <nav aria-label="Office">
    <?= (static function (array $menu, array $icons): string { $out = ''; foreach ($menu as $title => $entries) { if ($title !== '') $out .= '<h2>' . e($title) . '</h2>';
      foreach ($entries as $m) $out .= '<a href="' . BASE_URL . $m['href'] . '"' . ($m['on'] ? ' aria-current="page"' : '') . '>' . dashboard_icon_svg($icons[$m['icon']] ?? 'list') . '<span>' . e($m['label']) . '</span>' . ($m['count'] ? '<b class="office-count" aria-label="' . $m['count'] . ' waiting">' . ($m['count'] > 99 ? '99+' : $m['count']) . '</b>' : '') . '</a>'; } return $out; })($officeMenu, $menuIcons) ?>
  </nav>
  <div class="vw-side__end"><a href="<?= PUBLIC_BASE_URL ?>" target="_blank" rel="noopener">Uthenga website</a><a href="<?= PUBLIC_BASE_URL ?>install.php" target="_blank" rel="noopener" data-install data-office-install>Get the app</a><form method="post" action="<?= BASE_URL ?>logout.php"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><button>Sign out</button></form></div>
</aside>
<?php require __DIR__ . '/../../includes/side_keep.php'; ?>
