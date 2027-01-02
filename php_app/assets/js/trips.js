/* The bus company's forms: a name box for each seat, the total as it grows, weekly or once, and more than one kind of seat. */
(function () {
  'use strict';
  function $(s, at) { return (at || document).querySelector(s); }
  function all(s, at) { return Array.prototype.slice.call((at || document).querySelectorAll(s)); }

  var sell = $('[data-sell]');
  if (sell) {
    var box = $('[data-names]', sell), total = $('[data-total]', sell);
    var fit = function () {
      var n = Math.max(1, Math.min(20, +sell.elements.many.value || 1)), have = box.children.length;
      for (; have < n; have++) {
        var d = box.firstElementChild.cloneNode(true), i = $('input', d), l = $('label', d);
        i.id = 's-name' + have; l.htmlFor = i.id; l.textContent = (box.dataset.names || 'Passenger') + ' ' + (have + 1); i.value = ''; i.required = false; i.placeholder = 'Same name if left empty'; box.appendChild(d);
      }
      while (box.children.length > n) box.lastElementChild.remove();
      var kind = $('[data-fare]:checked', sell) || $('[data-fare][type=hidden]', sell), free = $('[data-free]', sell), gift = free && free.checked;
      total.textContent = gift ? 'Nothing to pay' : kind ? (+kind.dataset.fare ? 'They pay MK ' + (kind.dataset.fare * n).toLocaleString('en-US') : 'Free') : '';
      if (free) { $('[data-pay]', sell).hidden = gift; $('[data-word]', sell).textContent = gift ? 'Give' : 'Sell'; }
    };
    sell.addEventListener('input', fit); sell.addEventListener('change', fit); fit();
  }

  var plan = $('[data-plan]');
  if (plan) {
    var often = function () {
      var once = plan.elements.often.value === 'once';
      all('[data-weekly]', plan).forEach(function (x) { x.hidden = once; }); all('[data-once]', plan).forEach(function (x) { x.hidden = !once; });
    };
    plan.addEventListener('change', often); often();
  }

  var route = $('[data-route]');
  if (route) {
    var kinds = $('[data-kinds]', route), more = $('[data-more-kinds]', route);
    var show = function () {
      var one = kinds.children.length === 1;
      all('[data-many]', kinds).forEach(function (x) { x.hidden = one; }); $('[data-one]', route).hidden = !one; more.hidden = kinds.children.length > 3;
    };
    more.addEventListener('click', function () {
      var n = kinds.children.length, d = kinds.lastElementChild.cloneNode(true);
      all('input', d).forEach(function (i) { i.name = i.name.replace(/\[\d+\]/, '[' + n + ']'); if (i.id) i.id = i.id.replace(/\d+$/, n); i.value = i.type === 'hidden' ? '0' : ''; i.required = false; });
      all('label', d).forEach(function (l) { l.htmlFor = l.htmlFor.replace(/\d+$/, n); });
      $('[name*=name]', d).placeholder = 'Business'; kinds.appendChild(d); show(); $('[name*=name]', n === 1 ? kinds : d).focus();
    });
    show();
  }
}());
