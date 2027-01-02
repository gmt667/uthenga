<?php
/** The list of pages Google and others may show. Samples and things that have finished are left out. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/public_components.php';
require_once __DIR__ . '/includes/whats_on.php';
session_write_close();
$pages = array_fill_keys(['', 'events.php', 'hotels.php', 'transport.php', 'bus-tickets.php', 'mbanda/index.php', 'airport-transfer.php', 'car-rental.php', 'tourism.php', 'tours.php', 'shop.php', 'ai/chat.php', 'about.php', 'faq.php', 'contact.php', 'vendor/register.php', 'terms.php', 'privacy.php'], '');
foreach (dbQuery("SELECT l.id, l.vendor_id, l.listing_type, l.meta FROM listings l WHERE l.is_active = 1 AND l.listing_type IN ('event', 'accommodation', 'tour') ORDER BY l.id LIMIT 5000") as $l) {
    $meta = json_decode((string) $l['meta'], true) ?: [];
    if (!empty($meta['sample']) || uthenga_is_unsellable_sample((string) $l['vendor_id']) || ($l['listing_type'] === 'event' && ($meta['date'] ?? '') !== '' && $meta['date'] < uthenga_malawi('Y-m-d'))) continue;
    if (marketplace_resolve_entity($l['listing_type'] === 'accommodation' ? 'property' : $l['listing_type'], (string) $l['id'])) $pages['event-details.php?' . http_build_query(['type' => $l['listing_type'] === 'accommodation' ? 'property' : $l['listing_type'], 'id' => $l['id']])] = '';
}
foreach (uthenga_whats_on([], 1000) as $w) $pages['whats-on.php?id=' . rawurlencode((string) $w['id'])] = '';
require_once __DIR__ . '/includes/tourism_places.php';
foreach (array_keys(UTHENGA_PLACES) as $slug) $pages[uthenga_place_url($slug)] = '';
header('Content-Type: application/xml; charset=UTF-8'); header('Cache-Control: public, max-age=3600');
echo '<?xml version="1.0" encoding="UTF-8"?>', "\n", '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
foreach (array_keys($pages) as $page) echo '  <url><loc>', htmlspecialchars(PUBLIC_BASE_URL . $page, ENT_XML1), "</loc></url>\n";
echo '</urlset>';
