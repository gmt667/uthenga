/* Keeps every "12 tickets left" on the page true while it is open. */
(function () {
  'use strict';
  var base = (document.querySelector('meta[name="base-url"]') || {}).content || '/';
  var words = function (n, unit, when) {
    if (n < 1) return { room: 'Full tonight', bed: 'Full tonight', place: 'Full' }[unit] || 'Sold out';
    return n.toLocaleString('en-US') + ' ' + unit + (n === 1 ? '' : 's') + ' ' + when;
  };
  var spots = function () { return Array.prototype.slice.call(document.querySelectorAll('[data-left]')); };
  var part = function (key) { var at = key.lastIndexOf(':'); return [key.slice(0, at), key.slice(at + 1)]; };
  var check = function () {
    if (document.hidden) return;
    var ids = {};
    spots().forEach(function (el) { ids[part(el.dataset.left)[0]] = 1; });
    ids = Object.keys(ids).slice(0, 80);
    if (!ids.length) return;
    fetch(base + 'api/availability.php?ids=' + encodeURIComponent(ids.join(',')), { credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) throw r; return r.json(); })
      .then(function (data) {
        spots().forEach(function (el) {
          var key = part(el.dataset.left), found = data.left[key[0]];
          if (!found || found[key[1]] == null) return;
          var n = +found[key[1]];
          if (key[1] === 'total' && found.when) el.dataset.when = found.when;
          el.textContent = words(n, el.dataset.unit, el.dataset.when);
          el.classList.toggle('is-gone', n < 1); el.classList.toggle('is-few', n > 0 && n <= 5);
        });
        document.dispatchEvent(new CustomEvent('uthenga:left', { detail: data.left }));
      }).catch(function () { /* Keep the last count; the server checks again when someone books. */ });
  };
  if (!spots().length) return;
  setInterval(check, 15000);
  document.addEventListener('visibilitychange', check);
  window.addEventListener('pageshow', function (e) { if (e.persisted) check(); });
  window.UthengaLeft = check;
})();
