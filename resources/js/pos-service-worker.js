const CACHE_NAME = 'hifive-pos-v2';
const BASE = new URL('./', self.location.href).pathname;
const PRECACHE = [
    BASE + 'pwa-icons/pos-192.png',
    BASE + 'pwa-icons/pos-512.png',
    BASE + 'pwa-icons/pos-maskable-512.png',
    BASE + 'pwa-icons/apple-touch-icon.png',
];

self.addEventListener('install', (event) => {
    self.skipWaiting();
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then((cache) => cache.addAll(PRECACHE))
            .catch(() => undefined)
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const keys = await caches.keys();
        await Promise.all(
            keys
                .filter((key) => key.startsWith('hifive-pos-') && key !== CACHE_NAME)
                .map((key) => caches.delete(key))
        );
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.method !== 'GET') return;

    const url = new URL(request.url);

    if (url.origin !== self.location.origin) return;

    // Keep live POS screens and data network-only so inventory and sales never go stale.
    if (request.mode === 'navigate') return;

    const cacheable = [
        BASE + 'build/',
        BASE + 'pwa-icons/',
        BASE + 'img/',
    ].some((prefix) => url.pathname.startsWith(prefix));

    if (!cacheable) return;

    event.respondWith((async () => {
        const cache = await caches.open(CACHE_NAME);
        const cached = await cache.match(request);

        const network = fetch(request)
            .then((response) => {
                if (response && response.ok) {
                    cache.put(request, response.clone());
                }
                return response;
            })
            .catch(() => cached);

        return cached || network;
    })());
});
