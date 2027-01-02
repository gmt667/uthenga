<?php
/** Moved: lodges are with everything else businesses sell. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
requireAdminPermission('stays.view');
redirect(BASE_URL . 'admin/listings.php?type=accommodation');
