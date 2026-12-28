/* Uthenga AI. Everything from the server goes in as text, never as markup. */
(function () {
  'use strict';
  var page = document.getElementById('amai'), talk = document.getElementById('am-talk'), form = document.getElementById('am-form'), box = document.getElementById('am-q');
  if (!page) return;
  var base = document.querySelector('meta[name="base-url"]').content, token = document.querySelector('meta[name="csrf-token"]').content, busy = false;
  function make(tag, cls, text) { var el = document.createElement(tag); if (cls) el.className = cls; if (text !== undefined) el.textContent = text; return el; }
  function show(area, data) {
    area.textContent = ''; area.append(make('p', '', data.reply));
    if (data.items && data.items.length) {
      var list = make('ul', 'am-found');
      data.items.forEach(function (i) {
        var row = make('li'), a = make('a', i.image ? '' : 'is-plain'), what = make('span'), price = make('span', 'am-price');
        a.href = base + i.url;
        if (i.image) { var pic = make('img'); pic.src = i.image; pic.alt = ''; pic.loading = 'lazy'; a.append(pic); }
        what.append(make('strong', '', i.title), document.createTextNode(i.about)); price.append(make('b', '', i.price), document.createTextNode(' ' + i.left)); a.append(what, price); row.append(a); list.append(row);
      });
      area.append(list);
    }
    var next = make('div', 'am-next');
    (data.links || []).forEach(function (l) { var a = make('a', 'btn btn-secondary btn-sm', l[0]); var out = /^https:/.test(l[1]); a.href = out ? l[1] : base + l[1]; if (out) { a.target = '_blank'; a.rel = 'noopener'; } next.append(a); });
    (data.ask || []).forEach(function (q) { var b = make('button', '', q); b.type = 'button'; b.setAttribute('data-ask', ''); next.append(b); });
    if (next.children.length) area.append(next);
  }
  function ask(question) {
    if (busy || !question.trim()) return;
    busy = true;
    var hello = talk.querySelector('.am-hello'); if (hello) hello.remove();
    var said = make('p', 'am-q', question), area = make('div', 'am-a'); area.append(make('p', 'am-wait', 'Looking…')); talk.append(said, area); box.value = ''; said.scrollIntoView({ block: 'start', behavior: 'smooth' });
    fetch(base + 'api/ai/chat.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token }, body: JSON.stringify({ message: question }) })
      .then(function (r) { return r.json(); }).then(function (d) { show(area, d.success ? d : { reply: d.message }); }, function () { show(area, { reply: 'I cannot reach Uthenga. Check your connection and ask again.' }); })
      .then(function () { busy = false; if (matchMedia('(pointer: fine)').matches) box.focus({ preventScroll: true }); });
  }
  form.addEventListener('submit', function (e) { e.preventDefault(); ask(box.value); });
  document.addEventListener('click', function (e) { var b = e.target.closest('[data-ask]'); if (b) ask(b.textContent); });
  if (page.dataset.first) ask(page.dataset.first);
})();
