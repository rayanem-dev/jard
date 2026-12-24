// Installation de l'application et comptage hors ligne. Seule la page de comptage et ses fichiers sont gardés
// sur l'appareil (réseau d'abord, copie en secours) ; les pages PHP passent toujours par le réseau.
// Base : lib/boutoninstaller/sw.js, complété pour Jard.
const CACHE = 'jard-comptage-1';
const FICHIERS = ['compter.html', 'assets/compter.js', 'assets/app.css', 'icon-192.png', 'manifest.json'];
self.addEventListener('install', (e) => e.waitUntil(caches.open(CACHE).then((c) => c.addAll(FICHIERS)).then(() => self.skipWaiting())));
self.addEventListener('activate', (e) => e.waitUntil(caches.keys().then((k) => Promise.all(k.filter((n) => n !== CACHE).map((n) => caches.delete(n)))).then(() => self.clients.claim())));
self.addEventListener('fetch', (e) => {
  const url = new URL(e.request.url);
  if (e.request.method !== 'GET' || url.origin !== location.origin || !FICHIERS.some((f) => url.pathname === new URL(f, self.registration.scope).pathname)) return;
  e.respondWith(fetch(e.request).then((r) => { if (r.ok) { const copie = r.clone(); caches.open(CACHE).then((c) => c.put(url.pathname, copie)); } return r; }).catch(() => caches.match(url.pathname)));
});
