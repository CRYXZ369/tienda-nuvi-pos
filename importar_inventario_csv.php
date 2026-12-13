<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

require_once __DIR__ . '/auth.php';
tienePermiso(['admin']);
require_once __DIR__ . '/csrf_utils.php';
nuviRequerirCsrf();
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/auditoria_utils.php';
require_once __DIR__ . '/inventario_csv_utils.php';

try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        throw new InvalidArgumentException('Método no permitido.');
    }
    if (!isset($conexion) || !($conexion instanceof mysqli)) {
        throw new RuntimeException('No hay conexión con la base de datos.');
    }
    if (empty($_FILES['archivo']) || !is_array($_FILES['archivo'])) {
        throw new InvalidArgumentException('Selecciona un archivo CSV.');
    }

    $archivo = $_FILES['archivo'];
    if ((int) ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException('No se pudo recibir el archivo CSV.');
    }
    if ((int) ($archivo['size'] ?? 0) > 5 * 1024 * 1024) {
        throw new InvalidArgumentException('El archivo CSV supera los 5 MB permitidos.');
    }
    $tmpPath = (string) ($archivo['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        throw new InvalidArgumentException('Archivo CSV inválido.');
    }

    $contenido = file_get_contents($tmpPath);
    if ($contenido === false) {
        throw new RuntimeException('No se pudo leer el archivo CSV.');
    }

    $accion = (string) ($_POST['accion'] ?? 'previsualizar');
    if (!in_array($accion, ['previsualizar', 'aplicar'], true)) {
        throw new InvalidArgumentException('Acción inválida.');
    }
    $modo = (string) ($_POST['modo'] ?? 'crear_y_actualizar');
    if (!in_array($modo, ['crear_y_actualizar', 'solo_nuevos'], true)) {
        throw new InvalidArgumentException('Modo inválido.');
    }

    $existentes = nuviCsvObtenerCodigosExistentes($conexion);
    $analisis = nuviCsvAnalizarContenido($contenido, $existentes);

    if ($accion === 'previsualizar') {
        echo json_encode([
            'success' => true,
            'delimitador' => $analisis['delimitador'],
            'total_filas' => $analisis['total_filas'],
            'validas_total' => $analisis['validas_total'],
            'para_crear' => $analisis['para_crear'],
            'para_actualizar' => $analisis['para_actualizar'],
            'errores_total' => $analisis['errores_total'],
            'errores' => $analisis['errores'],
            'muestra' => $analisis['muestra'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $resultado = nuviCsvAplicarImportacion($conexion, $analisis['filas_validas'], $modo);
    nuviRegistrarAuditoria(
        $conexion,
        'importacion_inventario_csv',
        'productos',
        null,
        "Importación CSV aplicada: {$resultado['creados']} nuevos, {$resultado['actualizados']} actualizados.",
        ['modo' => $modo, 'resultado' => $resultado, 'errores_omitidos' => $analisis['errores_total']]
    );

    echo json_encode([
        'success' => true,
        'creados' => $resultado['creados'],
        'actualizados' => $resultado['actualizados'],
        'omitidos' => $resultado['omitidos'],
        'errores_total' => $analisis['errores_total'],
        'message' => "Listo: {$resultado['creados']} creados, {$resultado['actualizados']} actualizados, {$resultado['omitidos']} omitidos.",
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $error->getMessage()], JSON_UNESCAPED_UNICODE);
}
