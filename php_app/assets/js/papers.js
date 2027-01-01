/* Sign-up: the place on the map, smaller photos before they are sent, and the three photos of the face. */
(function () {
  'use strict';
  function put(input, blob, name) {
    try { var box = new DataTransfer(); box.items.add(new File([blob], name, { type: 'image/jpeg' })); input.files = box.files; return true; } catch (e) { return false; }
  }

  /* ---- the map ---- */
  document.querySelectorAll('[data-place]').forEach(function (at) {
    var field = at.querySelector('#spot'), say = at.querySelector('[data-say]'), box = at.querySelector('[data-map]'), here = at.querySelector('[data-here]'), look = at.querySelector('[data-gmaps]');
    var town = document.getElementById(at.dataset.town), move = null, set = false;
    function read(text) {
      try { text = decodeURIComponent(text); } catch (e) { /* as typed */ }
      var m = /!3d(-?\d{1,2}\.\d{3,})!4d(-?\d{1,3}\.\d{3,})/.exec(text) || /(-?\d{1,2}\.\d{3,})\s*,\s*(-?\d{1,3}\.\d{3,})/.exec(text);
      return m && +m[1] > -17.2 && +m[1] < -9.3 && +m[2] > 32.6 && +m[2] < 36 ? [+m[1], +m[2]] : null;
    }
    function place(la, lo, words, near) {
      set = true; field.value = la.toFixed(5) + ', ' + lo.toFixed(5); field.setCustomValidity('');
      look.href = 'https://www.google.com/maps/search/?api=1&query=' + la.toFixed(5) + ',' + lo.toFixed(5); look.textContent = 'Check it in Google Maps';
      say.textContent = words || 'Saved. Drag the pin if it is not quite right.';
      if (move) move(la, lo, near || 0);
    }
    field.addEventListener('input', function () {
      var p = read(field.value);
      if (p) place(p[0], p[1], 'Found it. Check that the pin is on your business.', 16);
      else { set = false; field.setCustomValidity(field.value.trim() ? 'Press your place on the map, or paste the two numbers from Google Maps.' : ''); }
    });
    if (navigator.geolocation) {
      here.hidden = false;
      here.addEventListener('click', function () {
        here.disabled = true; say.textContent = 'Finding you…';
        navigator.geolocation.getCurrentPosition(function (p) {
          here.disabled = false; var c = p.coords;
          if (c.latitude < -17.2 || c.latitude > -9.3 || c.longitude < 32.6 || c.longitude > 36) { say.textContent = 'You seem to be outside Malawi now. Press your place on the map instead.'; return; }
          place(c.latitude, c.longitude, c.accuracy > 100 ? 'Only right to about ' + Math.round(c.accuracy) + ' metres. Drag the pin to your door.' : 'Found you. Drag the pin if it is not quite right.', 17);
        }, function () { here.disabled = false; say.textContent = 'Your device did not share where you are. Press your place on the map instead.'; }, { enableHighAccuracy: true, timeout: 15000 });
      });
    }
    function load(src, done, fail) { var s = document.createElement('script'); s.src = src; s.async = true; s.onload = done; s.onerror = fail || function () {}; document.head.append(s); }
    function google_() {
      window.utGoogleMap = function () {
        box.hidden = false;
        var G = google.maps, map = new G.Map(box, { center: { lat: -13.97, lng: 33.79 }, zoom: 7, streetViewControl: false, mapTypeControl: true, gestureHandling: 'cooperative' }), pin = null;
        move = function (la, lo, near) {
          var p = { lat: la, lng: lo };
          if (!pin) { pin = new G.Marker({ map: map, draggable: true, position: p }); pin.addListener('dragend', function (e) { place(e.latLng.lat(), e.latLng.lng()); }); } else pin.setPosition(p);
          if (near) { map.setCenter(p); map.setZoom(near); }
        };
        map.addListener('click', function (e) { place(e.latLng.lat(), e.latLng.lng()); });
        at.view = function (la, lo) { map.setCenter({ lat: la, lng: lo }); map.setZoom(14); };
        ready();
      };
      window.gm_authFailure = leaflet; // a wrong key must not leave people without a map
      load('https://maps.googleapis.com/maps/api/js?v=weekly&callback=utGoogleMap&key=' + encodeURIComponent(at.dataset.google), null, leaflet);
    }
    function leaflet() {
      box.textContent = ''; move = null;
      var css = document.createElement('link'); css.rel = 'stylesheet'; css.href = at.dataset.lib + 'leaflet.css'; document.head.append(css);
      load(at.dataset.lib + 'leaflet.js', function () {
        box.hidden = false;
        var map = L.map(box, { scrollWheelZoom: false }).setView([-13.6, 34.2], 6), pin = null;
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>' }).addTo(map);
        move = function (la, lo, near) {
          if (!pin) { pin = L.marker([la, lo], { draggable: true, keyboard: true, title: 'Your business', icon: L.divIcon({ className: 'pp-pin', iconSize: [30, 42], iconAnchor: [15, 41] }) }).addTo(map); pin.on('dragend', function () { var p = pin.getLatLng(); place(p.lat, p.lng); }); } else pin.setLatLng([la, lo]);
          if (near) map.setView([la, lo], near);
        };
        map.on('click', function (e) { place(e.latlng.lat, e.latlng.lng); });
        at.view = function (la, lo) { map.setView([la, lo], 14); };
        ready();
      });
    }
    function ready() { var p = read(field.value); if (p) place(p[0], p[1], null, 15); else find(); }
    var asked = '';
    function find() {
      var q = town ? town.value.trim() : '';
      if (!q || q === asked || set || !at.view) return;
      asked = q;
      fetch(at.dataset.find + '?q=' + encodeURIComponent(q)).then(function (r) { return r.json(); }).then(function (p) { if (p && !set) at.view(p.lat, p.lng); }).catch(function () { /* the map stays as it is */ });
    }
    if (town) town.addEventListener('change', find);
    at.dataset.google ? google_() : leaflet();
  });

  /* ---- photos are made smaller here, so that they go through on a slow line ---- */
  function shrink(file, most, done) {
    if (!/^image\//.test(file.type)) return done(null);
    var url = URL.createObjectURL(file), img = new Image();
    img.onload = function () {
      var by = Math.min(1, most / Math.max(img.naturalWidth, img.naturalHeight)), c = document.createElement('canvas');
      c.width = Math.round(img.naturalWidth * by); c.height = Math.round(img.naturalHeight * by); c.getContext('2d').drawImage(img, 0, 0, c.width, c.height); URL.revokeObjectURL(url);
      c.toBlob(done, 'image/jpeg', .88);
    };
    img.onerror = function () { URL.revokeObjectURL(url); done(null); };
    img.src = url;
  }
  var type = document.getElementById('id_type');
  document.querySelectorAll('[data-paper]').forEach(function (row) {
    var input = row.querySelector('input'), got = row.querySelector('.pp-got');
    input.addEventListener('change', function () {
      var f = input.files[0]; input.setCustomValidity('');
      if (!f) return;
      if (f.type !== 'application/pdf' && !/^image\/(jpeg|png|webp)$/.test(f.type)) { input.value = ''; got.hidden = false; got.textContent = 'Choose a JPG or PNG photo' + (row.dataset.paper === 'certificate' ? ', or a PDF.' : '.'); return; }
      if (f.type === 'application/pdf' && f.size > 8 * 1048576) { input.value = ''; got.hidden = false; got.textContent = 'That file is over 8 MB. Take a photo of it instead.'; return; }
      got.hidden = true; input.removeAttribute('data-need');
      shrink(f, 2000, function (b) { if (b && b.size < f.size) put(input, b, row.dataset.paper + '.jpg'); });
    });
    row.need = function () { return input.hasAttribute('data-need') && !(row.dataset.paper === 'id_back' && type && type.value === 'passport'); };
  });
  function back() { var b = document.querySelector('[data-paper=id_back]'); if (b && type) b.hidden = type.value === 'passport'; }
  if (type) { type.addEventListener('change', back); back(); }

  /* ---- the face ---- */
  document.querySelectorAll('[data-face]').forEach(function (face) {
    var steps = [['face_front', 'Look straight at the camera'], ['face_left', 'Turn your head to show your left side'], ['face_right', 'Now turn to show your right side']];
    var files = face.querySelector('[data-files]'), open = face.querySelector('[data-camera]'), shots = face.querySelector('[data-shots]'), say = face.querySelector('[data-face-say]'), source = face.querySelector('[name=face_source]'), got = face.querySelector('[data-face-got]');
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || !window.HTMLDialogElement || !window.DataTransfer) return;
    open.hidden = false; files.hidden = true;
    function byHand(words) { say.textContent = words; files.hidden = false; source.value = ''; }
    open.addEventListener('click', function () {
      open.disabled = true; say.textContent = '';
      navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 960 } }, audio: false }).then(function (stream) { open.disabled = false; take(stream); }, function (e) {
        open.disabled = false; byHand(e && e.name === 'NotAllowedError' ? 'The camera was not allowed. Allow it for this site, or choose three photos below.' : 'We could not open a camera here. Choose three photos below.');
      });
    });
    function take(stream) {
      var d = document.createElement('dialog'), n = 0, kept = [];
      d.className = 'pp-cam';
      d.innerHTML = '<p class="pp-cam__say" role="status"></p><div class="pp-cam__view"><video autoplay playsinline muted></video><i></i></div><p class="pp-cam__bad" role="alert"></p><div class="pp-cam__row"><button type="button" class="btn btn-secondary">Cancel</button><button type="button" class="btn btn-primary">Take photo</button></div>';
      var v = d.querySelector('video'), words = d.querySelector('.pp-cam__say'), bad = d.querySelector('.pp-cam__bad'), b = d.querySelectorAll('button');
      v.srcObject = stream;
      function step() { words.textContent = (n + 1) + ' of 3. ' + steps[n][1]; d.dataset.step = n; bad.textContent = ''; }
      b[0].addEventListener('click', function () { d.close(); });
      b[1].addEventListener('click', function () {
        if (!v.videoWidth) return;
        var c = document.createElement('canvas'), by = Math.min(1, 1100 / Math.max(v.videoWidth, v.videoHeight)); c.width = v.videoWidth * by; c.height = v.videoHeight * by;
        var x = c.getContext('2d'); x.drawImage(v, 0, 0, c.width, c.height);
        var px = x.getImageData(c.width * .3, c.height * .2, c.width * .4, c.height * .6).data, light = 0; for (var i = 0; i < px.length; i += 64) light += px[i] * .3 + px[i + 1] * .59 + px[i + 2] * .11; light /= px.length / 64;
        if (light < 45) { bad.textContent = 'It is too dark to see you. Face a window or a lamp and try again.'; return; }
        if (light > 235) { bad.textContent = 'There is too much light on you. Move a little and try again.'; return; }
        b[1].disabled = true;
        c.toBlob(function (blob) { b[1].disabled = false; kept.push([blob, c.toDataURL('image/jpeg', .5)]); if (++n < 3) step(); else done(); }, 'image/jpeg', .9);
      });
      function done() {
        var all = steps.every(function (s, i) { var input = document.getElementById(s[0]), ok = put(input, kept[i][0], s[0] + '.jpg'); if (ok) input.removeAttribute('data-need'); return ok; });
        d.close();
        if (!all) return byHand('This browser could not keep the photos. Choose three photos below.');
        source.value = 'camera'; shots.hidden = false; got.hidden = true; files.hidden = true; open.textContent = 'Take them again'; say.textContent = 'Good. If one is not clear, take them again.'; say.classList.remove('is-bad');
        steps.forEach(function (s, i) { var at = shots.querySelector('[data-shot=' + s[0] + '] span'); at.textContent = ''; var im = new Image(); im.src = kept[i][1]; im.alt = ''; at.append(im); });
      }
      d.addEventListener('close', function () { stream.getTracks().forEach(function (t) { t.stop(); }); d.remove(); open.focus(); });
      document.body.append(d); d.showModal(); step(); b[1].focus();
    }
  });

  /* ---- say what is missing before sending, next to it ---- */
  document.querySelectorAll('form').forEach(function (form) {
    if (!form.querySelector('[data-paper]')) return;
    form.addEventListener('submit', function (e) {
      var need = Array.prototype.filter.call(form.querySelectorAll('[data-paper]'), function (r) { return r.need(); });
      if (!need.length) return;
      e.preventDefault(); e.stopImmediatePropagation();
      var r = need[0], inFace = r.closest('[data-face]'), hidden = inFace && inFace.querySelector('[data-files]').hidden, at = hidden ? inFace.querySelector('[data-camera]') : r.querySelector('input'), p = inFace ? inFace.querySelector('[data-face-say]') : r.querySelector('.pp-got');
      p.hidden = false; p.classList.add('is-bad'); p.textContent = inFace ? 'Take the three photos of your face first.' : 'Add this one first.';
      at.scrollIntoView({ block: 'center' }); at.focus({ preventScroll: true });
    }, true);
  });
})();
