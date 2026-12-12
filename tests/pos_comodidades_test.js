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

console.log('OK: botones rápidos de método de pago y efectivo presentes y sincronizados en punto_de_venta.php.');
