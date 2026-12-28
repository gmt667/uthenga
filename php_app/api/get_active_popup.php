<?php
/** The office's notice for the home page: the newest one that is on today. Nothing is shown when there is none. */
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');

$items = [];
try {
    $today = (new DateTimeImmutable('now', new DateTimeZone('Africa/Blantyre')))->format('Y-m-d');
    $address = static fn(string $url): string => $url === '' || $url === '#' ? '' : (preg_match('#^https?://#i', $url) ? $url : BASE_URL . ltrim($url, '/'));
    foreach (dbQuery('SELECT id, title, description, image_url, cta_text, cta_url FROM promotional_popups WHERE is_active = 1 AND (start_date IS NULL OR start_date <= ?) AND (end_date IS NULL OR end_date >= ?) ORDER BY id DESC LIMIT 1', [$today, $today]) as $p) {
        $items[] = ['id' => 'popup-' . $p['id'], 'title' => $p['title'], 'description' => (string) $p['description'], 'image_url' => $address((string) $p['image_url']), 'cta_text' => $p['cta_text'] ?: 'Learn more', 'cta_url' => $address((string) $p['cta_url'])];
    }
} catch (Throwable $e) { error_log('[Notice] ' . $e->getMessage()); }
echo json_encode(['active' => $items !== [], 'items' => $items, 'total' => count($items)], JSON_UNESCAPED_SLASHES);
