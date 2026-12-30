/* "I am there now" fills in the two numbers from the phone. Nothing is sent until Save. */
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-here]'); if (!b) return;
  var form = b.closest('form'), say = form.querySelector('small');
  if (!navigator.geolocation) { say.textContent = 'This phone cannot tell where it is. Paste the numbers from Google Maps.'; return; }
  b.disabled = true; say.textContent = 'Finding you…';
  navigator.geolocation.getCurrentPosition(function (p) { b.disabled = false; form.elements.at.value = p.coords.latitude.toFixed(5) + ', ' + p.coords.longitude.toFixed(5); say.textContent = p.coords.accuracy > 100 ? 'Only right to about ' + Math.round(p.coords.accuracy) + ' metres. Go outside and try again, or save it.' : 'Got it. Press Save.'; },
    function () { b.disabled = false; say.textContent = 'Your phone did not share it. Paste the numbers from Google Maps.'; }, { enableHighAccuracy: true, timeout: 15000 });
});
