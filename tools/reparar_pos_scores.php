<?php
/**
 * Herramienta CLI para inspeccionar y reparar el esquema de `pos_scores` en el servidor.
 * Uso: php tools/reparar_pos_scores.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Solo disponible por línea de comandos.\n");
}

require_once __DIR__ . '/../conexion.php';
require_once __DIR__ . '/../pos_scores_utils.php';

if (!isset($conexion) || !($conexion instanceof mysqli)) {
    fwrite(STDERR, "No se pudo conectar a MySQL.\n");
    exit(1);
}

$imprimirColumnas = static function (mysqli $db, string $etiqueta): void {
    echo "=== pos_scores ({$etiqueta}) ===\n";
    $res = mysqli_query($db, "SHOW TABLES LIKE 'pos_scores'");
    if (!$res || mysqli_num_rows($res) === 0) {
        echo "(tabla inexistente)\n";
        return;
    }
    $cols = mysqli_query($db, 'DESCRIBE pos_scores');
    while ($cols && ($fila = mysqli_fetch_assoc($cols))) {
        echo sprintf("  - %s (%s)\n", $fila['Field'], $fila['Type']);
    }
};

$imprimirColumnas($conexion, 'antes');
$cambios = nuviRepararTablaPosScores($conexion);
foreach ($cambios as $linea) {
    echo $linea . "\n";
}
$imprimirColumnas($conexion, 'después');
