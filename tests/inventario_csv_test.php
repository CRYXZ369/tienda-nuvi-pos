<?php
declare(strict_types=1);

require_once __DIR__ . '/../inventario_csv_utils.php';

function assertCsv(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        fwrite(STDERR, $mensaje . "\n");
        exit(1);
    }
}

// 1. Detección de delimitador y normalización de encabezados
assertCsv(nuviCsvDetectarDelimitador("codigo,nombre,precio_venta\n") === ',', 'Debe detectar coma.');
assertCsv(nuviCsvDetectarDelimitador("\xEF\xBB\xBFCódigo;Producto;Precio de Venta;Existencias\n") === ';', 'Debe detectar punto y coma.');
assertCsv(nuviCsvNormalizarEncabezado("\xEF\xBB\xBF Código de Barras ") === 'codigo_barras', 'Debe normalizar codigo_barras.');
assertCsv(nuviCsvNormalizarEncabezado('Precio de Venta') === 'precio_venta', 'Debe normalizar precio_venta.');
assertCsv(nuviCsvNormalizarEncabezado('Existencias') === 'stock', 'Debe normalizar stock.');

// 2. Escape seguro contra fórmulas CSV
assertCsv(nuviCsvEscaparCelda('=SUM(A1:A5)') === "'=SUM(A1:A5)", 'Debe neutralizar fórmulas iniciadas con =.');
assertCsv(nuviCsvEscaparCelda('+123') === "'+123", 'Debe neutralizar fórmulas iniciadas con +.');
assertCsv(nuviCsvEscaparCelda("Hola\nMundo") === 'Hola Mundo', 'Debe eliminar saltos de línea internos.');

// 3. Plantilla válida y analizable
$plantilla = nuviCsvGenerarPlantilla();
$analisisPlantilla = nuviCsvAnalizarContenido($plantilla, ['7501055300013' => 10]);
assertCsv($analisisPlantilla['total_filas'] === 3, 'La plantilla debe tener 3 filas de ejemplo.');
assertCsv($analisisPlantilla['para_actualizar'] === 1 && $analisisPlantilla['para_crear'] === 2, 'Debe clasificar 1 existente y 2 nuevos.');
assertCsv($analisisPlantilla['errores_total'] === 0, 'La plantilla no debe tener errores.');

// 4. CSV estilo Excel español (punto y coma, precios con coma decimal, símbolos $ y errores)
$csvEspanol = "\xEF\xBB\xBFCódigo;Producto;Marca;Unidad;Costo;Precio;Stock;Categoría;Activo\r\n"
    . "7500001;\"Tornillo 1/4\";\"FerrePro\";pza;\"$2,50\";\"$4,50\";100;Ferretería;1\r\n"
    . ";Producto Sin Código;;kg;10,00;18,50;3,25;Granel;si\r\n"
    . "7500001;Duplicado Mismo Archivo;;pza;1;2;1;Test;1\r\n"
    . "7500009;;MarcaX;pza;1;2;1;Test;1\r\n"
    . "7500010;Precio Malo;;pza;1;abc;1;Test;no\r\n";

$res = nuviCsvAnalizarContenido($csvEspanol, ['7500001' => 1]);
assertCsv($res['delimitador'] === ';', 'Debe detectar delimitador ;');
assertCsv($res['validas_total'] === 2, 'Debe aceptar 2 filas válidas.');
assertCsv($res['errores_total'] === 3, 'Debe reportar 3 filas inválidas (duplicado, sin nombre, precio inválido).');
assertCsv($res['para_actualizar'] === 1 && $res['para_crear'] === 1, 'Debe marcar 1 actualización y 1 alta.');
assertCsv($res['filas_validas'][0]['precio_venta'] === 4.5, 'Debe convertir $4,50 a 4.5.');
assertCsv(str_starts_with($res['filas_validas'][1]['codigo_barras'], 'CSV-'), 'Debe autogenerar código CSV- cuando viene vacío.');
assertCsv($res['filas_validas'][1]['stock'] === 3.25, 'Debe aceptar decimales en stock.');

// 5. Protección CSRF en endpoints CSV
$importSrc = file_get_contents(__DIR__ . '/../importar_inventario_csv.php');
assertCsv($importSrc !== false && str_contains($importSrc, 'nuviRequerirCsrf()'), 'importar_inventario_csv.php debe exigir CSRF.');
$exportSrc = file_get_contents(__DIR__ . '/../exportar_inventario_csv.php');
assertCsv($exportSrc !== false && str_contains($exportSrc, 'tienePermiso'), 'exportar_inventario_csv.php debe exigir permisos.');

echo "OK: utilidades de importación/exportación CSV verificadas.\n";
