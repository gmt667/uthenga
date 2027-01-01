<?php
require_once __DIR__ . '/includes/info_page.php';
uthenga_info_start('Privacy');
?>
<div class="in-text">
  <h2>What we collect</h2><p>Only what we need to run accounts, bookings, the approval of businesses, and requests for help.</p>
  <h2>What we use it for</h2><p>We use a customer's details to handle their orders and send news about them. We use a business's documents to check who runs it and to meet the law.</p>
  <h2>Papers and photos of business owners</h2><p>When you open a business we ask for its registration certificate, your ID, its place on the map and three photos of your face. People in our review team compare them; no machine recognises your face. They are encrypted on our server, only that team can open them, and each time is written down. If we turn a business down, its papers are deleted after 90 days. To have yours deleted, write to us.</p>
  <h2>Pictures on the site</h2><p>Pictures that businesses add are checked for nudity, violence and self-harm before anyone sees them. A checking service run by OpenAI may be sent a smaller copy of the picture, without your name. We never send it your papers or the photos of your face.</p>
  <h2>Uthenga AI</h2><p>It answers what you type and remembers your last question until you leave. When it has no answer, or you say an answer is wrong, we keep the question without your name, email or phone number, so that our team can put it right. General questions may be looked up on Wikipedia. Do not type passwords or card numbers.</p>
  <h2>Videos</h2><p>Videos beside events and places come from YouTube. Their pictures load from YouTube, and when you press play YouTube shows the video and follows its own privacy rules.</p>
  <h2>Questions</h2><p>To ask how we handle your information, write to <a href="mailto:<?= e(SUPPORT_EMAIL) ?>"><?= e(SUPPORT_EMAIL) ?></a>.</p>
</div>
<?php uthenga_info_end();
