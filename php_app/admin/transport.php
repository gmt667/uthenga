<?php
/** Moved: bus routes are with everything else businesses sell, and shared taxis with drivers and cars. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
requireAdminPermission('transport.view');
redirect(BASE_URL . (($_GET['tab'] ?? '') === 'mbanda' ? 'admin/rides.php?tab=taxis' : 'admin/listings.php?type=transport'));
