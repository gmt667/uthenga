/* Shared behaviour for the customer and vendor workspaces. */
(function () {
  'use strict';
  var base = (document.querySelector('meta[name="base-url"]') || {}).content || '/';
  var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

  function notice(text, good) {
    var box = document.querySelector('.ws-toast') || document.body.appendChild(Object.assign(document.createElement('p'), { className: 'ws-toast' }));
    box.setAttribute('role', good ? 'status' : 'alert');
    box.classList.toggle('is-bad', !good);
    box.textContent = text;
    box.hidden = false;
    clearTimeout(box._t);
    box._t = setTimeout(function () { box.hidden = true; }, good ? 5000 : 9000);
  }

  // The browser's own confirm() is untranslatable and easy to dismiss by habit.
  function ask(text, verb) {
    return new Promise(function (resolve) {
      var box = document.createElement('dialog');
      box.className = 'ws-dialog';
      box.innerHTML = '<form method="dialog"><p></p><div><button class="btn btn-secondary" value="no">Go back</button><button class="btn btn-primary" value="yes"></button></div></form>';
      box.querySelector('p').textContent = text;
      box.querySelector('[value="yes"]').textContent = verb;
      document.body.appendChild(box);
      box.addEventListener('close', function () { resolve(box.returnValue === 'yes'); box.remove(); });
      box.showModal();
    });
  }

  document.addEventListener('submit', function (event) {
    var form = event.target;
    var confirmText = form.dataset.confirm;
    if (!form.dataset.api && !confirmText) return;
    if (form.dataset.confirmed) return;
    event.preventDefault();
    var button = event.submitter || form.querySelector('[type="submit"]');
    (confirmText ? ask(confirmText, button.textContent.trim()) : Promise.resolve(true)).then(function (yes) {
      if (!yes) return;
      if (!form.dataset.api) { form.dataset.confirmed = '1'; form.requestSubmit(button); return; }
      var data = new FormData(form);
      data.append('action', form.dataset.api);
      data.append('csrf_token', token);
      button.disabled = true;
      fetch(base + 'request_api.php', { method: 'POST', body: data, credentials: 'same-origin' })
        .then(function (response) { return response.json(); })
        .then(function (result) {
          if (!result.success) throw new Error(result.message || 'That did not work. Please try again.');
          try { sessionStorage.setItem('ws-notice', result.message || 'Done.'); } catch (e) { /* private mode */ }
          location.reload();
        })
        .catch(function (error) { button.disabled = false; notice(error instanceof SyntaxError || error instanceof TypeError ? 'We could not reach Uthenga. Check your connection and try again.' : error.message, false); });
    });
  });

  document.addEventListener('click', function (event) {
    var side = event.target.closest('[data-side-toggle]');
    if (side) { side.setAttribute('aria-expanded', String(document.body.classList.toggle('is-side-open'))); return; }
    if (document.body.classList.contains('is-side-open') && !event.target.closest('.vw-side')) {
      document.body.classList.remove('is-side-open');
      document.querySelector('[data-side-toggle]').setAttribute('aria-expanded', 'false');
    }
    var theme = event.target.closest('[data-theme-switch]');
    if (theme) {
      var next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
      document.documentElement.dataset.theme = next;
      document.cookie = 'uthenga-theme=' + next + ';path=/;max-age=31536000;samesite=lax';
      try { localStorage.setItem('uthenga-theme', next); } catch (e) { /* private mode */ }
      label();
    }
    var add = event.target.closest('[data-add-row]');
    if (add) {
      var list = document.getElementById(add.dataset.addRow), row = list.lastElementChild.cloneNode(true);
      row.querySelectorAll('input, textarea').forEach(function (f) { f.value = ''; });
      list.appendChild(row);
      row.querySelector('input, textarea').focus();
    }
    var drop = event.target.closest('[data-drop-row]');
    if (drop) {
      var item = drop.closest('li');
      if (item.parentNode.children.length > 1) item.remove(); else item.querySelectorAll('input, textarea').forEach(function (f) { f.value = ''; });
    }
  });

  function label() {
    document.querySelectorAll('[data-theme-switch]').forEach(function (b) { b.textContent = document.documentElement.dataset.theme === 'dark' ? 'Light mode' : 'Dark mode'; });
  }
  function drawCodes() {
    if (!window.qrcode) return;
    document.querySelectorAll('[data-qr]').forEach(function (el) {
      if (!el.dataset.qr || el.dataset.drawn) return;
      var qr = window.qrcode(0, 'M');
      qr.addData(el.dataset.qr, /^[0-9A-Z $%*+\-.\/:]+$/.test(el.dataset.qr) ? 'Alphanumeric' : 'Byte'); qr.make();
      el.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 0, scalable: true });
      el.dataset.drawn = '1';
    });
  }
  label(); drawCodes();
  var tabs = document.querySelector('.cx-tabs .ut-wrap'), current = tabs && tabs.querySelector('[aria-current]');
  if (current) tabs.scrollLeft = current.offsetLeft - tabs.clientWidth / 2 + current.clientWidth / 2;
  try { var saved = sessionStorage.getItem('ws-notice'); if (saved) { sessionStorage.removeItem('ws-notice'); notice(saved, true); } } catch (e) { /* private mode */ }
  if (location.hash.length > 1) { var thread = document.getElementById(decodeURIComponent(location.hash.slice(1))); if (thread && thread.tagName === 'DETAILS') thread.open = true; }
})();

// Office tables become cards on a phone: each cell needs to know its own heading.
if (document.body.classList.contains('office')) document.querySelectorAll('.admin-content table').forEach((table) => {
  const phone = matchMedia('(max-width: 620px)').matches;
  const heads = [...table.querySelectorAll(':scope > thead > tr:last-child > th')].map((th) => th.textContent.trim());
  if (heads.length < 4 || table.closest('details, .modal')) return;
  table.classList.add('is-cards');
  table.querySelectorAll(':scope > tbody > tr').forEach((row) => {
    if (row.cells.length !== heads.length) return;
    [...row.cells].forEach((cell, i) => {
      if (heads[i] && i > 0 && !table.tHead.rows[table.tHead.rows.length - 1].cells[i].querySelector('.sr-only')) cell.dataset.head = heads[i];
      if (phone && cell.childNodes.length > 1) { const all = document.createElement('div'); all.append(...cell.childNodes); cell.append(all); }
    });
  });
});

// A form that cannot be undone asks once more.
document.addEventListener('submit', function (e) { var say = e.target.getAttribute && e.target.getAttribute('data-sure'); if (say && !confirm(say)) e.preventDefault(); });
