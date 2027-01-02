/* The lodge and hotel dashboard: asks before the big things, works out a stay's price, picks nights, and makes photos small enough to send. */
(function () {
  'use strict';
  function $(s, at) { return (at || document).querySelector(s); }

  /* Ask first, in the page's own words. */
  document.addEventListener('submit', function (e) {
    var ask = e.target.dataset.ask;
    if (ask && !window.confirm(ask)) { e.preventDefault(); return; }
    if (e.defaultPrevented) return;
    var f = e.target; if (f.method !== 'post') return;
    if (f.dataset.sent) { e.preventDefault(); return; } // pressed twice
    f.dataset.sent = '1'; setTimeout(function () { delete f.dataset.sent; }, 8000);
  });
  window.addEventListener('pageshow', function () { document.querySelectorAll('form[data-sent]').forEach(function (f) { delete f.dataset.sent; }); });

  /* A new booking: the leaving day follows the arriving day, and the price shows as soon as it is known. */
  var q = $('[data-quote]');
  if (q) {
    var inn = q.elements.check_in, out = q.elements.check_out, say = $('[data-price]', q), now = $('[data-here-now]', q), wait, n = 0;
    var next = function (d) { var t = new Date(d + 'T12:00:00Z'); t.setUTCDate(t.getUTCDate() + 1); return t.toISOString().slice(0, 10); };
    var price = function () {
      if (!inn.value || !out.value) return;
      var id = ++n, u = new URLSearchParams({ price: 1, at: q.elements.at.value, room: q.elements.room.value, in: inn.value, out: out.value, many: q.elements.quantity.value || 1 });
      fetch(q.dataset.quote + '?' + u, { headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (r) { if (id !== n) return; say.textContent = r.say; say.classList.toggle('is-bad', !r.ok); }).catch(function () { say.textContent = ''; });
    };
    var day = function () {
      if (inn.value) { out.min = next(inn.value); if (!out.value || out.value <= inn.value) out.value = next(inn.value); }
      var today = inn.value === inn.min; now.hidden = !today; if (!today) $('input', now).checked = false;
    };
    inn.addEventListener('change', day);
    q.addEventListener('input', function (e) { if (['check_in', 'check_out', 'room', 'quantity'].indexOf(e.target.name) < 0) return; clearTimeout(wait); wait = setTimeout(price, 250); });
    q.addEventListener('change', function (e) { if (e.target.name === 'check_in' || e.target.name === 'room') price(); });
    var many = $('[data-many]', q), beds = function (e) {
      var bed = q.elements.room.selectedOptions[0].dataset.by === 'bed', p = q.elements.adults, n = q.elements.quantity;
      many.textContent = bed ? 'How many beds' : 'How many rooms';
      if (bed && p.value !== n.value) { if (e && e.target === n) p.value = n.value; else n.value = p.value; price(); }
    };
    q.addEventListener('input', beds); q.addEventListener('change', beds); beds();
    day(); price();
  }

  /* A room is counted in rooms, a dorm in beds: only the questions that fit are shown. */
  var by = document.querySelectorAll('.st-by input');
  if (by.length) {
    var form = by[0].form, sum = $('[data-beds]', form);
    var fit = function () {
      var now = form.elements.by.value, d = +form.elements.dorms.value, n = +form.elements.beds.value;
      form.querySelectorAll('[data-by]').forEach(function (x) { var off = x.dataset.by !== now; x.hidden = off; x.querySelectorAll('input').forEach(function (i) { i.disabled = off; }); });
      sum.textContent = d && n ? d * n + ' beds to sell each night.' : '';
    };
    form.addEventListener('input', fit); form.addEventListener('change', fit); fit();
  }

  /* Nights: press one, or press two to take every night between them. */
  var cal = $('[data-cal]'), panel = $('#change');
  if (cal && panel) {
    var f = $('form', panel), first = null;
    var show = function () {
      cal.querySelectorAll('button').forEach(function (b) { b.classList.toggle('is-on', (f.elements.room.value === 'all' || b.dataset.room === f.elements.room.value) && b.dataset.day >= f.elements.from.value && b.dataset.day <= f.elements.to.value); });
    };
    cal.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-day]'); if (!b) return;
      if (first && first.room === b.dataset.room && first.day !== b.dataset.day) {
        f.elements.from.value = first.day < b.dataset.day ? first.day : b.dataset.day; f.elements.to.value = first.day < b.dataset.day ? b.dataset.day : first.day; first = null;
        panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      } else { first = { room: b.dataset.room, day: b.dataset.day }; f.elements.room.value = b.dataset.room; f.elements.from.value = f.elements.to.value = b.dataset.day; f.elements.price.value = b.dataset.cost; }
      show();
    });
    var what = function () { var p = f.elements.what.value === 'price'; $('[data-cost-row]', f).hidden = !p; f.elements.price.required = p; };
    f.addEventListener('change', function (e) { if (e.target.name === 'from' && f.elements.to.value < f.elements.from.value) f.elements.to.value = f.elements.from.value; what(); show(); });
    what(); show();
  }
  var jump = $('[data-go]'); if (jump) jump.addEventListener('change', function () { if (jump.value) jump.form.submit(); });

  /* Phone photos are large. They are made smaller here so they go through on a slow line. */
  function small(file) {
    return new Promise(function (done) {
      if (!/^image\//.test(file.type)) return done(file);
      var url = URL.createObjectURL(file), img = new Image();
      img.onload = function () {
        var by = Math.min(1, 1800 / Math.max(img.naturalWidth, img.naturalHeight));
        if (by === 1 && file.size < 1500000) { URL.revokeObjectURL(url); return done(file); }
        var c = document.createElement('canvas'); c.width = Math.round(img.naturalWidth * by); c.height = Math.round(img.naturalHeight * by); c.getContext('2d').drawImage(img, 0, 0, c.width, c.height); URL.revokeObjectURL(url);
        c.toBlob(function (b) { done(b && b.size < file.size ? new File([b], 'photo.jpg', { type: 'image/jpeg' }) : file); }, 'image/jpeg', .86);
      };
      img.onerror = function () { URL.revokeObjectURL(url); done(file); };
      img.src = url;
    });
  }
  document.querySelectorAll('[data-shrink]').forEach(function (i) {
    i.addEventListener('change', function () {
      if (!i.files.length) return;
      var busy = $('[data-busy]', i.form), list = Array.prototype.slice.call(i.files), send = i.hasAttribute('data-send'), b = i.form.querySelector('button:not(noscript *)');
      if (busy) busy.hidden = false; if (!send && b) b.disabled = true;
      list.reduce(function (p, file) { return p.then(function (all) { return small(file).then(function (s) { all.push(s); return all; }); }); }, Promise.resolve([])).then(function (all) {
        try { var box = new DataTransfer(); all.forEach(function (x) { box.items.add(x); }); i.files = box.files; } catch (e) { /* sent as they are */ }
        if (!send && b) b.disabled = false;
        if (send) i.form.submit();
      });
    });
  });
}());
