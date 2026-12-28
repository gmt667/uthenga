/* Account forms: show password, matching passwords, one submission only. */
(function () {
  'use strict';
  document.querySelectorAll('[data-show-password]').forEach(function (box) {
    box.addEventListener('change', function () {
      box.dataset.showPassword.split(' ').forEach(function (id) { document.getElementById(id).type = box.checked ? 'text' : 'password'; });
    });
  });
  // The browser keeps its place after sending, which can leave the message above out of sight.
  var message = document.querySelector('.ut-auth .alert');
  if (message) {
    if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
    var bring = function () { message.tabIndex = -1; message.focus({ preventScroll: true }); window.scrollTo(0, Math.max(0, message.getBoundingClientRect().top + window.scrollY - 140)); };
    bring();
    window.addEventListener('load', function () { setTimeout(bring, 60); });
    window.addEventListener('pagehide', function () { history.scrollRestoration = 'auto'; });
  }
  document.querySelectorAll('[data-match]').forEach(function (field) {
    var other = document.getElementById(field.dataset.match);
    function check() { field.setCustomValidity(field.value && field.value !== other.value ? 'The two passwords are different.' : ''); }
    field.addEventListener('input', check); other.addEventListener('input', check);
  });
  document.querySelectorAll('.ut-auth__form').forEach(function (form) {
    form.addEventListener('submit', function () {
      var button = form.querySelector('[type="submit"]');
      setTimeout(function () { button.disabled = true; }, 0);
      setTimeout(function () { button.disabled = false; }, 8000);
    });
  });
})();
