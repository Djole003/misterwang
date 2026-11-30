/*
 * Mister Wang – service worker
 *
 * - HTML stranice se NE keširaju (korpa, CSRF tokeni, nalog) → uvek sa mreže,
 *   a offline.html samo kada nema interneta.
 * - Statički fajlovi (css/js/slike/fontovi) se keširaju.
 * - Pri svakoj izmeni ovog fajla povećati verziju → stari keš se briše pri aktivaciji.
 * - firebase-messaging-sw.js je zaseban worker i ovaj fajl ga ne dira.
 */
const CACHE_VERSION = 'mister-wang-v13';
const STATIC_CACHE = `${CACHE_VERSION}-static`;
const OFFLINE_URL = '/offline.html';

// Precache samo offline stranicu i nekoliko statičkih fajlova – nikad '/' ni druge HTML stranice
const PRECACHE_URLS = [
    OFFLINE_URL,
    '/css/styles.css',
    '/manifest.json',
    '/favicon.ico',
];

const STATIC_EXTENSIONS = /\.(?:css|js|png|jpe?g|webp|gif|svg|ico|woff2?|ttf|otf)$/i;

/* ---------------- INSTALL ---------------- */
self.addEventListener('install', event => {
    event.waitUntil(
        caches.open(STATIC_CACHE).then(cache => cache.addAll(PRECACHE_URLS))
    );
    self.skipWaiting();
});

/* ---------------- ACTIVATE ---------------- */
self.addEventListener('activate', event => {
    event.waitUntil(
        caches.keys()
            .then(keys => Promise.all(
                keys
                    .filter(key => key !== STATIC_CACHE)
                    .map(key => caches.delete(key))
            ))
            .then(() => self.clients.claim())
    );
});

/* ---------------- FETCH ---------------- */
self.addEventListener('fetch', event => {
    const request = event.request;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    // Samo sopstveni domen (CDN, Nominatim, Firebase idu direktno na mrežu)
    if (url.origin !== self.location.origin) {
        return;
    }

    // Admin, prijava i service worker fajlovi – nikad preko keša
    if (
        url.pathname.startsWith('/admin') ||
        url.pathname.startsWith('/login') ||
        url.pathname.startsWith('/logout') ||
        url.pathname === '/sw.js' ||
        url.pathname === '/firebase-messaging-sw.js'
    ) {
        return;
    }

    // HTML / navigacija – NETWORK FIRST, bez keširanja, offline.html kao rezerva
    if (request.mode === 'navigate' || request.headers.get('accept')?.includes('text/html')) {
        event.respondWith(
            fetch(request).catch(() => caches.match(OFFLINE_URL))
        );
        return;
    }

    if (!STATIC_EXTENSIONS.test(url.pathname)) {
        return;
    }

    // Vite build fajlovi i slike: ime se ne menja bez promene sadržaja → CACHE FIRST
    if (url.pathname.startsWith('/build/') || !/\.(?:css|js)$/i.test(url.pathname)) {
        event.respondWith(cacheFirst(request));
        return;
    }

    // Ostali css/js bez hash-a u imenu (npr. /css/styles.css) – iz keša odmah, a u pozadini osveži
    event.respondWith(staleWhileRevalidate(request, event));
});

function cacheFirst(request) {
    return caches.match(request).then(cached => {
        if (cached) {
            return cached;
        }

        return fetch(request).then(response => {
            if (response.ok) {
                const copy = response.clone();
                caches.open(STATIC_CACHE).then(cache => cache.put(request, copy));
            }
            return response;
        });
    });
}

function staleWhileRevalidate(request, event) {
    return caches.match(request).then(cached => {
        const network = fetch(request)
            .then(response => {
                if (response.ok) {
                    const copy = response.clone();
                    caches.open(STATIC_CACHE).then(cache => cache.put(request, copy));
                }
                return response;
            })
            .catch(() => cached || Response.error());

        if (cached) {
            event.waitUntil(network.catch(() => {}));
            return cached;
        }

        return network;
    });
}
