<?php
/**
 * Uthenga — public navigation. Administration is a separate site and is never
 * linked from here.
 */
require_once __DIR__ . '/../config.php';

$navRole = $_SESSION['user_role'] ?? '';
$navIsCustomer = isLoggedIn() && $navRole === ROLE_CUSTOMER;
$navIsVendor = isLoggedIn() && in_array($navRole, VENDOR_ROLES, true);
$navName = trim(explode(' ', (string) ($_SESSION['user_name'] ?? ''))[0]) ?: 'Account';
$navActive = $activeNav ?? '';
$navItems = [
    ['transport', 'bus-tickets.php', 'Buses'],
    ['quick-travel', 'mbanda/index.php', 'Taxis'],
    ['events', 'events.php', 'Events'],
    ['stays', 'hotels.php', 'Stays'],
    ['tourism', 'tourism.php', 'Tours'],
    ['shop', 'shop.php', 'Shop'],
    ['ai', 'ai/chat.php', 'Ask Amai'],
];
?>
<nav class="ut-nav" aria-label="Main" id="main-navbar">
  <div class="ut-wrap ut-nav__bar">
    <?php $logoSize = 'md'; $logoLink = true; $logoHref = BASE_URL; require __DIR__ . '/logo.php'; ?>
    <ul class="ut-nav__links" id="site-links">
      <?php foreach ($navItems as [$key, $path, $label]): ?>
        <li><a href="<?= BASE_URL . $path ?>" <?= $navActive === $key ? 'aria-current="page"' : '' ?>><?= e($label) ?></a></li>
      <?php endforeach; ?>
      <?php if (!isLoggedIn()): ?>
        <li class="ut-nav__extra"><a href="<?= BASE_URL ?>login.php">Sign in</a></li>
        <li class="ut-nav__extra"><a href="<?= BASE_URL ?>vendor/register.php">List your business</a></li>
      <?php endif; ?>
    </ul>
    <div class="ut-nav__side">
      <button type="button" class="btn theme-toggle" data-theme-toggle aria-label="Switch between light and dark" aria-pressed="false">
        <span class="theme-toggle-icon" aria-hidden="true"><?= uthenga_public_icon_svg(uthenga_theme_preference() === 'dark' ? 'moon' : 'sun') ?></span>
        <span class="theme-toggle-label"></span>
      </button>
      <?php if ($navIsCustomer || $navIsVendor): ?>
        <details class="ut-menu">
          <summary><b><?= e(mb_strtoupper(mb_substr($navName, 0, 1))) ?></b><span><?= e($navName) ?></span></summary>
          <div>
            <?php foreach ($navIsCustomer
                ? ['dashboard.php' => 'My dashboard', 'bookings.php' => 'Bookings and tickets', 'mbanda/my_bookings.php' => 'My rides', 'shop-orders.php' => 'Shop orders', 'payment-history.php' => 'Payments', 'profile.php' => 'Profile']
                : ['vendor/dashboard.php' => 'Business dashboard', 'vendor/business-listing.php' => 'My listing', 'vendor/payment-settings.php' => 'Payout details', 'profile.php' => 'Profile'] as $path => $label): ?>
              <a href="<?= BASE_URL . $path ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
            <a href="<?= BASE_URL ?>logout.php">Sign out</a>
          </div>
        </details>
      <?php else: ?>
        <a class="btn btn-secondary ut-hide-small" href="<?= BASE_URL ?>login.php" id="nav-login">Sign in</a>
        <a class="btn btn-primary" href="<?= BASE_URL ?>register.php" id="nav-register">Join</a>
      <?php endif; ?>
      <button type="button" class="ut-nav__burger" aria-expanded="false" aria-controls="site-links" aria-label="Menu">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M3 7h18M3 12h18M3 17h18"/></svg>
      </button>
    </div>
  </div>
</nav>
<script>
(function () {
  var nav = document.getElementById('main-navbar'), burger = nav.querySelector('.ut-nav__burger'), menu = nav.querySelector('.ut-menu');
  function toggle(open) { nav.classList.toggle('is-open', open); burger.setAttribute('aria-expanded', open); }
  burger.addEventListener('click', function () { toggle(!nav.classList.contains('is-open')); });
  document.addEventListener('click', function (event) {
    if (!nav.contains(event.target)) toggle(false);
    if (menu && !menu.contains(event.target)) menu.removeAttribute('open');
  });
  document.addEventListener('keydown', function (event) {
    if (event.key !== 'Escape') return;
    if (nav.classList.contains('is-open')) { toggle(false); burger.focus(); }
    if (menu && menu.open) { menu.open = false; menu.querySelector('summary').focus(); }
  });
})();
</script>
