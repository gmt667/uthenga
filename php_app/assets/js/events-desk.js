/* The organiser's form: the poster before it is sent, more than one day, as many tickets as needed, and the two teams of a match. */
(function () {
  'use strict';
  function $(s, at) { return (at || document).querySelector(s); }
  function all(s, at) { return Array.prototype.slice.call((at || document).querySelectorAll(s)); }

  all('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var was = b.textContent, done = function (ok) { b.textContent = ok ? 'Copied' : b.dataset.copy; setTimeout(function () { b.textContent = was; }, ok ? 1800 : 12000); };
      if (navigator.clipboard) navigator.clipboard.writeText(b.dataset.copy).then(function () { done(true); }, function () { done(false); }); else done(false);
    });
  });

  var which = $('.ed-which');
  if (which) which.addEventListener('change', function (e) {
    var every = $('[data-all]', which), rest = all('input:not([data-all])', which);
    if (e.target === every && every.checked) rest.forEach(function (i) { i.checked = false; });
    else if (e.target !== every) every.checked = !rest.some(function (i) { return i.checked; });
  });

  var form = $('[data-event]');
  if (!form) return;

  /* The poster, as soon as it is chosen. */
  var poster = form.elements.poster, see = $('[data-see]', form);
  poster.addEventListener('change', function () { if (!poster.files[0]) return; see.src = URL.createObjectURL(poster.files[0]); see.hidden = false; });

  var more = $('[data-days]', form), last = $('[data-last]', form), day = form.elements.day;
  var days = function () { last.hidden = !more.checked; form.elements.last.min = day.value || form.elements.last.min; if (more.checked && (!form.elements.last.value || form.elements.last.value < day.value)) form.elements.last.value = day.value; };
  more.addEventListener('change', days); day.addEventListener('change', days);

  /* A place they used before brings its town. */
  form.elements.place.addEventListener('change', function () {
    var o = all('#places option').filter(function (x) { return x.value === form.elements.place.value; })[0];
    if (o && o.dataset.town && !form.elements.town.value) form.elements.town.value = o.dataset.town;
  });

  /* Tickets. */
  var box = $('[data-tickets]', form), add = $('[data-add-ticket]', form);
  var tidy = function () { var on = all('.ed-ticket:not(.is-gone)', box); on.forEach(function (t) { var r = $('[data-remove]', t); if (r) r.hidden = on.length < 2; }); add.hidden = on.length > 11; };
  add.addEventListener('click', function () {
    var n = box.children.length, d = box.lastElementChild.cloneNode(true);
    d.classList.remove('is-gone');
    all('input', d).forEach(function (i) { i.name = i.name.replace(/\[\d+\]/, '[' + n + ']'); if (i.id) i.id = i.id.replace(/^k\d+/, 'k' + n); if (i.type === 'checkbox') i.checked = false; else i.value = /\[id\]$/.test(i.name) ? '0' : ''; i.required = /\[(name|price|many)\]$/.test(i.name); });
    all('label[for]', d).forEach(function (l) { l.htmlFor = l.htmlFor.replace(/^k\d+/, 'k' + n); });
    all('details', d).forEach(function (x) { x.open = false; }); $('[data-sold]', d).textContent = ''; $('[data-had]', d).hidden = true;
    if (!$('[data-remove]', d)) { var r = document.createElement('button'); r.type = 'button'; r.className = 'ut-link'; r.dataset.remove = ''; r.textContent = 'Remove'; d.append(r); }
    box.append(d); tidy(); $('input[name$="[name]"]', d).focus();
  });
  box.addEventListener('click', function (e) {
    var b = e.target.closest('[data-remove]'); if (!b) return;
    var t = b.closest('.ed-ticket'); $('[data-gone]', t).value = '1'; t.classList.add('is-gone'); all('[required]', t).forEach(function (i) { i.required = false; }); tidy();
  });
  tidy();

  /* The two teams, and a poster drawn from them. match-poster.js does the work; this hands it our fields. */
  window.eccNotify = function (m) { window.alert(m); };
  window.EventsWorkspace = {
    uploadCover: function (file) { var b = new DataTransfer(); b.items.add(file); poster.files = b.files; poster.dispatchEvent(new Event('change', { bubbles: true })); see.scrollIntoView({ behavior: 'smooth', block: 'center' }); },
    uploadTeamLogo: function () { return Promise.resolve(); }
  };
  window.addEventListener('DOMContentLoaded', function () {
    var m = window.UthengaMatch; if (!m) return;
    var kind = form.elements.kind, was = window.ED_MATCH;
    m.fill({ teams: was });
    var typed = window.ED_TYPED;
    if (typed) { ['home', 'away'].forEach(function (k) { var s = form.elements[k + '_team']; s.value = typed[k] || ''; if (s.selectedIndex < 0) s.value = ''; form.elements[k + '_other'].value = typed[k + 'Name'] || ''; s.dispatchEvent(new Event('change', { bubbles: true })); }); if (document.activeElement && /_other$/.test(document.activeElement.name)) document.activeElement.blur(); }
    var now = function () { var t = m.value(); if (t && was) ['home', 'away'].forEach(function (k) { if (was[k] && was[k].name === t[k].name && was[k].logo) t[k].logo = was[k].logo; }); m.poster({ teams: t, category: kind.value, start_date: day.value, start_time: form.elements.from.value, venue_name: form.elements.place.value }); };
    form.addEventListener('change', function (e) { if (e.target.id !== 'ew-poster-photo' && e.target !== poster) now(); }); now();
  });
}());
