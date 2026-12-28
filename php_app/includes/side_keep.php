<?php /** Opening a page must not throw the side menu back to the top. Runs before the menu is painted, so nothing jumps. */ ?>
<script>(function () {
  var nav = document.querySelector('#vw-side nav'), key = 'uthenga-side:' + nav.getAttribute('aria-label'), at = null;
  try { at = sessionStorage.getItem(key); } catch (e) { /* private mode */ }
  if (at !== null) nav.scrollTop = +at;
  var here = nav.querySelector('[aria-current]');
  if (here) { var n = nav.getBoundingClientRect(), h = here.getBoundingClientRect(); if (h.top < n.top || h.bottom > n.bottom) nav.scrollTop += h.top - n.top - n.height / 2; }
  var keep = function () { try { sessionStorage.setItem(key, nav.scrollTop); } catch (e) { /* private mode */ } };
  nav.addEventListener('scroll', keep, { passive: true }); nav.addEventListener('click', keep); addEventListener('pagehide', keep);
  // Over the name or Sign out, the wheel moves the links too, never the page behind.
  document.getElementById('vw-side').addEventListener('wheel', function (e) { if (!nav.contains(e.target) && !e.ctrlKey) { e.preventDefault(); nav.scrollTop += e.deltaY; } }, { passive: false });
})();</script>
