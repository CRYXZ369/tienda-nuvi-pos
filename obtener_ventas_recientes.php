<?php
header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate');
ob_start();
require_once('auth.php');
session_write_close();
require_once('comisiones_terminal.php');
require_once('pagos_venta_utils.php');

function responder_json($payload) {
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) {
        error_log('obtener_ventas_recientes json_encode falló: ' . json_last_error_msg());
        $json = json_encode(['error' => 'No se pudo serializar la respuesta']);
    }
    ob_clean();
    echo $json;
}

try {
    include("conexion.php");

    if (!$conexion) {
        throw new Exception("Error de conexión");
    }

    $colsVentas = nuviColumnasTabla($conexion, 'ventas');
    $tieneMetodoPago = isset($colsVentas['metodo_pago']);
    $columnaNota = null;
    foreach (['notas', 'nota_venta', 'observaciones', 'nota', 'comentario'] as $candidataNota) {
        if (isset($colsVentas[$candidataNota])) {
            $columnaNota = 'v.' . $candidataNota;
            break;
        }
    }

    $campoMetodoPago = $tieneMetodoPago
        ? "v.metodo_pago"
        : "'' AS metodo_pago";
    $campoNotaVenta = $columnaNota
        ? "$columnaNota AS nota_venta"
        : "'' AS nota_venta";

    $tieneComision = isset($colsVentas['comision_tarjeta']);
    $tieneMontoNeto = isset($colsVentas['monto_neto_tarjeta']);
    $tieneMontoCobrado = isset($colsVentas['monto_cobrado_tarjeta']);
    $tieneRecargoCliente = isset($colsVentas['recargo_cliente_tarjeta']);
    $tieneTerminalNombre = isset($colsVentas['terminal_nombre']);
    $campoComision = $tieneComision && $tieneMontoNeto
        ? "v.comision_tarjeta, v.monto_neto_tarjeta"
        : "NULL AS comision_tarjeta, NULL AS monto_neto_tarjeta";
    $campoCobroTarjeta = $tieneMontoCobrado
        ? "v.monto_cobrado_tarjeta"
        : "NULL AS monto_cobrado_tarjeta";
    $campoRecargoCliente = $tieneRecargoCliente
        ? "v.recargo_cliente_tarjeta"
        : "NULL AS recargo_cliente_tarjeta";
    $campoTerminalNombre = $tieneTerminalNombre
        ? "v.terminal_nombre"
        : "'' AS terminal_nombre";

    $sql = "SELECT
                v.id_venta,
                v.total,
                v.fecha_venta,
                $campoMetodoPago,
                $campoNotaVenta,
                $campoComision,
                $campoCobroTarjeta,
                $campoRecargoCliente,
                $campoTerminalNombre,
                IFNULL(cat.categorias, 'Sin categoría') AS categorias
            FROM ventas v
            LEFT JOIN (
                SELECT
                    dv.id_venta,
                    GROUP_CONCAT(DISTINCT p.categoria SEPARATOR ', ') AS categorias
                FROM detalle_ventas dv
                INNER JOIN ventas v2 ON v2.id_venta = dv.id_venta
                LEFT JOIN productos p ON dv.id_producto = p.id
                WHERE v2.fecha_venta >= CURDATE()
                  AND v2.fecha_venta < CURDATE() + INTERVAL 1 DAY
                GROUP BY dv.id_venta
            ) cat ON cat.id_venta = v.id_venta
            WHERE v.fecha_venta >= CURDATE()
              AND v.fecha_venta < CURDATE() + INTERVAL 1 DAY
            ORDER BY v.fecha_venta DESC, v.id_venta DESC";

    $resultado = mysqli_query($conexion, $sql);
    if (!$resultado) {
        throw new Exception(mysqli_error($conexion));
    }

    $ventas = [];
    while ($fila = mysqli_fetch_assoc($resultado)) {
        $ventas[] = $fila;
    }

    responder_json($ventas);
} catch (Throwable $e) {
    error_log('obtener_ventas_recientes.php: ' . $e->getMessage());
    responder_json(["error" => 'No se pudieron cargar las ventas recientes']);
}
exit;
?>
