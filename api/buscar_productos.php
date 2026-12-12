<?php
header('Content-Type: application/json; charset=utf-8');
ob_start();
require_once __DIR__ . '/../auth.php';
session_write_close();

function responder_json($payload) {
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) {
        error_log('buscar_productos json_encode falló: ' . json_last_error_msg());
        $json = json_encode(['status' => 'error', 'results' => [], 'message' => 'No se pudo serializar la respuesta']);
    }
    ob_clean();
    echo $json;
}

set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

register_shutdown_function(function () {
    $error = error_get_last();
    if (!$error) return;
    if (headers_sent() === false) {
        header('Content-Type: application/json; charset=utf-8');
    }
    ob_clean();
    echo json_encode([
        'status' => 'error',
        'results' => [],
        'message' => 'No se pudo completar la búsqueda'
    ]);
});

include __DIR__ . '/../conexion.php';

$q = isset($_GET['q']) ? trim($_GET['q']) : '';
$includeInactive = isset($_GET['include_inactive']) && $_GET['include_inactive'] == '1' ? true : false;
$stockNegativo = isset($_GET['stock_negativo']) && $_GET['stock_negativo'] === '1';
$porCompletar = isset($_GET['por_completar']) && $_GET['por_completar'] === '1';
$soloResumen = isset($_GET['resumen']) && $_GET['resumen'] === '1';
$paginar = isset($_GET['paginar']) && $_GET['paginar'] === '1';
$pagina = max(1, (int) ($_GET['pagina'] ?? 1));
$porPagina = max(20, min(200, (int) ($_GET['por_pagina'] ?? 100)));
try {
    if (!isset($conexion) || !$conexion) {
        throw new Exception('Sin conexión a base de datos');
    }

    if (function_exists('mysqli_set_charset')) {
        $conexion->set_charset('utf8mb4');
    }

    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

    $productos = [];
    $metaPaginacion = null;

    $tieneActivo = false;
    $colActivo = mysqli_query($conexion, "SHOW COLUMNS FROM productos LIKE 'activo'");
    if ($colActivo && mysqli_num_rows($colActivo) > 0) {
        $tieneActivo = true;
    }

    $camposSelect = "id, nombre, codigo_barras, marca, precio_venta, precio_compra, stock, categoria, unidad_medida";
    if ($tieneActivo) {
        $camposSelect .= ", activo";
    }

    $condPorCompletar = "(categoria = 'Venta libre' OR marca = 'Pendiente' OR precio_compra IS NULL OR precio_compra <= 0)";

    if ($q === '' && $soloResumen && ($stockNegativo || $porCompletar)) {
        $condResumen = [];
        if (!$includeInactive && $tieneActivo) {
            $condResumen[] = '(activo IS NULL OR activo = 1)';
        }
        if ($stockNegativo) {
            $condResumen[] = 'stock < 0';
        }
        if ($porCompletar) {
            $condResumen[] = $condPorCompletar;
        }
        $sqlCount = 'SELECT COUNT(*) AS total FROM productos' . ($condResumen ? ' WHERE ' . implode(' AND ', $condResumen) : '');
        $resCount = mysqli_query($conexion, $sqlCount);
        $filaCount = $resCount ? mysqli_fetch_assoc($resCount) : null;
        responder_json(['status' => 'ok', 'count' => (int) ($filaCount['total'] ?? 0)]);
        exit;
    }

    if ($q === '') {
        $condicionesIniciales = [];
        if (!$includeInactive && $tieneActivo) {
            $condicionesIniciales[] = '(activo IS NULL OR activo = 1)';
        }
        if ($stockNegativo) {
            $condicionesIniciales[] = 'stock < 0';
        }
        if ($porCompletar) {
            $condicionesIniciales[] = $condPorCompletar;
        }
        $whereSql = $condicionesIniciales ? (' WHERE ' . implode(' AND ', $condicionesIniciales)) : '';
        $ordenSql = $porCompletar ? 'ORDER BY id DESC' : 'ORDER BY stock ASC, id ASC';

        if ($paginar) {
            $resTotal = mysqli_query($conexion, "SELECT COUNT(*) AS total FROM productos{$whereSql}");
            $filaTotal = $resTotal ? mysqli_fetch_assoc($resTotal) : null;
            $totalRegistros = (int) ($filaTotal['total'] ?? 0);
            $totalPaginas = max(1, (int) ceil($totalRegistros / $porPagina));
            if ($pagina > $totalPaginas) {
                $pagina = $totalPaginas;
            }
            $offset = ($pagina - 1) * $porPagina;
            $sql = "SELECT $camposSelect FROM productos{$whereSql} {$ordenSql} LIMIT {$porPagina} OFFSET {$offset}";
            $metaPaginacion = [
                'total' => $totalRegistros,
                'pagina' => $pagina,
                'por_pagina' => $porPagina,
                'total_paginas' => $totalPaginas,
            ];
        } else {
            $sql = "SELECT $camposSelect FROM productos{$whereSql} {$ordenSql}";
        }
    } else {
        if (strlen($q) < 2) {
            responder_json(['status' => 'ok', 'results' => []]);
            exit;
        }

        // Cada palabra se busca por separado. Así "leche alpura 1l" encuentra
        // lo mismo que "Alpura leche 1L", sin interpolar texto del usuario en SQL.
        $palabras = array_values(array_filter(
            preg_split('/\s+/u', $q),
            static function ($palabra) { return $palabra !== ''; }
        ));
        $palabras = array_slice($palabras, 0, 6);

        if (!$palabras) {
            responder_json(['status' => 'ok', 'results' => []]);
            exit;
        }

        $condiciones = [];
        $tipos = '';
        $valores = [];
        foreach ($palabras as $palabra) {
            $condiciones[] = '(nombre LIKE ? OR codigo_barras LIKE ? OR marca LIKE ? OR categoria LIKE ?)';
            $likePalabra = '%' . $palabra . '%';
            for ($i = 0; $i < 4; $i++) {
                $tipos .= 's';
                $valores[] = $likePalabra;
            }
        }

        // Un ID exacto sigue funcionando, incluso si es numérico y no forma
        // parte de ningún nombre o código de barras.
        $idSearch = ctype_digit($q) ? (int) $q : 0;
        $tipos .= 'i';
        $valores[] = $idSearch;

        $sql = "SELECT $camposSelect FROM productos WHERE ((" . implode(' AND ', $condiciones) . ") OR id = ?)";
        if (!$includeInactive && $tieneActivo) {
            $sql .= " AND (activo IS NULL OR activo = 1)";
        }
        if ($stockNegativo) {
            $sql .= ' AND stock < 0';
        }
        if ($porCompletar) {
            $sql .= ' AND ' . $condPorCompletar;
        }
        $sql .= $porCompletar ? ' ORDER BY id DESC LIMIT 50' : ' ORDER BY stock ASC, id ASC LIMIT 50';
    }

    if ($stmt = $conexion->prepare($sql)) {
        if ($q !== '') {
            // bind_param requiere referencias; se construyen sin exponer datos
            // al SQL y funciona con una cantidad variable de palabras.
            $referencias = [$tipos];
            foreach ($valores as $indice => $valor) {
                $referencias[] = &$valores[$indice];
            }
            call_user_func_array([$stmt, 'bind_param'], $referencias);
        }
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $productos[] = $row;
            }
        }
        $stmt->close();
    } else {
        throw new Exception($conexion->error ?: 'Error preparando búsqueda de productos');
    }

    $respuesta = ['status' => 'ok', 'results' => $productos];
    if ($metaPaginacion !== null) {
        $respuesta = array_merge($respuesta, $metaPaginacion);
    } elseif ($q !== '') {
        $respuesta['total'] = count($productos);
        $respuesta['pagina'] = 1;
        $respuesta['por_pagina'] = 50;
        $respuesta['total_paginas'] = 1;
    }
    responder_json($respuesta);
} catch (Throwable $e) {
    error_log('api/buscar_productos.php: ' . $e->getMessage());
    responder_json(['status' => 'error', 'results' => [], 'message' => 'No se pudo completar la búsqueda']);
}
?>
