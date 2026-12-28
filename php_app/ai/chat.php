<?php
/** Uthenga AI: a question in, real things to book out. */
require_once __DIR__ . '/../config.php';
$pageTitle = 'Uthenga AI';
$activeNav = 'tourism';
$pageStyles = ['assets/css/amai.css'];
define('SKIP_AI_WIDGET', true);
$first = mb_substr(trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : ''), 0, 400);
require_once __DIR__ . '/../includes/header.php';
?>
<div class="am-page" id="amai" data-first="<?= e($first) ?>">
  <div class="am-talk" id="am-talk" role="log" aria-live="polite">
    <div class="am-hello"><h1>Where to, and what for?</h1><p>I am Uthenga AI. Ask in your own words. I look up what is on sale, what is on around Malawi and what our shop charges, and I know the country's towns, parks and beaches. If I cannot find a price, I tell you.</p>
      <ul><?php foreach (['What is on this weekend?', 'Best beaches in Malawi', 'Price of Malawi Gin', 'Buses from Lilongwe to Blantyre tomorrow'] as $q): ?><li><button type="button" data-ask><?= e($q) ?></button></li><?php endforeach; ?></ul></div>
  </div>
  <form class="am-ask" id="am-form"><label class="sr-only" for="am-q">Your question</label><input id="am-q" maxlength="400" autocomplete="off" placeholder="Ask about a place, a date or a budget" required><button class="btn btn-primary">Ask</button></form>
</div>
<?php $pageFooterScripts = ['assets/js/amai.js'];
require_once __DIR__ . '/../includes/footer.php';
