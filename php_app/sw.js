/* Works behind Uthenga when it is installed or allowed to ring: shows notes, and a page of our own when there is no network.
   Nothing people see or buy is kept here, so prices and tickets always come fresh from the server. */
var KEEP = 'uthenga-2', BASE = self.registration.scope, OFF = BASE + 'offline.html';
self.addEventListener('install', function (e) { e.waitUntil(caches.open(KEEP).then(function (c) { return c.addAll([OFF]); }).then(function () { return self.skipWaiting(); })); });
self.addEventListener('activate', function (e) { e.waitUntil(caches.keys().then(function (all) { return Promise.all(all.filter(function (k) { return k.indexOf('uthenga-') === 0 && k !== KEEP; }).map(function (k) { return caches.delete(k); })); }).then(function () { return self.clients.claim(); })); });
self.addEventListener('fetch', function (e) {
  if (e.request.mode !== 'navigate' || e.request.method !== 'GET') return;
  e.respondWith(fetch(e.request).catch(function () { return caches.match(OFF); }));
});
self.addEventListener('push', function (e) {
  var n = {}; try { n = e.data ? e.data.json() : {}; } catch (x) { n = {}; }
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (open) {
    // A page in front of them plays our own tone, so the phone stays quiet then and does not ring twice.
    var front = open.some(function (c) { return c.visibilityState === 'visible'; });
    open.forEach(function (c) { c.postMessage({ note: n }); });
    return self.registration.showNotification(n.title || 'Uthenga', { body: n.body || '', icon: BASE + 'assets/images/app/icon-192.png', badge: BASE + 'assets/images/app/badge-96.png', tag: 'note-' + (n.id || 'try'), renotify: !front, silent: front, vibrate: front ? undefined : [180, 90, 180, 90, 320], data: { url: n.url || BASE + 'app.php', id: n.id || 0 } });
  }));
});
self.addEventListener('notificationclick', function (e) {
  e.notification.close(); var url = e.notification.data && e.notification.data.url || BASE;
  // Only ever our own pages.
  try { if (new URL(url).origin !== self.location.origin && !/\.uthenga\.co$/.test(new URL(url).hostname)) url = BASE; } catch (x) { url = BASE; }
  e.waitUntil(self.clients.matchAll({ type: 'window' }).then(function (open) {
    var c = open.find(function (w) { return w.url.split('#')[0] === url.split('#')[0]; }) || open.find(function (w) { return w.focused; }) || open[0];
    if (!c) return self.clients.openWindow(url);
    return c.focus().then(function (w) { return w.url === url ? w : w.navigate(url); }).catch(function () { return self.clients.openWindow(url); });
  }));
});
