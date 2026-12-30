/* The poster maker. Everything is drawn in the browser; nothing is sent until the business saves or uses it. */
(function () {
  'use strict';
  var root = document.getElementById('pm'); if (!root) return;
  var DATA = JSON.parse(document.getElementById('pm-data').textContent);
  var $ = function (id) { return document.getElementById(id); };
  var BASE = document.querySelector('meta[name="base-url"]').content, TOKEN = document.querySelector('meta[name="csrf-token"]').content;
  var canvas = $('pm-canvas');

  var SHAPES = { post: ['Post', 1080, 1350], status: ['WhatsApp status', 1080, 1920], square: ['Square', 1080, 1080], wide: ['Wide', 1280, 720] };
  // background, words, accent, words on the accent
  var COLOURS = [['Night', '#0b1d51', '#ffffff', '#ffd23f', '#0b1d51'], ['Fire', '#d5101f', '#ffffff', '#ffd400', '#3a0006'], ['Mango', '#ff8a00', '#2a0f00', '#fff3d6', '#2a0f00'], ['Lake', '#00699a', '#ffffff', '#ffe14d', '#06283d'], ['Forest', '#0b5d3b', '#ffffff', '#ffcf33', '#062b1b'],
    ['Gold', '#1d140a', '#fff6e0', '#e9b949', '#1d140a'], ['Plum', '#4a1259', '#ffffff', '#ff8fd0', '#2b0736'], ['Sky', '#5cb8fa', '#06283d', '#d5101f', '#ffffff'], ['White', '#ffffff', '#06283d', '#d5101f', '#ffffff']];
  // name, font, weight, how far down the letters sit, line height, all capitals
  var LETTERS = { strong: ['Strong', '"Bricolage Grotesque"', 800, .75, .94], tall: ['Tall', 'Anton', 400, .88, 1.02, 1], bubble: ['Bubble', '"Titan One"', 400, .77, 1], classic: ['Classic', '"Abril Fatface"', 400, .74, 1], brush: ['Brush', '"Permanent Marker"', 400, .82, 1.02] };
  var DESIGNS = { photo: 'Big photo', lineup: 'Line-up', torn: 'Torn paper', rays: 'Sunrise', letters: 'Only words', shore: 'Lakeshore', road: 'On the road' };
  var START = { event: ['photo', 1, 'strong'], accommodation: ['shore', 3, 'classic'], tour: ['shore', 4, 'strong'], transport: ['road', 0, 'tall'], other: ['letters', 1, 'strong'] };

  var spec = { design: 'photo', colour: 1, letter: 'strong', shape: 'post', by: '', title: '', who: '', when: '', where: '', phone: '', prices: [], qr: true, url: '', listing: '' };
  var photos = [], spots = [], c, W, H, u, P, waiting = false;

  function shade(hex, by) { return '#' + [1, 3, 5].map(function (i) { return Math.max(0, Math.min(255, Math.round(parseInt(hex.slice(i, i + 2), 16) * by))).toString(16).padStart(2, '0'); }).join(''); }
  function clear(hex, a) { return 'rgba(' + [1, 3, 5].map(function (i) { return parseInt(hex.slice(i, i + 2), 16); }).join(',') + ',' + a + ')'; }

  /* ---- photos ---- */
  function cover(i, x, y, w, h) {
    var p = photos[i], r = Math.max(w / p.w, h / p.h) * p.zoom, a = p.w * r, b = p.h * r;
    var ox = (w - a) / 2 + p.dx * w, oy = (h - b) * .14 + p.dy * h;
    ox = Math.min(0, Math.max(w - a, ox)); oy = Math.min(0, Math.max(h - b, oy)); // never leave a gap at an edge
    c.save(); c.beginPath(); c.rect(x, y, w, h); c.clip(); c.drawImage(p.img, x + ox, y + oy, a, b); c.restore();
    spots.push([i, x, y, w, h]);
  }
  /** A cut-out person stands on the bottom edge. */
  function stand(i, x, y, w, h) {
    var p = photos[i], r = Math.min(h / p.h, w * 1.35 / p.w) * p.zoom, a = p.w * r, b = p.h * r;
    c.drawImage(p.img, x + (w - a) / 2 + p.dx * w, y + h - b + p.dy * h, a, b); spots.push([i, x, y, w, h]);
  }
  function put(i, x, y, w, h) { if (photos[i].cut) stand(i, x, y, w, h); else cover(i, x, y, w, h); }
  function rings(x, y, colour, from, many, step, thick) { c.save(); c.strokeStyle = colour; c.lineWidth = thick; for (var i = 0; i < many; i++) { c.beginPath(); c.arc(x, y, from + i * step, 0, 7); c.stroke(); } c.restore(); }

  /* ---- words ---- */
  function face(size, weight, f) { c.font = (weight || 600) + ' ' + Math.round(size) + 'px ' + (f || 'Figtree') + ', "Bricolage Grotesque", sans-serif'; }
  function wrap(text, width, glue) {
    var bits = glue ? text.split(/\s*,\s*/).filter(Boolean) : text.trim().split(/\s+/), lines = [''], join = glue ? ', ' : ' ';
    bits.forEach(function (b) { var now = lines[lines.length - 1], next = now ? now + join + b : b; if (!now || c.measureText(next).width <= width) lines[lines.length - 1] = next; else lines.push(b); });
    return lines.filter(Boolean);
  }
  function widest(lines) { return Math.max.apply(null, lines.map(function (l) { return c.measureText(l).width; }).concat(0)); }
  function title(text, w, h, split) {
    var L = LETTERS[spec.letter], size = Math.min(300 * u, h / L[4]), lines = [];
    if (L[5]) text = text.toUpperCase();
    for (; size > 22 * u; size *= .95) {
      face(size, L[2], L[1]);
      lines = split && /\s+to\s+/i.test(text) ? text.split(/\s+to\s+/i).map(function (t, i) { return i ? 'to ' + t : t; }).map(function (t) { return L[5] ? t.toUpperCase() : t; }) : wrap(text, w);
      if (widest(lines) <= w && lines.length * size * L[4] <= h) break;
    }
    return { size: size, lines: lines, h: lines.length * size * L[4], L: L };
  }
  /**
   * Lays the words into a box. `parts` says which; the name takes whatever room the facts leave.
   * a: x, y, w, h, align, ink, outline, tab [paper, ink], end (true = sit on the bottom edge), split
   */
  function words(a, parts) {
    var has = function (k) { return !parts || parts.indexOf(k) > -1; }, k = 1, plan;
    var tabs = has('facts') ? spec.prices.filter(function (p) { return p[0] || p[1]; }).slice(0, 4) : [];
    var code = has('facts') && spec.qr && spec.url && window.qrcode;
    for (; k > .42; k *= .94) {
      plan = { by: [], who: [], when: [], where: [], phone: [] };
      var side = code ? 210 * u * k + 28 * u : 0, small = a.w - side;
      if (has('name') && spec.by) { face(31 * u * k); plan.by = wrap(spec.by, a.w); }
      if (has('facts') && spec.who) { face(41 * u * k, 700); plan.who = wrap(spec.who, a.w, spec.who.indexOf(',') > -1); }
      if (has('facts') && spec.when) { face(46 * u * k, 800, '"Bricolage Grotesque"'); plan.when = wrap(spec.when, small); }
      if (has('facts') && spec.where) { face(35 * u * k); plan.where = wrap(spec.where, small); }
      if (has('facts') && spec.phone) { face(35 * u * k, 700); plan.phone = wrap(spec.phone, small); }
      plan.byH = plan.by.length * 40 * u * k; plan.whoH = plan.who.length * 50 * u * k; plan.tabH = tabs.length ? 122 * u * k : 0;
      plan.leftH = (plan.when.length * 54 + plan.where.length * 43 + plan.phone.length * 45) * u * k; plan.endH = Math.max(plan.leftH, code ? 236 * u * k : 0);
      plan.gaps = [plan.byH, has('name') && spec.title, plan.whoH, plan.tabH, plan.endH].filter(Boolean).length * 24 * u * k;
      plan.facts = plan.byH + plan.whoH + plan.tabH + plan.endH + plan.gaps;
      var wide = Math.max(0, widest(plan.who));
      if (plan.facts <= a.h * (has('name') ? .7 : 1) && wide <= a.w * 1.6) break;
    }
    var t = has('name') && spec.title ? title(spec.title, a.w, Math.max(60 * u, a.h - plan.facts), a.split) : null;
    var total = plan.facts + (t ? t.h : 0), y = a.y + (a.end ? Math.max(0, a.h - total) : 0), gap = 24 * u * k, mid = a.align === 'center', x = mid ? a.x + a.w / 2 : a.x;
    c.textAlign = mid ? 'center' : 'left'; c.textBaseline = 'alphabetic'; c.fillStyle = a.ink;
    var run = function (lines, size, step, weight, f) { face(size, weight, f); lines.forEach(function (l) { c.fillText(l, x, y + size * .82, a.w); y += step; }); };
    if (plan.by.length) { if (a.outline) { face(31 * u * k); c.lineJoin = 'round'; c.lineWidth = 9 * u * k; c.strokeStyle = a.outline; plan.by.forEach(function (l, i) { c.strokeText(l, x, y + 31 * u * k * .82 + i * 40 * u * k, a.w); }); } run(plan.by, 31 * u * k, 40 * u * k); y += gap; }
    if (t) {
      var spare = a.end || a.tight ? 0 : Math.max(0, a.h - total); // spread out: the name at the top, the facts at the foot
      face(t.size, t.L[2], t.L[1]); c.save();
      if (spec.letter === 'brush') { c.translate(a.x + a.w / 2, y + t.h / 2); c.rotate(-.035); c.translate(-(a.x + a.w / 2), -(y + t.h / 2)); }
      c.lineJoin = 'round';
      t.lines.forEach(function (l, i) {
        var ly = y + t.size * t.L[3] + i * t.size * t.L[4];
        if (spec.letter === 'bubble') { c.lineWidth = t.size * .17; c.strokeStyle = a.outline || shade(P[1], .45); c.strokeText(l, x, ly); }
        else if (a.outline) { c.lineWidth = t.size * .13; c.strokeStyle = a.outline; c.strokeText(l, x, ly); }
      });
      c.fillStyle = a.name || a.ink; t.lines.forEach(function (l, i) { c.fillText(l, x, y + t.size * t.L[3] + i * t.size * t.L[4]); });
      c.restore(); y += t.h + gap + spare; c.fillStyle = a.ink;
    }
    if (plan.who.length) { run(plan.who, 41 * u * k, 50 * u * k, 700); y += gap; }
    if (tabs.length) { stubs(tabs, a, y, plan.tabH, k); y += plan.tabH + gap; }
    if (plan.endH) {
      var ex = code ? a.x : x, top = y + (code ? (plan.endH - plan.leftH) / 2 : 0);
      c.fillStyle = a.ink; c.textAlign = code ? 'left' : (mid ? 'center' : 'left');
      [[plan.when, 46, 54, 800, '"Bricolage Grotesque"'], [plan.where, 35, 43, 600], [plan.phone, 35, 45, 700]].forEach(function (g) { face(g[1] * u * k, g[3], g[4]); g[0].forEach(function (l) { c.fillText(l, ex, top + g[1] * u * k * .84, small); top += g[2] * u * k; }); });
      if (code) scan(a.x + a.w - 200 * u * k, y, 200 * u * k);
    }
  }
  /** Prices on ticket stubs, bitten at the sides like a torn-off ticket. */
  function stubs(list, a, y, h, k) {
    var gap = 14 * u, w = Math.min((a.w - gap * (list.length - 1)) / list.length, 330 * u), x = a.align === 'center' ? a.x + (a.w - w * list.length - gap * (list.length - 1)) / 2 : a.x, r = h * .11, tab = a.tab || [P[3], P[4]];
    list.forEach(function (p) {
      c.beginPath(); c.moveTo(x, y); c.lineTo(x + w, y); c.lineTo(x + w, y + h / 2 - r); c.arc(x + w, y + h / 2, r, -Math.PI / 2, Math.PI / 2, true); c.lineTo(x + w, y + h); c.lineTo(x, y + h); c.lineTo(x, y + h / 2 + r); c.arc(x, y + h / 2, r, Math.PI / 2, -Math.PI / 2, true); c.closePath(); c.fillStyle = tab[0]; c.fill();
      c.fillStyle = tab[1]; c.textAlign = 'center'; var room = w - 40 * u, s;
      if (p[0]) { s = 27 * u * k; do { face(s, 600); s *= .95; } while (c.measureText(p[0]).width > room && s > 12 * u); c.fillText(p[0], x + w / 2, y + h * .36, room); }
      if (p[1]) { s = 50 * u * k; do { face(s, 800, '"Bricolage Grotesque"'); s *= .95; } while (c.measureText(p[1]).width > room && s > 14 * u); c.fillText(p[1], x + w / 2, y + h * (p[0] ? .78 : .64), room); }
      x += w + gap;
    });
  }
  function scan(x, y, s) {
    var q = window.qrcode(0, 'M'); q.addData(spec.url, 'Byte'); q.make();
    var n = q.getModuleCount(), pad = s * .08, m = (s - pad * 2) / n, foot = s * .18;
    c.fillStyle = '#fff'; c.beginPath(); if (c.roundRect) c.roundRect(x, y, s, s + foot, s * .05); else c.rect(x, y, s, s + foot); c.fill();
    c.fillStyle = '#06283d'; for (var i = 0; i < n; i++) for (var j = 0; j < n; j++) if (q.isDark(i, j)) c.fillRect(x + pad + j * m, y + pad + i * m, m + .6, m + .6);
    face(s * .12, 700); c.textAlign = 'center'; c.fillText('Scan to book', x + s / 2, y + s + foot * .42);
  }

  /* ---- the designs ---- */
  var paint = {
    photo: function (wide, m) {
      c.fillStyle = P[1]; c.fillRect(0, 0, W, H);
      if (photos.length) put(0, wide ? W * .42 : 0, 0, wide ? W * .58 : W, H * (wide ? 1 : (photos[0].cut ? .7 : .8))); else rings(W * .82, H * .2, clear(P[3], .55), 60 * u, 9, 62 * u, 20 * u);
      var g = wide ? c.createLinearGradient(W * .42, 0, W * .78, 0) : c.createLinearGradient(0, H * .36, 0, H * .78), s = [1, 0]; if (!wide) s = [0, 1];
      g.addColorStop(s[0], clear(P[1], 0)); g.addColorStop(.5, clear(P[1], .7)); g.addColorStop(s[1], clear(P[1], 1)); if (photos.length) { c.fillStyle = g; c.fillRect(0, 0, W, H); }
      words({ x: m, y: wide ? m : H * .44, w: wide ? W * .5 - m : W - 2 * m, h: wide ? H - 2 * m : H * .56 - m, ink: P[2], end: true, outline: photos.length && !wide ? P[1] : '', tab: [P[3], P[4]] });
    },
    lineup: function (wide, m) {
      var g = c.createLinearGradient(0, 0, 0, H); g.addColorStop(0, P[1]); g.addColorStop(1, shade(P[1], .55)); c.fillStyle = g; c.fillRect(0, 0, W, H);
      var light = P[1] === '#ffffff'; if (light) { c.fillStyle = P[1]; c.fillRect(0, 0, W, H); }
      var bx = wide ? W * .5 : 0, by = wide ? 0 : H * .3, bw = wide ? W * .5 : W, bh = wide ? H : H * .36, n = photos.length;
      rings(bx + bw / 2, by + bh * .55, clear(P[3], .3), 40 * u, 7, 70 * u, 26 * u);
      if (wide) { c.save(); c.beginPath(); c.rect(bx, 0, bw, H); c.clip(); }
      if (n) {
        var cut = photos.map(function (p, i) { return i; }).filter(function (i) { return photos[i].cut; }), flat = photos.map(function (p, i) { return i; }).filter(function (i) { return !photos[i].cut; });
        var lean = 46 * u, space = 12 * u, pad = wide ? 30 * u : m * .6, w = (bw - pad * 2 - lean - space * (flat.length - 1)) / Math.max(1, flat.length);
        flat.forEach(function (i, at) {
          var x = bx + pad + at * (w + space), y = by + (wide ? H * .1 : 0), h = wide ? H * .8 : bh;
          c.save(); c.beginPath(); c.moveTo(x + lean, y); c.lineTo(x + lean + w, y); c.lineTo(x + w, y + h); c.lineTo(x, y + h); c.closePath(); c.clip(); cover(i, x, y, w + lean, h); c.restore();
        });
        // The first person stands in the middle, in front of the others.
        var step = bw / (cut.length + (cut.length > 1 ? .35 : 0)), order = cut.map(function (i, at) { return [i, at === 0 ? 0 : (at % 2 ? -1 : 1) * Math.ceil(at / 2)]; }).sort(function (p, q) { return Math.abs(q[1]) - Math.abs(p[1]); });
        order.forEach(function (o) { var tall = bh * (o[1] ? .92 : 1.06), cx = bx + bw / 2 + o[1] * step * .92 - (cut.length % 2 ? 0 : -step * .4); stand(o[0], cx - step * .62, by + bh - tall, step * 1.24, tall); });
      }
      if (wide) { c.restore(); words({ x: m, y: m, w: W * .46 - m, h: H - 2 * m, ink: P[2], tab: [P[3], P[4]] }); return; }
      words({ x: m, y: m * .8, w: W - 2 * m, h: H * .27 - m * .5, align: 'center', ink: P[2], name: light ? P[3] : P[2], tight: true, end: true }, ['name']);
      c.fillStyle = P[3]; c.fillRect(0, by + bh, W, H - by - bh);
      words({ x: m, y: by + bh + m * .7, w: W - 2 * m, h: H - by - bh - m * 1.4, align: 'center', ink: P[4], tab: [P[1], P[2]] }, ['facts']);
    },
    torn: function (wide, m) {
      c.fillStyle = P[1]; c.fillRect(0, 0, W, H);
      var x = wide ? W * .5 : m * .7, y = m * .6, w = wide ? W * .5 - m * .7 : W - m * 1.4, h = wide ? H - m * 1.2 : H * .56;
      var edge = function (grow, seed) { // the same tear every time it is drawn
        var s = seed, rnd = function () { s = (s * 16807) % 2147483647; return s / 2147483647; }, pts = [], n = 16, j = 34 * u;
        for (var i = 0; i <= n; i++) pts.push([x + w * i / n, y + rnd() * j]); for (i = 1; i <= n; i++) pts.push([x + w - rnd() * j, y + h * i / n]); for (i = 1; i <= n; i++) pts.push([x + w - w * i / n, y + h - rnd() * j]); for (i = 1; i < n; i++) pts.push([x + rnd() * j, y + h - h * i / n]);
        c.beginPath(); pts.forEach(function (p, i) { var px = p[0] + (p[0] < x + w / 2 ? -grow : grow), py = p[1] + (p[1] < y + h / 2 ? -grow : grow); if (i) c.lineTo(px, py); else c.moveTo(px, py); }); c.closePath();
      };
      c.save(); c.shadowColor = 'rgba(0,0,0,.35)'; c.shadowBlur = 30 * u; c.fillStyle = '#fffdf8'; edge(12 * u, 7919); c.fill(); c.restore();
      c.save(); edge(0, 104729); c.clip(); c.fillStyle = P[3]; c.fillRect(x, y, w, h);
      if (!photos.length || photos[0].cut) rings(x + w / 2, y + h * .5, clear(P[1], .5), 50 * u, 9, 64 * u, 22 * u);
      if (photos.length) put(0, x, y, w, h); c.restore();
      if (wide) words({ x: m, y: m, w: W * .52 - m, h: H - 2 * m, ink: P[2], outline: P[1], tab: [P[3], P[4]] });
      else words({ x: m, y: H * .43, w: W - 2 * m, h: H * .57 - m, align: 'center', ink: P[2], outline: P[1], tab: [P[3], P[4]], end: true });
    },
    rays: function (wide, m) {
      c.fillStyle = P[1]; c.fillRect(0, 0, W, H);
      var has = photos.length, r = (has ? .27 : .15) * Math.min(W, H * .8), x = wide ? W * .75 : W / 2, y = wide ? H * .5 : (has ? r + m * 1.1 : r + m * 1.2);
      if (wide) r = has ? H * .38 : H * .2;
      c.save(); c.fillStyle = clear(P[3], .24); for (var a = 0; a < 36; a += 2) { c.beginPath(); c.moveTo(x, y); c.arc(x, y, W + H, a * Math.PI / 18, (a + 1) * Math.PI / 18); c.closePath(); c.fill(); } c.restore();
      c.beginPath(); c.arc(x, y, r + 14 * u, 0, 7); c.fillStyle = P[3]; c.fill();
      if (has) {
        if (photos[0].cut) { c.save(); c.beginPath(); c.rect(x - r * 1.6, 0, r * 3.2, y); c.arc(x, y, r + 14 * u, 0, Math.PI); c.closePath(); c.clip(); stand(0, x - r, y - r * 1.05, r * 2, r * 2.1); c.restore(); }
        else { c.save(); c.beginPath(); c.arc(x, y, r, 0, 7); c.clip(); cover(0, x - r, y - r, r * 2, r * 2); c.restore(); }
      }
      if (wide) words({ x: m, y: m, w: W * .5 - m, h: H - 2 * m, ink: P[2], tab: [P[3], P[4]] });
      else { var from = y + r + 46 * u; words({ x: m, y: from, w: W - 2 * m, h: H - from - m, align: 'center', ink: P[2], tab: [P[3], P[4]] }); }
    },
    letters: function (wide, m) {
      c.fillStyle = P[1]; c.fillRect(0, 0, W, H); rings(W, 0, P[0] === 'Sky' ? 'rgba(255,255,255,.45)' : clear(P[3], .5), 80 * u, 11, 84 * u, 26 * u);
      words({ x: m, y: m, w: (wide ? .8 : 1) * W - 2 * m, h: H - 2 * m, ink: P[2], tab: [P[3], P[4]] });
    },
    shore: function (wide, m) {
      c.fillStyle = P[1]; c.fillRect(0, 0, W, H);
      var far = wide ? W * .52 : H * .52;
      if (photos.length && !photos[0].cut) { if (wide) cover(0, W - far, 0, far, H); else cover(0, 0, 0, W, far); }
      else { c.fillStyle = shade(P[3], 1); if (wide) c.fillRect(W - far, 0, far, H); else c.fillRect(0, 0, W, far); c.fillStyle = 'rgba(255,255,255,.7)'; c.beginPath(); c.arc(wide ? W * .78 : W * .7, wide ? H * .36 : far * .42, 120 * u, 0, 7); c.fill(); c.fillStyle = shade(P[3], .82); c.beginPath(); c.moveTo(wide ? W - far : 0, H); [[0, .74], [.16, .58], [.3, .68], [.5, .5], [.68, .66], [.84, .56], [1, .7]].forEach(function (q) { c.lineTo(wide ? W - far + q[0] * far : q[0] * W, q[1] * (wide ? H : far * 1.05)); }); c.lineTo(W, H); c.closePath(); c.fill(); if (photos.length) { if (wide) stand(0, W - far, 0, far, H); else stand(0, 0, 0, W, far); } }
      [[0, clear(P[3], .95), 0], [30 * u, P[1], 1.1]].forEach(function (l) { // two waves, the second laps over the first
        c.fillStyle = l[1]; c.beginPath(); var i, s = 34 * u, n = 60;
        if (wide) { c.moveTo(0, 0); for (i = 0; i <= n; i++) c.lineTo(W - far + 60 * u - l[0] + Math.sin(i / n * 9 + l[2]) * s, H * i / n); c.lineTo(0, H); }
        else { c.moveTo(0, H); for (i = 0; i <= n; i++) c.lineTo(W * i / n, far - 60 * u + l[0] + Math.sin(i / n * 9 + l[2]) * s); c.lineTo(W, H); }
        c.closePath(); c.fill();
      });
      if (wide) words({ x: m, y: m, w: W - far - m * 1.1, h: H - 2 * m, ink: P[2], tab: [P[3], P[4]] });
      else words({ x: m, y: far + 34 * u, w: W - 2 * m, h: H - far - 34 * u - m, ink: P[2], tab: [P[3], P[4]] });
    },
    road: function (wide, m) {
      c.fillStyle = P[1]; c.fillRect(0, 0, W, H);
      var rw = 118 * u, rx = m * .7, x = rx + rw + m * .8, top = m;
      if (photos.length) { if (wide) put(0, W * .56, 0, W * .44, H); else { put(0, 0, 0, W, H * .36); top = H * .36 + m * .6; } }
      c.fillStyle = P[1] === '#ffffff' ? '#06283d' : shade(P[1], .5); c.fillRect(rx, 0, rw, H); c.fillStyle = P[3]; for (var y = 24 * u; y < H; y += 128 * u) c.fillRect(rx + rw / 2 - 6 * u, y, 12 * u, 70 * u);
      words({ x: x, y: top, w: (wide && photos.length ? W * .56 : W) - x - m * .7, h: H - top - m, ink: P[2], tab: [P[3], P[4]], split: true });
    }
  };

  function draw(target, w, h) {
    c = target.getContext('2d'); W = w; H = h; u = Math.sqrt(W * H) / 1207; P = COLOURS[spec.colour]; spots = [];
    if (target.width !== w) target.width = w; if (target.height !== h) target.height = h;
    c.setTransform(1, 0, 0, 1, 0, 0); c.clearRect(0, 0, W, H); paint[spec.design](W > H, 64 * u);
    if (w > 300 && !paid()) sample();
  }
  /* One price covers a listing, or a name when it is not listed. The server works this out the same way and has the last word. */
  function key() { return spec.listing ? 'l:' + spec.listing : 't:' + spec.title.replace(/\s+/g, ' ').trim().toLowerCase().slice(0, 160); }
  function paid() { return !(DATA.price > 0) || !!DATA.paid[key()]; }
  function sample() { // the word across a poster nobody has paid for yet
    c.save(); c.translate(W / 2, H / 2); c.rotate(-.42); c.font = '700 ' + Math.round(92 * u) + 'px "Bricolage Grotesque", sans-serif'; c.textAlign = 'center'; c.textBaseline = 'middle'; c.lineWidth = 3 * u;
    for (var y = -1000 * u; y <= 1000 * u; y += 210 * u) for (var x = -1300 * u + (y / u % 420 ? 260 * u : 0); x <= 1300 * u; x += 540 * u) { c.fillStyle = 'rgba(255,255,255,.34)'; c.fillText('Preview', x, y); c.strokeStyle = 'rgba(6,40,61,.3)'; c.strokeText('Preview', x, y); }
    c.restore();
  }
  function gate() { // what can be pressed before and after paying
    if (!(DATA.price > 0)) return;
    var yes = paid(), l = DATA.listings.find(function (x) { return x.id === spec.listing; });
    $('pm-pay').hidden = yes; $('pm-paid').hidden = !yes; if (yes) $('pm-paid').textContent = 'Paid. Change it as much as you like until ' + DATA.paid[key()] + '.';
    if ($('pm-covers')) $('pm-covers').textContent = spec.title ? '“' + spec.title + '”' : 'this poster';
    $('pm-down').hidden = $('pm-save').hidden = !yes; $('pm-share').hidden = !yes || !canShare; $('pm-use').hidden = !yes || !l; if ($('pm-boost')) $('pm-boost').hidden = !yes || !(l && l.url);
  }
  function show() {
    if (waiting) return; waiting = true;
    requestAnimationFrame(function () {
      waiting = false; thumbs(); var s = SHAPES[spec.shape]; draw(canvas, s[1], s[2]);
      canvas.classList.toggle('is-held', spots.length > 0); $('pm-hint').hidden = !spots.length; gate(); keep();
    });
  }
  var small = {}, slow;
  function thumbs() { // small copies of each design with the same words, a moment behind the big one
    clearTimeout(slow); slow = setTimeout(function () { var now = spec.design; Object.keys(small).forEach(function (d) { spec.design = d; draw(small[d], 216, 270); }); spec.design = now; var s = SHAPES[spec.shape]; draw(canvas, s[1], s[2]); }, 220);
  }

  var canShare = false;

  /* ---- the controls ---- */
  function pressed(box, value) { box.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.v === String(value))); }); }
  function choices(box, list, key, make) { list.forEach(function (o) { var b = document.createElement('button'); b.type = 'button'; b.dataset.v = o[0]; make(b, o[1]); b.addEventListener('click', function () { spec[key] = key === 'colour' ? Number(o[0]) : o[0]; pressed(box, o[0]); show(); }); box.append(b); }); }
  choices($('pm-designs'), Object.entries(DESIGNS), 'design', function (b, name) { var t = document.createElement('canvas'); t.width = 216; t.height = 270; small[b.dataset.v] = t; b.append(t, name); });
  choices($('pm-colours'), COLOURS.map(function (p, i) { return [i, p]; }), 'colour', function (b, p) { b.setAttribute('aria-label', p[0]); b.title = p[0]; b.style.background = 'linear-gradient(135deg,' + p[1] + ' 0 58%,' + p[3] + ' 58%)'; });
  choices($('pm-letters'), Object.entries(LETTERS), 'letter', function (b, l) { b.textContent = l[0]; b.style.fontFamily = l[1]; b.style.fontWeight = l[2]; });
  choices($('pm-shapes'), Object.entries(SHAPES), 'shape', function (b, s) { b.textContent = s[0]; });
  ['by', 'title', 'who', 'when', 'where', 'phone'].forEach(function (k) { $('pm-' + k).addEventListener('input', function () { spec[k] = this.value.replace(/\s+/g, ' ').trim(); show(); }); });
  $('pm-qr').addEventListener('change', function () { spec.qr = this.checked; show(); });

  function prices() {
    var box = $('pm-prices'); box.textContent = '';
    spec.prices.forEach(function (p, i) {
      var row = document.createElement('div');
      ['VIP', 'MK 25,000'].forEach(function (hint, j) { var f = document.createElement('input'); f.className = 'form-control'; f.maxLength = 24; f.value = p[j] || ''; f.placeholder = hint; f.setAttribute('aria-label', (j ? 'Price ' : 'Ticket ') + (i + 1)); f.addEventListener('input', function () { p[j] = f.value.trim(); show(); }); row.append(f); });
      var x = document.createElement('button'); x.type = 'button'; x.textContent = 'Remove'; x.addEventListener('click', function () { spec.prices.splice(i, 1); prices(); show(); }); row.append(x); box.append(row);
    });
    if (spec.prices.length < 4) { var add = document.createElement('button'); add.type = 'button'; add.textContent = 'Add a price'; add.addEventListener('click', function () { spec.prices.push(['', '']); prices(); box.querySelectorAll('input')[spec.prices.length * 2 - 2].focus(); }); box.append(add); }
  }

  function photoList() {
    var box = $('pm-photos'); box.textContent = '';
    photos.forEach(function (p, i) {
      var row = document.createElement('div'); row.className = 'pm-photo';
      var t = new Image(); t.src = p.src; t.alt = 'Photo ' + (i + 1);
      var l = document.createElement('label'), r = document.createElement('input'); l.textContent = 'Size'; r.type = 'range'; r.min = p.cut ? .5 : 1; r.max = 3; r.step = .02; r.value = p.zoom; r.addEventListener('input', function () { p.zoom = Number(r.value); show(); }); l.append(r);
      var x = document.createElement('button'); x.type = 'button'; x.textContent = 'Remove'; x.setAttribute('aria-label', 'Remove photo ' + (i + 1)); x.addEventListener('click', function () { photos.splice(i, 1); photoList(); show(); });
      row.append(t, l, x); box.append(row);
    });
    $('pm-add').hidden = photos.length >= 5;
  }
  function load(src, own) {
    return new Promise(function (done) {
      var i = new Image(); if (!own) i.crossOrigin = 'anonymous';
      i.onload = function () {
        // Phone photos are huge. A smaller copy keeps an old phone from running out of memory.
        var r = Math.min(1, 1600 / Math.max(i.naturalWidth, i.naturalHeight)), t = document.createElement('canvas'); t.width = Math.max(1, Math.round(i.naturalWidth * r)); t.height = Math.max(1, Math.round(i.naturalHeight * r));
        if (!i.naturalWidth) return done(null);
        var x = t.getContext('2d'), cut = false; x.drawImage(i, 0, 0, t.width, t.height);
        try { cut = [[2, 2], [t.width - 3, 2], [t.width >> 1, 2]].filter(function (q) { return x.getImageData(Math.max(0, q[0]), Math.min(t.height - 1, q[1]), 1, 1).data[3] < 40; }).length > 1; } catch (e) { return done(null); }
        done({ img: t, w: t.width, h: t.height, cut: cut, zoom: 1, dx: 0, dy: 0, src: t.toDataURL(cut ? 'image/png' : 'image/jpeg', .7) });
      };
      i.onerror = function () { done(null); }; i.src = src;
    });
  }
  $('pm-file').addEventListener('change', function () {
    var files = Array.prototype.slice.call(this.files, 0, 5 - photos.length); this.value = '';
    if (photos.length === 1 && photos[0].page) photos = []; // their own photo replaces the one from their page
    Promise.all(files.map(function (f) { var url = URL.createObjectURL(f); return load(url, true).then(function (p) { URL.revokeObjectURL(url); return p; }); })).then(function (got) {
      var ok = got.filter(Boolean); photos = photos.concat(ok).slice(0, 5); photoList();
      if (ok.length < got.length) say('One of those could not be opened. Use a JPG, PNG or WebP picture.', true); else say('');
      if (photos.length > 1 && spec.design !== 'lineup') { spec.design = 'lineup'; pressed($('pm-designs'), 'lineup'); }
      else if (ok.length && spec.design === 'letters') { spec.design = 'photo'; pressed($('pm-designs'), 'photo'); }
      show();
    });
  });

  // Drag a photo on the poster itself.
  var held = null;
  function at(ev) { var b = canvas.getBoundingClientRect(); return [(ev.clientX - b.left) * canvas.width / b.width, (ev.clientY - b.top) * canvas.height / b.height]; }
  canvas.addEventListener('pointerdown', function (ev) { var q = at(ev), s = spots.slice().reverse().find(function (z) { return q[0] >= z[1] && q[0] <= z[1] + z[3] && q[1] >= z[2] && q[1] <= z[2] + z[4]; }); if (!s) return; var p = photos[s[0]]; held = { p: p, q: q, dx: p.dx, dy: p.dy, w: s[3], h: s[4] }; try { canvas.setPointerCapture(ev.pointerId); } catch (e) { /* fine without */ } });
  canvas.addEventListener('pointermove', function (ev) { if (!held) return; var q = at(ev); held.p.dx = Math.max(-2, Math.min(2, held.dx + (q[0] - held.q[0]) / held.w)); held.p.dy = Math.max(-2, Math.min(2, held.dy + (q[1] - held.q[1]) / held.h)); show(); });
  ['pointerup', 'pointercancel'].forEach(function (n) { canvas.addEventListener(n, function () { held = null; }); });

  /* ---- what it is for ---- */
  function picture(src) { return new Promise(function (done) { var i = new Image(); i.onload = function () { var t = document.createElement('canvas'); t.width = 400; t.height = 420; var r = Math.min(400 / i.width, 420 / i.height); t.getContext('2d').drawImage(i, (400 - i.width * r) / 2, 0, i.width * r, i.height * r); done({ img: t, w: 400, h: 420, cut: true, zoom: .8, dx: 0, dy: 0, src: t.toDataURL() }); }; i.onerror = function () { done(null); }; i.src = src; }); }
  function badge(html) { var m = html.match(/<img[^>]+src="([^"]+)"/); if (m) { var d = document.createElement('textarea'); d.innerHTML = m[1]; return picture(d.value); } return picture('data:image/svg+xml;charset=utf-8,' + encodeURIComponent(html.replace('<svg ', '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="318" '))); }
  function pick(id, first) {
    var l = DATA.listings.find(function (x) { return x.id === id; }), kind = l ? l.kind : (first ? DATA.kind : 'other'), s = START[kind] || START.other;
    spec.listing = l ? l.id : ''; spec.url = l ? l.url : '';
    Object.assign(spec, { by: DATA.by + (kind === 'event' ? ' presents' : ''), title: l ? l.title : '', who: l ? l.who : '', when: l ? l.when : '', where: l ? l.where : '', prices: l ? l.prices.map(function (p) { return p.slice(); }) : [], design: s[0], colour: s[1], letter: s[2] });
    var old = null; try { old = JSON.parse(localStorage.getItem('uthenga-poster')); } catch (e) { /* private mode */ }
    if (old && old.listing === spec.listing && old.by2 === DATA.by) ['by', 'title', 'who', 'when', 'where', 'phone', 'design', 'colour', 'letter', 'prices', 'qr'].forEach(function (k) { if (old[k] !== undefined) spec[k] = old[k]; });
    if (!DESIGNS[spec.design] || !COLOURS[spec.colour] || !LETTERS[spec.letter]) Object.assign(spec, { design: s[0], colour: s[1], letter: s[2] });
    ['by', 'title', 'who', 'when', 'where', 'phone'].forEach(function (k) { $('pm-' + k).value = spec[k]; }); $('pm-qr').checked = spec.qr;
    $('pm-qr-row').hidden = !spec.url; $('pm-use').hidden = !l; if ($('pm-boost')) $('pm-boost').hidden = !(l && l.url);
    pressed($('pm-designs'), spec.design); pressed($('pm-colours'), spec.colour); pressed($('pm-letters'), spec.letter); pressed($('pm-shapes'), spec.shape); prices();
    photos = photos.filter(function (p) { return !p.page; });
    var get = l && l.badges.length === 2 ? Promise.all(l.badges.map(badge)) : l && l.image && !photos.length ? load(l.image, l.image.charAt(0) === '/' || l.image.indexOf(BASE) === 0).then(function (p) { return [p]; }) : Promise.resolve([]);
    get.then(function (got) { if (spec.listing !== (l ? l.id : '')) return; got = got.filter(Boolean); got.forEach(function (p) { p.page = true; }); photos = got.concat(photos).slice(0, 5); if (got.length === 2) { spec.design = 'lineup'; pressed($('pm-designs'), 'lineup'); } photoList(); show(); });
    photoList(); show();
  }
  function keep() { try { localStorage.setItem('uthenga-poster', JSON.stringify(Object.assign({ by2: DATA.by }, spec))); } catch (e) { /* private mode */ } }
  $('pm-for').addEventListener('change', function () { pick(this.value); });

  /* ---- taking it away ---- */
  function say(text, bad) { $('pm-say').textContent = text; $('pm-say').className = bad ? 'is-bad' : ''; }
  function blob(shape) { // small enough for the server's upload limit
    var t = document.createElement('canvas'), s = SHAPES[shape || spec.shape]; draw(t, s[1], s[2]);
    var go = function (q) { return new Promise(function (done, no) { t.toBlob(function (b) { if (!b) return no(new Error('The poster could not be made. Try a smaller photo.')); if (b.size > 1700000 && q > .5) return go(q - .12).then(done, no); done(b); }, 'image/jpeg', q); }); };
    return go(.92).then(function (b) { show(); return b; });
  }
  function named() { return (spec.title || 'poster').normalize('NFKD').replace(/[^\w -]+/g, '').trim().replace(/\s+/g, '-').toLowerCase().slice(0, 50) + '-' + spec.shape + '.jpg'; }
  function busy(on) { root.querySelectorAll('.pm-end button').forEach(function (b) { b.disabled = on; }); }
  function send(what, more) {
    busy(true); say('One moment.');
    return blob(what === 'use' ? 'post' : null).then(function (b) {
      var f = new FormData(); f.set('csrf_token', TOKEN); f.set('do', what); f.set('listing', spec.listing); f.set('title', spec.title); f.set('poster', b, 'poster.jpg');
      if (what !== 'use') return f; var code = spec.qr; spec.qr = false; // nobody needs a code to the page they are on
      return blob('wide').then(function (w) { spec.qr = code; f.set('wide', w, 'wide.jpg'); return f; });
    }).then(function (f) { return fetch(BASE + 'vendor/poster.php', { method: 'POST', body: f, credentials: 'same-origin' }); })
      .then(function (r) { return r.json().catch(function () { throw new Error('That could not be saved. Check your internet and try again.'); }); })
      .then(function (r) { if (!r.ok) throw new Error(r.error); more(r); }).catch(function (e) { say(e.message || 'That did not work. Please try again.', true); }).then(function () { busy(false); });
  }
  function after(text) { try { sessionStorage.setItem('ws-notice', text); } catch (e) { /* private mode */ } location.href = BASE + 'vendor/poster.php' + (spec.listing ? '?for=' + encodeURIComponent(spec.listing) : ''); }
  $('pm-down').addEventListener('click', function () { blob().then(function (b) { var a = document.createElement('a'); a.href = URL.createObjectURL(b); a.download = named(); document.body.append(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 5000); say('Downloaded.'); }).catch(function (e) { say(e.message, true); }); });
  try { if (navigator.canShare && navigator.canShare({ files: [new File(['x'], 'x.jpg', { type: 'image/jpeg' })] })) { canShare = true; $('pm-share').hidden = !paid(); } } catch (e) { /* cannot share files */ }
  $('pm-share').addEventListener('click', function () { blob().then(function (b) { return navigator.share({ files: [new File([b], named(), { type: 'image/jpeg' })], text: [spec.title, spec.url].filter(Boolean).join('\n') }); }).catch(function (e) { if (e.name !== 'AbortError') say('Sharing did not work. Download it and send it from your photos.', true); }); });
  if ($('pm-buy')) $('pm-buy').addEventListener('click', function () {
    var b = this; if (!spec.title) return say('Write the name on the poster first.', true);
    if (!confirm('Get the poster for “' + spec.title + '” for ' + (window.UthengaDollars || String)('MK ' + DATA.price.toLocaleString('en')) + '? It comes off your next payout.')) return;
    b.disabled = true; say('One moment…'); var f = new FormData(); f.set('csrf_token', TOKEN); f.set('do', 'buy'); f.set('listing', spec.listing); f.set('title', spec.title); f.set('price', DATA.price);
    fetch(BASE + 'vendor/poster.php', { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) { if (!r.ok) throw new Error(r.error); DATA.paid[r.key] = r.until; say('It is yours. Download it, share it or put it on your page.'); show(); }).catch(function (e) { say(e.message || 'That did not work. Please try again.', true); }).then(function () { b.disabled = false; });
  });
  $('pm-save').addEventListener('click', function () { send('save', function () { after('Your poster is saved.'); }); });
  $('pm-use').addEventListener('click', function () { send('use', function () { after('Done. Your page now shows this poster.'); }); });
  if ($('pm-boost')) $('pm-boost').addEventListener('click', function () { send('save', function (r) { location.href = BASE + 'vendor/boost.php?poster=' + r.id; }); });
  document.querySelectorAll('.pm-del').forEach(function (b) { b.addEventListener('click', function () { var li = b.closest('li'); if (!confirm('Delete this poster? This cannot be undone.')) return; var f = new FormData(); f.set('csrf_token', TOKEN); f.set('do', 'delete'); f.set('poster', li.dataset.poster); fetch(BASE + 'vendor/poster.php', { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) { if (r.ok) li.remove(); else say(r.error, true); }); }); });

  var first = DATA.listings.some(function (l) { return l.id === DATA.pick; }) ? DATA.pick : (DATA.listings[0] || { id: '' }).id;
  $('pm-for').value = first; pick(first, true);
  if (document.fonts) Promise.all(Object.keys(LETTERS).map(function (k) { return document.fonts.load(LETTERS[k][2] + ' 60px ' + LETTERS[k][1]); }).concat([600, 700].map(function (w) { return document.fonts.load(w + ' 30px Figtree'); }))).then(show, show);
})();
