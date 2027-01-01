<?php
/** A waiting picture that the site normally streams from storage, shown to the office only. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/pictures.php';
requireAdminPermission('marketing.view');
$f = is_string($_GET['f'] ?? null) ? $_GET['f'] : '';
if (!preg_match('~^storage/(?:venue-media|accommodation-media)/[\w.-]+$~', $f) || str_contains($f, '..')) { http_response_code(404); exit; }
ut_picture_show($f);
