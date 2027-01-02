/* Sports events: choose the two teams, then make a match day poster from them. */
window.UthengaMatch = (function () {
  'use strict';
  var data = window.UTHENGA_TEAMS || { teams: [], sports: {}, base: '/' };
  var byId = {}; data.teams.forEach(function (t) { byId[t.id] = t; });
  var box = document.getElementById('ew-match'), maker = document.getElementById('ew-poster');
  var category = document.getElementById('ew-f-category'), title = document.getElementById('ew-f-title');
  var sides = {}, named = '', saved = null, photo = null, event = null;
  if (!box || !maker) return { value: function () { return null; }, fill: function () {}, poster: function () {} };
  ['home', 'away'].forEach(function (s) { var el = box.querySelector('[data-side="' + s + '"]'); sides[s] = { select: el.querySelector('select'), other: el.querySelector('input'), badge: el.querySelector('.ew-match-badge') }; });

  function isSport() { return Object.prototype.hasOwnProperty.call(data.sports, category.value); }
  function options(side) {
    var sport = data.sports[category.value], keep = sides[side].select.value, groups = {};
    sides[side].select.innerHTML = '';
    sides[side].select.add(new Option('Choose a team', ''));
    data.teams.forEach(function (t) {
      if (sport && t.sport !== sport) return;
      if (!groups[t.league]) { groups[t.league] = document.createElement('optgroup'); groups[t.league].label = t.league; sides[side].select.append(groups[t.league]); }
      groups[t.league].append(new Option(t.name, t.id));
    });
    sides[side].select.add(new Option('Another team', '*'));
    sides[side].select.value = keep; if (sides[side].select.selectedIndex < 0) sides[side].select.value = '';
  }
  function name(side) { var s = sides[side]; return s.select.value === '*' ? s.other.value.trim() : (byId[s.select.value] || {}).name || ''; }
  function draw() {
    box.hidden = !isSport();
    var league = document.getElementById('e-league');
    if (league) Array.prototype.forEach.call(league.options, function (o) { var sport = data.sports[category.value], no = !!(o.dataset.sport && sport && o.dataset.sport !== sport); o.hidden = o.disabled = no; if (no && o.selected) league.value = ''; });
    ['home', 'away'].forEach(function (k) {
      var s = sides[k], own = saved && saved[k] && saved[k].name === name(k) && saved[k].logo;
      s.other.hidden = s.select.value !== '*';
      s.badge.innerHTML = '';
      if (own) { var i = new Image(); i.className = 'tb'; i.alt = ''; i.src = own; s.badge.append(i); }
      else if (byId[s.select.value]) s.badge.innerHTML = byId[s.select.value].badge; // drawn by our server
      else s.badge.textContent = name(k) ? name(k).slice(0, 3).toUpperCase() : '';
    });
    var a = name('home'), b = name('away');
    if (a && b && a !== b && (title.value === '' || title.value === named)) { named = a + ' v ' + b; title.value = named.slice(0, 200); var type = document.getElementById('ew-f-event-type'); if (type && !type.value) type.value = 'Sports Match'; }
  }
  category.addEventListener('change', function () { options('home'); options('away'); draw(); });
  Object.keys(sides).forEach(function (k) { sides[k].select.addEventListener('change', function () { draw(); if (sides[k].select.value === '*') sides[k].other.focus(); }); sides[k].other.addEventListener('input', draw); });

  function value() {
    if (!isSport() || !name('home') || !name('away')) return null;
    var side = function (k) { var id = sides[k].select.value; return id === '*' ? { id: '', name: name(k) } : { id: id, name: name(k) }; };
    return { home: side('home'), away: side('away') };
  }
  function fill(ev) {
    saved = ev.teams || null; named = '';
    ['home', 'away'].forEach(function (k) {
      options(k); var t = saved && saved[k];
      sides[k].select.value = t ? (byId[t.id] ? t.id : '*') : ''; sides[k].other.value = t && !byId[t.id] ? t.name : '';
    });
    if (saved) named = saved.home.name + ' v ' + saved.away.name;
    draw();
  }

  /* The poster. Everything is drawn here, so nothing leaves the page until it is used as the cover. */
  var canvas = document.getElementById('ew-poster-canvas'), c = canvas.getContext('2d');
  function picture(src) { return new Promise(function (done) { var i = new Image(); i.onload = function () { done(i); }; i.onerror = function () { done(null); }; i.src = src; }); }
  function badge(k) {
    var t = event.teams[k], known = byId[t.id];
    if (t.logo) return picture(t.logo);
    if (!known) return Promise.resolve(null);
    var logo = known.badge.match(/<img[^>]+src="([^"]+)"/);
    if (logo) { var d = document.createElement('textarea'); d.innerHTML = logo[1]; return picture(d.value); }
    return picture('data:image/svg+xml;charset=utf-8,' + encodeURIComponent(known.badge.replace('<svg ', '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="318" ')));
  }
  function fit(img, x, y, w, h) { var r = Math.min(w / img.width, h / img.height), a = img.width * r, b = img.height * r; c.drawImage(img, x + (w - a) / 2, y + (h - b) / 2, a, b); }
  function type(text, x, y, size, max, face) { do { c.font = '800 ' + size + 'px ' + (face || '"Bricolage Grotesque", Figtree, sans-serif'); size -= 2; } while (c.measureText(text).width > max && size > 14); c.fillText(text, x, y); }
  function shade(hex, by) { return '#' + [1, 3, 5].map(function (i) { return Math.max(0, Math.min(255, Math.round(parseInt(hex.slice(i, i + 2), 16) * by))).toString(16).padStart(2, '0'); }).join(''); }
  function paint() {
    if (!event || !event.teams) return Promise.resolve();
    return Promise.all([badge('home'), badge('away'), document.fonts ? document.fonts.load('800 60px "Bricolage Grotesque"').catch(function () {}) : null]).then(function (got) {
      var W = 1280, H = 720, colour = (byId[event.teams.home.id] || {}).colour || '#0a3d91', wide = photo ? 700 : 1180;
      var g = c.createLinearGradient(0, 0, W, H); g.addColorStop(0, shade(colour, .95)); g.addColorStop(1, shade(colour, .35)); c.fillStyle = g; c.fillRect(0, 0, W, H);
      // The markings of the pitch or court, large and faint.
      c.save(); c.globalAlpha = .13; c.strokeStyle = '#fff'; c.lineWidth = 6; c.beginPath(); c.arc(900, 360, 210, 0, 7); c.moveTo(900, -10); c.lineTo(900, 730); c.stroke(); c.strokeRect(1130, 170, 200, 380); c.restore();
      if (photo) {
        c.save(); c.beginPath(); c.moveTo(800, 0); c.lineTo(W, 0); c.lineTo(W, H); c.lineTo(700, H); c.closePath(); c.clip();
        var r = Math.max(580 / photo.width, H / photo.height), w = photo.width * r, h = photo.height * r; c.drawImage(photo, 700 + (580 - w) / 2, Math.min(0, (H - h) * .15), w, h); c.restore();
      }
      c.textBaseline = 'alphabetic'; c.fillStyle = '#fff'; c.textAlign = 'left';
      type('Match day', 60, 150, 128, wide - 60);
      var y = 200, size = 190;
      [['home', 60, got[0]], ['away', 60 + size + 110, got[1]]].forEach(function (s) {
        if (s[2]) fit(s[2], s[1], y, size, size);
        else { c.beginPath(); c.arc(s[1] + size / 2, y + size / 2, size / 2 - 6, 0, 7); c.lineWidth = 8; c.strokeStyle = '#fff'; c.stroke(); c.textAlign = 'center'; type(event.teams[s[0]].name.slice(0, 3).toUpperCase(), s[1] + size / 2, y + size / 2 + 20, 56, size - 40); c.textAlign = 'left'; }
      });
      c.globalAlpha = .8; type('v', 60 + size + 40, y + size / 2 + 18, 58, 60); c.globalAlpha = 1;
      type(event.teams.home.name, 60, 470, 54, wide - 60); type(event.teams.away.name, 60, 532, 54, wide - 60);
      var at = [], v = event.venue_name || (event.venue && event.venue.name) || '';
      if (event.start_date) at.push(new Date(event.start_date + 'T12:00').toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long' }));
      if (event.start_time) at.push(String(event.start_time).slice(0, 5));
      c.fillStyle = 'rgba(255,255,255,.95)'; var face = 'Figtree, sans-serif';
      type(at.join(', '), 60, 610, 34, wide - 60, face); if (v) type(v, 60, 656, 34, wide - 60, face);
    });
  }
  function poster(ev) {
    event = ev; maker.hidden = !(ev.teams && isSportEvent(ev)); if (!maker.hidden) paint();
  }
  // The date and ground come in later steps, so say how to get them on.
  function isSportEvent(ev) { return Object.prototype.hasOwnProperty.call(data.sports, ev.category || ''); }
  var file = document.getElementById('ew-poster-photo'), clear = document.getElementById('ew-poster-clear');
  file.addEventListener('change', function () { if (!file.files[0]) return; var url = URL.createObjectURL(file.files[0]); picture(url).then(function (i) { URL.revokeObjectURL(url); if (!i) { window.eccNotify('That picture could not be opened. Use a JPEG, PNG or WebP.'); return; } photo = i; clear.hidden = false; file.value = ''; paint(); }); });
  clear.addEventListener('click', function () { photo = null; clear.hidden = true; paint(); });
  maker.querySelectorAll('[data-logo]').forEach(function (i) { i.addEventListener('change', function () { if (i.files[0]) window.EventsWorkspace.uploadTeamLogo(i.dataset.logo, i.files[0]).then(function () { i.value = ''; }); }); });
  document.getElementById('ew-poster-use').addEventListener('click', function () { paint().then(function () { canvas.toBlob(function (b) { if (b) window.EventsWorkspace.uploadCover(new File([b], 'match-day.jpg', { type: 'image/jpeg' })); }, 'image/jpeg', .92); }); });
  return { value: value, fill: fill, poster: poster };
})();
