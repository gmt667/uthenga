/* Only the fields for the chosen way of being paid. */
(function () {
  'use strict';
  var how = document.getElementById('po-how');
  function pick() { document.querySelectorAll('#payout fieldset').forEach(function (f) { f.hidden = f.disabled = f.dataset.for !== how.value; f.querySelectorAll('input:not(#po-branch)').forEach(function (i) { i.required = true; }); }); }
  how.addEventListener('change', pick); pick();
})();
