/* Homepage behaviour: finder tabs, gig-guide filter, sponsored slot. */
(function () {
  'use strict';

  // Posters in the hero slide on by themselves every 10 seconds. They wait while someone is on them, then carry on.
  var hero = document.querySelector('[data-posters]');
  var picks = hero ? hero.querySelectorAll('.ut-bill__pick button') : [];
  if (picks.length > 1) {
    var bill = hero.querySelector('.ut-bill'), slides = hero.querySelectorAll('.ut-bill__stage > li'), washes = hero.querySelectorAll('.ut-hero__wash > *'), toggle = hero.querySelector('.ut-bill__pause');
    var WAIT = 10000, at = 0, timer, over = false, within = false, off = false, film = false;
    var show = function (next, back) {
      next = (next + picks.length) % picks.length;
      if (next === at) return;
      for (var i = 0; i < picks.length; i++) {
        slides[i].className = i === at ? 'is-out' : i === next ? 'is-in' : '';
        slides[i].hidden = i !== next;
        washes[i].classList.toggle('is-on', i === next);
        picks[i].setAttribute('aria-pressed', String(i === next));
      }
      bill.classList.toggle('is-back', !!back);
      at = next;
      var row = picks[at].parentNode; row.scrollLeft = picks[at].offsetLeft - row.offsetLeft - (row.clientWidth - picks[at].offsetWidth) / 2;
    };
    // Each poster gets its full 10 seconds, counted again after any pause or choice.
    var run = function () {
      clearInterval(timer);
      if (!off && !over && !within && !film && !document.hidden) timer = setInterval(function () { show(at + 1); }, WAIT);
    };
    Array.prototype.forEach.call(picks, function (button, i) { button.addEventListener('click', function () { show(i, i < at); run(); }); });
    bill.addEventListener('pointerenter', function (e) { if (e.pointerType === 'mouse') { over = true; run(); } });
    bill.addEventListener('pointerleave', function () { over = false; run(); });
    bill.addEventListener('focusin', function (e) { within = e.target !== toggle && e.target.matches(':focus-visible'); run(); });
    bill.addEventListener('focusout', function () { within = false; run(); });
    document.addEventListener('visibilitychange', run);
    document.addEventListener('ut-video', function (e) { film = e.detail; run(); });
    toggle.hidden = false;
    toggle.addEventListener('click', function () {
      off = !off;
      toggle.classList.toggle('is-off', off);
      toggle.setAttribute('aria-label', off ? 'Start the slideshow' : 'Stop the slideshow');
      toggle.title = toggle.getAttribute('aria-label');
      run();
    });
    run();
  }

  document.querySelectorAll('[data-finder]').forEach(function (finder) {
    var tabs = Array.prototype.slice.call(finder.querySelectorAll('[role="tab"]'));
    function select(tab, focus) {
      tabs.forEach(function (item) {
        var on = item === tab;
        item.setAttribute('aria-selected', on);
        item.tabIndex = on ? 0 : -1;
        document.getElementById(item.getAttribute('aria-controls')).hidden = !on;
      });
      if (focus) tab.focus();
    }
    tabs.forEach(function (tab, index) {
      tab.addEventListener('click', function () { select(tab); });
      tab.addEventListener('keydown', function (event) {
        var step = { ArrowRight: 1, ArrowLeft: -1 }[event.key];
        if (!step) return;
        event.preventDefault();
        select(tabs[(index + step + tabs.length) % tabs.length], true);
      });
    });
    // Blank fields only make long, meaningless addresses.
    finder.querySelectorAll('form').forEach(function (form) {
      form.addEventListener('submit', function () {
        form.querySelectorAll('input,select').forEach(function (field) { if (!field.value) field.disabled = true; });
        setTimeout(function () { form.querySelectorAll('[disabled]').forEach(function (field) { field.disabled = false; }); }, 500);
      });
    });
  });

  var gigs = document.querySelector('[data-gigs]');
  if (gigs) {
    var visible = 8;
    var rows = Array.prototype.slice.call(gigs.children);
    var filter = function (group) {
      var shown = 0;
      rows.forEach(function (row) {
        var match = group ? row.dataset.groups.split(' ').indexOf(group) !== -1 : !('extra' in row.dataset);
        row.hidden = !match || shown >= visible;
        if (match) shown++;
      });
    };
    document.querySelectorAll('[data-group]').forEach(function (button) {
      button.addEventListener('click', function () {
        document.querySelectorAll('[data-group]').forEach(function (other) { other.setAttribute('aria-pressed', other === button); });
        filter(button.dataset.group);
      });
    });
    filter('');
  }

  var promo = document.querySelector('[data-promo]');
  if (promo) {
    var base = (document.querySelector('meta[name="base-url"]') || {}).content || '/';
    fetch(base + 'api/get_active_popup.php').then(function (r) { return r.json(); }).then(function (data) {
      var item = data && data.items && data.items[0];
      if (!item || !item.title) return;
      promo.querySelector('[data-promo-title]').textContent = item.title;
      promo.querySelector('[data-promo-text]').textContent = item.description || '';
      var link = promo.querySelector('[data-promo-link]');
      if (/^(https?:\/\/|\/)/i.test(item.cta_url || '')) { link.href = item.cta_url; link.textContent = item.cta_text || 'Learn more'; } else { link.hidden = true; }
      var image = promo.querySelector('[data-promo-image]');
      if (item.image_url) { image.src = item.image_url; image.hidden = false; }
      promo.hidden = false;
    }).catch(function () {});
  }
})();
