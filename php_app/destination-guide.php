<?php
/**
 * District guides: every district, and longer reads for the main places.
 */
require_once __DIR__ . '/includes/info_page.php';
require_once __DIR__ . '/includes/malawi_locations.php';

$slug = trim(is_string($_GET['slug'] ?? null) ? $_GET['slug'] : '');

// Try DB first
$guide = null;
if ($slug !== '') {
    $guide = dbQueryOne("SELECT * FROM destination_guides WHERE slug = ? AND is_active = 1", [$slug]);
}

// Fallback static content per slug
$staticGuides = [
    'blantyre-travel-guide' => [
        'city' => 'Blantyre', 'title' => 'Blantyre Travel Guide',
        'cover_image' => 'https://images.unsplash.com/photo-1612892483236-52d32a0e0ac1?w=1400&fit=crop&q=80',
        'summary' => 'Commercial capital, gateway to Mount Mulanje and Zomba Plateau.',
        'best_time' => 'May to October (dry season)',
        'travel_tips' => ['Always carry small change for matola rides','Drink bottled or purified water','Mosquito repellent is essential','Negotiate taxi fares before boarding'],
        'content' => '<p>Blantyre is the commercial heart of Malawi and a vibrant city with colonial history, bustling markets, and easy access to some of the country\'s most spectacular natural attractions.</p>
<h3>Getting Around</h3><p>Minibuses (matola) are the most common form of transport. Taxis are available but negotiate fares upfront. Ride-sharing through Quick Taxi is increasingly popular. The city is fairly compact - most central areas are walkable.</p>
<h3>Attractions</h3><ul><li><strong>St. Michael and All Angels Church</strong> - A beautiful Victorian church built in 1891 with local materials.</li><li><strong>Blantyre Market</strong> - Vibrant central market with crafts, fabrics, and food.</li><li><strong>Mandala House</strong> - One of the oldest buildings in Malawi, now a restaurant.</li><li><strong>Limbe</strong> - Neighboring town with tobacco auction floors and a botanical garden.</li></ul>
<h3>Day Trips</h3><p>Zomba Plateau (1 hour), Mount Mulanje (1.5 hours), Majete Wildlife Reserve (2 hours), and Cape Maclear on Lake Malawi (3 hours) are all excellent day trip or weekend destinations from Blantyre.</p>
<h3>Where to Eat</h3><p>The city offers everything from nsima and chambo at local joints to pizza and sushi at modern restaurants. The Shoprite area, Mandala, and Livingstone Ave have good options for most budgets.</p>',
    ],
    'lilongwe-city-guide' => [
        'city' => 'Lilongwe', 'title' => 'Lilongwe City Guide',
        'cover_image' => 'https://images.unsplash.com/photo-1547471080-7cc2caa01a7e?w=1400&fit=crop&q=80',
        'summary' => 'Political capital with vibrant Old Town and modern City Centre.',
        'best_time' => 'April to October',
        'travel_tips' => ['Old Town and City Centre are very spread out - use taxis or Quick Taxi','Area 47 and Area 10 have good supermarkets','Book accommodation in advance during major events'],
        'content' => '<p>Lilongwe is Malawi\'s political capital and has a fascinating dual character - the bustling, chaotic Old Town market area contrasts with the planned, spacious City Centre with wide boulevards and government buildings.</p>
<h3>Must Visit</h3><ul><li><strong>Lilongwe Wildlife Centre</strong> - Rehabilitates primates and other wildlife; excellent guided tours.</li><li><strong>Old Town Market</strong> - Vibrant and authentic, great for curios and fabrics.</li><li><strong>Area 10 Shopping Centre</strong> - Modern mall with restaurants, cinema, and shopping.</li><li><strong>Capital Hill</strong> - Impressive government complex in City Centre.</li></ul>
<h3>Nature Escapes</h3><p>Dzalanyama Forest Reserve is just 45 minutes from the city centre and offers excellent hiking and birdwatching. The Lilongwe River Nature Sanctuary in the city itself is a peaceful green retreat.</p>',
    ],
    'lake-malawi-mangochi-guide' => [
        'city' => 'Mangochi / Lake Malawi', 'title' => 'Lake Malawi & Mangochi Guide',
        'cover_image' => 'https://images.unsplash.com/photo-1504701954957-2010ec3bcec1?w=1400&fit=crop&q=80',
        'summary' => 'The Lake of Stars - beaches, water sports, and fresh chambo fish.',
        'best_time' => 'May to November',
        'travel_tips' => ['Ask locally before you swim: some shores carry bilharzia, so see a clinic if you feel unwell later','Sunscreen is essential','Fresh chambo fish is a must-try','Book accommodation in advance in December-January'],
        'content' => '<p>Lake Malawi, called the "Lake of Stars", stretches along Malawi\'s eastern border and is one of Africa\'s most spectacular lakes. It\'s a UNESCO World Heritage Site known for its extraordinary diversity of cichlid fish.</p>
<h3>Activities</h3><ul><li><strong>Snorkeling & Diving</strong> - Crystal clear water with hundreds of colorful cichlid species.</li><li><strong>Kayaking & Sailing</strong> - Explore the lake\'s inlets and rocky shores.</li><li><strong>Island Day Trips</strong> - Many resorts offer boat trips to nearby islands.</li><li><strong>Beach Relaxation</strong> - White sandy beaches with fresh lake water.</li></ul>
<h3>Getting There</h3><p>Mangochi is about 3.5 hours from Blantyre and 5 hours from Lilongwe. Regular buses and minibuses operate from both cities. Senga Bay (near Salima) is closer to Lilongwe and equally beautiful.</p>',
    ],
];

if (!$guide && isset($staticGuides[$slug])) {
    $guide = $staticGuides[$slug];
    $guide['is_static'] = true;
}

if ($guide) {
    $tips = $guide['travel_tips'] ?? [];
    if (is_string($tips)) $tips = json_decode($tips, true) ?: [];
    // "Mangochi / Lake Malawi" is searched as "Mangochi".
    $town = trim(explode('/', (string) ($guide['city'] ?? ''))[0]);
    $q = rawurlencode($town);
    uthenga_info_start((string) $guide['title'], (string) ($guide['summary'] ?? ''), 'tourism');
    if (!empty($guide['cover_image'])) echo '<img class="in-cover" src="' . e($guide['cover_image']) . '" alt="">';
    ?>
<div class="in-two">
  <div class="in-text"><?= strip_tags((string) ($guide['content'] ?? ''), '<p><h2><h3><ul><ol><li><strong><em><br>') ?>
    <?php if ($tips): ?><h3>Before you go</h3><ul><?php foreach ((array) $tips as $tip): ?><li><?= e((string) $tip) ?></li><?php endforeach; ?></ul><?php endif; ?></div>
  <aside>
    <?php if (!empty($guide['best_time'])): ?><section><h2>Best time to go</h2><p><?= e($guide['best_time']) ?></p></section><?php endif; ?>
    <section><h2>Book in <?= e($town) ?></h2><ul class="in-line"><li><a href="<?= BASE_URL ?>hotels.php?q=<?= $q ?>">Places to stay</a></li><li><a href="<?= BASE_URL ?>events.php?q=<?= $q ?>">Events</a></li><li><a href="<?= BASE_URL ?>tours.php?q=<?= $q ?>">Tours</a></li><li><a href="<?= BASE_URL ?>bus-tickets.php?to=<?= $q ?>">Buses</a></li></ul></section>
    <section><a class="btn btn-primary" href="<?= BASE_URL ?>trip-planner.php?to=<?= $q ?>">Plan a trip here</a></section>
  </aside>
</div>
<?php
    uthenga_info_end();
    exit;
}

$guides = dbQuery('SELECT slug, title, city, summary, cover_image FROM destination_guides WHERE is_active = 1 ORDER BY is_featured DESC, city ASC');
if (!$guides) foreach ($staticGuides as $key => $g) $guides[] = ['slug' => $key] + $g;
$regions = [];
foreach (uthenga_malawi_districts() as $d) $regions[$d['region']][] = $d;
uthenga_info_start('Every district in Malawi', 'What each place is like, and what you can book there.', 'tourism');
?>
<ul class="in-reads"><?php foreach ($guides as $g): ?><li><a href="<?= BASE_URL ?>destination-guide.php?slug=<?= rawurlencode((string) $g['slug']) ?>"><img src="<?= e((string) $g['cover_image']) ?>" alt="" loading="lazy"><span><strong><?= e($g['title']) ?></strong><?= e((string) $g['summary']) ?></span></a></li><?php endforeach; ?></ul>
<?php foreach ($regions as $region => $list): ?><section class="in-region"><h2><?= e($region) ?></h2><ul>
  <?php foreach ($list as $d): $q = rawurlencode((string) $d['district']); ?><li><strong><?= e($d['district']) ?></strong><p><?= e($d['summary']) ?></p><a href="<?= BASE_URL ?>ai/chat.php?q=<?= rawurlencode('What can I book in ' . $d['district'] . '?') ?>">What is on sale</a><a href="<?= BASE_URL ?>trip-planner.php?to=<?= $q ?>">Plan a trip</a></li><?php endforeach; ?></ul></section>
<?php endforeach;
uthenga_info_end();
