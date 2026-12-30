/* YouTube videos beside posters. Nothing of YouTube's player loads until someone presses play. */
(function () {
  'use strict';
  function player(id, name) {
    var f = document.createElement('iframe');
    f.src = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(id) + '?autoplay=1&rel=0&playsinline=1';
    f.title = name; f.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen'; f.allowFullscreen = true; f.referrerPolicy = 'strict-origin-when-cross-origin';
    return f;
  }
  var box = null;
  function show(id, name, from) {
    if (!box) {
      box = document.createElement('dialog'); box.className = 'ut-show';
      box.innerHTML = '<div class="ut-show__top"><strong></strong><button type="button">Close</button></div><div class="ut-show__film"></div><p><a target="_blank" rel="noopener">Watch on YouTube</a></p>';
      box.querySelector('button').addEventListener('click', function () { box.close(); });
      box.addEventListener('click', function (e) { if (e.target === box) box.close(); });
      // Taking the player away is what stops the sound.
      box.addEventListener('close', function () { box.querySelector('.ut-show__film').textContent = ''; document.dispatchEvent(new CustomEvent('ut-video', { detail: false })); if (box.from) box.from.focus({ preventScroll: true }); });
      document.body.append(box);
    }
    box.from = from;
    box.querySelector('strong').textContent = name;
    box.setAttribute('aria-label', name);
    box.querySelector('p a').href = 'https://www.youtube.com/watch?v=' + id;
    box.querySelector('.ut-show__film').replaceChildren(player(id, name));
    box.showModal();
    document.dispatchEvent(new CustomEvent('ut-video', { detail: true }));
  }
  document.addEventListener('click', function (e) {
    var at = e.target.closest && e.target.closest('[data-video]');
    if (!at || e.metaKey || e.ctrlKey || e.shiftKey) return;
    if (at.hasAttribute('data-video-big') && !window.HTMLDialogElement) return;
    e.preventDefault();
    if (at.hasAttribute('data-video-big')) return show(at.dataset.video, at.dataset.name, at);
    var film = player(at.dataset.video, at.dataset.name); at.replaceWith(film); film.focus();
  });
})();
