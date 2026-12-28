<?php
/** One travel story. */
require_once __DIR__ . '/includes/info_page.php';
$post = dbQueryOne('SELECT * FROM blog_posts WHERE id = ?', [trim(is_string($_GET['id'] ?? null) ? $_GET['id'] : '')]);
if (!$post) { http_response_code(404); uthenga_info_start('That story is gone', '', 'tourism'); echo '<p class="in-line"><a href="' . BASE_URL . 'blog.php">See all stories</a></p>'; uthenga_info_end(); exit; }
$more = dbQuery('SELECT * FROM blog_posts WHERE id <> ? ORDER BY post_date DESC LIMIT 2', [$post['id']]);
uthenga_info_start((string) $post['title'], '', 'tourism');
?>
<p class="in-by"><?= e($post['author']) ?>, <?= e(date('j F Y', strtotime((string) $post['post_date']))) ?></p>
<img class="in-cover" src="<?= e($post['image']) ?>" alt="">
<div class="in-text"><?= nl2br(e($post['content'])) ?></div>
<?php if ($more): ?><section class="in-region"><h2>Read next</h2><div class="in-reads"><?php foreach ($more as $p): ?><a href="<?= BASE_URL ?>blog-post.php?id=<?= rawurlencode((string) $p['id']) ?>"><img src="<?= e($p['image']) ?>" alt="" loading="lazy"><span><strong><?= e($p['title']) ?></strong><?= e($p['excerpt']) ?></span></a><?php endforeach; ?></div></section><?php endif;
uthenga_info_end();
