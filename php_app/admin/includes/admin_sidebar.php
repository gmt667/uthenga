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
        ['key' => 'admin-support', 'label' => 'Support', 'href' => 'admin/support.php', 'icon' => 'help'],
    ]],
    ['label' => 'On the site', 'items' => [
        ['key' => 'admin-events', 'label' => 'Events', 'href' => 'admin/listings.php?type=event', 'icon' => 'calendar'],
        ['key' => 'admin-stays', 'label' => 'Accommodation', 'href' => 'admin/stays.php', 'icon' => 'home'],
        ['key' => 'admin-transport', 'label' => 'Transport', 'href' => 'admin/transport.php', 'icon' => 'transport'],
        ['key' => 'admin-rides', 'label' => 'Drivers and cars', 'href' => 'admin/rides.php', 'icon' => 'transport'],
        ['key' => 'admin-shop', 'label' => 'Shop', 'href' => 'admin/shop.php', 'icon' => 'cart'],
        ['key' => 'admin-tours', 'label' => 'Tourism', 'href' => 'admin/listings.php?type=tour', 'icon' => 'map'],
        ['key' => 'admin-promotions', 'label' => 'Pop-ups', 'href' => 'admin/popup_manager.php', 'icon' => 'announcement'],
        ['key' => 'admin-marketing', 'label' => 'Marketing', 'href' => 'admin/marketing.php', 'icon' => 'announcement'],
    ]],
    ['label' => 'Money', 'items' => [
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
        ['key' => 'admin-users', 'label' => 'Accounts', 'href' => 'admin/users.php', 'icon' => 'users'],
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
    'admin-bookings' => 'bookings.view', 'admin-transactions' => 'payments.view', 'admin-payments' => 'payments.view',
    'admin-reconciliation' => 'payments.view', 'admin-terms' => 'marketing.view', 'admin-settlements' => 'settlements.review', 'admin-transaction-stats' => 'reports.view',
    'admin-promotions' => 'marketing.view', 'admin-marketing' => 'marketing.view', 'admin-reports' => 'reports.view', 'event-analytics' => 'reports.view',
    'admin-support' => 'support.view', 'admin-logs' => 'audit.view', 'admin-security' => 'security.view',
    'admin-system-monitor' => 'platform_health.view', 'admin-settings' => 'settings.view', 'admin-profile' => null,
];
foreach ($menuGroups as $groupIndex => $group) {
    $menuGroups[$groupIndex]['items'] = array_values(array_filter($group['items'], static function (array $item) use ($itemPermissions): bool {
        $permission = $itemPermissions[$item['key'] ?? ''] ?? null;
        return $permission === null || adminHasPermission($permission);
    }));
}
$menuGroups = array_values(array_filter($menuGroups, static fn(array $group): bool => !empty($group['items'])));
?>
<aside class="sidebar admin-sidebar" aria-label="Admin navigation">
  <?php foreach ($menuGroups as $group): ?>
    <div class="sidebar-section">
      <div class="sidebar-label"><?= e($group['label']) ?></div>
      <?php foreach ($group['items'] as $item): ?>
        <?php $isActive = $activeNav === $item['key']; ?>
        <a href="<?= BASE_URL . $item['href'] ?>" class="sidebar-link <?= $isActive ? 'active' : '' ?>" id="side-<?= e(str_replace('admin-', '', $item['key'])) ?>">
          <span class="sidebar-link-icon" aria-hidden="true"><?= admin_icon_svg($item['icon']) ?></span>
          <span class="sidebar-link-copy"><?= e($item['label']) ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>

  <div class="sidebar-section sidebar-section-footer">
    <a href="<?= PUBLIC_BASE_URL ?>" class="sidebar-link" id="side-home" target="_blank" rel="noopener">
      <span class="sidebar-link-icon" aria-hidden="true"><?= admin_icon_svg('link') ?></span>
      <span class="sidebar-link-copy">View Website</span>
    </a>
    <form method="post" action="<?= BASE_URL ?>logout.php"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>"><button type="submit" class="sidebar-link" id="side-logout"><span class="sidebar-link-icon" aria-hidden="true"><?= admin_icon_svg('logout') ?></span><span class="sidebar-link-copy">Sign Out</span></button></form>
  </div>
</aside>
<div class="admin-content">
