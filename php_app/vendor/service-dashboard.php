<?php
/** The portal now links straight to each console. Kept for old links. */
require_once __DIR__ . '/../config.php';
header('Location: ' . BASE_URL . 'vendor/portal.php?tab=listings', true, 302);
exit;
