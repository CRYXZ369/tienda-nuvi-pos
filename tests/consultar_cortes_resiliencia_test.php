<?php
if (PHP_SAPI !== 'cli') {
    exit(1);
}

session_id(bin2hex(random_bytes(16)));
session_start();
$_SESSION['id_usuario'] = 1;
$_SESSION['rol'] = 'admin';
$_SESSION['nombre'] = 'Admin Prueba';

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] = 'localhost';

// Desactiva cualquier credencial en entorno para probar la resiliencia sin BD.
putenv('NUVI_DB_USER=');
putenv('NUVI_DB_PASSWORD=');

ob_start();
require __DIR__ . '/../consultar_cortes.php';
$html = ob_get_clean();

if (strpos($html, '<title>Historial de Cortes | Nuvi</title>') === false) {
    throw new RuntimeException('No se renderizó la vista de historial de cortes.');
}
if (strpos($html, 'aviso-error-carga') === false) {
    throw new RuntimeException('Falta el aviso controlado cuando no hay conexión a BD.');
}
if (strpos($html, 'cdn.jsdelivr.net') !== false) {
    throw new RuntimeException('La pantalla no debe bloquearse esperando CDN externo.');
}
if (strpos($html, 'renderTrendSvg') === false || strpos($html, 'renderMetodosSvg') === false) {
    throw new RuntimeException('Faltan las gráficas SVG locales.');
}

if (nuviFechaOperativaCorte('2026-11-10 04:30:00', null) !== '2026-11-09') {
    throw new RuntimeException('Día operativo de madrugada incorrecto.');
}
if (nuviFechaOperativaCorte('2026-11-10 08:30:00', null) !== '2026-11-10') {
    throw new RuntimeException('Día operativo diurno incorrecto.');
}
if (nuviFechaOperativaCorte(null, '2026-11-05') !== '2026-11-05') {
    throw new RuntimeException('Fecha operativa guardada no respetada cuando cierre es null.');
}
if (nuviFormatearFechaCorte(null) !== 'Sin fecha' || nuviFormatearFechaCorte('') !== 'Sin fecha') {
    throw new RuntimeException('Fecha vacía o nula debe formatearse de forma segura.');
}

if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
}

echo "OK: consultar_cortes resiliente sin BD, gráficas locales y fechas seguras.\n";
