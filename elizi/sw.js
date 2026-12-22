// Ortak Kasa - bildirim alicisi (service worker). Sayfa kapaliyken bile gelen bildirimi gosterir.
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) { e.waitUntil(self.clients.claim()); });

self.addEventListener('push', function (e) {
  var d = {};
  try { d = e.data ? e.data.json() : {}; } catch (x) { d = { metin: e.data ? e.data.text() : '' }; }
  e.waitUntil(self.registration.showNotification(d.baslik || 'El İzi Kasa', {
    body: d.metin || '',
    icon: 'ikon-192.png',
    badge: 'ikon-rozet.png',
    tag: d.etiket || 'kasa',
    renotify: true,
    data: { url: self.registration.scope }
  }));
});

// Bildirime dokununca: uygulama aciksa one getir, degilse ac.
self.addEventListener('notificationclick', function (e) {
  e.notification.close();
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (l) {
    for (var i = 0; i < l.length; i++) { if (l[i].url.indexOf(self.registration.scope) === 0 && 'focus' in l[i]) return l[i].focus(); }
    return self.clients.openWindow(e.notification.data && e.notification.data.url || './');
  }));
});
