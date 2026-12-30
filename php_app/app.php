<?php
/** Where the installed app opens: a business at its own dashboard, everyone else at the front page. */
require_once __DIR__ . '/config.php';
$role = isLoggedIn() ? (string) ($_SESSION['user_role'] ?? '') : '';
redirect(BASE_URL . (in_array($role, VENDOR_ROLES, true) ? 'vendor/portal.php' : 'index.php'));
