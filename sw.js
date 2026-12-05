/* Service worker de Confessions Xaloc: rep les notificacions al mòbil. */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
  event.waitUntil((async () => {
    let avisos = [];
    try {
      const sub = await self.registration.pushManager.getSubscription();
      const r = await fetch('push.php?a=pendents', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ endpoint: sub ? sub.endpoint : '' }),
        credentials: 'omit',
        cache: 'no-store',
      });
      avisos = (await r.json()).avisos || [];
    } catch (e) { /* sense connexió: avís genèric */ }
    if (!avisos.length) {
      avisos = [{ titol: 'Confessions Xaloc', text: 'Tens un avís nou. Toca per obrir l’aplicació.', url: self.registration.scope, tag: 'generic' }];
    }
    for (const a of avisos) {
      await self.registration.showNotification(a.titol, {
        body: a.text, tag: a.tag, data: { url: a.url },
        icon: 'assets/icon-192.png', badge: 'assets/icon-192.png',
      });
    }
  })());
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const url = (event.notification.data && event.notification.data.url) || self.registration.scope;
  event.waitUntil((async () => {
    const wins = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    for (const w of wins) {
      if (w.url.startsWith(self.registration.scope) && 'focus' in w) { await w.navigate(url); return w.focus(); }
    }
    return self.clients.openWindow(url);
  })());
});
