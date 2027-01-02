<?php
/**
 * Uthenga - Admin Dashboard Header
 */
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/admin_icons.php';

requireAdminPagePermission();
if (isset($_GET['export']) || isset($_GET['download'])) ob_start(); // a download throws this page away

require_once __DIR__ . '/office.php';
require_once __DIR__ . '/../../includes/dashboard_shell.php';

$pageTitle = $pageTitle ?? 'Admin';
$activeNav = $activeNav ?? 'admin';
$adminName = $_SESSION['user_name'] ?? 'Admin';
$themePreference = uthenga_theme_preference();
$officeTitle = OFFICE_TITLES[basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''))] ?? '';
if (basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) === 'listings.php') $officeTitle = ['event' => 'Events', 'tour' => 'Tourism', 'transport' => 'Bus routes', 'accommodation' => 'Accommodation'][$_GET['type'] ?? ''] ?? 'Events';
$officeIsOwner = ($_SESSION['user_role'] ?? '') === ROLE_SUPER_ADMIN;
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= e($themePreference) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="base-url" content="<?= BASE_URL ?>">
  <meta name="csrf-token" content="<?= e($_SESSION['csrf_token'] ?? '') ?>">
  <link rel="icon" type="image/png" href="<?= BASE_URL ?>assets/images/favicon.png">
  <?= ut_app_head(true) ?>

  <title><?= e($officeTitle ?: $pageTitle) ?> | <?= APP_NAME ?> office</title>
  <script>try { var t = localStorage.getItem('uthenga-theme'); if (t === 'light' || t === 'dark') document.documentElement.dataset.theme = t; } catch (e) {}</script>
  <?php foreach (['style.css', 'admin.css', 'site.css', 'workspace.css', 'office.css'] as $sheet): ?><link rel="stylesheet" href="<?= BASE_URL ?>assets/css/<?= $sheet ?>?v=<?= uthenga_asset_version('assets/css/' . $sheet) ?>">
  <?php endforeach; ?><script src="<?= BASE_URL ?>assets/js/workspace.js?v=<?= uthenga_asset_version('assets/js/workspace.js') ?>" defer></script>
  <?php /* Far from the server every click waits, so start on a menu page when the pointer rests on its link. */ ?>
  <script type="speculationrules">{"prefetch":[{"where":{"selector_matches":".vw-side nav a"},"eagerness":"moderate"}]}</script>
</head>
<body class="vw office<?= $officeTitle !== '' ? ' office--titled' : '' ?>" data-dashboard-role="admin">
  <a class="sr-only" href="#office-main">Skip to content</a>
  <?php require __DIR__ . '/admin_sidebar.php'; ?>
  <div class="vw-page">
    <header class="vw-top">
      <button type="button" class="vw-burger" data-side-toggle aria-controls="vw-side" aria-expanded="false" aria-label="Menu"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button>
      <?php if ($officeTitle !== ''): ?><h1><?= e($officeTitle) ?></h1><?php endif; ?>
      <div class="vw-top__end"><?= ut_bell() ?><a href="<?= BASE_URL ?>admin/profile.php"><?= e($adminName) ?></a><button type="button" class="vw-theme" data-theme-switch>Dark mode</button></div>
    </header>
    <?php if (count($officeTabs) > 1): ?><nav class="office-tabs" aria-label="<?= e($officeGroup) ?>"><?php foreach ($officeTabs as $officeTab): ?><a href="<?= BASE_URL . $officeTab['href'] ?>"<?= $activeNav === $officeTab['key'] ? ' aria-current="page"' : '' ?>><?= e($officeTab['label']) ?><?php if ($officeWaits = office_count($officeTab['key'])): ?> <b class="office-count"><?= $officeWaits ?></b><?php endif; ?></a><?php endforeach; ?></nav><?php endif; ?>
    <?= uthenga_print_head($officeTitle, 'Uthenga office') ?>
    <main id="office-main" class="admin-content">
