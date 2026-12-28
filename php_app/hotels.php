<?php
/** Every place to stay. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/public_components.php';
$pageTitle = 'Accommodation in Malawi';
$activeNav = 'stays';
require __DIR__ . '/includes/header.php';
ut_directory(['title' => 'Somewhere good to sleep', 'items' => marketplace_fetch_properties('', 0, false), 'action' => 'hotels.php', 'unit' => 'a night', 'empty' => 'No place matches that.']);
require __DIR__ . '/includes/footer.php';
