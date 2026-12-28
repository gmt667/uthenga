<?php
/** Sales figures now live in the vendor portal. Kept for old links. */
require_once __DIR__ . '/../config.php';
header('Location: ' . BASE_URL . 'vendor/portal.php?tab=money', true, 302);
exit;
