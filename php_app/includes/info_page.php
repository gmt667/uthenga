<?php
/** Pages people read: a title, plain text, nothing else in the way. */
require_once __DIR__ . '/../config.php';

function uthenga_info_start(string $title, string $lead = '', string $nav = ''): void
{
    global $pdo;
    $pageTitle = $title;
    $activeNav = $nav;
    $pageStyles = ['assets/css/info.css'];
    if ($lead !== '') $pageDescription = $lead;
    require __DIR__ . '/header.php';
    echo '<div class="ut-wrap in"><h1>' . e($title) . '</h1>' . ($lead !== '' ? '<p class="in-lead">' . e($lead) . '</p>' : '');
}

function uthenga_info_end(): void
{
    global $pdo;
    echo '</div>';
    require __DIR__ . '/footer.php';
}
