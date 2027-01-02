<?php
/** Older links to the tours dashboard. */
require_once __DIR__ . '/../config.php';
$id = is_string($_GET['tour'] ?? null) ? trim($_GET['tour']) : '';
redirect(BASE_URL . 'vendor/tours.php?' . http_build_query($id === '' ? ['go' => 'tours'] : ($id === 'new' ? ['go' => 'new'] : ['go' => 'tour', 'id' => $id])));
