<?php
/**
 * The old single-page workspace lived here behind "#" addresses. Each part has
 * its own page now, so old links and bookmarks are sent to the right one.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/auth_shell.php';
header('Cache-Control: no-store');
$pages = ['driver' => 'vendor/taxi.php', 'planner' => 'trip-planner.php', 'trips' => 'dashboard.php', 'vendor' => 'vendor/dashboard.php', 'service' => 'vendor/dashboard.php', 'accommodation' => 'vendor/accommodation-control-center.php', 'admin' => 'admin/dashboard.php'];
uthenga_auth_card('This page has moved'); ?>
  <p>Uthenga AI, our travel assistant, has a new home. So do trip plans, tickets and business tools.</p>
  <a class="btn btn-primary btn-lg" id="moved" href="<?= BASE_URL ?>ai/chat.php">Continue</a>
  <script>(function () { var to = <?= json_encode($pages, JSON_UNESCAPED_SLASHES) ?>[location.hash.replace(/^#\/?/, '').split(/[/?]/)[0]] || 'ai/chat.php'; location.replace(<?= json_encode(BASE_URL) ?> + to); })();</script>
<?php uthenga_auth_end();
