<?php
/** Actualizaciones inline del inventario: sesión, lista blanca y bajas lógicas. */
header('Content-Type: application/json; charset=utf-8');
require_once('auth.php');
require_once('csrf_utils.php');
nuviRequerirCsrf();
require_once('conexion.php');
require_once('auditoria_utils.php');

function responderInventario(string $estado, string $mensaje, int $codigo = 200): void
{
    http_response_code($codigo);
    echo json_encode(['status' => $estado, 'message' => $mensaje], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!in_array($_SESSION['rol'] ?? '', ['admin', 'supervisor'], true)) {
    responderInventario('error', 'No tienes permiso para modificar el inventario.', 403);
}
if (!isset($conexion) || !($conexion instanceof mysqli)) {
    responderInventario('error', 'No fue posible conectar con la base de datos.', 503);
}

$id = intval($_POST['id'] ?? 0);
if ($id <= 0) {
    responderInventario('error', 'Producto inválido.', 422);
}

$tieneActivo = mysqli_query($conexion, "SHOW COLUMNS FROM productos LIKE 'activo'");
$hayActivo = $tieneActivo && mysqli_num_rows($tieneActivo) > 0;

try {
    if (($_POST['accion'] ?? '') === 'eliminar') {
        if (($_SESSION['rol'] ?? '') !== 'admin') {
            throw new Exception('Sólo administración puede eliminar productos.');
        }

        mysqli_begin_transaction($conexion);
        try {
            $productoStmt = mysqli_prepare($conexion, 'SELECT nombre, codigo_barras, precio_venta, stock FROM productos WHERE id = ? LIMIT 1 FOR UPDATE');
            if (!$productoStmt) {
                throw new Exception('No se pudo consultar el producto.');
            }
            mysqli_stmt_bind_param($productoStmt, 'i', $id);
            mysqli_stmt_execute($productoStmt);
            $producto = mysqli_fetch_assoc(mysqli_stmt_get_result($productoStmt));
            mysqli_stmt_close($productoStmt);
            if (!$producto) {
                throw new Exception('No se encontró el producto.');
            }

            // Limpia referencias auxiliares sin tocar detalle_ventas, compra_detalles ni movimientos_inventario.
            foreach ([
                ['pos_scores', ['producto_id', 'id_producto']],
                ['proveedor_productos', ['id_producto']],
                ['lotes_inventario', ['id_producto']],
            ] as [$tablaAux, $colsAux]) {
                try {
                    $resTabla = mysqli_query($conexion, "SHOW TABLES LIKE '{$tablaAux}'");
                    if (!($resTabla instanceof mysqli_result) || mysqli_num_rows($resTabla) === 0) {
                        continue;
                    }
                    foreach ($colsAux as $colAux) {
                        $resCol = mysqli_query($conexion, "SHOW COLUMNS FROM `{$tablaAux}` LIKE '{$colAux}'");
                        if (!($resCol instanceof mysqli_result) || mysqli_num_rows($resCol) === 0) {
                            continue;
                        }
                        $stmtAux = mysqli_prepare($conexion, "DELETE FROM `{$tablaAux}` WHERE `{$colAux}` = ?");
                        if ($stmtAux) {
                            mysqli_stmt_bind_param($stmtAux, 'i', $id);
                            mysqli_stmt_execute($stmtAux);
                            mysqli_stmt_close($stmtAux);
                        }
                        break;
                    }
                } catch (Throwable $errorAux) {
                    error_log("actualizar_inventario.php limpieza {$tablaAux}: " . $errorAux->getMessage());
                }
            }

            $stmt = mysqli_prepare($conexion, 'DELETE FROM productos WHERE id = ? LIMIT 1');
            if (!$stmt) {
                throw new Exception('No se pudo preparar la eliminación.');
            }
            mysqli_stmt_bind_param($stmt, 'i', $id);
            if (!mysqli_stmt_execute($stmt) || mysqli_stmt_affected_rows($stmt) < 1) {
                $errno = (int) mysqli_stmt_errno($stmt);
                mysqli_stmt_close($stmt);
                if ($errno === 1451) {
                    throw new Exception('El producto está vinculado en la base de datos y no puede borrarse; usa "Pausar".');
                }
                throw new Exception('No se encontró el producto o no se pudo eliminar.');
            }
            mysqli_stmt_close($stmt);
            mysqli_commit($conexion);
        } catch (Throwable $errorEliminar) {
            mysqli_rollback($conexion);
            if ((int) $errorEliminar->getCode() === 1451) {
                throw new Exception('El producto está vinculado en la base de datos y no puede borrarse; usa "Pausar".');
            }
            throw $errorEliminar;
        }

        nuviRegistrarAuditoria(
            $conexion,
            'producto_eliminado',
            'producto',
            $id,
            'Producto eliminado: ' . (string) $producto['nombre'],
            [
                'codigo_barras' => $producto['codigo_barras'] ?? null,
                'precio_venta' => (float) ($producto['precio_venta'] ?? 0),
                'stock' => (float) ($producto['stock'] ?? 0),
            ]
        );
        responderInventario('ok', 'Producto eliminado permanentemente del inventario.');
    }

    $columna = trim((string) ($_POST['columna'] ?? ''));
    $valor = $_POST['valor'] ?? null;
    $permitidas = ['nombre', 'marca', 'precio_venta', 'precio_compra', 'stock', 'categoria', 'codigo_barras'];
    if ($hayActivo) {
        $permitidas[] = 'activo';
    }
    if (!in_array($columna, $permitidas, true)) {
        throw new Exception('Campo no permitido.');
    }

    $productoStmt = mysqli_prepare($conexion, "SELECT nombre, `{$columna}` AS valor_anterior FROM productos WHERE id = ? LIMIT 1");
    if (!$productoStmt) {
        throw new Exception('No se pudo consultar el producto.');
    }
    mysqli_stmt_bind_param($productoStmt, 'i', $id);
    mysqli_stmt_execute($productoStmt);
    $productoAnterior = mysqli_fetch_assoc(mysqli_stmt_get_result($productoStmt));
    if (!$productoAnterior) {
        throw new Exception('No se encontró el producto.');
    }

    if (in_array($columna, ['precio_venta', 'precio_compra'], true)) {
        $valor = (float) str_replace(',', '.', (string) $valor);
        if ($valor < 0 || ($columna === 'precio_venta' && $valor <= 0)) {
            throw new Exception('El precio debe ser válido.');
        }
        $tipo = 'di';
    } elseif ($columna === 'stock') {
        $stockTexto = str_replace(',', '.', trim((string) $valor));
        if ($stockTexto === '' || $stockTexto === '-' || preg_match('/^-0(?:\.0+)?$/D', $stockTexto)) {
            $stockTexto = '0';
        }
        if (!preg_match('/^\d+(?:\.\d+)?$/D', $stockTexto) || !is_finite((float) $stockTexto)) {
            throw new Exception('Escribe una cantidad de existencias válida, igual o mayor a cero.');
        }
        $valor = (float) $stockTexto;
        $tipo = 'di';
    } elseif ($columna === 'activo') {
        $valor = in_array((string) $valor, ['0', 'false'], true) ? 0 : 1;
        $tipo = 'ii';
    } else {
        $valor = trim((string) $valor);
        if ($columna === 'nombre' && $valor === '') {
            throw new Exception('El nombre no puede quedar vacío.');
        }
        if ($columna === 'codigo_barras') {
            // Se conserva como texto para no perder ceros iniciales. Admitimos
            // códigos 1D/2D alfanuméricos, pero nunca espacios ni caracteres
            // invisibles que después un lector no podría reproducir.
            if ($valor === '' || strlen($valor) > 80 || !preg_match('/^[\x21-\x7E]+$/', $valor)) {
                throw new Exception('El código debe tener hasta 80 caracteres visibles, sin espacios.');
            }
            $repetidoStmt = mysqli_prepare($conexion, 'SELECT id, nombre FROM productos WHERE codigo_barras = ? AND id <> ? LIMIT 1');
            if (!$repetidoStmt) {
                throw new Exception('No se pudo validar el código de barras.');
            }
            mysqli_stmt_bind_param($repetidoStmt, 'si', $valor, $id);
            mysqli_stmt_execute($repetidoStmt);
            $repetido = mysqli_fetch_assoc(mysqli_stmt_get_result($repetidoStmt));
            mysqli_stmt_close($repetidoStmt);
            if ($repetido) {
                throw new Exception('Ese código ya pertenece a “' . (string) $repetido['nombre'] . '” (ID ' . (int) $repetido['id'] . ').');
            }
        }
        $tipo = 'si';
    }

    $stmt = mysqli_prepare($conexion, "UPDATE productos SET `{$columna}` = ? WHERE id = ?");
    if (!$stmt) {
        throw new Exception('No se pudo preparar la actualización.');
    }
    if ($tipo === 'di') {
        mysqli_stmt_bind_param($stmt, 'di', $valor, $id);
    } elseif ($tipo === 'ii') {
        mysqli_stmt_bind_param($stmt, 'ii', $valor, $id);
    } else {
        mysqli_stmt_bind_param($stmt, 'si', $valor, $id);
    }
    if (!mysqli_stmt_execute($stmt)) {
        throw new Exception('No se pudo guardar el cambio.');
    }
    nuviRegistrarAuditoria(
        $conexion,
        'producto_actualizado',
        'producto',
        $id,
        'Producto actualizado: ' . (string) $productoAnterior['nombre'] . ' (' . $columna . ')',
        ['campo' => $columna, 'anterior' => $productoAnterior['valor_anterior'], 'nuevo' => $valor]
    );
    responderInventario('ok', 'Actualizado.');
} catch (Throwable $e) {
    responderInventario('error', $e->getMessage(), 422);
}
?>
