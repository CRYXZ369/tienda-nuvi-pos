<?php
require_once __DIR__ . '/auth.php';
tienePermiso(['admin', 'supervisor']);
require_once __DIR__ . '/inventario_csv_utils.php';

if (($_GET['plantilla'] ?? '') === '1') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="plantilla_inventario_nuvi.csv"');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo nuviCsvGenerarPlantilla();
    exit;
}

require_once __DIR__ . '/conexion.php';
if (!isset($conexion) || !($conexion instanceof mysqli)) {
    http_response_code(503);
    echo 'No hay conexión con la base de datos.';
    exit;
}

$cols = nuviColumnasTabla($conexion, 'productos');
$tieneActivo = isset($cols['activo']);
$sql = 'SELECT codigo_barras, nombre, marca, unidad_medida, precio_compra, precio_venta, stock, categoria'
    . ($tieneActivo ? ', activo' : ', 1 AS activo')
    . ' FROM productos ORDER BY id ASC';
$resultado = mysqli_query($conexion, $sql);
if (!$resultado) {
    http_response_code(500);
    echo 'No se pudo consultar el inventario.';
    exit;
}

$fecha = date('Y-m-d');
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="inventario_' . $fecha . '.csv"');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$salida = fopen('php://output', 'w');
fwrite($salida, "\xEF\xBB\xBF");
fputcsv($salida, nuviCsvColumnasEstandar(), ',', '"', '\\');

while ($fila = mysqli_fetch_assoc($resultado)) {
    fputcsv($salida, [
        nuviCsvEscaparCelda((string) ($fila['codigo_barras'] ?? '')),
        nuviCsvEscaparCelda((string) ($fila['nombre'] ?? '')),
        nuviCsvEscaparCelda((string) ($fila['marca'] ?? '')),
        nuviCsvEscaparCelda((string) ($fila['unidad_medida'] ?? 'pza')),
        number_format((float) ($fila['precio_compra'] ?? 0), 2, '.', ''),
        number_format((float) ($fila['precio_venta'] ?? 0), 2, '.', ''),
        (string) ($fila['stock'] ?? 0),
        nuviCsvEscaparCelda((string) ($fila['categoria'] ?? '')),
        (string) ((int) ($fila['activo'] ?? 1)),
    ], ',', '"', '\\');
}
fclose($salida);
