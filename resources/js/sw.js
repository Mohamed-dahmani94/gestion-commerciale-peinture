/* Service worker : l'application s'ouvre même sans réseau. */
import { precacheAndRoute, cleanupOutdatedCaches } from 'workbox-precaching';
import { clientsClaim } from 'workbox-core';

self.skipWaiting();
clientsClaim();
cleanupOutdatedCaches();
precacheAndRoute(self.__WB_MANIFEST);

const PAGE = 'page-v1';

// Toutes les pages de l'application = la même page HTML (application monopage).
// Réseau d'abord ; sans réseau, la dernière copie enregistrée.
self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.mode !== 'navigate') return;
    const url = new URL(req.url);
    if (url.pathname.startsWith('/api/')) return;
    event.respondWith((async () => {
        const cache = await caches.open(PAGE);
        try {
            const res = await fetch(req);
            if (res.ok) cache.put('/', res.clone());
            return res;
        } catch (e) {
            return (await cache.match('/')) || Response.error();
        }
    })());
});
