<?php
/**
 * Uthenga - Admin Dashboard Sidebar
 * Expects $activeNav to determine highlighted option
 */
$activeNav = $activeNav ?? 'admin-dashboard';
$isSuperAdmin = ($_SESSION['user_role'] ?? '') === ROLE_SUPER_ADMIN;
require_once __DIR__ . '/admin_icons.php';

// One menu for every administrator; each person sees what their permissions allow.
$menuGroups = [
    ['label' => 'Today', 'items' => [
        ['key' => 'admin-dashboard', 'label' => 'Overview', 'href' => 'admin/dashboard.php', 'icon' => 'grid'],
        ['key' => 'admin-bookings', 'label' => 'Bookings', 'href' => 'admin/bookings.php', 'icon' => 'file'],
        ['key' => 'admin-vendors', 'label' => 'Businesses', 'href' => 'admin/vendors.php', 'icon' => 'store'],
        ['key' => 'admin-signups', 'label' => 'Waiting for a code', 'href' => 'admin/signups.php', 'icon' => 'users'],
        ['key' => 'admin-support', 'label' => 'Support', 'href' => 'admin/support.php', 'icon' => 'help'],
        ['key' => 'admin-pictures', 'label' => 'Pictures to check', 'href' => 'admin/pictures.php', 'icon' => 'announcement'],
        ['key' => 'admin-flagged', 'label' => 'Reported pages', 'href' => 'admin/flagged.php', 'icon' => 'shield'],
        ['key' => 'admin-ai', 'label' => 'Uthenga AI', 'href' => 'admin/uthenga-ai.php', 'icon' => 'announcement'],
    ]],
    ['label' => 'On the site', 'items' => [
        ['key' => 'admin-events', 'label' => 'Events', 'href' => 'admin/listings.php?type=event', 'icon' => 'calendar'],
        ['key' => 'admin-stays', 'label' => 'Accommodation', 'href' => 'admin/stays.php', 'icon' => 'home'],
        ['key' => 'admin-transport', 'label' => 'Transport', 'href' => 'admin/transport.php', 'icon' => 'transport'],
        ['key' => 'admin-rides', 'label' => 'Drivers and cars', 'href' => 'admin/rides.php', 'icon' => 'transport'],
        ['key' => 'admin-shop', 'label' => 'Shop', 'href' => 'admin/shop.php', 'icon' => 'cart'],
        ['key' => 'admin-tours', 'label' => 'Tourism', 'href' => 'admin/listings.php?type=tour', 'icon' => 'map'],
        ['key' => 'admin-whatson', 'label' => 'Home page posters', 'href' => 'admin/whats-on.php', 'icon' => 'announcement'],
        ['key' => 'admin-teams', 'label' => 'Teams and logos', 'href' => 'admin/teams.php', 'icon' => 'users'],
        ['key' => 'admin-promotions', 'label' => 'Home page notice', 'href' => 'admin/popup_manager.php', 'icon' => 'announcement'],
        ['key' => 'admin-marketing', 'label' => 'News by email', 'href' => 'admin/marketing.php', 'icon' => 'announcement'],
    ]],
    ['label' => 'Money', 'items' => [
        ['key' => 'admin-income', 'label' => 'Income', 'href' => 'admin/income.php', 'icon' => 'chart'],
        ['key' => 'admin-payments', 'label' => 'Payments', 'href' => 'admin/payments.php', 'icon' => 'credit-card'],
        ['key' => 'admin-transactions', 'label' => 'Transactions', 'href' => 'admin/transactions.php', 'icon' => 'credit-card'],
        ['key' => 'admin-terms', 'label' => 'Charges and boosts', 'href' => 'admin/money-terms.php', 'icon' => 'wallet'],
        ['key' => 'admin-settlements', 'label' => 'Paying businesses', 'href' => 'admin/finance/settlements.php', 'icon' => 'wallet'],
        ['key' => 'admin-reconciliation', 'label' => 'Reconciliation', 'href' => 'admin/reconciliation.php', 'icon' => 'activity'],
    ]],
    ['label' => 'Reports', 'items' => [
        ['key' => 'admin-reports', 'label' => 'Reports', 'href' => 'admin/reports.php', 'icon' => 'chart'],
        ['key' => 'admin-transaction-stats', 'label' => 'Transaction figures', 'href' => 'admin/transaction-stats.php', 'icon' => 'chart'],
        ['key' => 'event-analytics', 'label' => 'Event figures', 'href' => 'admin/event-organizer-analytics.php', 'icon' => 'chart'],
    ]],
    ['label' => 'System', 'items' => [
        ['key' => 'admin-users', 'label' => 'Staff accounts', 'href' => 'admin/users.php', 'icon' => 'users'],
        ['key' => 'admin-security', 'label' => 'Security', 'href' => 'admin/security.php', 'icon' => 'shield'],
        ['key' => 'admin-system-monitor', 'label' => 'Health', 'href' => 'admin/system-monitor.php', 'icon' => 'activity'],
        ['key' => 'admin-logs', 'label' => 'Audit log', 'href' => 'admin/logs.php', 'icon' => 'activity'],
        ['key' => 'admin-settings', 'label' => 'Settings', 'href' => 'admin/settings.php', 'icon' => 'settings'],
        ['key' => 'admin-profile', 'label' => 'My profile', 'href' => 'admin/profile.php', 'icon' => 'user'],
    ]],
];
if ($activeNav === 'admin-shop-global') $activeNav = 'admin-shop';

$itemPermissions = [
    'super-dashboard' => 'overview.view', 'admin-dashboard' => 'overview.view', 'admin-users' => 'admins.view',
    'admin-vendors' => 'vendors.view', 'admin-events' => 'events.view', 'admin-tours' => 'events.view', 'admin-stays' => 'stays.view',
    'admin-transport' => 'transport.view', 'admin-rides' => 'transport.view', 'admin-shop' => 'shop.view', 'admin-shop-global' => 'shop.view',
    'admin-bookings' => 'bookings.view', 'admin-transactions' => 'payments.view', 'admin-payments' => 'payments.view', 'admin-income' => 'payments.view',
    'admin-reconciliation' => 'payments.view', 'admin-terms' => 'marketing.view', 'admin-settlements' => 'settlements.review', 'admin-transaction-stats' => 'reports.view',
    'admin-promotions' => 'marketing.view', 'admin-whatson' => 'marketing.view', 'admin-teams' => 'marketing.view', 'admin-marketing' => 'marketing.view', 'admin-reports' => 'reports.view', 'event-analytics' => 'reports.view',
    'admin-pictures' => 'marketing.view', 'admin-flagged' => 'support.view',
    'admin-support' => 'support.view', 'admin-ai' => 'support.view', 'admin-signups' => 'support.view', 'admin-logs' => 'audit.view', 'admin-security' => 'security.view',
    'admin-system-monitor' => 'platform_health.view', 'admin-settings' => 'settings.view', 'admin-profile' => null,
];
foreach ($menuGroups as $groupIndex => $group) {
    $menuGroups[$groupIndex]['items'] = array_values(array_filter($group['items'], static function (array $item) use ($itemPermissions): bool {
        $permission = $itemPermissions[$item['key'] ?? ''] ?? null;
        return $permission === null || adminHasPermission($permission);
    }));
}
$menuGroups = array_values(array_filter($menuGroups, static fn(array $group): bool => !empty($group['items'])));
$waiting = office_queue();
$menuIcons = ['grid' => 'home', 'file' => 'list', 'store' => 'wallet', 'help' => 'users', 'calendar' => 'calendar', 'home' => 'bed', 'transport' => 'vehicle', 'cart' => 'list', 'map' => 'map', 'announcement' => 'star', 'credit-card' => 'wallet', 'wallet' => 'wallet', 'activity' => 'chart', 'chart' => 'chart', 'users' => 'users', 'shield' => 'shield', 'settings' => 'settings', 'user' => 'user'];
?>
<aside class="vw-side" id="vw-side">
  <a class="vw-brand" href="<?= BASE_URL ?>admin/dashboard.php"><img src="<?= BASE_URL ?>assets/images/favicon.png" alt="" width="40" height="40"><span>Uthenga office<small><?= $isSuperAdmin ? 'Super admin' : 'Admin' ?></small></span></a>
  <nav aria-label="Office">
    <?php foreach ($menuGroups as $n => $group): ?><?= $n > 0 ? '<h2>' . e($group['label']) . '</h2>' : '' ?>
      <?php foreach ($group['items'] as $item): $count = 0; foreach (OFFICE_MENU_COUNTS[$item['key']] ?? [] as $k) $count += $waiting[$k][0] ?? 0; ?><a href="<?= BASE_URL . $item['href'] ?>"<?= $activeNav === $item['key'] ? ' aria-current="page"' : '' ?>><?= dashboard_icon_svg($menuIcons[$item['icon']] ?? 'list') ?><span><?= e($item['label']) ?></span><?php if ($count): ?><b class="office-count" aria-label="<?= $count ?> waiting"><?= $count ?></b><?php endif; ?></a>
      <?php endforeach; ?>
    <?php endforeach; ?>
  </nav>
  <div class="vw-side__end"><a href="<?= PUBLIC_BASE_URL ?>" target="_blank" rel="noopener">Uthenga website</a><a href="<?= PUBLIC_BASE_URL ?>install.php" target="_blank" rel="noopener" data-install data-office-install>Get the app</a><form method="post" action="<?= BASE_URL ?>logout.php"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><button>Sign out</button></form></div>
</aside>
<?php require __DIR__ . '/../../includes/side_keep.php'; ?>
