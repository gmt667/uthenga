<?php
/** Ask Amai: a question in, real things to book out. */
require_once __DIR__ . '/../config.php';
$pageTitle = 'Ask Amai';
$activeNav = 'tourism';
$pageStyles = ['assets/css/amai.css'];
define('SKIP_AI_WIDGET', true);
$first = mb_substr(trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : ''), 0, 400);
require_once __DIR__ . '/../includes/header.php';
?>
<div class="am-page" id="amai" data-first="<?= e($first) ?>">
  <div class="am-talk" id="am-talk" role="log" aria-live="polite">
    <div class="am-hello"><h1>Where to, and what for?</h1><p>I am Amai. Ask me in your own words and I will look through every event, room, bus seat and tour on sale.</p>
      <ul><?php foreach (['What is on this weekend?', 'A lodge by the lake under 150,000 a night', 'Buses from Lilongwe to Blantyre tomorrow', 'Plan 3 days in Mangochi for two'] as $q): ?><li><button type="button" data-ask><?= e($q) ?></button></li><?php endforeach; ?></ul></div>
  </div>
  <form class="am-ask" id="am-form"><label class="sr-only" for="am-q">Your question</label><input id="am-q" maxlength="400" autocomplete="off" placeholder="Ask about a place, a date or a budget" required><button class="btn btn-primary">Ask</button></form>
</div>
<?php $pageFooterScripts = ['assets/js/amai.js'];
require_once __DIR__ . '/../includes/footer.php';
