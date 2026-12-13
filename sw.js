/* La caja de emergencia es estática; nunca se guardan páginas autenticadas. */
const CACHE = 'nuvi-pwa-shell-v25';
const OFFLINE_URL = new URL('offline.html', self.registration.scope).href;
const SHELL = [
    OFFLINE_URL,
    new URL('js/nuvi-emergencia.js', self.registration.scope).href,
    new URL('js/caja-emergencia.js', self.registration.scope).href,
    new URL('assets/nuvi-pwa-192.png', self.registration.scope).href,
    new URL('assets/nuvi-pwa-512.png', self.registration.scope).href
];
const RUTAS_ADMIN = [
    'consultar_cortes.php',
    'corte_caja.php',
    'consultar_productos.php',
    'abastecimiento.php',
    'pedidos_proveedor.php',
    'bitacora.php',
    'reportes.php',
    'configurar_terminal.php',
    'gestion_usuarios.php',
    'registro_productos.php'
];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(SHELL)));
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((names) => Promise.all(names
                .filter((name) => name.startsWith('nuvi-pwa-') && name !== CACHE)
                .map((name) => caches.delete(name))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET' || request.url.startsWith('chrome-extension:')) return;

    const url = new URL(request.url);

    // Las descargas de reportes o inventario CSV no deben ser interceptadas ni abortadas.
    if (request.mode === 'navigate' && (url.pathname.endsWith('/exportar_reporte.php') || url.pathname.endsWith('/exportar_inventario_csv.php'))) {
        return;
    }

    // Las páginas autenticadas siempre se piden al servidor y nunca se guardan.
    if (request.mode === 'navigate') {
        const esRutaAdmin = RUTAS_ADMIN.some((ruta) => url.pathname.endsWith('/' + ruta));
        const timeoutMs = esRutaAdmin ? 12000 : 5000;
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), timeoutMs);
        event.respondWith(fetch(request, { signal: controller.signal })
            .then(async (response) => {
                const servidorCaido = esRutaAdmin
                    ? (response.status === 502 || response.status === 503 || response.status === 504)
                    : response.status >= 500;
                return servidorCaido ? (await caches.match(OFFLINE_URL)) || response : response;
            })
            .catch(() => caches.match(OFFLINE_URL))
            .finally(() => clearTimeout(timeout)));
        return;
    }
    if (url.origin === self.location.origin && SHELL.includes(url.href)) {
        event.respondWith(caches.match(request).then(cached => cached || fetch(request)));
    }
});
