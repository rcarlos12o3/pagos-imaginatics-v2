/*
 * Service worker de Imaginatics.
 *
 * - Páginas (navegación): primero la red; si no hay conexión, la última copia guardada
 *   de esa página; si no hay copia, /offline.html. Solo consulta: sin conexión no se envía nada.
 * - Estilos, scripts e íconos (/build, Livewire, /icons): de la caché, y se completan desde la red.
 * - Nada que no sea GET pasa por aquí (registrar, editar, anular siempre van a la red).
 *
 * Al cambiar este archivo, subir VERSION para que los navegadores tomen la versión nueva.
 */
const VERSION = 'v1';
const ESTATICOS = `estaticos-${VERSION}`;
const PAGINAS = 'paginas';
const OFFLINE = '/offline.html';

// Páginas que nunca se guardan
const NO_GUARDAR = [/^\/login/, /^\/logout/, /^\/primera-vez/];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(ESTATICOS)
            .then((c) => c.addAll([OFFLINE, '/img/marca/isotipo.png', '/manifest.json']))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((claves) => Promise.all(
                claves.filter((k) => k !== ESTATICOS && k !== PAGINAS).map((k) => caches.delete(k))
            ))
            .then(() => self.clients.claim())
    );
});

// Al cerrar sesión la página pide borrar las copias guardadas
self.addEventListener('message', (event) => {
    if (event.data === 'limpiar') {
        event.waitUntil(caches.delete(PAGINAS));
    }
});

function esEstatico(url) {
    return url.pathname.startsWith('/build/')
        || url.pathname.startsWith('/icons/')
        || url.pathname.startsWith('/img/')
        || /^\/livewire[^/]*\/.*\.js$/.test(url.pathname);
}

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;

    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    if (req.mode === 'navigate') {
        event.respondWith(pagina(req, url));
    } else if (esEstatico(url)) {
        event.respondWith(estatico(req));
    }
    // El resto (p. ej. /api/whatsapp/estado) va directo a la red
});

async function pagina(req, url) {
    try {
        const res = await fetch(req);
        const html = (res.headers.get('content-type') || '').includes('text/html');
        if (res.ok && html && !res.redirected && !NO_GUARDAR.some((r) => r.test(url.pathname))) {
            const cache = await caches.open(PAGINAS);
            cache.put(req, res.clone());
        }
        return res;
    } catch (e) {
        const cache = await caches.open(PAGINAS);
        const copia = (await cache.match(req)) || (await cache.match(req, { ignoreSearch: true }));
        return copia ? marcarComoCopia(copia) : caches.match(OFFLINE);
    }
}

// Avisa a la página que es una copia guardada (aunque el navegador crea que hay conexión,
// p. ej. con mala señal o el servidor caído), para que muestre el aviso y no permita enviar.
async function marcarComoCopia(res) {
    const html = (await res.text()).replace('<head>', '<head><script>window.copiaGuardada = true;</script>');
    return new Response(html, { status: 200, headers: { 'Content-Type': 'text/html; charset=UTF-8' } });
}

async function estatico(req) {
    const guardado = await caches.match(req);
    if (guardado) return guardado;

    const res = await fetch(req);
    if (res.ok) {
        const cache = await caches.open(ESTATICOS);
        cache.put(req, res.clone());
    }
    return res;
}
