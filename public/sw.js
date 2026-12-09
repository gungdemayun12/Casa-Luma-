/* Cache only public application assets, never authenticated pages or evidence. */
const VERSION = 'hadir-v3-casa-luma';
const ASSETS = `${VERSION}-assets`;
const PRECACHE = ['/manifest.webmanifest', '/icons/icon-192.png', '/icons/icon-512.png'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(ASSETS).then((cache) => cache.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    // Remove v1 caches: these may contain private Inertia HTML from a previous account.
    event.waitUntil(caches.keys().then((keys) => Promise.all(
        keys.filter((key) => key.startsWith('hadir-') && key !== ASSETS).map((key) => caches.delete(key)),
    )).then(() => self.clients.claim()));
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin) return;

    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => new Response(
            '<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Casa Luma offline</title><body><h1>Koneksi terputus</h1><p>Sambungkan kembali internet lalu muat ulang halaman. Halaman pribadi tidak disimpan untuk akses offline.</p><button onclick="location.reload()">Coba lagi</button></body></html>',
            { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' } },
        )));
        return;
    }

    // An extension alone is not sufficient: private signed image URLs must bypass caching.
    const publicAsset = /^\/build\/assets\/[^/]+\.(?:css|js|woff2?|png|svg|webp)$/.test(url.pathname)
        || PRECACHE.includes(url.pathname);
    if (!publicAsset || url.search || request.headers.get('X-Inertia')) return;

    event.respondWith(caches.match(request).then((cached) => cached || fetch(request).then(async (response) => {
        if (response.ok && !response.redirected && response.type === 'basic'
            && !/private|no-store/i.test(response.headers.get('Cache-Control') || '')
            && !/text\/html/i.test(response.headers.get('Content-Type') || '')) {
            const cache = await caches.open(ASSETS);
            await cache.put(request, response.clone());
        }
        return response;
    })));
});

self.addEventListener('message', (event) => {
    if (event.data === 'skip-waiting') self.skipWaiting();
});
