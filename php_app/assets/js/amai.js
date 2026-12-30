/* Uthenga AI. Everything from the server goes in as text, never as markup. */
(function () {
  'use strict';
  var page = document.getElementById('amai'), talk = document.getElementById('am-talk'), form = document.getElementById('am-form'), box = document.getElementById('am-q'), clear = document.getElementById('am-clear');
  if (!page) return;
  var base = document.querySelector('meta[name="base-url"]').content, token = document.querySelector('meta[name="csrf-token"]').content, busy = false, hello = talk.querySelector('.am-hello'), key = 'uthenga-ai', said = [];
  function make(tag, cls, text) { var el = document.createElement(tag); if (cls) el.className = cls; if (text !== undefined) el.textContent = text; return el; }
  // The talk is still here after looking at something and coming back.
  function keep() { try { sessionStorage.setItem(key, JSON.stringify(said.slice(-12))); } catch (e) { /* private mode */ } }
  function send(body) { return fetch(base + 'api/ai/chat.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token }, body: JSON.stringify(body) }).then(function (r) { return r.json(); }); }
  function show(area, data, question) {
    area.textContent = ''; area.append(make('p', '', data.reply));
    if (data.items && data.items.length) {
      var list = make('ul', 'am-found');
      data.items.forEach(function (i) {
        var row = make('li'), a = make('a', i.image ? '' : 'is-plain'), what = make('span'), price = make('span', 'am-price');
        var away = /^https:/.test(i.url); a.href = away ? i.url : base + i.url; if (away) { a.target = '_blank'; a.rel = 'noopener'; }
        if (i.image) { var pic = make('img'); pic.src = i.image; pic.alt = ''; pic.loading = 'lazy'; pic.onerror = function () { pic.remove(); a.className = 'is-plain'; }; a.append(pic); }
        what.append(make('strong', '', i.title), document.createTextNode(i.about)); if (i.price || i.left) price.append(make('b', '', i.price), document.createTextNode(' ' + i.left)); a.append(what, price); row.append(a); list.append(row);
      });
      area.append(list);
    }
    var next = make('div', 'am-next');
    (data.links || []).forEach(function (l) { var a = make('a', 'btn btn-secondary btn-sm', l[0]); var out = /^https:/.test(l[1]); a.href = out ? l[1] : base + l[1]; if (out) { a.target = '_blank'; a.rel = 'noopener'; } next.append(a); });
    (data.ask || []).forEach(function (q) { var b = make('button', '', q); b.type = 'button'; b.setAttribute('data-ask', ''); next.append(b); });
    if (data.where && question && navigator.geolocation && !data.shared) {
      var here = make('button', 'am-here', 'Use my location'); here.type = 'button';
      here.onclick = function () {
        here.disabled = true; here.textContent = 'Finding you…';
        navigator.geolocation.getCurrentPosition(function (p) { data.shared = true; keep(); here.remove(); ask(/\b(me|here|my)\b/i.test(question) || !/\bfrom\b/i.test(question) ? question : question + ' from here', [p.coords.latitude, p.coords.longitude]); },
          function () { here.disabled = false; here.textContent = 'Use my location'; if (!area.querySelector('.am-no')) area.append(make('p', 'am-no', 'Your phone did not share it. Type the nearest town instead.')); }, { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 });
      };
      next.prepend(here);
    }
    if (next.children.length) area.append(next);
    if (data.map) { var from = make('p', 'am-src'), osm = make('a', '', 'OpenStreetMap'); osm.href = 'https://www.openstreetmap.org/copyright'; osm.target = '_blank'; osm.rel = 'noopener'; from.append('Map data © ', osm, ' contributors'); area.append(from); }
    if (question) {
      var wrong = make('button', 'am-wrong', data.told ? 'Thank you. Our team will look at it.' : 'This is wrong'); wrong.type = 'button'; wrong.disabled = !!data.told;
      wrong.onclick = function () { wrong.disabled = true; send({ message: question, wrong: true }).then(function (d) { wrong.textContent = d.message; if (d.success) { data.told = true; keep(); } }, function () { wrong.disabled = false; wrong.textContent = 'That did not send. Try again'; }); };
      area.append(wrong);
    }
  }
  function add(question) { if (hello) hello.hidden = true; if (clear) clear.hidden = false; var q = make('p', 'am-q', question), area = make('div', 'am-a'); talk.append(q, area); return [q, area]; }
  function ask(question, at) {
    question = question.trim();
    if (busy || !question) return;
    busy = true;
    var pair = add(question), area = pair[1]; area.append(make('p', 'am-wait', 'Looking…')); box.value = ''; pair[0].scrollIntoView({ block: 'start', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    send(at ? { message: question, at: at } : { message: question }).then(function (d) { if (d.success) { var one = { q: question, a: d }; said.push(one); keep(); show(area, d, question); } else show(area, { reply: d.message }); }, function () { show(area, { reply: 'I cannot reach Uthenga. Check your connection and ask again.', ask: [question] }); })
      .then(function () { busy = false; if (matchMedia('(pointer: fine)').matches) box.focus({ preventScroll: true }); });
  }
  form.addEventListener('submit', function (e) { e.preventDefault(); ask(box.value); });
  document.addEventListener('click', function (e) { var b = e.target.closest('[data-ask]'); if (b) ask(b.textContent); });
  if (clear) clear.addEventListener('click', function () { said = []; keep(); talk.querySelectorAll('.am-q, .am-a').forEach(function (el) { el.remove(); }); hello.hidden = false; clear.hidden = true; box.focus(); });
  var first = page.dataset.first;
  try { said = JSON.parse(sessionStorage.getItem(key)) || []; } catch (e) { said = []; }
  // A question in the address is asked once. Coming back to the page shows the answer instead of asking again.
  var again = first && said.length && said[said.length - 1].q === first;
  said.forEach(function (one) { show(add(one.q)[1], one.a, one.q); });
  if (first && !again) ask(first);
  else if (said.length) { var last = talk.querySelectorAll('.am-q'); last[last.length - 1].scrollIntoView({ block: 'start' }); }
  if (first) history.replaceState(null, '', location.pathname);
})();
