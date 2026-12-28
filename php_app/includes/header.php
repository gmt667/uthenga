<?php
/**
 * Uthenga - Shared HTML Header & Navbar
 * Variables expected from including page:
 *   $pageTitle (string) - browser tab title
 *   $activeNav (string) - current nav key for highlight
 */
require_once __DIR__ . '/../config.php';

$pageTitle  = $pageTitle  ?? APP_NAME;
$activeNav  = $activeNav  ?? '';
$userName   = $_SESSION['user_name'] ?? '';
$userRole   = $_SESSION['user_role'] ?? '';
$isLoggedIn = isLoggedIn();
$themePreference = uthenga_theme_preference();

// Determine role CSS class
$roleCss = 'role-customer';
if (in_array($userRole, ADMIN_ROLES, true)) {
    $roleCss = 'role-admin';
}
if (in_array($userRole, VENDOR_ROLES, true)) {
    $roleCss = 'role-vendor';
}
?>
<?php
// Pages that write their own <head> set $documentStarted. Emitting a second
// doctype, <html> and <head> inside their <body> put the browser in an
// error-recovery path and reloaded every stylesheet.
$documentStarted = !empty($documentStarted);
?>
<?php if (!$documentStarted): ?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= e($themePreference) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <?php if (!empty($pageDescription)): ?><meta name="description" content="<?= e($pageDescription) ?>"><?php endif; ?>
  <meta name="description" content="Book bus tickets, taxis, events and places to stay across Malawi.">
  <meta name="theme-color" content="<?= $themePreference === 'dark' ? '#04202f' : '#ffffff' ?>">
  <meta name="color-scheme" content="dark light">
  <meta name="base-url" content="<?= BASE_URL ?>">
  <meta name="csrf-token" content="<?= e($_SESSION['csrf_token'] ?? '') ?>">
  <link rel="icon" type="image/png" href="<?= BASE_URL ?>assets/images/favicon.png">
  <title><?= e($pageTitle) ?> | <?= APP_NAME ?></title>
  <script>
    (function () {
      try {
        var stored = localStorage.getItem('uthenga-theme');
        var cookie = document.cookie.match(/(?:^|;\s*)uthenga-theme=(light|dark)(?:;|$)/);
        var serverTheme = document.documentElement.dataset.theme;
        var theme = (stored === 'light' || stored === 'dark')
          ? stored
          : ((cookie && (cookie[1] === 'light' || cookie[1] === 'dark')) ? cookie[1] : (serverTheme === 'dark' ? 'dark' : 'light'));
        document.documentElement.dataset.theme = theme;
        document.documentElement.style.colorScheme = theme;

        var meta = document.querySelector('meta[name="theme-color"]');
        if (meta) {
          meta.setAttribute('content', theme === 'light' ? '#ffffff' : '#04202f');
        }
      } catch (e) {}
    })();
  </script>
  <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css?v=<?= uthenga_asset_version('assets/css/style.css') ?>">
  <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/site.css?v=<?= uthenga_asset_version('assets/css/site.css') ?>">
  <?php foreach (($pageStyles ?? []) as $pageStyle): ?>
    <?php $pageStylePath = ltrim((string) $pageStyle, '/'); $pageStyleFile = dirname(__DIR__) . '/' . strtok($pageStylePath, '?'); $pageStyleVersion = uthenga_asset_version(strtok($pageStylePath, '?')); $pageStyleJoiner = str_contains($pageStylePath, '?') ? '&' : '?'; ?>
    <link rel="stylesheet" href="<?= BASE_URL ?><?= e($pageStylePath) ?><?= $pageStyleJoiner ?>v=<?= rawurlencode($pageStyleVersion) ?>">
  <?php endforeach; ?>
  <?php foreach (($pageScripts ?? []) as $pageScript): ?>
    <?php $pageScriptPath = ltrim((string) $pageScript, '/'); $pageScriptFile = dirname(__DIR__) . '/' . strtok($pageScriptPath, '?'); $pageScriptVersion = uthenga_asset_version(strtok($pageScriptPath, '?')); $pageScriptJoiner = str_contains($pageScriptPath, '?') ? '&' : '?'; ?>
    <script src="<?= BASE_URL ?><?= e($pageScriptPath) ?><?= $pageScriptJoiner ?>v=<?= rawurlencode($pageScriptVersion) ?>" defer></script>
  <?php endforeach; ?>
</head>
<body>
<?php else: ?>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/site.css?v=<?= uthenga_asset_version('assets/css/site.css') ?>">
<script>if (!document.querySelector('meta[name="csrf-token"]')) { document.head.insertAdjacentHTML('beforeend', '<meta name="csrf-token" content="<?= e($_SESSION['csrf_token'] ?? '') ?>">'); } if (!document.querySelector('meta[name="base-url"]')) { document.head.insertAdjacentHTML('beforeend', '<meta name="base-url" content="<?= BASE_URL ?>">'); }</script>
  <script>
    (function () {
      try {
        var stored = localStorage.getItem('uthenga-theme');
        var cookie = document.cookie.match(/(?:^|;\s*)uthenga-theme=(light|dark)(?:;|$)/);
        var serverTheme = document.documentElement.dataset.theme;
        var theme = (stored === 'light' || stored === 'dark')
          ? stored
          : ((cookie && (cookie[1] === 'light' || cookie[1] === 'dark')) ? cookie[1] : (serverTheme === 'dark' ? 'dark' : 'light'));
        document.documentElement.dataset.theme = theme;
        document.documentElement.style.colorScheme = theme;

        var meta = document.querySelector('meta[name="theme-color"]');
        if (meta) {
          meta.setAttribute('content', theme === 'light' ? '#ffffff' : '#04202f');
        }
      } catch (e) {}
    })();
  </script>
<?php endif; ?>

<?php require_once __DIR__ . '/page_loader.php'; ?>
<?php require_once __DIR__ . '/navbar.php'; ?>
<main>
