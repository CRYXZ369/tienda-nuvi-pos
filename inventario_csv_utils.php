<?php
/**
 * Utilidades para exportar e importar inventario de productos en formato CSV
 * compatible con Excel (UTF-8 con BOM, detección automática de "," o ";").
 */

require_once __DIR__ . '/pagos_venta_utils.php';

function nuviCsvColumnasEstandar(): array
{
    return [
        'codigo_barras',
        'nombre',
        'marca',
        'unidad_medida',
        'precio_compra',
        'precio_venta',
        'stock',
        'categoria',
        'activo',
    ];
}

function nuviCsvDetectarDelimitador(string $linea): string
{
    $lineaLimpia = preg_replace('/^\xEF\xBB\xBF/', '', $linea) ?? $linea;
    $comas = substr_count($lineaLimpia, ',');
    $puntoComas = substr_count($lineaLimpia, ';');
    return $puntoComas > $comas ? ';' : ',';
}

function nuviCsvNormalizarEncabezado(string $col): string
{
    $texto = preg_replace('/^\xEF\xBB\xBF/', '', $col) ?? $col;
    $texto = trim(function_exists('mb_strtolower') ? mb_strtolower($texto, 'UTF-8') : strtolower($texto));
    $texto = strtr($texto, [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
    ]);
    $texto = preg_replace('/[^a-z0-9]+/', '_', $texto) ?? '';
    $texto = trim($texto, '_');

    $alias = [
        'codigo' => 'codigo_barras',
        'codigo_barras' => 'codigo_barras',
        'codigo_de_barras' => 'codigo_barras',
        'barras' => 'codigo_barras',
        'barcode' => 'codigo_barras',
        'sku' => 'codigo_barras',
        'nombre' => 'nombre',
        'producto' => 'nombre',
        'descripcion' => 'nombre',
        'articulo' => 'nombre',
        'marca' => 'marca',
        'proveedor' => 'marca',
        'marca_proveedor' => 'marca',
        'unidad' => 'unidad_medida',
        'unidad_medida' => 'unidad_medida',
        'medida' => 'unidad_medida',
        'compra' => 'precio_compra',
        'precio_compra' => 'precio_compra',
        'costo' => 'precio_compra',
        'precio_de_compra' => 'precio_compra',
        'venta' => 'precio_venta',
        'precio_venta' => 'precio_venta',
        'precio' => 'precio_venta',
        'precio_de_venta' => 'precio_venta',
        'pvp' => 'precio_venta',
        'stock' => 'stock',
        'existencia' => 'stock',
        'existencias' => 'stock',
        'cantidad' => 'stock',
        'inventario' => 'stock',
        'categoria' => 'categoria',
        'depto' => 'categoria',
        'departamento' => 'categoria',
        'activo' => 'activo',
        'estado' => 'activo',
    ];

    return $alias[$texto] ?? $texto;
}

function nuviCsvEscaparCelda(string $valor): string
{
    $limpio = str_replace(["\r\n", "\r", "\n"], ' ', $valor);
    if ($limpio !== '' && preg_match('/^[=+\-@\t]/', $limpio)) {
        return "'" . $limpio;
    }
    return $limpio;
}

function nuviCsvGenerarPlantilla(): string
{
    $handle = fopen('php://temp', 'r+');
    fwrite($handle, "\xEF\xBB\xBF");
    fputcsv($handle, nuviCsvColumnasEstandar(), ',', '"', '\\');
    $ejemplos = [
        ['7501055300013', 'Refresco cola 600 ml', 'Refresquera Demo', 'pza', '13.50', '19.00', '24', 'Bebidas', '1'],
        ['7509990000123', 'Cinta aislante negra 18 m', 'Eléctrica Pro', 'pza', '14.00', '25.00', '15', 'Ferretería', '1'],
        ['GRANEL-AZUCAR', 'Azúcar estándar a granel', 'Ingenio Local', 'kg', '22.00', '28.50', '12.5', 'Abarrotes', '1'],
    ];
    foreach ($ejemplos as $fila) {
        fputcsv($handle, $fila, ',', '"', '\\');
    }
    rewind($handle);
    $contenido = stream_get_contents($handle);
    fclose($handle);
    return is_string($contenido) ? $contenido : '';
}

function nuviCsvCortarTexto(string $texto, int $limite): string
{
    $limpio = trim((string) preg_replace('/\s+/u', ' ', $texto));
    return function_exists('mb_substr')
        ? mb_substr($limpio, 0, $limite, 'UTF-8')
        : substr($limpio, 0, $limite);
}

function nuviCsvParsearNumero(string $crudo, string $delimitador, ?float $predeterminado = null): ?float
{
    $texto = trim($crudo);
    $texto = str_replace(['$', 'MXN', 'USD', ' '], '', $texto);
    if ($texto === '') {
        return $predeterminado;
    }
    if ($delimitador === ';') {
        $texto = str_replace('.', '', $texto);
        $texto = str_replace(',', '.', $texto);
    } else {
        if (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $texto)) {
            $texto = str_replace(',', '', $texto);
        } elseif (substr_count($texto, ',') === 1 && substr_count($texto, '.') === 0) {
            $texto = str_replace(',', '.', $texto);
        }
    }
    if (!is_numeric($texto)) {
        return null;
    }
    $valor = (float) $texto;
    return is_finite($valor) ? $valor : null;
}

function nuviCsvParsearActivo(string $crudo): int
{
    $norm = trim(function_exists('mb_strtolower') ? mb_strtolower($crudo, 'UTF-8') : strtolower($crudo));
    if ($norm === '') {
        return 1;
    }
    if (in_array($norm, ['0', 'no', 'false', 'inactivo', 'pausado', 'baja'], true)) {
        return 0;
    }
    return 1;
}

/**
 * Analiza el CSV completo sin tocar la base de datos.
 *
 * @param array<string, bool|int> $codigosExistentes Mapa [codigo_barras => true|id]
 */
function nuviCsvAnalizarContenido(string $contenidoCsv, array $codigosExistentes = []): array
{
    if ($contenidoCsv === '' || strlen($contenidoCsv) > 5 * 1024 * 1024) {
        throw new InvalidArgumentException('El archivo CSV debe medir entre 1 byte y 5 MB.');
    }

    $normalizado = preg_replace('/^\xEF\xBB\xBF/', '', $contenidoCsv) ?? $contenidoCsv;
    $normalizado = str_replace(["\r\n", "\r"], "\n", $normalizado);
    $lineasRaw = explode("\n", $normalizado);

    $primeraLinea = '';
    foreach ($lineasRaw as $linea) {
        if (trim($linea) !== '') {
            $primeraLinea = $linea;
            break;
        }
    }
    if ($primeraLinea === '') {
        throw new InvalidArgumentException('El archivo CSV está vacío.');
    }

    $delimitador = nuviCsvDetectarDelimitador($primeraLinea);
    $handle = fopen('php://temp', 'r+');
    fwrite($handle, $normalizado);
    rewind($handle);

    $encabezados = null;
    $mapaIndices = [];
    $numeroFila = 0;
    $totalFilasDatos = 0;
    $codigosVistosEnArchivo = [];
    $filasValidas = [];
    $errores = [];
    $paraCrear = 0;
    $paraActualizar = 0;

    while (($celdas = fgetcsv($handle, 0, $delimitador, '"', '\\')) !== false) {
        $numeroFila++;
        $vacia = true;
        foreach ($celdas as $celda) {
            if (trim((string) $celda) !== '') {
                $vacia = false;
                break;
            }
        }
        if ($vacia) {
            continue;
        }

        if ($encabezados === null) {
            $encabezados = array_map(static fn($c) => nuviCsvNormalizarEncabezado((string) $c), $celdas);
            foreach ($encabezados as $idx => $campo) {
                if ($campo !== '' && !isset($mapaIndices[$campo])) {
                    $mapaIndices[$campo] = $idx;
                }
            }
            if (!isset($mapaIndices['nombre']) || !isset($mapaIndices['precio_venta'])) {
                fclose($handle);
                throw new InvalidArgumentException('El CSV debe incluir al menos las columnas "nombre" y "precio_venta".');
            }
            continue;
        }

        $totalFilasDatos++;
        if ($totalFilasDatos > 10000) {
            fclose($handle);
            throw new InvalidArgumentException('El archivo supera el límite de 10,000 productos por importación.');
        }

        $leerCampo = static function (string $campo, string $pred = '') use ($celdas, $mapaIndices): string {
            if (!isset($mapaIndices[$campo])) {
                return $pred;
            }
            $idx = $mapaIndices[$campo];
            return trim((string) ($celdas[$idx] ?? $pred));
        };

        $nombre = nuviCsvCortarTexto($leerCampo('nombre'), 100);
        if ($nombre === '') {
            $errores[] = ['fila' => $numeroFila, 'motivo' => 'Falta el nombre del producto.'];
            continue;
        }

        $precioVenta = nuviCsvParsearNumero($leerCampo('precio_venta'), $delimitador, null);
        if ($precioVenta === null || $precioVenta < 0) {
            $errores[] = ['fila' => $numeroFila, 'motivo' => "Precio de venta inválido para «{$nombre}»."];
            continue;
        }

        $precioCompra = nuviCsvParsearNumero($leerCampo('precio_compra', '0'), $delimitador, 0.0);
        if ($precioCompra === null || $precioCompra < 0) {
            $errores[] = ['fila' => $numeroFila, 'motivo' => "Precio de compra inválido para «{$nombre}»."];
            continue;
        }

        $stock = nuviCsvParsearNumero($leerCampo('stock', '0'), $delimitador, 0.0);
        if ($stock === null) {
            $errores[] = ['fila' => $numeroFila, 'motivo' => "Stock inválido para «{$nombre}»."];
            continue;
        }

        $marca = nuviCsvCortarTexto($leerCampo('marca'), 100);
        $categoria = nuviCsvCortarTexto($leerCampo('categoria'), 50);
        $unidad = nuviCsvCortarTexto($leerCampo('unidad_medida', 'pza'), 10);
        if ($unidad === '') {
            $unidad = 'pza';
        }
        $activo = nuviCsvParsearActivo($leerCampo('activo', '1'));

        $codigo = nuviCsvCortarTexto($leerCampo('codigo_barras'), 80);
        if ($codigo === '') {
            $codigo = 'CSV-' . strtoupper(substr(hash('sha256', $numeroFila . '|' . $nombre . '|' . $marca), 0, 10));
        }

        $claveCodigo = function_exists('mb_strtolower') ? mb_strtolower($codigo, 'UTF-8') : strtolower($codigo);
        if (isset($codigosVistosEnArchivo[$claveCodigo])) {
            $errores[] = ['fila' => $numeroFila, 'motivo' => "Código repetido dentro del CSV: «{$codigo}»."];
            continue;
        }
        $codigosVistosEnArchivo[$claveCodigo] = true;

        $existeEnBd = isset($codigosExistentes[$codigo]) || isset($codigosExistentes[$claveCodigo]);
        $accion = $existeEnBd ? 'actualizar' : 'crear';
        if ($existeEnBd) {
            $paraActualizar++;
        } else {
            $paraCrear++;
        }

        $filasValidas[] = [
            'fila' => $numeroFila,
            'accion' => $accion,
            'codigo_barras' => $codigo,
            'nombre' => $nombre,
            'marca' => $marca,
            'unidad_medida' => $unidad,
            'precio_compra' => round($precioCompra, 2),
            'precio_venta' => round($precioVenta, 2),
            'stock' => round($stock, 3),
            'categoria' => $categoria,
            'activo' => $activo,
        ];
    }
    fclose($handle);

    if ($encabezados === null) {
        throw new InvalidArgumentException('No se encontraron encabezados válidos en el CSV.');
    }

    return [
        'delimitador' => $delimitador,
        'total_filas' => $totalFilasDatos,
        'validas_total' => count($filasValidas),
        'para_crear' => $paraCrear,
        'para_actualizar' => $paraActualizar,
        'errores_total' => count($errores),
        'errores' => array_slice($errores, 0, 30),
        'muestra' => array_slice($filasValidas, 0, 25),
        'filas_validas' => $filasValidas,
    ];
}

function nuviCsvObtenerCodigosExistentes(mysqli $conexion): array
{
    $mapa = [];
    $res = mysqli_query($conexion, 'SELECT id, codigo_barras FROM productos');
    if ($res instanceof mysqli_result) {
        while ($fila = mysqli_fetch_assoc($res)) {
            $codigo = trim((string) ($fila['codigo_barras'] ?? ''));
            if ($codigo !== '') {
                $mapa[$codigo] = (int) $fila['id'];
                $clave = function_exists('mb_strtolower') ? mb_strtolower($codigo, 'UTF-8') : strtolower($codigo);
                $mapa[$clave] = (int) $fila['id'];
            }
        }
    }
    return $mapa;
}

function nuviCsvAplicarImportacion(mysqli $conexion, array $filasValidas, string $modo = 'crear_y_actualizar'): array
{
    if (!in_array($modo, ['crear_y_actualizar', 'solo_nuevos'], true)) {
        throw new InvalidArgumentException('Modo de importación inválido.');
    }
    if ($filasValidas === []) {
        return ['creados' => 0, 'actualizados' => 0, 'omitidos' => 0];
    }

    $cols = nuviColumnasTabla($conexion, 'productos');
    $tieneActivo = isset($cols['activo']);
    $creados = 0;
    $actualizados = 0;
    $omitidos = 0;

    mysqli_begin_transaction($conexion);
    try {
        $sqlInsert = $tieneActivo
            ? 'INSERT INTO productos (codigo_barras, nombre, marca, unidad_medida, precio_compra, precio_venta, stock, categoria, activo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            : 'INSERT INTO productos (codigo_barras, nombre, marca, unidad_medida, precio_compra, precio_venta, stock, categoria) VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
        $stmtInsert = mysqli_prepare($conexion, $sqlInsert);
        if (!$stmtInsert) {
            throw new RuntimeException('No se pudo preparar inserción CSV: ' . mysqli_error($conexion));
        }

        $sqlUpdate = $tieneActivo
            ? 'UPDATE productos SET nombre = ?, marca = ?, unidad_medida = ?, precio_compra = ?, precio_venta = ?, stock = ?, categoria = ?, activo = ? WHERE codigo_barras = ?'
            : 'UPDATE productos SET nombre = ?, marca = ?, unidad_medida = ?, precio_compra = ?, precio_venta = ?, stock = ?, categoria = ? WHERE codigo_barras = ?';
        $stmtUpdate = mysqli_prepare($conexion, $sqlUpdate);
        if (!$stmtUpdate) {
            mysqli_stmt_close($stmtInsert);
            throw new RuntimeException('No se pudo preparar actualización CSV: ' . mysqli_error($conexion));
        }

        foreach ($filasValidas as $fila) {
            $codigo = (string) $fila['codigo_barras'];
            $nombre = (string) $fila['nombre'];
            $marca = (string) $fila['marca'];
            $unidad = (string) $fila['unidad_medida'];
            $compra = (float) $fila['precio_compra'];
            $venta = (float) $fila['precio_venta'];
            $stock = (float) $fila['stock'];
            $categoria = (string) $fila['categoria'];
            $activo = (int) $fila['activo'];
            $esActualizacion = ($fila['accion'] ?? 'crear') === 'actualizar';

            if ($esActualizacion) {
                if ($modo === 'solo_nuevos') {
                    $omitidos++;
                    continue;
                }
                if ($tieneActivo) {
                    mysqli_stmt_bind_param($stmtUpdate, 'sssdddsis', $nombre, $marca, $unidad, $compra, $venta, $stock, $categoria, $activo, $codigo);
                } else {
                    mysqli_stmt_bind_param($stmtUpdate, 'sssdddss', $nombre, $marca, $unidad, $compra, $venta, $stock, $categoria, $codigo);
                }
                if (!mysqli_stmt_execute($stmtUpdate)) {
                    throw new RuntimeException('Error actualizando «' . $nombre . '»: ' . mysqli_stmt_error($stmtUpdate));
                }
                $actualizados++;
                continue;
            }

            if ($tieneActivo) {
                mysqli_stmt_bind_param($stmtInsert, 'ssssdddsi', $codigo, $nombre, $marca, $unidad, $compra, $venta, $stock, $categoria, $activo);
            } else {
                mysqli_stmt_bind_param($stmtInsert, 'ssssddds', $codigo, $nombre, $marca, $unidad, $compra, $venta, $stock, $categoria);
            }
            if (!mysqli_stmt_execute($stmtInsert)) {
                throw new RuntimeException('Error insertando «' . $nombre . '»: ' . mysqli_stmt_error($stmtInsert));
            }
            $creados++;
        }

        mysqli_stmt_close($stmtInsert);
        mysqli_stmt_close($stmtUpdate);
        mysqli_commit($conexion);
    } catch (Throwable $error) {
        mysqli_rollback($conexion);
        throw $error;
    }

    return ['creados' => $creados, 'actualizados' => $actualizados, 'omitidos' => $omitidos];
}
