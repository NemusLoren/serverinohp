// Service worker di Nemus Home.
// Cosa tiene in cache: solo file statici (CSS, JavaScript, icone), che arrivano subito alla riapertura.
// Cosa NON tiene mai: pagine, API, immagine dello schermo: contengono posta, messaggi e dati privati.
const VERSION = 'nemus-v1';

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(VERSION).then((c) => c.add('offline.html')).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== VERSION).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (e) => {
  const req = e.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  // File statici con versione nell'indirizzo (?v=…): prima la cache, poi la rete.
  if (url.pathname.includes('/assets/')) {
    e.respondWith(
      caches.open(VERSION).then(async (cache) => {
        const hit = await cache.match(req);
        if (hit) return hit;
        const res = await fetch(req);
        if (res.ok) cache.put(req, res.clone());
        return res;
      })
    );
    return;
  }

  // Pagine: sempre dalla rete. Se il server non risponde, una paginetta che lo dice.
  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).catch(() => caches.match('offline.html')));
  }
});
