/* The three service consoles share one phone menu: the sidebar slides in over the page. */
(function () {
  'use strict';
  var side = document.querySelector('.acc-sidebar, .ecc-sidebar, .boc-sidebar'), head = document.querySelector('.acc-header-left, .boc-header-left');
  if (!side || !head) return;
  var button = document.createElement('button'), shade = document.createElement('div');
  side.id = side.id || 'console-side';
  button.type = 'button'; button.className = 'cs-menu'; button.setAttribute('aria-label', 'Menu'); button.setAttribute('aria-expanded', 'false'); button.setAttribute('aria-controls', side.id);
  button.innerHTML = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>';
  shade.className = 'cs-shade';
  head.prepend(button); document.body.append(shade);
  function set(open) { document.body.classList.toggle('is-menu', open); button.setAttribute('aria-expanded', String(open)); if (open) (side.querySelector('a, button') || side).focus({ preventScroll: true }); }
  button.addEventListener('click', function () { set(!document.body.classList.contains('is-menu')); });
  shade.addEventListener('click', function () { set(false); });
  side.addEventListener('click', function (e) { if (e.target.closest('a, button')) set(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && document.body.classList.contains('is-menu')) { set(false); button.focus(); } });
})();
