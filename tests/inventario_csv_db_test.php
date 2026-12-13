<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !str_ends_with((string) getenv('NUVI_DB_NAME'), '_test')) {
    fwrite(STDERR, "Se requiere una base de pruebas cuyo nombre termine en _test.\n");
    exit(1);
}

require_once __DIR__ . '/../conexion.php';
require_once __DIR__ . '/../inventario_csv_utils.php';
require_once __DIR__ . '/../impresion_ticket_utils.php';

if (!$conexion instanceof mysqli) {
    throw new RuntimeException('No se pudo conectar a la base de pruebas.');
}
$baseActual = mysqli_fetch_row(mysqli_query($conexion, 'SELECT DATABASE()'))[0] ?? '';
if ($baseActual !== getenv('NUVI_DB_NAME')) {
    throw new RuntimeException('La conexión no corresponde a la base de pruebas.');
}

$codigo = 'CSVTEST-' . bin2hex(random_bytes(4));
try {
    $csv1 = "codigo_barras,nombre,marca,unidad_medida,precio_compra,precio_venta,stock,categoria,activo\n"
        . "{$codigo},Producto Prueba CSV,Marca A,pza,10.00,15.50,8,General,1\n";
    $analisis1 = nuviCsvAnalizarContenido($csv1, nuviCsvObtenerCodigosExistentes($conexion));
    $res1 = nuviCsvAplicarImportacion($conexion, $analisis1['filas_validas'], 'crear_y_actualizar');
    if ($res1['creados'] !== 1 || $res1['actualizados'] !== 0) {
        throw new RuntimeException('Debe crear 1 producto desde CSV.');
    }

    $csv2 = "codigo_barras,nombre,marca,unidad_medida,precio_compra,precio_venta,stock,categoria,activo\n"
        . "{$codigo},Producto Prueba CSV Actualizado,Marca B,pza,11.00,17.00,12,General,1\n";
    $analisis2 = nuviCsvAnalizarContenido($csv2, nuviCsvObtenerCodigosExistentes($conexion));
    $res2 = nuviCsvAplicarImportacion($conexion, $analisis2['filas_validas'], 'crear_y_actualizar');
    if ($res2['creados'] !== 0 || $res2['actualizados'] !== 1) {
        throw new RuntimeException('Debe actualizar el producto existente por código.');
    }

    $config = nuviGuardarConfigImpresora($conexion, [
        'activa' => false,
        'tipo_conexion' => 'usb_linux',
        'ruta_usb' => '/dev/usb/lp0',
        'nombre' => 'Térmica USB Prueba',
        'puerto' => 9100,
    ], 1);
    $leida = nuviObtenerConfigImpresora($conexion);
    if ($leida['tipo_conexion'] !== 'usb_linux' || $leida['ruta_usb'] !== '/dev/usb/lp0' || $config['nombre'] !== 'Térmica USB Prueba') {
        throw new RuntimeException('La configuración USB de impresora no persistió correctamente.');
    }
} finally {
    $stmtDel = mysqli_prepare($conexion, 'DELETE FROM productos WHERE codigo_barras = ?');
    if ($stmtDel) {
        mysqli_stmt_bind_param($stmtDel, 's', $codigo);
        mysqli_stmt_execute($stmtDel);
        mysqli_stmt_close($stmtDel);
    }
    @mysqli_query($conexion, 'DELETE FROM configuracion_impresora_ticket WHERE id = 1');
}

echo "OK: persistencia DB de importación CSV y configuración impresora USB.\n";
