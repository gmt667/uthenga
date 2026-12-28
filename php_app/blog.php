<?php
/** Travel stories, newest first. */
require_once __DIR__ . '/includes/info_page.php';
$posts = dbQuery('SELECT * FROM blog_posts ORDER BY post_date DESC, created_at DESC');
uthenga_info_start('Travel stories', 'Places in Malawi, written by people who go there.', 'tourism');
if (!$posts): ?><p>No stories yet. <a href="<?= BASE_URL ?>tourism.php">See the places on the map</a>.</p><?php else: ?>
<ul class="in-reads"><?php foreach ($posts as $p): ?><li><a href="<?= BASE_URL ?>blog-post.php?id=<?= rawurlencode((string) $p['id']) ?>"><img src="<?= e($p['image']) ?>" alt="" loading="lazy"><span><strong><?= e($p['title']) ?></strong><?= e($p['excerpt']) ?><small><?= e($p['author']) ?>, <?= e(date('j F Y', strtotime((string) $p['post_date']))) ?></small></span></a></li><?php endforeach; ?></ul>
<?php endif;
uthenga_info_end();
