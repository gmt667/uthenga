<?php require_once __DIR__ . '/../config.php'; ?>
</main>

<footer class="ut-foot">
  <div class="ut-wrap">
    <div class="ut-foot__grid">
      <div>
        <img src="<?= BASE_URL ?>assets/images/logo-dark.png" alt="Uthenga" loading="lazy">
        <p>Tickets, rooms, buses, taxis, tours and drinks across Malawi, in one place.</p>
        <?= ut_social_row() ?>
      </div>
      <nav aria-label="Book"><h2>Book</h2><ul>
        <li><a href="<?= BASE_URL ?>events.php">Events</a></li><li><a href="<?= BASE_URL ?>hotels.php">Accommodation</a></li><li><a href="<?= BASE_URL ?>transport.php">Transport</a></li><li><a href="<?= BASE_URL ?>shop.php">Shop</a></li><li><a href="<?= BASE_URL ?>tourism.php">Tourism</a></li><li><a href="<?= BASE_URL ?>ai.php">Uthenga AI</a></li>
      </ul></nav>
      <nav aria-label="Uthenga"><h2>Uthenga</h2><ul>
        <li data-install><a href="<?= BASE_URL ?>install.php">Get the app</a></li><li><a href="<?= BASE_URL ?>about.php">About us</a></li><li><a href="<?= BASE_URL ?>vendor/register.php">List your business</a></li><li><a href="<?= BASE_URL ?>destination-guide.php">District guides</a></li><li><a href="<?= BASE_URL ?>blog.php">Travel stories</a></li><li><a href="<?= BASE_URL ?>terms.php">Terms</a></li><li><a href="<?= BASE_URL ?>privacy.php">Privacy</a></li>
      </ul></nav>
      <div><h2>Help</h2><ul>
        <li><a href="<?= BASE_URL ?>support.php">Help centre</a></li><li><a href="<?= BASE_URL ?>faq.php">Common questions</a></li><li><a href="<?= BASE_URL ?>newsletter.php">News by email</a></li><li><a href="mailto:<?= e(SUPPORT_CONTACT['email']) ?>"><?= e(SUPPORT_CONTACT['email']) ?></a></li><li><a href="tel:<?= e(preg_replace('/[^+0-9]/', '', str_replace('(0)', '', SUPPORT_CONTACT['phone']))) ?>"><?= e(SUPPORT_CONTACT['phone']) ?></a></li><?php if (SUPPORT_CONTACT['phone_alt'] !== ''): ?><li><a href="tel:<?= e(preg_replace('/[^+0-9]/', '', str_replace('(0)', '', SUPPORT_CONTACT['phone_alt']))) ?>"><?= e(SUPPORT_CONTACT['phone_alt']) ?></a></li><?php endif; ?>
      </ul></div>
    </div>
    <div class="ut-foot__end"><span>&copy; <?= date('Y') ?> <?= APP_NAME ?></span><?php if (($usdRate = (float) getSetting('usd_mwk_rate', 0)) > 0): ?><span data-no-usd>Dollar prices are worked out at MK <?= number_format($usdRate) ?> to one US dollar</span><?php endif; ?><span>Developed by <a href="https://giantplus-mw.com/" target="_blank" rel="noopener">GiantPlus</a> in Malawi</span></div>
  </div>
</footer>

<script src="<?= BASE_URL ?>assets/js/main.js?v=<?= uthenga_asset_version('assets/js/main.js') ?>"></script>
<script src="<?= BASE_URL ?>assets/js/availability.js?v=<?= uthenga_asset_version('assets/js/availability.js') ?>"></script>
<?php foreach (($pageFooterScripts ?? []) as $footerScript): ?><script src="<?= BASE_URL . e($footerScript) ?>?v=<?= uthenga_asset_version($footerScript) ?>"></script>
<?php endforeach; ?>

<!-- Floating WhatsApp Button -->
<?php if (!defined('SKIP_AI_WIDGET')): ?>
<style>
  .wa-fab {
    position: fixed;
    bottom: 1.5rem;
    right: 1.5rem;
    z-index: 1000;
    width: 58px;
    height: 58px;
    border-radius: 50%;
    background: #25D366;
    border: none;
    color: #fff;
    cursor: pointer;
    box-shadow: 0 8px 24px rgba(37,211,102,.45);
    transition: transform .25s, box-shadow .25s;
    display: flex;
    align-items: center;
    justify-content: center;
    text-decoration: none;
  }
  .wa-fab:hover {
    transform: scale(1.1);
    box-shadow: 0 14px 36px rgba(37,211,102,.65);
    animation: none;
    background: #20ba59;
  }
  .wa-fab svg {
    width: 32px;
    height: 32px;
    fill: #fff;
    display: block;
  }
  .wa-fab-label {
    position: fixed;
    bottom: 4.4rem;
    right: 1.5rem;
    z-index: 999;
    background: #1a1a2e;
    border: 1px solid rgba(37,211,102,.4);
    color: #fff;
    font-size: .78rem;
    font-weight: 600;
    padding: .3rem .75rem;
    border-radius: 100px;
    pointer-events: none;
    opacity: 0;
    transform: translateY(6px);
    transition: all .25s;
    white-space: nowrap;
    font-family: inherit;
  }
  .wa-fab:hover ~ .wa-fab-label { opacity: 1; transform: translateY(0); }
  @keyframes wa-pulse {
    0%, 100% { box-shadow: 0 8px 24px rgba(37,211,102,.45); }
    50%       { box-shadow: 0 8px 32px rgba(37,211,102,.75), 0 0 0 8px rgba(37,211,102,.12); }
  }
  @media (max-width: 480px) {
    .wa-fab { bottom: 1rem; right: 1rem; }
    .wa-fab-label { right: 1rem; bottom: 4rem; }
  }
</style>

<a class="wa-fab"
   id="wa-fab"
   href="https://wa.me/265885362150"
   target="_blank"
   rel="noopener noreferrer"
   aria-label="Chat with us on WhatsApp"
   title="Chat on WhatsApp">
  <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true">
    <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/>
  </svg>
</a>

<?php endif; ?>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/uthenga-payment.css?v=<?= uthenga_asset_version('assets/css/uthenga-payment.css') ?>">
<?php require_once __DIR__ . '/payment_modal.php'; ?>

<?php if (empty($documentStarted)): ?>
<script>(function () { function line() { document.querySelectorAll('.ev-kinds nav, .ev-subs').forEach(function (row) { var on = row.querySelector('[aria-current]'); if (on && row.scrollWidth > row.clientWidth) row.scrollLeft = on.offsetLeft - row.offsetLeft - 16; }); } line(); if (document.fonts && document.fonts.ready) document.fonts.ready.then(line); })();</script>
</body>
</html>
<?php endif; ?>


