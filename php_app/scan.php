<?php
/** Camera scanner for Uthenga payment codes. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/auth_check.php';
requireCustomer();
require_once __DIR__ . '/includes/dashboard_shell.php';
renderDashboardChromeStart(['title' => 'Scan to pay', 'active' => 'scan.php', 'scripts' => ['assets/js/vendor/jsQR.min.js', 'assets/js/scan-to-pay.js']]);
?>
<div class="ut-wrap cx-page sc-page">
  <section>
    <h1>Scan to pay</h1>
    <p class="cx-lede">Point your camera at the Uthenga code the business shows you. You see who you are paying, and how much, before any money moves.</p>
    <button type="button" class="btn btn-primary" id="sc-start">Open camera</button>
    <p class="sc-status" id="sc-status" role="status"></p>
    <p><label class="ut-link" for="sc-file">Use a picture of the code instead</label><input class="sr-only" type="file" id="sc-file" accept="image/*"></p>
  </section>
  <div class="sc-view" id="sc-view" data-pay="<?= e(rtrim(PUBLIC_BASE_URL, '/')) ?>/pay.php"><video id="sc-video" playsinline muted hidden></video></div>
</div>
<?php renderDashboardChromeEnd();
