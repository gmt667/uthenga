<?php
require_once __DIR__ . '/includes/info_page.php';
uthenga_info_start('Privacy');
?>
<div class="in-text">
  <h2>What we collect</h2><p>Only what we need to run accounts, bookings, the approval of businesses, and requests for help.</p>
  <h2>What we use it for</h2><p>We use a customer's details to handle their orders and send news about them. We use a business's documents to approve it and to meet the law.</p>
  <h2>Uthenga AI</h2><p>It answers what you type and remembers your last question until you leave. When it has no answer, or you say an answer is wrong, we keep the question without your name, email or phone number, so that our team can put it right. General questions may be looked up on Wikipedia. Do not type passwords or card numbers.</p>
  <h2>Videos</h2><p>Videos beside events and places come from YouTube. Their pictures load from YouTube, and when you press play YouTube shows the video and follows its own privacy rules.</p>
  <h2>Questions</h2><p>To ask how we handle your information, write to <a href="mailto:<?= e(SUPPORT_EMAIL) ?>"><?= e(SUPPORT_EMAIL) ?></a>.</p>
</div>
<?php uthenga_info_end();
