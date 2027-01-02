/** The map of places: dots that come apart as you go closer, and a list that follows the same filter. */
(function () {
  var box = document.querySelector('.tm-map'); if (!box) return;
  var svg = box.querySelector('svg'), pick = box.querySelector('.tm-pick'), list = document.querySelector('.tm-list');
  var dots = Array.from(svg.querySelectorAll('a[data-place]')).map(function (a) { return { a: a, id: a.dataset.place, x: +a.dataset.x, y: +a.dataset.y, main: +a.dataset.main, kinds: a.dataset.kinds.split(' '), name: a.querySelector('.tm-name').textContent, on: true, card: document.getElementById(a.dataset.place) }; });
  var HOME = { x: 182, y: 415, w: 330, h: 800 }, at = { x: HOME.x, y: HOME.y, k: 1 }, chosen = '', groups = [], still = matchMedia('(prefers-reduced-motion: reduce)').matches, run = 0;

  function size() { var r = svg.getBoundingClientRect(); return { w: r.width || 360, h: r.height || 640 }; }
  /** How many map units one pixel covers. */
  function unit() { var s = size(); return Math.max(HOME.w / s.w, HOME.h / s.h) / at.k; }

  function draw() {
    var s = size(), u = unit(), w = s.w * u, h = s.h * u;
    if (at.k === 1) { at.x = HOME.x; at.y = HOME.y; }
    svg.setAttribute('viewBox', [at.x - w / 2, at.y - h / 2, w, h].map(function (n) { return n.toFixed(2); }).join(' '));
    svg.style.setProperty('--u', u);
    groups = [];
    dots.filter(function (d) { return d.on; }).sort(function (a, b) { return (b.id === chosen) - (a.id === chosen) || b.main - a.main; }).forEach(function (d) {
      var g = groups.find(function (g) { return Math.hypot(g.x - d.x, g.y - d.y) / u < 19; });
      if (g) g.all.push(d); else groups.push({ x: d.x, y: d.y, all: [d] });
    });
    dots.forEach(function (d) { d.a.style.display = 'none'; });
    var taken = groups.map(function (g) { var r = g.all.length > 1 ? 13 : 6; return [g.x / u - r, g.y / u - r, g.x / u + r, g.y / u + r]; }), edge = [(at.x - w / 2) / u + 3, (at.x + w / 2) / u - 3];
    groups.forEach(function (g) {
      var d = g.all[0], t = d.a.querySelector('.tm-name'), n = d.a.querySelector('.tm-n'), many = g.all.length > 1;
      d.a.style.display = ''; d.a.setAttribute('transform', 'translate(' + d.x + ' ' + d.y + ') scale(' + u + ')');
      d.a.classList.toggle('is-many', many); n.textContent = many ? g.all.length : '';
      d.a.classList.toggle('is-on', g.all.some(function (o) { return o.id === chosen; }));
      d.a.setAttribute('aria-label', many ? g.all.length + ' places by ' + d.name : d.name);
      // A name goes on the side where it covers nothing. With no free side it stays off until you go closer.
      var len = d.name.length * 7.1 + 6, r = many ? 17 : 11, px = d.x / u, py = d.y / u;
      var spot = [['start', r, 5, px + r, py - 6], ['end', -r, 5, px - r - len, py - 6], ['middle', 0, -r - 3, px - len / 2, py - r - 17], ['middle', 0, r + 13, px - len / 2, py + r + 1], ['end', -5, -r - 1, px - 5 - len, py - r - 14], ['start', 5, -r - 1, px + 5, py - r - 14], ['end', -5, r + 11, px - 5 - len, py + r], ['start', 5, r + 11, px + 5, py + r]].find(function (o) {
        var b = [o[3], o[4], o[3] + len, o[4] + 12];
        return b[0] > edge[0] && b[2] < edge[1] && !taken.some(function (q) { return !(q[0] === px - (many ? 13 : 6) && q[1] === py - (many ? 13 : 6)) && q[0] < b[2] && q[2] > b[0] && q[1] < b[3] && q[3] > b[1]; });
      });
      t.style.display = spot ? '' : 'none';
      if (spot) { t.setAttribute('text-anchor', spot[0]); t.setAttribute('x', spot[1]); t.setAttribute('y', spot[2]); taken.push([spot[3], spot[4], spot[3] + len, spot[4] + 12]); }
    });
    box.classList.toggle('is-close', at.k > 1);
    box.querySelector('[data-go=out]').disabled = at.k <= 1; box.querySelector('[data-go=in]').disabled = at.k >= 40;
  }

  function go(x, y, k) {
    k = Math.max(1, Math.min(40, k)); x = Math.max(20, Math.min(345, x)); y = Math.max(20, Math.min(810, y));
    if (k === 1) { x = HOME.x; y = HOME.y; }
    var from = { x: at.x, y: at.y, k: at.k }, begin = performance.now(), me = ++run;
    if (still || document.hidden) { at = { x: x, y: y, k: k }; draw(); return; }
    (function step(now) {
      if (me !== run) return;
      var p = Math.min(1, (now - begin) / 320), e = 1 - Math.pow(1 - p, 3);
      at = { x: from.x + (x - from.x) * e, y: from.y + (y - from.y) * e, k: p === 1 ? k : from.k * Math.pow(k / from.k, e) }; draw();
      if (p < 1) requestAnimationFrame(step);
    })(begin);
  }

  function show(group) {
    pick.textContent = '';
    group.slice(0, 12).forEach(function (d) {
      var src = d.card.querySelector('img'), a = document.createElement('a'), img = new Image(), s = document.createElement('span'), b = document.createElement('strong'), line = document.createElement('span');
      a.href = d.a.getAttribute('href'); img.src = src.currentSrc || src.src; img.alt = ''; b.textContent = d.name; line.textContent = group.length === 1 ? d.card.querySelector('p').textContent : d.card.dataset.near;
      s.append(b, line); a.append(img, s); pick.append(a);
    });
    pick.classList.toggle('is-many', group.length > 1); pick.hidden = false;
  }
  function mark(id) { chosen = id; list.querySelectorAll('li').forEach(function (l) { l.classList.toggle('is-on', l.id === id); }); draw(); }

  svg.addEventListener('click', function (e) {
    var a = e.target.closest('a[data-place]'); if (!a) return;
    if (moved) { e.preventDefault(); return; }
    if (e.ctrlKey || e.metaKey || e.shiftKey) return;
    e.preventDefault();
    var g = groups.find(function (g) { return g.all[0].a === a; }); if (!g) return;
    if (g.all.length > 1) {
      var xs = g.all.map(function (d) { return d.x; }), ys = g.all.map(function (d) { return d.y; }), s = size(), u = unit();
      var wide = Math.max((Math.max.apply(0, xs) - Math.min.apply(0, xs)) / (s.w * .6), (Math.max.apply(0, ys) - Math.min.apply(0, ys)) / (s.h * .6), .004);
      if (at.k < 40) go((Math.max.apply(0, xs) + Math.min.apply(0, xs)) / 2, (Math.max.apply(0, ys) + Math.min.apply(0, ys)) / 2, Math.max(at.k * 1.8, Math.min(at.k * u / wide, 40)));
    } else mark(a.dataset.place);
    show(g.all);
  });
  box.querySelector('.tm-zoom').addEventListener('click', function (e) { var b = e.target.closest('button'); if (b) b.dataset.go === 'all' ? go(HOME.x, HOME.y, 1) : go(at.x, at.y, at.k * (b.dataset.go === 'in' ? 2 : .5)); });

  // Going closer lets you pull the map about. From far away a finger still scrolls the page.
  var held = null, moved = false;
  svg.addEventListener('pointerdown', function (e) { moved = false; if (at.k > 1 && e.button === 0) held = { x: e.clientX, y: e.clientY, ax: at.x, ay: at.y }; });
  addEventListener('pointermove', function (e) { if (!held) return; var dx = e.clientX - held.x, dy = e.clientY - held.y; if (!moved && Math.hypot(dx, dy) < 6) return; moved = true; run++; var u = unit(); at.x = Math.max(20, Math.min(345, held.ax - dx * u)); at.y = Math.max(20, Math.min(810, held.ay - dy * u)); draw(); });
  ['pointerup', 'pointercancel'].forEach(function (n) { addEventListener(n, function () { held = null; }); });
  svg.addEventListener('dragstart', function (e) { e.preventDefault(); });

  // One filter for the list and the map.
  var bar = document.querySelector('.tm-filter'), word = document.getElementById('tm-word'), none = document.querySelector('.tm-none'), kind = bar.dataset.kind || '';
  function sift() {
    var w = word.value.trim().toLowerCase(), n = 0;
    dots.forEach(function (d) { d.on = (!kind || d.kinds.indexOf(kind) > -1) && (!w || d.card.dataset.words.indexOf(w) > -1); d.card.hidden = !d.on; if (d.on) n++; });
    list.querySelectorAll('section').forEach(function (s) { s.hidden = !s.querySelector('li:not([hidden])'); });
    bar.querySelectorAll('button[data-kind]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.kind === kind)); });
    none.hidden = n > 0; pick.hidden = true; go(HOME.x, HOME.y, 1); draw();
  }
  bar.addEventListener('click', function (e) { var b = e.target.closest('button[data-kind]'); if (!b) return; kind = b.dataset.kind; history.replaceState(null, '', kind ? '?kind=' + kind : location.pathname); sift(); });
  word.addEventListener('input', sift);
  bar.addEventListener('submit', function (e) { e.preventDefault(); });

  list.addEventListener('pointerover', function (e) { var l = e.target.closest('li'); if (l && e.pointerType === 'mouse' && l.id !== chosen) mark(l.id); });
  new ResizeObserver(draw).observe(svg);
  sift();
  var start = location.hash.slice(1), first = dots.find(function (d) { return d.id === start; });
  if (first) { mark(start); show([first]); }
})();
