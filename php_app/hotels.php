<?php
/** Every place to stay, and one kind at a time. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/public_components.php';
require_once __DIR__ . '/includes/stay_kinds.php';
$kind = isset(UTHENGA_STAY_KINDS[$_GET['kind'] ?? '']) ? (string) $_GET['kind'] : '';
$pageTitle = ($kind !== '' ? UTHENGA_STAY_KINDS[$kind][1] : 'Accommodation') . ' in Malawi';
$activeNav = 'stays';
$places = marketplace_fetch_properties('', 0, false);
require __DIR__ . '/includes/header.php';
ut_directory([
    'title' => $kind !== '' ? UTHENGA_STAY_KINDS[$kind][1] : 'Somewhere good to sleep', 'items' => $places, 'action' => 'hotels.php', 'unit' => 'a night',
    'empty' => 'No place matches that.', 'kind' => $kind, 'kinds' => array_map(static fn(array $k): string => $k[0], UTHENGA_STAY_KINDS), 'kinds_of' => uthenga_stay_kinds_of($places),
]);
require __DIR__ . '/includes/footer.php';
