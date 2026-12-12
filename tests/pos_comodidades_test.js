'use strict';

const fs = require('fs');
const path = require('path');
const assert = require('node:assert/strict');

const posHtml = fs.readFileSync(path.join(__dirname, '..', 'punto_de_venta.php'), 'utf8');
const posJs = fs.readFileSync(path.join(__dirname, '..', 'js', 'pos-app.js'), 'utf8');
const posCss = fs.readFileSync(path.join(__dirname, '..', 'assets', 'pos.css'), 'utf8');
const posOscuroCss = fs.readFileSync(path.join(__dirname, '..', 'assets', 'pos-oscuro.css'), 'utf8');
const registroHtml = fs.readFileSync(path.join(__dirname, '..', 'registro_productos.php'), 'utf8');

assert.ok(posHtml.includes('assets/pos.css?v='), 'Falta enlace externo a assets/pos.css en punto_de_venta.php.');
assert.ok(posHtml.includes('assets/pos-oscuro.css?v='), 'Falta enlace externo a assets/pos-oscuro.css en punto_de_venta.php.');
assert.ok(posHtml.includes('js/pos-app.js?v='), 'Falta enlace externo a js/pos-app.js en punto_de_venta.php.');
assert.ok(posHtml.includes('window.NUVI_POS_CONFIG'), 'Falta configuración inicial NUVI_POS_CONFIG.');
assert.ok(posCss.includes('.total-container') && posOscuroCss.includes('.metodo-pago-btn') && posOscuroCss.includes('nuvi-tema-oscuro'), 'Los estilos extraídos deben conservar reglas del POS.');
assert.ok(!posHtml.includes('unpkg.com/html5-qrcode') && !posJs.includes('unpkg.com/html5-qrcode') && !registroHtml.includes('unpkg.com/html5-qrcode'), 'No debe quedar CDN externo para html5-qrcode.');
assert.ok(posJs.includes('js/html5-qrcode.min.js') && registroHtml.includes('js/html5-qrcode.min.js'), 'El escáner debe cargarse localmente.');

for (const metodo of ['efectivo', 'tarjeta', 'transferencia', 'mixto', 'otro']) {
    assert.ok(posHtml.includes(`data-metodo="${metodo}"`), `Falta botón rápido para método ${metodo}.`);
}
for (const monto of ['exacto', '50', '100', '200', '500']) {
    assert.ok(posHtml.includes(`data-efectivo-rapido="${monto}"`), `Falta botón rápido de efectivo ${monto}.`);
}
assert.ok(posJs.includes('function sincronizarBotonesMetodoPago()'), 'Falta sincronización visual de botones de método.');
assert.ok(posJs.includes('sincronizarBotonesMetodoPago();'), 'limpiarCarrito y change deben sincronizar botones de método.');

assert.ok(posHtml.includes('id="btn-venta-libre"'), 'Falta botón de Venta libre en la barra superior.');
assert.ok(posHtml.includes('id="modalVentaLibre"'), 'Falta modalVentaLibre en el POS.');
for (const campoId of ['venta-libre-monto', 'venta-libre-nombre', 'venta-libre-codigo', 'btn-guardar-venta-libre']) {
    assert.ok(posHtml.includes(`id="${campoId}"`), `Falta campo ${campoId} en modalVentaLibre.`);
}
assert.ok(posJs.includes('registrar_producto_venta_libre.php'), 'Falta envío al endpoint de Venta libre.');
const inicioModales = posJs.indexOf('function nuviHayModalPosAbierto()');
const finModales = posJs.indexOf('}', inicioModales);
assert.ok(inicioModales >= 0 && finModales > inicioModales, 'No se encontró nuviHayModalPosAbierto.');
assert.ok(posJs.slice(inicioModales, finModales).includes('DOM.modalVentaLibre'), 'modalVentaLibre debe proteger al lector físico.');

console.log('OK: POS modularizado, escáner local, botones rápidos y Venta Libre verificados.');
