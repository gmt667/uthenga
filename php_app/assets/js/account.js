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
  // A wrong or blocked address sends our message straight back. Say so instead of leaving people waiting.
  var returned = document.querySelector('[data-undelivered]');
  if (returned) {
    var tries = 0;
    var ask = function () {
      fetch('verify-account.php?arrived=1', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (answer) {
        if (!answer.problem) { if (++tries < 12) setTimeout(ask, tries < 5 ? 5000 : 15000); return; }
        document.querySelectorAll('.ut-auth .alert').forEach(function (other) { if (other !== returned) other.hidden = true; });
        returned.textContent = answer.problem;
        returned.hidden = false;
        var fix = document.querySelector('[data-fix-email]');
        if (fix) fix.open = true;
      }).catch(function () {});
    };
    setTimeout(ask, 4000);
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
