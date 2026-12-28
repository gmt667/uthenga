<?php
/** Each kind of listing is edited in its own console. The old shared form erased settings it did not know about. */
require_once __DIR__ . '/../config.php';
header('Location: ' . BASE_URL . 'vendor/portal.php?tab=listings', true, 302);
exit;
