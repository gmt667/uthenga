/* Copying the invitation link. */
(function () {
  'use strict';
  var box = document.getElementById('iv-link'), said = document.getElementById('iv-said');
  document.getElementById('iv-copy').addEventListener('click', function () {
    box.select();
    (navigator.clipboard ? navigator.clipboard.writeText(box.value) : Promise.reject()).catch(function () { if (!document.execCommand('copy')) throw 0; })
      .then(function () { said.textContent = 'Copied.'; }, function () { said.textContent = 'Press and hold the link to copy it.'; });
  });
})();
