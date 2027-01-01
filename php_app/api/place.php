<?php
/** Where a town or area in Malawi is, so that the sign-up map opens near it. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/amai_map.php';
header('Content-Type: application/json');
header('Cache-Control: public, max-age=86400');
$q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 80) : '';
try { $at = $q !== '' ? uthenga_map_find($q) : null; } catch (Throwable $e) { $at = null; }
echo json_encode($at ? ['name' => $at['name'], 'lat' => round($at['lat'], 5), 'lng' => round($at['lng'], 5)] : null);
