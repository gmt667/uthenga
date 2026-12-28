/* Trip planner: keeps the total right, and keeps the choices in the address so a plan can be shared. */
(function () {
  'use strict';
  var form = document.getElementById('pl'), list = document.getElementById('pl-list'), sum = document.getElementById('pl-sum'), left = document.getElementById('pl-left');
  if (!form) return;
  var money = function (n) { return 'MK ' + Math.round(n).toLocaleString('en-US'); };
  var budget = Number(form.dataset.budget) || 0, address = new URL(location.href), saved = address.searchParams.get('pick');
  if (saved !== null) {
    var wanted = saved.split(',');
    form.querySelectorAll('input').forEach(function (i) { i.checked = wanted.indexOf(i.value || i.name + '-none') > -1; });
  }
  function update() {
    var total = 0, picks = [];
    list.textContent = '';
    form.querySelectorAll('input:checked').forEach(function (i) {
      picks.push(i.value || i.name + '-none');
      if (!i.value) return;
      total += Number(i.dataset.price);
      var row = document.createElement('li'), name = document.createElement('span'), price = document.createElement('span'), book = document.createElement('a');
      name.textContent = i.dataset.title; price.textContent = Number(i.dataset.price) ? money(i.dataset.price) : 'Free'; book.textContent = 'Book'; book.href = i.dataset.url; book.setAttribute('aria-label', 'Book ' + i.dataset.title);
      row.append(name, price, book); list.append(row);
    });
    if (!list.children.length) { var none = document.createElement('li'); none.textContent = 'Choose what you like on this page.'; list.append(none); }
    sum.textContent = money(total);
    left.textContent = budget ? (total > budget ? money(total - budget) + ' over your budget' : money(budget - total) + ' of your budget left') : '';
    left.className = budget && total > budget ? 'is-over' : '';
    address.searchParams.set('pick', picks.join(',')); history.replaceState(null, '', address);
  }
  form.addEventListener('change', update); update();
  document.getElementById('pl-share').addEventListener('click', function () {
    var button = this, done = function (said) { button.textContent = said; setTimeout(function () { button.textContent = 'Copy a link to this plan'; }, 2500); };
    if (navigator.share && matchMedia('(pointer: coarse)').matches) { navigator.share({ title: document.title, url: address.href }).catch(function () {}); return; }
    navigator.clipboard ? navigator.clipboard.writeText(address.href).then(function () { done('Link copied'); }, function () { done('Copy the address from the top of the page'); }) : done('Copy the address from the top of the page');
  });
})();
