<?php
/**
 * Registra un producto provisional desde Venta Libre en el POS y lo devuelve
 * listo para añadirse al carrito y posteriormente editarse en Inventario.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/csrf_utils.php';
nuviRequerirCsrf();
session_write_close();

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/auditoria_utils.php';
require_once __DIR__ . '/pagos_venta_utils.php';
require_once __DIR__ . '/venta_libre_utils.php';

function nuviResponderVentaLibre(int $codigoHttp, array $payload): void
{
    http_response_code($codigoHttp);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    nuviResponderVentaLibre(405, ['success' => false, 'message' => 'Método no permitido.']);
}

if (!isset($conexion) || !($conexion instanceof mysqli)) {
    nuviResponderVentaLibre(503, ['success' => false, 'message' => 'Sin conexión a la base de datos.']);
}

$entradaRaw = file_get_contents('php://input', false, null, 0, 8193);
if ($entradaRaw === false || strlen($entradaRaw) > 8192) {
    nuviResponderVentaLibre(413, ['success' => false, 'message' => 'Solicitud demasiado grande.']);
}
$datos = json_decode($entradaRaw, true);
if (!is_array($datos)) {
    nuviResponderVentaLibre(400, ['success' => false, 'message' => 'Datos inválidos para Venta Libre.']);
}

try {
    $maxCodigo = nuviLimiteCodigoBarrasProductos($conexion);
    $limpios = nuviValidarDatosVentaLibre($datos, $maxCodigo);
} catch (InvalidArgumentException $error) {
    nuviResponderVentaLibre(422, ['success' => false, 'message' => $error->getMessage()]);
}

$colsProductos = nuviColumnasTabla($conexion, 'productos');
$tieneActivo = isset($colsProductos['activo']);

$buscarPorCodigo = static function (mysqli $db, string $codigoBuscado, bool $conActivo): ?array {
    $campos = 'id, codigo_barras, nombre, marca, precio_venta, unidad_medida, stock, categoria' . ($conActivo ? ', activo' : '');
    $stmt = mysqli_prepare($db, "SELECT {$campos} FROM productos WHERE codigo_barras = ? LIMIT 1");
    if (!$stmt) {
        return null;
    }
    mysqli_stmt_bind_param($stmt, 's', $codigoBuscado);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $fila = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($stmt);
    return $fila ?: null;
};

$respuestaDuplicado = static function (array $existente, bool $conActivo): void {
    $activo = !$conActivo || !isset($existente['activo']) || (int) $existente['activo'] === 1;
    $mensaje = $activo
        ? 'Ese código ya pertenece a “' . (string) $existente['nombre'] . '” ($' . number_format((float) $existente['precio_venta'], 2) . '). Puedes agregarlo directamente o usar otro código.'
        : 'Ese código pertenece al producto pausado “' . (string) $existente['nombre'] . '”. Reactívalo en Inventario o usa otro código.';
    nuviResponderVentaLibre(409, [
        'success' => false,
        'code' => 'CODIGO_REPETIDO',
        'activo' => $activo,
        'message' => $mensaje,
        'producto_existente' => [
            'id' => (int) $existente['id'],
            'codigo_barras' => (string) $existente['codigo_barras'],
            'nombre' => (string) $existente['nombre'],
            'marca' => (string) ($existente['marca'] ?? ''),
            'precio_venta' => (float) $existente['precio_venta'],
            'unidad_medida' => (string) ($existente['unidad_medida'] ?? 'pza'),
            'stock' => (float) ($existente['stock'] ?? 0),
            'categoria' => (string) ($existente['categoria'] ?? ''),
        ],
    ]);
};

$codigoManual = $limpios['codigo_barras'] !== '';
if ($codigoManual) {
    $existente = $buscarPorCodigo($conexion, $limpios['codigo_barras'], $tieneActivo);
    if ($existente) {
        $respuestaDuplicado($existente, $tieneActivo);
    }
}

$marca = 'Pendiente';
$unidad = 'pza';
$precioCompra = 0.00;
$precioVenta = $limpios['precio_venta'];
$stock = 0.0;
$categoria = 'Venta libre';
$nombre = $limpios['nombre'];

$sqlInsert = $tieneActivo
    ? 'INSERT INTO productos (codigo_barras, nombre, marca, unidad_medida, precio_compra, precio_venta, stock, categoria, activo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)'
    : 'INSERT INTO productos (codigo_barras, nombre, marca, unidad_medida, precio_compra, precio_venta, stock, categoria) VALUES (?, ?, ?, ?, ?, ?, ?, ?)';

$intentos = $codigoManual ? 1 : 5;
$codigoFinal = $limpios['codigo_barras'];
$idProducto = 0;

for ($i = 0; $i < $intentos; $i++) {
    if (!$codigoManual) {
        $codigoFinal = nuviGenerarCodigoVentaLibre();
    }
    $stmt = mysqli_prepare($conexion, $sqlInsert);
    if (!$stmt) {
        error_log('registrar_producto_venta_libre.php prepare: ' . mysqli_error($conexion));
        nuviResponderVentaLibre(500, ['success' => false, 'message' => 'No se pudo preparar el registro del producto.']);
    }
    mysqli_stmt_bind_param($stmt, 'ssssddds', $codigoFinal, $nombre, $marca, $unidad, $precioCompra, $precioVenta, $stock, $categoria);

    $guardado = false;
    $codigoError = 0;
    try {
        $guardado = mysqli_stmt_execute($stmt);
    } catch (Throwable $error) {
        $codigoError = (int) $error->getCode();
        if ($codigoError !== 1062) {
            error_log('registrar_producto_venta_libre.php execute: ' . $error->getMessage());
        }
    }
    if (!$guardado && $codigoError === 0) {
        $codigoError = (int) mysqli_stmt_errno($stmt);
    }
    if ($guardado) {
        $idProducto = (int) mysqli_insert_id($conexion);
        mysqli_stmt_close($stmt);
        break;
    }
    mysqli_stmt_close($stmt);

    if ($codigoError === 1062) {
        if ($codigoManual) {
            $existente = $buscarPorCodigo($conexion, $codigoFinal, $tieneActivo);
            if ($existente) {
                $respuestaDuplicado($existente, $tieneActivo);
            }
            nuviResponderVentaLibre(409, [
                'success' => false,
                'code' => 'CODIGO_REPETIDO',
                'activo' => false,
                'message' => 'Ese código de barras ya está registrado.',
            ]);
        }
        continue;
    }

    nuviResponderVentaLibre(500, ['success' => false, 'message' => 'No se pudo registrar el producto provisional.']);
}

if ($idProducto <= 0) {
    nuviResponderVentaLibre(500, ['success' => false, 'message' => 'No se pudo generar un código único; inténtalo de nuevo.']);
}

nuviRegistrarAuditoria(
    $conexion,
    'producto_creado',
    'producto',
    $idProducto,
    'Producto provisional creado desde Venta libre: ' . $nombre,
    [
        'origen' => 'venta_libre',
        'codigo_barras' => $codigoFinal,
        'codigo_generado' => !$codigoManual,
        'precio_venta' => $precioVenta,
        'stock_inicial' => $stock,
        'categoria' => $categoria,
    ]
);

nuviResponderVentaLibre(200, [
    'success' => true,
    'codigo_generado' => !$codigoManual,
    'producto' => [
        'id' => $idProducto,
        'codigo_barras' => $codigoFinal,
        'nombre' => $nombre,
        'marca' => $marca,
        'precio_venta' => $precioVenta,
        'unidad_medida' => $unidad,
        'stock' => $stock,
        'categoria' => $categoria,
    ],
]);
