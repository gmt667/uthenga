/* The bell and its tone, notes when Uthenga is closed, and installing Uthenga as an app. Every page loads it. */
(function () {
  'use strict';
  var me = document.currentScript, meta = function (n) { return (document.querySelector('meta[name="' + n + '"]') || {}).content || ''; };
  var BASE = meta('base-url') || '/', WORKER = me ? me.dataset.worker : BASE + 'sw.js', ua = navigator.userAgent;
  var store = { get: function (k) { try { return localStorage.getItem(k); } catch (e) { return null; } }, set: function (k, v) { try { localStorage.setItem(k, v); } catch (e) { /* private mode */ } } };
  var APPLE = /iPhone|iPad|iPod/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1), INSTALLED = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined) n.textContent = text; return n; }
  function button(text, cls, go) { var b = el('button', cls, text); b.type = 'button'; b.addEventListener('click', go); return b; }

  /* ---- the worker behind the page ---- */
  var worker = 'serviceWorker' in navigator && window.isSecureContext ? navigator.serviceWorker.register(WORKER, { scope: BASE, updateViaCache: 'none' }).catch(function () { return null; }) : Promise.resolve(null);

  /* ---- our pages on other sites ----
     A phone hands these links to another app, and some phones cannot open it. If people are still here, or come
     straight back, give them the number or the address to use themselves. */
  if (matchMedia('(pointer: coarse)').matches) document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('.ut-social a, .wa-fab'); if (!a) return;
    var wa = /wa\.me\/(\d+)/.exec(a.href), left = 0, timer, name = wa ? 'WhatsApp' : (a.getAttribute('aria-label') || '').replace('Uthenga on ', ''), what = wa ? '+' + wa[1] : a.href;
    function done() { clearTimeout(timer); document.removeEventListener('visibilitychange', moved); }
    function help() {
      done(); var old = document.querySelector('.so-help'); if (old) old.remove();
      var t = el('div', 'so-help'), copy = button(wa ? 'Copy the number' : 'Copy the link', 'btn btn-primary btn-sm', function () {
        (navigator.clipboard ? navigator.clipboard.writeText(what) : Promise.reject()).then(function () { copy.textContent = 'Copied'; }, function () { getSelection().selectAllChildren(t.querySelector('b')); });
      });
      t.setAttribute('role', 'status'); t.append(el('p', '', 'Did ' + name + ' not open? ' + (wa ? 'Write to us on this number.' : 'Open this address in your browser.')), el('b', '', what), copy);
      if (wa) { var call = el('a', 'btn btn-secondary btn-sm', 'Call instead'); call.href = 'tel:' + what; t.append(call); }
      t.append(button('Close', 'so-shut', function () { t.remove(); })); document.body.append(t);
    }
    function moved() { if (document.hidden) { left = Date.now(); clearTimeout(timer); } else if (left) { if (Date.now() - left < 8000) help(); else done(); } }
    document.addEventListener('visibilitychange', moved); timer = setTimeout(help, 3000);
  });

  /* ---- installing ---- */
  var offer = null, waiting = [];
  function hideInstall() { document.querySelectorAll('[data-install]').forEach(function (n) { n.hidden = true; }); var bar = document.querySelector('.app-bar'); if (bar) bar.remove(); }
  if (INSTALLED) document.documentElement.classList.add('is-app');
  addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); offer = e; waiting.forEach(function (f) { f(); }); suggest(); });
  addEventListener('appinstalled', function () { offer = null; hideInstall(); waiting.forEach(function (f) { f(true); }); });
  function install() { if (!offer) return Promise.resolve(false); var o = offer; offer = null; o.prompt(); return o.userChoice.then(function (c) { waiting.forEach(function (f) { f(); }); return c.outcome === 'accepted'; }); }
  window.UthengaApp = { can: function () { return !!offer; }, install: install, installed: INSTALLED, apple: APPLE, whenReady: function (f) { waiting.push(f); f(); } };
  // A small bar on a phone, on a second visit at the earliest, and not again for two months once it is closed.
  function suggest() {
    if (INSTALLED || document.querySelector('.app-bar') || !document.body || !document.body.hasAttribute('data-app-bar')) return;
    if (!matchMedia('(max-width: 760px)').matches || Number(store.get('uthenga-app-no') || 0) > Date.now() || Number(store.get('uthenga-visits') || 0) < 2) return;
    var bar = el('aside', 'app-bar'), img = el('img'); img.src = BASE + 'assets/images/app/icon-192.png'; img.alt = ''; bar.setAttribute('aria-label', 'Get the app');
    var close = button('Not now', 'app-bar__no', function () { store.set('uthenga-app-no', String(Date.now() + 5184e6)); bar.remove(); });
    bar.append(img, el('p', '', 'Keep Uthenga on your phone'), button('Install', 'btn btn-primary btn-sm', function () { if (offer) install().then(function (yes) { if (yes) bar.remove(); }); else location.href = BASE + 'install.php'; }), close); document.body.append(bar);
  }

  /* ---- the tone ---- */
  // Each tone is a few notes: when, how high, how long, how loud. They are made here, so there is no sound file to download.
  var TONES = { bright: ['Bright', 'triangle', [[0, 784, .22, .5], [.13, 1047, .22, .5], [.26, 1319, .5, .55]]], drum: ['Drum', 'drum', [[0, 190, .28, .9], [.17, 190, .16, .55], [.32, 260, .4, 1]]], soft: ['Soft bell', 'sine', [[0, 880, .9, .4], [.02, 1760, .5, .12], [.34, 660, 1.1, .35]]], off: ['No sound', '', []] };
  var sound = null, tone = TONES[store.get('uthenga-tone')] ? store.get('uthenga-tone') : 'bright';
  // Browsers allow sound only after the visitor has touched the page once.
  function wake() { try { sound = sound || new (window.AudioContext || window.webkitAudioContext)(); if (sound.state === 'suspended') sound.resume(); } catch (e) { /* no sound here */ } }
  ['pointerdown', 'keydown'].forEach(function (n) { addEventListener(n, wake, { passive: true }); });
  function ring(name) {
    var t = TONES[name || tone]; if (!t || !t[2].length || !sound || sound.state !== 'running') return false;
    var now = sound.currentTime + .03, all = sound.createGain(); all.gain.value = .5; all.connect(sound.destination);
    t[2].forEach(function (n) {
      var o = sound.createOscillator(), g = sound.createGain(), at = now + n[0]; o.type = t[1] === 'drum' ? 'sine' : t[1]; o.frequency.setValueAtTime(t[1] === 'drum' ? n[1] * 1.9 : n[1], at);
      if (t[1] === 'drum') o.frequency.exponentialRampToValueAtTime(n[1] * .55, at + n[2] * .6);
      g.gain.setValueAtTime(.0001, at); g.gain.exponentialRampToValueAtTime(n[3], at + .012); g.gain.exponentialRampToValueAtTime(.0001, at + n[2]); o.connect(g); g.connect(all); o.start(at); o.stop(at + n[2] + .05);
    });
    return true;
  }

  document.addEventListener('DOMContentLoaded', function () {
    store.set('uthenga-visits', String(Number(store.get('uthenga-visits') || 0) + 1));
    // The office is an app of its own, so its link installs it on the spot where the browser can.
    document.querySelectorAll('[data-office-install]').forEach(function (a) { a.addEventListener('click', function (e) { if (offer) { e.preventDefault(); install(); } }); });
    if (INSTALLED) hideInstall(); else if (offer || APPLE) suggest();
    var root = document.querySelector('[data-notices]'); if (root) bell(root);
  });

  /* ---- the bell ---- */
  function bell(root) {
    var key = root.dataset.notices, seen = 'uthenga-note-' + key, bt = root.querySelector('.nt-bell'), badge = bt.querySelector('b'), box = root.querySelector('.nt-box'), data = null, title = document.title, busy = false, timer, note = '';
    function post(body) { return fetch(BASE + 'api/notices.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': meta('csrf-token') }, body: JSON.stringify(body) }).then(function (r) { return r.json(); }); }
    function count(n) { badge.hidden = !n; badge.textContent = n > 99 ? '99+' : n; bt.setAttribute('aria-label', n ? 'Notifications, ' + n + ' unread' : 'Notifications'); document.title = n ? '(' + n + ') ' + title : title; if (navigator.setAppBadge) (n ? navigator.setAppBadge(n) : navigator.clearAppBadge()).catch(function () {}); }
    function look() {
      if (busy) return Promise.resolve(); busy = true;
      return fetch(BASE + 'api/notices.php', { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } }).then(function (r) { if (r.status === 401) { clearInterval(timer); return null; } return r.json(); }).then(function (d) {
        busy = false; if (!d || !d.ok) return; var was = store.get(seen), first = was === null, fresh = d.items.filter(function (i) { return !i.read && i.id > Number(was || 0); }); data = d;
        // Whichever page sees a note first writes it down, so two open pages do not both ring.
        if (first || d.last > Number(was)) store.set(seen, String(d.last)); count(d.unread);
        if (!first && fresh.length) arrived(fresh); if (!box.hidden) fill();
      }).catch(function () { busy = false; });
    }
    function arrived(fresh) {
      ring(); if (navigator.vibrate && tone !== 'off') try { navigator.vibrate([120, 60, 120]); } catch (e) { /* not allowed yet */ }
      bt.classList.remove('is-new'); void bt.offsetWidth; bt.classList.add('is-new');
      var old = document.querySelector('.nt-toast'); if (old) old.remove();
      var t = el('div', 'nt-toast'), a = el('a'), n = fresh[0]; t.setAttribute('role', 'status'); a.href = n.url; a.append(el('strong', '', n.title), el('span', '', fresh.length > 1 ? 'and ' + (fresh.length - 1) + ' more' : n.text)); a.addEventListener('click', function (e) { open(n, e); });
      t.append(a, button('Close', '', function () { t.remove(); })); document.body.append(t); setTimeout(function () { t.remove(); }, 9000);
    }
    function open(n, e) { if (e.metaKey || e.ctrlKey) return; e.preventDefault(); var go = function () { location.href = n.url; }; if (n.read) return go(); post({ do: 'read', id: n.id }).then(go, go); }

    /* Ringing while Uthenga is closed */
    function state() {
      if (!('Notification' in window) || !('PushManager' in window) || !('serviceWorker' in navigator)) return APPLE && !INSTALLED ? 'apple' : 'none';
      if (Notification.permission === 'denied') return 'denied'; return data && data.on && Notification.permission === 'granted' ? 'on' : 'off';
    }
    function bytes(b64) { var s = atob(b64.replace(/-/g, '+').replace(/_/g, '/') + '==='.slice((b64.length + 3) % 4)), a = new Uint8Array(s.length); for (var i = 0; i < s.length; i++) a[i] = s.charCodeAt(i); return a; }
    function allow(quiet) {
      return (quiet ? Promise.resolve(Notification.permission) : Notification.requestPermission()).then(function (p) {
        if (p !== 'granted') throw new Error(p === 'denied' ? '' : 'Choose Allow when your browser asks.');
        return Promise.all([navigator.serviceWorker.ready, post({ do: 'key' })]);
      }).then(function (r) { if (!r[1].ok) throw new Error(r[1].error); var k = bytes(r[1].key);
        return r[0].pushManager.getSubscription().then(function (s) { // one made with another key is no use
          var had = s && s.options && s.options.applicationServerKey ? new Uint8Array(s.options.applicationServerKey) : null, same = had && had.length === k.length && had.every(function (v, i) { return v === k[i]; });
          return s && same ? s : (s ? s.unsubscribe() : Promise.resolve()).then(function () { return r[0].pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: k }); }); });
      }).then(function (s) { return post({ do: 'on', subscription: s.toJSON() }); }).then(function (r) { if (!r.ok) throw new Error(r.error); store.set('uthenga-ring', key); data.on = true; });
    }
    function away() { store.set('uthenga-ring', ''); return post({ do: 'off' }).then(function () { data.on = false; return navigator.serviceWorker.ready; }).then(function (r) { return r.pushManager.getSubscription(); }).then(function (s) { if (s) return s.unsubscribe(); }); }

    function fill() {
      box.textContent = ''; var head = el('div', 'nt-head'); head.append(el('h2', '', 'Notifications'));
      if (data && data.unread) head.append(button('Mark all as read', 'nt-link', function () { post({ do: 'read' }).then(function () { data.unread = 0; data.items.forEach(function (i) { i.read = true; }); count(0); fill(); }); })); box.append(head);
      if (!data) { box.append(el('p', 'nt-none', 'Looking…')); return; }
      if (!data.items.length) box.append(el('p', 'nt-none', 'Nothing yet. News about your bookings and money shows here.'));
      else { var ul = el('ul', 'nt-list'); data.items.forEach(function (n) { var li = el('li', n.read ? '' : 'is-new'), a = el('a'); a.href = n.url; a.append(el('strong', '', n.title), el('span', '', n.text), el('small', '', n.when)); a.addEventListener('click', function (e) { open(n, e); }); li.append(a); ul.append(li); }); box.append(ul); }
      var foot = el('div', 'nt-foot'), f = el('fieldset'), pick = el('div', 'nt-tones'); f.append(el('legend', '', 'Tone while Uthenga is open'), pick);
      Object.keys(TONES).forEach(function (k) { var b = button(TONES[k][0], '', function () { wake(); tone = k; store.set('uthenga-tone', k); pick.querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', String(x === b)); }); setTimeout(function () { ring(k); }, 60); }); b.setAttribute('aria-pressed', String(k === tone)); pick.append(b); });
      var s = state(), row = el('div', 'nt-away'), about = el('p'); row.append(el('strong', '', 'When Uthenga is closed'), about);
      about.textContent = { on: 'On. This device rings with its own sound, even when Uthenga is closed.', off: 'Get a notification with a sound on this device, even when Uthenga is closed.', denied: 'Your browser is blocking notifications from Uthenga. Allow them in its settings for this site, then come back.', apple: 'On iPhone and iPad this works once Uthenga is on your Home Screen. Install it first, then open it from there.', none: 'This browser cannot do that. Try Chrome or Edge.' }[s];
      var err = el('p', 'nt-err', note); err.setAttribute('role', 'alert'); note = '';
      if (s === 'off') row.append(button('Turn on', 'btn btn-primary btn-sm', function () { var b = this; b.disabled = true; allow().then(function () { fill(); }, function (e) { note = e.message || ''; if (/AbortError|push service/i.test(e.name + e.message)) note = 'Your browser’s notification service did not answer. Check your connection and try again.'; fill(); }); }));
      if (s === 'on') { row.append(button('Try it', 'btn btn-secondary btn-sm', function () { var b = this; b.disabled = true; post({ do: 'try' }).then(function (r) { b.disabled = false; b.textContent = r.ok ? 'Sent' : 'It did not go'; if (r.error) err.textContent = r.error; }, function () { b.disabled = false; }); }), button('Turn off', 'nt-link', function () { away().then(fill, fill); })); }
      if (s === 'apple') { var go = el('a', 'btn btn-secondary btn-sm', 'How to install it'); go.href = BASE + 'install.php'; row.append(go); }
      foot.append(f, row, err); box.append(foot);
    }
    function shut() { box.hidden = true; bt.setAttribute('aria-expanded', 'false'); }
    bt.addEventListener('click', function () { if (!box.hidden) return shut(); box.hidden = false; bt.setAttribute('aria-expanded', 'true'); fill(); look(); });
    document.addEventListener('click', function (e) { if (!box.hidden && e.target.isConnected && !root.contains(e.target)) shut(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !box.hidden) { shut(); bt.focus(); } });
    if ('serviceWorker' in navigator) navigator.serviceWorker.addEventListener('message', function (e) { if (!e.data || !e.data.note) return; if (e.data.note.id) look(); else ring(); });
    // Look now and once a minute while the page is in front, and straight away on coming back to it.
    look().then(function () { if (data && !data.on && store.get('uthenga-ring') === key && 'Notification' in window && Notification.permission === 'granted') allow(true).catch(function () {}); });
    timer = setInterval(function () { if (document.visibilityState === 'visible') look(); }, 60000);
    document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') look(); });
  }
})();
