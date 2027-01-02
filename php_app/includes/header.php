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
  <?php // What a search engine, WhatsApp or Facebook shows for this page. A page about one thing sets $share.
  $share = ($share ?? null) ?: [];
  $shareText = $share['text'] ?? ($pageDescription ?? '') ?: 'Book rooms, buses, taxis and tours in Malawi, buy tickets for shows and matches, and order drinks to your door.';
  $shareUrl = $share['url'] ?? PUBLIC_BASE_URL . preg_replace('~^(?:php_app/)?(?:index\.php)?~', '', ltrim(substr((string) strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '?'), strlen((string) (parse_url(BASE_URL, PHP_URL_PATH) ?: '/'))), '/')); ?>
  <meta name="description" content="<?= e($shareText) ?>">
  <meta property="og:site_name" content="<?= APP_NAME ?>"><meta property="og:type" content="website"><meta property="og:locale" content="en_GB">
  <meta property="og:title" content="<?= e($share['title'] ?? $pageTitle) ?>"><meta property="og:description" content="<?= e($shareText) ?>"><meta property="og:url" content="<?= e($shareUrl) ?>">
  <meta property="og:image" content="<?= e($share['image'] ?? PUBLIC_BASE_URL . 'assets/images/share.jpg?v=' . uthenga_asset_version('assets/images/share.jpg')) ?>"><meta property="og:image:type" content="image/jpeg"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:image:alt" content="<?= e($share['title'] ?? APP_NAME) ?>">
  <meta name="twitter:card" content="summary_large_image">
  <?php if (isset($share['url'])): ?><link rel="canonical" href="<?= e($shareUrl) ?>"><?php endif; ?>
  <meta name="theme-color" content="<?= $themePreference === 'dark' ? '#04202f' : '#ffffff' ?>">
  <meta name="color-scheme" content="dark light">
  <meta name="base-url" content="<?= BASE_URL ?>">
  <meta name="csrf-token" content="<?= e($_SESSION['csrf_token'] ?? '') ?>">
  <link rel="icon" type="image/png" href="<?= BASE_URL ?>assets/images/favicon.png">
  <?= ut_app_head() ?>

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
<body<?= in_array(basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')), ['index.php', 'dashboard.php'], true) ? ' data-app-bar' : '' ?>>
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
