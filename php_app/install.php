<?php
/** Getting Uthenga as an app: one button where the browser can do it, and plain steps where it cannot. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/info_page.php';
$pageDescription = 'Put Uthenga on your phone or computer. It opens from its own icon and tells you when something happens.';
uthenga_info_start('Get the app');
$steps = [
    'android' => ['Android phone', ['Open uthenga.co in Chrome, Edge or Samsung Internet.', 'Tap the menu, the three dots or lines.', 'Tap “Install app” or “Add to Home screen”.', 'Uthenga is now with your other apps.']],
    'iphone' => ['iPhone and iPad', ['Open uthenga.co in Safari.', 'Tap Share, the square with an arrow pointing up. In newer versions it is behind the three dots.', 'Tap “Add to Home Screen”, then “Add”.', 'Open Uthenga from its new icon. Only then can it notify you when it is closed.']],
    'computer' => ['Windows, Mac and Linux', ['Open uthenga.co in Chrome or Edge.', 'Click the install icon at the right end of the address bar. You can also open the menu and look for “Install Uthenga”.', 'It opens in its own window, and you find it in the Start menu or with your apps.', 'In Safari on a Mac, open the File menu and choose “Add to Dock”. Firefox on a computer may not offer it, so use Chrome or Edge.']],
];
?>
<div class="ap-top"><img src="<?= BASE_URL ?>assets/images/app/icon-192.png" alt="" width="112" height="112"><div>
  <p class="ap-lead">Uthenga opens from its own icon, on your phone and on your computer. It is small, it is free, and there is nothing to download from a shop.</p>
  <p id="ap-go"><button type="button" class="btn btn-primary" id="ap-install" hidden>Install Uthenga</button> <span id="ap-say" role="status">Follow the steps for your device below.</span></p></div></div>
<div class="ap-steps"><?php foreach ($steps as $k => [$name, $list]): ?><section data-device="<?= $k ?>"><h2><?= $name ?></h2><ol><?php foreach ($list as $s): ?><li><?= e($s) ?></li><?php endforeach; ?></ol></section><?php endforeach; ?></div>
<section class="ap-ring"><h2>Let it ring</h2><p>Sign in, press the bell at the top of the page, and choose a tone. Under “When Uthenga is closed”, press Turn on. You then hear about new sales, bookings, payments and orders without having Uthenga open.</p><p><?php if (isLoggedIn()): ?>Your bell is at the top of this page.<?php else: ?><a class="btn btn-secondary" href="<?= BASE_URL ?>login.php">Sign in</a><?php endif; ?></p></section>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var A = window.UthengaApp, b = document.getElementById('ap-install'), say = document.getElementById('ap-say'); if (!A) return;
  var mine = A.apple ? 'iphone' : (/Android/.test(navigator.userAgent) ? 'android' : 'computer'), first = document.querySelector('[data-device="' + mine + '"]'); first.classList.add('is-yours'); first.parentNode.prepend(first);
  A.whenReady(function (done) { b.hidden = !A.can(); if (done || A.installed) { b.hidden = true; say.textContent = 'Uthenga is installed on this device.'; } else say.textContent = A.can() ? '' : 'Follow the steps for your device below.'; });
  b.addEventListener('click', function () { A.install(); });
});
</script>
<?php uthenga_info_end();
