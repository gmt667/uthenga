<?php
/** Search everything on the marketplace at once. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/public_components.php';

$query = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
$sections = [];
if ($query !== '') {
    $sections = array_filter([
        'Events' => marketplace_fetch_events($query, 24, false),
        'Stays' => marketplace_fetch_properties($query, 24, false),
        'Transport' => marketplace_fetch_transport_routes($query, 24, false),
        'Tours' => marketplace_fetch_tours($query, 24, false),
    ]);
}
$total = array_sum(array_map('count', $sections));
$pageTitle = $query !== '' ? 'Results for ' . $query : 'Search';
$activeNav = '';
require_once __DIR__ . '/includes/header.php';
?>
<section class="ut-section">
  <div class="ut-wrap">
    <h1 class="ut-title"><?= $query !== '' ? e($query) : 'Search Uthenga' ?></h1>
    <form class="ut-search" role="search">
      <label class="sr-only" for="q">Search</label>
      <input class="form-control" id="q" name="q" type="search" value="<?= e($query) ?>" placeholder="A place, an artist, a lodge, a route">
      <button class="btn btn-primary" type="submit">Search</button>
    </form>
    <?php if ($query !== '' && !$total): ?>
      <p class="ut-empty">Nothing matches "<?= e($query) ?>" yet. Try a nearby town, or browse <a href="<?= BASE_URL ?>events.php">events</a>, <a href="<?= BASE_URL ?>hotels.php">stays</a> and <a href="<?= BASE_URL ?>bus-tickets.php">buses</a>.</p>
    <?php endif; ?>
    <?php foreach ($sections as $label => $items): ?>
      <h2 class="ut-subhead"><?= e($label) ?></h2>
      <ul class="ut-results">
        <?php foreach ($items as $item): ?>
        <li><a href="<?= e($item['detail_url']) ?>"><img src="<?= e($item['image']) ?>" alt="" loading="lazy"><span><strong><?= e($item['title']) ?></strong><span><?= e($item['location']) ?></span></span><b><?= e($item['price_label']) ?></b></a></li>
        <?php endforeach; ?>
      </ul>
    <?php endforeach; ?>
  </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
