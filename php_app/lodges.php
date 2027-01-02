<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/public_components.php';
require_once __DIR__ . '/includes/stay_kinds.php';
$pageTitle = 'Lodges and cottages';
$activeNav = 'stays';
require __DIR__ . '/includes/header.php';
ut_directory(['title' => 'Lodges and cottages', 'items' => uthenga_stays_like(['lodge', 'cottage', 'chalet'], ['LODGE']), 'action' => 'lodges.php', 'unit' => 'a night', 'empty' => 'No lodge matches that.']);
require __DIR__ . '/includes/footer.php';
