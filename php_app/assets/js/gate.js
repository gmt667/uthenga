/* Gate scanner. The server decides; this only reads codes and shows the answer. */
(function () {
  'use strict';
  var form = document.getElementById('gate');
  if (!form) return;
  var $ = function (id) { return document.getElementById(id); };
  var token = document.querySelector('meta[name="csrf-token"]').content;
  var video = $('g-video'), start = $('g-start'), answer = $('g-answer'), log = $('g-log'), canvas = document.createElement('canvas');
  var stream = null, busy = false, last = '', lastAt = 0, sound = null;

  function beep(good) {
    try {
      sound = sound || new (window.AudioContext || window.webkitAudioContext)();
      var o = sound.createOscillator(), g = sound.createGain();
      o.frequency.value = good ? 880 : 220; g.gain.value = .15;
      o.connect(g); g.connect(sound.destination); o.start(); o.stop(sound.currentTime + (good ? .12 : .4));
    } catch (e) { /* no sound */ }
    if (navigator.vibrate) navigator.vibrate(good ? 60 : [120, 80, 120]);
  }
  function count(c) { $('g-in').textContent = c.in; $('g-sold').textContent = c.sold; $('g-meter').style.width = (c.sold ? Math.round(c.in / c.sold * 100) : 0) + '%'; }
  function show(kind, title, detail) {
    answer.className = 'gt-answer ' + kind;
    answer.innerHTML = '<strong></strong><p></p>';
    answer.firstChild.textContent = title; answer.lastChild.textContent = detail;
  }
  function check(code) {
    code = code.trim();
    if (!code || busy) return;
    busy = true;
    show('', 'Checking…', '');
    var data = new FormData(form);
    data.set('code', code); data.set('csrf_token', token);
    fetch(location.pathname, { method: 'POST', body: data, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
      if (r.error) throw new Error(r.error);
      show(r.ok ? 'is-yes' : 'is-no', r.title, [r.holder, r.detail].filter(Boolean).join('. '));
      beep(r.ok); count(r);
      var li = document.createElement('li');
      li.className = r.ok ? 'is-yes' : 'is-no';
      li.innerHTML = '<span></span><b></b><time></time>';
      li.children[0].textContent = r.holder || code.slice(0, 28); li.children[1].textContent = r.title;
      li.children[2].textContent = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
      log.prepend(li);
      while (log.children.length > 12) log.lastChild.remove();
    }).catch(function (e) {
      // No answer is never a yes.
      show('is-no', 'Not checked', e instanceof TypeError || e instanceof SyntaxError ? 'No connection. Do not let anyone in on this scan; try again.' : e.message);
      last = '';
      beep(false);
    }).then(function () { busy = false; $('g-code').value = ''; });
  }
  form.addEventListener('submit', function (event) { event.preventDefault(); check($('g-code').value); });

  function tick() {
    if (!stream) return;
    if (video.readyState >= 2 && !busy) {
      var scale = Math.min(1, 800 / Math.max(video.videoWidth, video.videoHeight)), ctx = canvas.getContext('2d', { willReadFrequently: true });
      canvas.width = video.videoWidth * scale; canvas.height = video.videoHeight * scale;
      ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
      var found = window.jsQR(ctx.getImageData(0, 0, canvas.width, canvas.height).data, canvas.width, canvas.height);
      // The same ticket stays in view for a moment after it is read.
      if (found && found.data && (found.data !== last || Date.now() - lastAt > 6000)) { last = found.data; lastAt = Date.now(); check(found.data); }
    }
    setTimeout(tick, 150);
  }
  function stop() { if (stream) stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; video.hidden = true; start.textContent = 'Open camera'; }
  start.addEventListener('click', function () {
    if (stream) { stop(); return; }
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { show('is-no', 'No camera here', 'Type the ticket number instead.'); return; }
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(function (s) { stream = s; video.srcObject = s; video.hidden = false; start.textContent = 'Close camera'; return video.play().then(tick); })
      .catch(function () { show('is-no', 'Camera is blocked', 'Allow camera access in your browser, or type the ticket number.'); });
  });

  var door = $('g-door');
  function pick() {
    var open = door.selectedOptions[0].dataset.open === '1';
    if (!open) $('g-practice').checked = true;
    show('', 'Ready', open ? 'Scan a ticket, or type its number.' : 'This is not today, so practice mode is on.');
    refresh();
  }
  function refresh() { if (!document.hidden) fetch(location.pathname + '?count=1&for=' + encodeURIComponent((form.elements['for'] || {}).value || '') + '&door=' + encodeURIComponent(door.value), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(count).catch(function () {}); }
  door.addEventListener('change', function () { $('g-practice').checked = false; pick(); });
  pick();
  setInterval(refresh, 10000); // other gates are scanning too
  window.addEventListener('pagehide', stop);
})();
