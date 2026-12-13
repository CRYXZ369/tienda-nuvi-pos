<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
require_once('auth.php');
tienePermiso(['admin']);
require_once('csrf_utils.php');
nuviRequerirCsrf();
require_once('conexion.php');
require_once('auditoria_utils.php');
require_once('identidad_negocio_utils.php');

try {
    if (!isset($conexion) || !($conexion instanceof mysqli)) {
        throw new RuntimeException('No hay conexión con la base de datos.');
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        throw new InvalidArgumentException('Método no permitido.');
    }

    $datos = json_decode(file_get_contents('php://input'), true);
    if (!is_array($datos)) {
        throw new InvalidArgumentException('Datos de identidad inválidos.');
    }

    $identidad = nuviGuardarIdentidadNegocio($conexion, $datos, (int) ($_SESSION['id_usuario'] ?? 0));
    nuviRegistrarAuditoria(
        $conexion,
        'identidad_negocio',
        'configuracion_negocio',
        1,
        'Identidad del negocio actualizada: ' . $identidad['nombre'],
        [
            'nombre' => $identidad['nombre'],
            'ubicacion' => $identidad['ubicacion'],
            'estilo_ticket' => $identidad['estilo_ticket'],
            'tiene_logo' => $identidad['logo_data_uri'] !== '',
            'icono_emoji' => $identidad['icono_emoji'],
        ]
    );

    echo json_encode(['success' => true, 'identidad' => $identidad], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $error) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $error->getMessage()], JSON_UNESCAPED_UNICODE);
}
