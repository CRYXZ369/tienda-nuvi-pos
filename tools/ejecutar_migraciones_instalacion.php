<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

chdir(dirname(__DIR__));
session_id(bin2hex(random_bytes(32)));
session_start();
$_SESSION['id_usuario'] = 1;
$_SESSION['rol'] = 'admin';

$migraciones = [
    'migrate_comisiones_tarjeta.php',
    'migrate_detalle_cantidad_decimal.php',
    'migrate_libreta_usuario.php',
    'migrate_nota_venta.php',
    'migrate_operacion_inventario.php',
    'migrate_performance_indexes.php',
    'migrate_dispositivos_confianza.php',
];

foreach ($migraciones as $migracion) {
    ob_start();
    try {
        require $migracion;
        $salida = ob_get_clean();
    } catch (Throwable $error) {
        ob_end_clean();
        fwrite(STDERR, "Falló {$migracion}: {$error->getMessage()}\n");
        $_SESSION = [];
        session_destroy();
        exit(1);
    }

    $respuesta = json_decode(trim($salida), true);
    if (!is_array($respuesta) || ($respuesta['success'] ?? false) !== true) {
        fwrite(STDERR, "Falló {$migracion}: " . trim($salida) . "\n");
        $_SESSION = [];
        session_destroy();
        exit(1);
    }
    fwrite(STDOUT, "OK {$migracion}\n");
}

require_once 'conexion.php';
require_once 'identidad_negocio_utils.php';
require_once 'impresion_ticket_utils.php';
if (isset($conexion) && $conexion instanceof mysqli) {
    if (!nuviIdentidadAsegurarTabla($conexion)) {
        fwrite(STDERR, "No se pudo preparar configuracion_negocio.\n");
        $_SESSION = [];
        session_destroy();
        exit(1);
    }
    fwrite(STDOUT, "OK configuracion_negocio\n");
    if (!nuviImpresionAsegurarTablaConfiguracion($conexion)) {
        fwrite(STDERR, "No se pudo preparar configuracion_impresora_ticket.\n");
        $_SESSION = [];
        session_destroy();
        exit(1);
    }
    fwrite(STDOUT, "OK configuracion_impresora_ticket\n");
    $tablasExtra = [
        "CREATE TABLE IF NOT EXISTS proveedor_agenda (
            id_proveedor INT UNSIGNED NOT NULL PRIMARY KEY,
            dias_preventa VARCHAR(13) NOT NULL DEFAULT '',
            dias_entrega VARCHAR(13) NOT NULL DEFAULT ''
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS proveedor_productos (
            id_proveedor INT UNSIGNED NOT NULL,
            id_producto BIGINT NOT NULL,
            unidades_paquete DECIMAL(12,3) DEFAULT NULL,
            PRIMARY KEY (id_proveedor, id_producto),
            KEY idx_proveedor_productos_producto (id_producto)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
    foreach ($tablasExtra as $sqlTabla) {
        if (!mysqli_query($conexion, $sqlTabla)) {
            fwrite(STDERR, 'No se pudo preparar tabla auxiliar: ' . mysqli_error($conexion) . "\n");
            $_SESSION = [];
            session_destroy();
            exit(1);
        }
    }
    fwrite(STDOUT, "OK proveedor_agenda/proveedor_productos\n");
}

$_SESSION = [];
session_destroy();