/* Homepage behaviour: finder tabs, gig-guide filter, sponsored slot. */
(function () {
  'use strict';

  // The photo behind the headline and the poster beside it move on together every 10 seconds. They wait while someone is on
  // the poster, then carry on.
  var hero = document.querySelector('[data-posters]');
  var all = function (sel) { return hero ? Array.prototype.slice.call(hero.querySelectorAll(sel)) : []; };
  var picks = all('.ut-bill__pick button'), photos = all('.ut-hero__photos picture'), credits = all('.ut-hero__credit p');
  var count = picks.length > 1 ? picks.length : photos.length;

  // Only the first photo comes with the page. Each of the others is fetched one turn before it is needed, and is shown only
  // when it has really arrived, so nobody on a slow line looks at a half-drawn picture. Someone saving data gets just the first.
  var thrifty = navigator.connection && navigator.connection.saveData, seen = 0;
  var fetchPhoto = function (i) {
    var box = photos[i], img = box && box.querySelector('img');
    if (!img || !img.dataset.laterSrc || thrifty) return;
    Array.prototype.forEach.call(box.querySelectorAll('source'), function (s) { s.srcset = s.dataset.laterSrcset; });
    img.src = img.dataset.laterSrc; delete img.dataset.laterSrc;
  };
  // The page comes with the photos in an order of this visitor's own, those not seen yet first. This notes each one shown, so
  // the next visit carries on with others.
  var notePhoto = function () {
    var box = photos[seen]; if (!box) return;
    var had = (document.cookie.match(/(?:^|; )ut_photos=([\d.]*)/) || ['', ''])[1].split('.').filter(function (id) { return id && id !== box.dataset.id; });
    had.push(box.dataset.id);
    document.cookie = 'ut_photos=' + had.slice(-100).join('.') + '; path=/; max-age=7776000; samesite=lax';
  };
  notePhoto();
  // Always on to a new one, even when someone goes back a poster.
  var movePhoto = function () {
    if (photos.length < 2) return;
    var next = (seen + 1) % photos.length, img = photos[next].querySelector('img');
    fetchPhoto(next);
    if (img.dataset.laterSrc || !img.complete || !img.naturalWidth) return;
    photos.forEach(function (p, i) { p.classList.toggle('is-on', i === next); });
    credits.forEach(function (c, i) { c.hidden = i !== next; });
    seen = next;
    notePhoto();
    fetchPhoto((seen + 1) % photos.length);
  };
  if (photos.length > 1) {
    var later = function () { setTimeout(function () { fetchPhoto(1); }, 1500); };
    if (document.readyState === 'complete') later(); else window.addEventListener('load', later);
  }

  if (count > 1) {
    var bill = hero.querySelector('.ut-bill'), slides = all('.ut-bill__stage > li'), washes = all('.ut-hero__wash > *'), toggle = hero.querySelector('.ut-bill__pause');
    var WAIT = 10000, at = 0, timer, over = false, within = false, off = false, film = false;
    var show = function (next, back) {
      next = (next + count) % count;
      if (next === at) return;
      movePhoto();
      if (picks.length > 1) {
        for (var i = 0; i < picks.length; i++) {
          slides[i].className = i === at ? 'is-out' : i === next ? 'is-in' : '';
          slides[i].hidden = i !== next;
          if (washes[i]) washes[i].classList.toggle('is-on', i === next);
          picks[i].setAttribute('aria-pressed', String(i === next));
        }
        bill.classList.toggle('is-back', !!back);
        var row = picks[next].parentNode; row.scrollLeft = picks[next].offsetLeft - row.offsetLeft - (row.clientWidth - picks[next].offsetWidth) / 2;
      }
      at = next;
    };
    // Each poster gets its full 10 seconds, counted again after any pause or choice.
    var run = function () {
      clearInterval(timer);
      if (!off && !over && !within && !film && !document.hidden) timer = setInterval(function () { show(at + 1); }, WAIT);
    };
    picks.forEach(function (button, i) { button.addEventListener('click', function () { show(i, i < at); run(); }); });
    if (bill) {
      bill.addEventListener('pointerenter', function (e) { if (e.pointerType === 'mouse') { over = true; run(); } });
      bill.addEventListener('pointerleave', function () { over = false; run(); });
      bill.addEventListener('focusin', function (e) { within = e.target !== toggle && e.target.matches(':focus-visible'); run(); });
      bill.addEventListener('focusout', function () { within = false; run(); });
    }
    document.addEventListener('visibilitychange', run);
    document.addEventListener('ut-video', function (e) { film = e.detail; run(); });
    if (toggle) toggle.hidden = false;
    if (toggle) toggle.addEventListener('click', function () {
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
