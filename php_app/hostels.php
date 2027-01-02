<?php
/** Moved: every kind of place to stay is on one page now. */
require_once __DIR__ . '/config.php';
header('Location: ' . BASE_URL . 'hotels.php?' . http_build_query(['kind' => 'hostel'] + array_intersect_key($_GET, ['q' => 1, 'location' => 1, 'budget' => 1, 'sort' => 1, 'rating' => 1])), true, 301);
