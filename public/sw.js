// Serves game art from a cache that outlives page visits, so images download once instead of on every visit.
// Art files keep their names when replaced: bump CACHE after replacing any, and every player downloads them again once.
// Music is left out: audio is fetched in parts (range requests), which this cache cannot answer.
const CACHE = 'art-v7';
const ART = /^\/(assets|brand|characters|frames|maps|skills|textures)\//;

self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        // Only older versions of this art cache: other caches on the origin are not ours to remove.
        for (const name of await caches.keys()) {
            if (name.startsWith('art-v') && name !== CACHE) await caches.delete(name);
        }
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin || !ART.test(url.pathname) || request.headers.has('range')) return;

    event.respondWith((async () => {
        // Cache storage can fail (quota, private browsing, corruption): treat that as a miss and use the network.
        const cache = await caches.open(CACHE).catch(() => null);
        const cached = await cache?.match(request, { ignoreSearch: true }).catch(() => undefined);
        if (cached) return cached;

        // Revalidate with the server: the browser's HTTP cache may still hold a replaced file for up to a week.
        const response = await fetch(request, { cache: 'no-cache' });
        // A failed write (e.g. storage full) must not fail the image: the next visit simply fetches it again.
        if (cache && response.status === 200) await cache.put(request, response.clone()).catch(() => {});
        return response;
    })());
});
