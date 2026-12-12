'use strict';

const fs = require('fs');
const path = require('path');
const assert = require('node:assert/strict');

const posHtml = fs.readFileSync(path.join(__dirname, '..', 'punto_de_venta.php'), 'utf8');

for (const metodo of ['efectivo', 'tarjeta', 'transferencia', 'mixto', 'otro']) {
    assert.ok(posHtml.includes(`data-metodo="${metodo}"`), `Falta botón rápido para método ${metodo}.`);
}
for (const monto of ['exacto', '50', '100', '200', '500']) {
    assert.ok(posHtml.includes(`data-efectivo-rapido="${monto}"`), `Falta botón rápido de efectivo ${monto}.`);
}
assert.ok(posHtml.includes('function sincronizarBotonesMetodoPago()'), 'Falta sincronización visual de botones de método.');
assert.ok(posHtml.includes('sincronizarBotonesMetodoPago();'), 'limpiarCarrito y change deben sincronizar botones de método.');

assert.ok(posHtml.includes('id="btn-venta-libre"'), 'Falta botón de Venta libre en la barra superior.');
assert.ok(posHtml.includes('id="modalVentaLibre"'), 'Falta modalVentaLibre en el POS.');
for (const campoId of ['venta-libre-monto', 'venta-libre-nombre', 'venta-libre-codigo', 'btn-guardar-venta-libre']) {
    assert.ok(posHtml.includes(`id="${campoId}"`), `Falta campo ${campoId} en modalVentaLibre.`);
}
assert.ok(posHtml.includes('registrar_producto_venta_libre.php'), 'Falta envío al endpoint de Venta libre.');
const inicioModales = posHtml.indexOf('function nuviHayModalPosAbierto()');
const finModales = posHtml.indexOf('}', inicioModales);
assert.ok(inicioModales >= 0 && finModales > inicioModales, 'No se encontró nuviHayModalPosAbierto.');
assert.ok(posHtml.slice(inicioModales, finModales).includes('DOM.modalVentaLibre'), 'modalVentaLibre debe proteger al lector físico.');

console.log('OK: botones rápidos y Venta Libre presentes y sincronizados en punto_de_venta.php.');
