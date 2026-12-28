<?php
require_once __DIR__ . '/includes/info_page.php';
uthenga_info_start('Terms');
?>
<div class="in-text">
  <h2>Your account</h2><p>Give us correct details and follow the rules of the site. We may suspend an account that breaks them or abuses the service.</p>
  <h2>Bookings and businesses</h2><p>We may review bookings, and the approval of any business, for security and to meet the law.</p>
  <h2>Agreeing to this</h2><p>By using Uthenga you agree to these terms and to the conditions shown when you book.</p>
  <h2>Questions</h2><p>Write to <a href="mailto:<?= e(SUPPORT_EMAIL) ?>"><?= e(SUPPORT_EMAIL) ?></a>.</p>
</div>
<?php uthenga_info_end();
