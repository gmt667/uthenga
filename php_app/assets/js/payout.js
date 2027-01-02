/* Withdrawal accounts: only the fields for what was chosen. */
(function () {
  'use strict';
  var form = document.getElementById('wd-form'); if (!form) return;
  var bank = form.elements.bank, other = form.querySelector('[data-other]');
  function pick() {
    var kind = form.elements.kind.value, isBank = kind === 'bank';
    form.querySelectorAll('[data-for]').forEach(function (f) { var on = (f.dataset.for === 'bank') === isBank; f.hidden = f.disabled = !on; f.querySelectorAll('input:not(#wd-branch):not(#wd-other), select').forEach(function (i) { i.required = on; }); });
    form.elements.phone.placeholder = kind === 'tnm' ? '0881 234 567' : '0991 234 567';
    other.hidden = bank.value !== 'other'; form.elements.other_bank.required = isBank && !other.hidden;
  }
  form.addEventListener('change', pick); pick();
  var change = document.getElementById('wd-change');
  if (change) change.addEventListener('submit', function (e) { if (e.submitter && e.submitter.name === 'drop' && !confirm('Remove this account from your list?')) e.preventDefault(); });
})();
