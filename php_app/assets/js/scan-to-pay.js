/* Reads a QR code and opens it only when it is one of our own payment links. */
(function () {
  'use strict';
  var view = document.getElementById('sc-view'), video = document.getElementById('sc-video'), start = document.getElementById('sc-start');
  var status = document.getElementById('sc-status'), canvas = document.createElement('canvas'), stream = null, busy = false;

  function say(text) { status.textContent = text; }
  function stop() { if (stream) stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; video.hidden = true; start.textContent = 'Open camera'; }

  /** A code can hold any address. Follow it only if it is this website's pay page. */
  function follow(text) {
    var link;
    try { link = new URL(text); } catch (e) { return false; }
    var ours = new URL(view.dataset.pay);
    var host = link.host === ours.host || link.host === location.host;
    if (!host || !/^https?:$/.test(link.protocol) || link.pathname !== ours.pathname) return false;
    stop(); say('Code found. Opening…');
    location.href = ours.pathname + link.search;
    return true;
  }
  function read(source, width, height) {
    var scale = Math.min(1, 900 / Math.max(width, height));
    canvas.width = width * scale; canvas.height = height * scale;
    var ctx = canvas.getContext('2d', { willReadFrequently: true });
    ctx.drawImage(source, 0, 0, canvas.width, canvas.height);
    var found = window.jsQR(ctx.getImageData(0, 0, canvas.width, canvas.height).data, canvas.width, canvas.height);
    return found && found.data;
  }
  function tick() {
    if (!stream) return;
    if (video.readyState >= 2) {
      var text = read(video, video.videoWidth, video.videoHeight);
      if (text) { if (follow(text)) return; say('That is not an Uthenga payment code. Do not pay it.'); }
    }
    setTimeout(tick, 180);
  }
  start.addEventListener('click', function () {
    if (stream) { stop(); say(''); return; }
    if (busy) return;
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { say('This browser cannot open the camera. Use your phone\'s camera app, or a picture of the code.'); return; }
    busy = true;
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(function (s) {
      stream = s; video.srcObject = s; video.hidden = false; start.textContent = 'Close camera'; say('Looking for a code…');
      return video.play().then(tick);
    }).catch(function () { say('We could not open the camera. Allow camera access in your browser, or use a picture of the code.'); }).then(function () { busy = false; });
  });
  document.getElementById('sc-file').addEventListener('change', function () {
    var file = this.files[0], input = this;
    if (!file) return;
    createImageBitmap(file).then(function (image) {
      var text = read(image, image.width, image.height);
      if (!text) say('We could not find a code in that picture. Try one that is closer and in focus.');
      else if (!follow(text)) say('That is not an Uthenga payment code. Do not pay it.');
    }).catch(function () { say('That file is not a picture we can read.'); }).then(function () { input.value = ''; });
  });
  window.addEventListener('pagehide', stop);
})();
