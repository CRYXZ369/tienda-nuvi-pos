'use strict';

const fs = require('fs');
const path = require('path');

const assert = (cond, msg) => {
    if (!cond) throw new Error(msg);
};

(async () => {
    const swCode = fs.readFileSync(path.join(__dirname, '..', 'sw.js'), 'utf8');
    const listeners = {};
    const timeouts = [];
    let fetchBehavior = async () => ({ status: 200 });

    const selfMock = {
        registration: { scope: 'https://tienda.local/nuvi/' },
        location: { origin: 'https://tienda.local' },
        skipWaiting() {},
        clients: { claim: async () => {} },
        addEventListener(type, fn) { listeners[type] = fn; }
    };
    const cachesMock = {
        open: async () => ({ addAll: async () => {} }),
        keys: async () => [],
        delete: async () => true,
        match: async (url) => ({ url, fromCache: true, status: 200 })
    };
    const setTimeoutMock = (fn, ms) => {
        timeouts.push(ms);
        return timeouts.length;
    };
    const clearTimeoutMock = () => {};
    const fetchMock = (req, opts) => fetchBehavior(req, opts);

    new Function('self', 'caches', 'fetch', 'setTimeout', 'clearTimeout', 'URL', 'AbortController', swCode)(
        selfMock, cachesMock, fetchMock, setTimeoutMock, clearTimeoutMock, URL, AbortController
    );

    const dispatchNavigate = async (urlStr) => {
        let respondedWith = null;
        listeners.fetch({
            request: { method: 'GET', url: urlStr, mode: 'navigate' },
            respondWith(promise) { respondedWith = promise; }
        });
        return respondedWith ? await respondedWith : null;
    };

    // 1. Exportar CSV no debe interceptarse
    const resExport = await dispatchNavigate('https://tienda.local/nuvi/exportar_reporte.php?tipo=ventas');
    assert(resExport === null, 'exportar_reporte.php no debe ser interceptado por el SW.');
    const resExportInv = await dispatchNavigate('https://tienda.local/nuvi/exportar_inventario_csv.php');
    assert(resExportInv === null, 'exportar_inventario_csv.php no debe ser interceptado por el SW.');

    // 2. Ruta admin con HTTP 500 NO debe ocultarse en Caja de emergencia, y usa timeout >= 12000ms
    timeouts.length = 0;
    fetchBehavior = async () => ({ status: 500, isServerError: true });
    const resAdmin500 = await dispatchNavigate('https://tienda.local/nuvi/consultar_cortes.php');
    assert(resAdmin500 && resAdmin500.status === 500 && !resAdmin500.fromCache, 'consultar_cortes con 500 no debe mandar a caja de emergencia.');
    assert(timeouts[0] === 12000, 'consultar_cortes debe usar timeout de 12000ms.');

    // 3. Ruta admin con 503 o fallo de red SÍ cae en Caja de emergencia
    fetchBehavior = async () => ({ status: 503 });
    const resAdmin503 = await dispatchNavigate('https://tienda.local/nuvi/consultar_cortes.php');
    assert(resAdmin503 && resAdmin503.fromCache === true, 'consultar_cortes con 503 debe mostrar caja de emergencia.');

    fetchBehavior = async () => { throw new Error('Network down'); };
    const resAdminNet = await dispatchNavigate('https://tienda.local/nuvi/consultar_cortes.php');
    assert(resAdminNet && resAdminNet.fromCache === true, 'consultar_cortes sin red debe mostrar caja de emergencia.');

    // 4. POS con 500 sigue cayendo en Caja de emergencia con timeout 5000ms
    timeouts.length = 0;
    fetchBehavior = async () => ({ status: 500 });
    const resPos500 = await dispatchNavigate('https://tienda.local/nuvi/punto_de_venta.php');
    assert(resPos500 && resPos500.fromCache === true, 'punto_de_venta con 500 debe abrir caja de emergencia.');
    assert(timeouts[0] === 5000, 'punto_de_venta debe mantener timeout de 5000ms.');

    // 5. Verificar compatibilidad de tests/inventario_conexion_test.js con js/buscar_productos.js
    const buscarJs = fs.readFileSync(path.join(__dirname, '..', 'js', 'buscar_productos.js'), 'utf8');
    const inicio = buscarJs.indexOf('function guardarEdicion(');
    const fin = buscarJs.indexOf('\n}', inicio);
    assert(inicio >= 0 && fin >= 0, 'guardarEdicion debe conservar su firma para los tests.');

    console.log('OK: Service Worker navega rutas admin sin falso fallback y POS conserva emergencia.');
})().catch((err) => {
    console.error(err);
    process.exit(1);
});
