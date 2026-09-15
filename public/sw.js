/*
 * CargoFlow offline capture service worker.
 * - Built assets (/build/*): cache-first (file names are content-hashed).
 * - Offline capture pages and their bootstrap JSON: network-first, cached copy when offline.
 * - Everything else, and every non-GET request: straight to the network, never cached.
 */
const CACHE = 'cargoflow-capture-v1';

self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

const isCapturePage = (url) => /^\/operations\/[^/]+\/trips\/offline$/.test(url.pathname);
const isBootstrap = (url) => /^\/capture-api\/operations\/[^/]+\/bootstrap$/.test(url.pathname);

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    if (url.pathname.startsWith('/build/')) {
        event.respondWith(
            caches.match(request).then((cached) => cached || fetch(request).then((response) => {
                if (response.ok) {
                    const copy = response.clone();
                    caches.open(CACHE).then((cache) => cache.put(request, copy));
                }
                return response;
            })),
        );
        return;
    }

    if (isCapturePage(url) || isBootstrap(url)) {
        event.respondWith(
            fetch(request)
                .then((response) => {
                    if (response.ok && !response.redirected) {
                        const copy = response.clone();
                        caches.open(CACHE).then((cache) => cache.put(request, copy));
                    }
                    return response;
                })
                .catch(() => caches.match(request).then((cached) => cached || Response.error())),
        );
    }
});
