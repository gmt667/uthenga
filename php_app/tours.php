<?php
/** Guided tours, with the next date each one runs. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/public_components.php';
$pageTitle = 'Tours in Malawi';
$activeNav = 'tourism';
require __DIR__ . '/includes/header.php';
ut_directory(['title' => 'Go with someone who knows the way', 'items' => marketplace_fetch_tours('', 0, false), 'action' => 'tours.php', 'unit' => 'a person', 'empty' => 'No tour matches that.',
    'extra' => static function (array $tour): string {
        $meta = json_decode((string) $tour['meta'], true) ?: [];
        $days = max(1, (int) ($meta['durationDays'] ?? 1));
        $dates = uthenga_tour_open_dates($tour);
        return ($days === 1 ? 'One day' : $days . ' days') . ($dates ? ', next on ' . date('j F', strtotime($dates[0])) : ', no dates open');
    }]);
require __DIR__ . '/includes/footer.php';
