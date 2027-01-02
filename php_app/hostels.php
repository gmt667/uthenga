<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/public_components.php';
require_once __DIR__ . '/includes/stay_kinds.php';
$pageTitle = 'Hostels and guest houses';
$activeNav = 'stays';
require __DIR__ . '/includes/header.php';
ut_directory(['title' => 'Hostels and guest houses', 'items' => uthenga_stays_like(['hostel', 'dorm', 'backpack', 'guest house'], ['HOSTEL', 'GUESTHOUSE']), 'action' => 'hostels.php', 'unit' => 'a night', 'empty' => 'No hostel matches that.']);
require __DIR__ . '/includes/footer.php';
