<?php
/** Payments now live in the customer dashboard. Kept for old links. */
require_once __DIR__ . '/config.php';
header('Location: ' . BASE_URL . 'dashboard.php?tab=payments', true, 302);
exit;
