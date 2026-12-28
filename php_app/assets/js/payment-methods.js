/* Saved payment methods. Names from the payment company are written as text, never as markup. */
(function () {
  'use strict';
  var $ = function (id) { return document.getElementById(id); };
  var api = document.querySelector('meta[name="base-url"]').content + 'api/tie/transport/payment-methods.php', token = document.querySelector('meta[name="csrf-token"]').content;
  function make(tag, cls, text) { var el = document.createElement(tag); if (cls) el.className = cls; if (text) el.textContent = text; return el; }
  function say(text, bad) { var s = $('pm-said'); s.className = 'alert ' + (bad ? 'alert-error' : 'alert-success'); s.textContent = text; s.scrollIntoView({ block: 'nearest' }); }
  function read(r) {
    return r.json().then(function (j) {
      if (j.success) return j.result;
      var f = j.error && j.error.details && j.error.details.fields;
      if (j.error && /provider/i.test(j.error.message || '')) throw new Error('The payment company is not answering right now. Please try again later.');
      throw new Error(f ? Object.values(f)[0] : (j.error && j.error.message) || 'That did not work. Please try again.');
    }, function () { throw new Error('We could not reach Uthenga. Please try again.'); });
  }
  function get(what) { return fetch(api + '?action=' + what, { credentials: 'same-origin' }).then(read); }
  function post(data) { return fetch(api, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token }, body: JSON.stringify(data) }).then(read); }
  function act(button, data, done) { button.disabled = true; return post(data).then(function (r) { say(done); return r.methods ? show(r) : load(); }).catch(function (e) { say(e.message, true); }).then(function () { button.disabled = false; }); }
  function show(r) {
    var box = $('pm-list'); box.textContent = '';
    if (!r.methods.length) { box.append(make('p', 'cx-none', 'Nothing saved yet.')); return; }
    var list = make('ul', 'cx-trips');
    r.methods.forEach(function (m) {
      var mobile = m.channel === 'mobile_money', li = make('li', 'pm-row'), what = make('div'), end = make('div', 'pm-do');
      what.append(make('strong', '', (mobile ? m.operator_name || 'Mobile money' : m.bank_name || 'Bank transfer')));
      what.append(make('p', '', mobile ? m.mobile_number_masked : m.account_number ? m.account_number + ', ' + m.account_name : 'We are still getting your account number.'));
      if (m.is_default) what.append(make('p', '', 'Used first'));
      else { var first = make('button', 'ut-link', 'Use this first'); first.type = 'button'; first.onclick = function () { act(first, { action: 'set_default', id: m.id }, 'This one is now used first.'); }; end.append(first); }
      var gone = make('button', 'ut-link', 'Remove'); gone.type = 'button'; gone.onclick = function () { if (window.confirm('Remove this payment method?')) act(gone, { action: 'remove', id: m.id }, 'Removed.'); }; end.append(gone);
      li.append(what, end); list.append(li);
    });
    box.append(list);
  }
  function load() { return get('list').then(show).catch(function (e) { $('pm-list').textContent = ''; $('pm-list').append(make('p', 'cx-none', e.message)); }); }
  load();
  get('operators').then(function (r) {
    var s = $('pm-op'); s.textContent = '';
    s.append(new Option(r.operators.length ? 'Choose' : 'Not available right now', '')); r.operators.forEach(function (o) { s.append(new Option(o.name, o.ref_id)); });
    if (!r.operators.length) $('pm-form').querySelector('button').disabled = true;
  }).catch(function () { $('pm-op').options[0].text = 'Not available right now'; });
  $('pm-form').addEventListener('submit', function (e) { e.preventDefault(); var form = this; act(form.querySelector('button'), { action: 'add_mobile_money', mobile: $('pm-no').value.trim(), operator_ref_id: $('pm-op').value }, 'Number saved.').then(function () { $('pm-no').value = ''; }); });
  $('pm-bank').addEventListener('click', function () { act(this, { action: 'add_bank_transfer' }, 'Your account number is ready.'); });
})();
