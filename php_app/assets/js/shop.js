/* Choosing drinks on the shelf without leaving the page. Without this file each button still works as a normal form. */
(function () {
  var bar = document.querySelector('.sh-bar');
  var waiting = new Map(); // form -> timer
  var sending = new Set();

  function show(form, quantity) {
    form.dataset.in = quantity;
    form.querySelector('.sh-add__first').hidden = quantity > 0;
    form.querySelector('.sh-step').hidden = quantity < 1;
    if (quantity > 0) form.querySelector('input[type=number]').value = quantity;
  }

  function send(form) {
    clearTimeout(waiting.get(form));
    waiting.delete(form);
    var asked = Number(form.dataset.in);
    var body = new FormData(form);
    body.set('quantity', asked);
    body.set('ajax', '1');
    var job = fetch(form.getAttribute('action'), { method: 'POST', body: body, credentials: 'same-origin' }).then(function (r) {
      if (!r.ok || r.redirected) throw new Error('refused');
      return r.json();
    }).then(function (cart) {
      if (!waiting.has(form)) show(form, cart.quantity);
      form.querySelector('.sh-add__say').textContent = cart.quantity < asked ? 'Only ' + cart.quantity + ' left' : '';
      ['label', 'subtotal', 'delivery'].forEach(function (k) { bar.querySelector('[data-cart=' + k + ']').textContent = cart[k]; });
      bar.hidden = !cart.count;
    }).catch(function () {
      form.querySelector('.sh-add__say').textContent = 'That did not save. Reload the page and try again.';
    }).finally(function () { sending.delete(job); });
    sending.add(job);
    return job;
  }

  function choose(form, quantity) {
    var max = Number(form.dataset.max);
    var first = Number(form.dataset.in) === 0;
    quantity = Math.max(0, Math.min(max, Math.floor(quantity) || 0));
    form.querySelector('.sh-add__say').textContent = '';
    show(form, quantity);
    if (first && quantity) form.querySelector('[data-step="1"]').focus({ preventScroll: true });
    if (!quantity) form.querySelector('.sh-add__first').focus({ preventScroll: true });
    clearTimeout(waiting.get(form));
    waiting.set(form, setTimeout(function () { send(form); }, 250));
  }

  document.addEventListener('submit', function (e) {
    var form = e.target.closest('.sh-add');
    if (!form) return;
    e.preventDefault();
    var step = e.submitter && e.submitter.dataset.step;
    var typed = document.activeElement && document.activeElement.type === 'number' && form.contains(document.activeElement);
    if (typed) return choose(form, Number(document.activeElement.value));
    choose(form, step ? Number(form.dataset.in) + Number(step) : 1);
  });
  document.addEventListener('change', function (e) {
    var form = e.target.type === 'number' && e.target.closest('.sh-add');
    if (form) choose(form, Number(e.target.value));
  });
  // Leaving for the cart or payment waits for the last choice to be saved.
  bar.addEventListener('click', function (e) {
    var link = e.target.closest('a');
    if (!link || (!waiting.size && !sending.size)) return;
    e.preventDefault();
    Array.from(waiting.keys()).forEach(send);
    Promise.all(Array.from(sending)).then(function () { location.href = link.href; });
  });
})();
