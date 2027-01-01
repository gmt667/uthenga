<?php
/** Reached only when a picture is not in its public place: see includes/pictures.php. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/pictures.php';
$path = is_string($_GET['f'] ?? null) ? $_GET['f'] : '';
if (!preg_match('~^(?:uploads|assets/images/events)/[\w./-]+\.(?:jpe?g|png|webp)$~i', $path) || str_contains($path, '..')) { http_response_code(404); exit; }
ut_picture_show($path);
