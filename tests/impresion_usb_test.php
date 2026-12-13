<?php
declare(strict_types=1);

require_once __DIR__ . '/../impresion_ticket_utils.php';

function assertImp(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        fwrite(STDERR, $mensaje . "\n");
        exit(1);
    }
}

// 1. Validación estricta de rutas USB Linux y colas Windows
assertImp(nuviImpresionEsRutaUsbLinuxValida('/dev/usb/lp0'), 'Debe aceptar /dev/usb/lp0.');
assertImp(nuviImpresionEsRutaUsbLinuxValida('/dev/lp1'), 'Debe aceptar /dev/lp1.');
assertImp(!nuviImpresionEsRutaUsbLinuxValida('/etc/passwd'), 'Debe rechazar rutas arbitrarias.');
assertImp(!nuviImpresionEsRutaUsbLinuxValida('/dev/usb/lp0;rm -rf'), 'Debe rechazar inyección en ruta.');

assertImp(nuviImpresionEsColaWindowsValida('POS-80'), 'Debe aceptar nombre de cola simple.');
assertImp(nuviImpresionEsColaWindowsValida('\\\\localhost\\POS 80 (USB)'), 'Debe aceptar ruta UNC local.');
assertImp(!nuviImpresionEsColaWindowsValida('..\\system32\\algo'), 'Debe rechazar traversal .. en Windows.');

// 2. Normalización de los 3 modos de conexión
$red = nuviImpresionNormalizarConfig(['activa' => true, 'tipo_conexion' => 'red', 'host' => '192.168.1.210', 'puerto' => 9100]);
assertImp($red['tipo_conexion'] === 'red' && $red['host'] === '192.168.1.210', 'Modo red debe normalizarse.');

$usb = nuviImpresionNormalizarConfig(['activa' => true, 'tipo_conexion' => 'usb_linux', 'ruta_usb' => '/dev/usb/lp0']);
assertImp($usb['tipo_conexion'] === 'usb_linux' && $usb['ruta_usb'] === '/dev/usb/lp0', 'Modo USB Linux debe aceptarse sin IP.');

$win = nuviImpresionNormalizarConfig(['activa' => true, 'tipo_conexion' => 'cola_windows', 'ruta_usb' => 'POS-80']);
assertImp($win['tipo_conexion'] === 'cola_windows' && $win['ruta_usb'] === 'POS-80', 'Modo cola Windows debe aceptarse sin IP.');

$rechazoUsb = false;
try {
    nuviImpresionNormalizarConfig(['activa' => true, 'tipo_conexion' => 'usb_linux', 'ruta_usb' => '/tmp/hack.txt']);
} catch (InvalidArgumentException $e) {
    $rechazoUsb = true;
}
assertImp($rechazoUsb, 'Debe rechazar ruta USB no permitida.');

// 3. Archivo UI muestra los 3 modos
$ui = file_get_contents(__DIR__ . '/../configurar_terminal.php');
assertImp($ui !== false && str_contains($ui, 'usb_linux') && str_contains($ui, 'cola_windows'), 'configurar_terminal.php debe exponer red, usb_linux y cola_windows.');

echo "OK: configuración y validación de impresora LAN/USB/Windows verificadas.\n";
