<?php
/**
 * Desglose de cobros de una venta.
 *
 * `ventas.total` siempre conserva el total de los productos. Esta tabla
 * registra cómo se cubrió ese total y permite reimprimir un ticket fiel: el
 * efectivo recibido, el cambio y las partes de un pago mixto no se pierden al
 * cerrar o recargar el POS.
 */

function nuviPagosVentaTablaExiste(mysqli $conexion): bool
{
    static $existePorConexion = [];
    $clave = spl_object_id($conexion);
    if (array_key_exists($clave, $existePorConexion)) {
        return $existePorConexion[$clave];
    }

    $resultado = mysqli_query($conexion, "SHOW TABLES LIKE 'pagos_venta'");
    $existePorConexion[$clave] = $resultado instanceof mysqli_result && mysqli_num_rows($resultado) > 0;
    return $existePorConexion[$clave];
}

/** @return array<string, bool> */
function nuviColumnasTabla(mysqli $conexion, string $tabla): array
{
    static $columnasPorTabla = [];
    $clave = spl_object_id($conexion) . ':' . $tabla;
    if (array_key_exists($clave, $columnasPorTabla)) {
        return $columnasPorTabla[$clave];
    }

    $tablaSegura = str_replace('`', '``', $tabla);
    $resultado = mysqli_query($conexion, "SHOW COLUMNS FROM `{$tablaSegura}`");
    $columnas = [];
    if ($resultado instanceof mysqli_result) {
        while ($fila = mysqli_fetch_assoc($resultado)) {
            if (!empty($fila['Field'])) {
                $columnas[(string) $fila['Field']] = true;
            }
        }
    }
    return $columnasPorTabla[$clave] = $columnas;
}

/**
 * Resume totales de ventas por método de pago en el rango [desdeSql, hastaSql)
 * usando un único LEFT JOIN preagregado sobre pagos_venta en lugar de
 * subconsultas correlacionadas por fila.
 *
 * @return array<string, mixed>
 */
function nuviConsultarMetodosVentasRango(
    mysqli $conexion,
    string $desdeSql,
    string $hastaSql,
    bool $agruparPorDiaOperativo = false
): array {
    $vacio = [
        'total_general' => 0.0,
        'efectivo' => 0.0,
        'tarjeta' => 0.0,
        'cobrado_terminal' => 0.0,
        'recargo_cliente_tarjeta' => 0.0,
        'transferencia' => 0.0,
        'fiado' => 0.0,
        'otro' => 0.0,
    ];

    $colsVentas = nuviColumnasTabla($conexion, 'ventas');
    $tieneMetodoPago = isset($colsVentas['metodo_pago']);
    $tieneMontoCobradoTarjeta = isset($colsVentas['monto_cobrado_tarjeta']);
    $tieneRecargoClienteTarjeta = isset($colsVentas['recargo_cliente_tarjeta']);
    $tienePagosVenta = $tieneMetodoPago && nuviPagosVentaTablaExiste($conexion);

    $exprCobradoFallback = $tieneMontoCobradoTarjeta ? 'COALESCE(v.monto_cobrado_tarjeta, v.total)' : 'v.total';
    $exprRecargoFallback = $tieneRecargoClienteTarjeta ? 'COALESCE(v.recargo_cliente_tarjeta, 0)' : '0';

    $joinPagos = '';
    if ($tienePagosVenta) {
        $colsPagos = nuviColumnasTabla($conexion, 'pagos_venta');
        $pvCobrado = isset($colsPagos['monto_cobrado_tarjeta'])
            ? "SUM(CASE WHEN pv.metodo = 'tarjeta' THEN COALESCE(pv.monto_cobrado_tarjeta, pv.monto) ELSE 0 END)"
            : "SUM(CASE WHEN pv.metodo = 'tarjeta' THEN pv.monto ELSE 0 END)";
        $pvRecargo = isset($colsPagos['recargo_cliente_tarjeta'])
            ? "SUM(CASE WHEN pv.metodo = 'tarjeta' THEN pv.recargo_cliente_tarjeta ELSE 0 END)"
            : '0';

        $joinPagos = "LEFT JOIN (
            SELECT
                pv.id_venta,
                SUM(CASE WHEN pv.metodo = 'efectivo' THEN pv.monto ELSE 0 END) AS efectivo,
                SUM(CASE WHEN pv.metodo = 'tarjeta' THEN pv.monto ELSE 0 END) AS tarjeta,
                {$pvCobrado} AS cobrado_terminal,
                {$pvRecargo} AS recargo_cliente_tarjeta,
                SUM(CASE WHEN pv.metodo = 'transferencia' THEN pv.monto ELSE 0 END) AS transferencia,
                SUM(CASE WHEN pv.metodo = 'fiado' THEN pv.monto ELSE 0 END) AS fiado,
                SUM(CASE WHEN pv.metodo = 'otro' THEN pv.monto ELSE 0 END) AS otro
            FROM pagos_venta pv
            INNER JOIN ventas v2 ON v2.id_venta = pv.id_venta
            WHERE v2.fecha_venta >= ? AND v2.fecha_venta < ?
            GROUP BY pv.id_venta
        ) pg ON pg.id_venta = v.id_venta";

        $exprEfectivo = "COALESCE(SUM(CASE WHEN pg.id_venta IS NOT NULL THEN pg.efectivo WHEN v.metodo_pago = 'efectivo' OR v.metodo_pago IS NULL OR v.metodo_pago = '' THEN v.total ELSE 0 END), 0)";
        $exprTarjeta = "COALESCE(SUM(CASE WHEN pg.id_venta IS NOT NULL THEN pg.tarjeta WHEN v.metodo_pago = 'tarjeta' THEN v.total ELSE 0 END), 0)";
        $exprCobradoTerminal = "COALESCE(SUM(CASE WHEN pg.id_venta IS NOT NULL THEN pg.cobrado_terminal WHEN v.metodo_pago = 'tarjeta' THEN {$exprCobradoFallback} ELSE 0 END), 0)";
        $exprRecargo = "COALESCE(SUM(CASE WHEN pg.id_venta IS NOT NULL THEN pg.recargo_cliente_tarjeta WHEN v.metodo_pago = 'tarjeta' THEN {$exprRecargoFallback} ELSE 0 END), 0)";
        $exprTransferencia = "COALESCE(SUM(CASE WHEN pg.id_venta IS NOT NULL THEN pg.transferencia WHEN v.metodo_pago = 'transferencia' THEN v.total ELSE 0 END), 0)";
        $exprFiado = "COALESCE(SUM(CASE WHEN pg.id_venta IS NOT NULL THEN pg.fiado WHEN v.metodo_pago = 'fiado' THEN v.total ELSE 0 END), 0)";
        $exprOtro = "COALESCE(SUM(CASE WHEN pg.id_venta IS NOT NULL THEN pg.otro WHEN v.metodo_pago = 'otro' THEN v.total ELSE 0 END), 0)";
    } elseif ($tieneMetodoPago) {
        $exprEfectivo = "COALESCE(SUM(CASE WHEN v.metodo_pago = 'efectivo' OR v.metodo_pago IS NULL OR v.metodo_pago = '' THEN v.total ELSE 0 END), 0)";
        $exprTarjeta = "COALESCE(SUM(CASE WHEN v.metodo_pago = 'tarjeta' THEN v.total ELSE 0 END), 0)";
        $exprCobradoTerminal = "COALESCE(SUM(CASE WHEN v.metodo_pago = 'tarjeta' THEN {$exprCobradoFallback} ELSE 0 END), 0)";
        $exprRecargo = "COALESCE(SUM(CASE WHEN v.metodo_pago = 'tarjeta' THEN {$exprRecargoFallback} ELSE 0 END), 0)";
        $exprTransferencia = "COALESCE(SUM(CASE WHEN v.metodo_pago = 'transferencia' THEN v.total ELSE 0 END), 0)";
        $exprFiado = "COALESCE(SUM(CASE WHEN v.metodo_pago = 'fiado' THEN v.total ELSE 0 END), 0)";
        $exprOtro = "COALESCE(SUM(CASE WHEN v.metodo_pago = 'otro' THEN v.total ELSE 0 END), 0)";
    } else {
        $exprEfectivo = 'COALESCE(SUM(v.total), 0)';
        $exprTarjeta = '0';
        $exprCobradoTerminal = '0';
        $exprRecargo = '0';
        $exprTransferencia = '0';
        $exprFiado = '0';
        $exprOtro = '0';
    }

    $selectFecha = $agruparPorDiaOperativo ? 'DATE(DATE_SUB(v.fecha_venta, INTERVAL 6 HOUR)) AS fecha_operativa,' : '';
    $groupBy = $agruparPorDiaOperativo ? 'GROUP BY DATE(DATE_SUB(v.fecha_venta, INTERVAL 6 HOUR))' : '';

    $sql = "SELECT
                {$selectFecha}
                COALESCE(SUM(v.total), 0) AS total_general,
                {$exprEfectivo} AS efectivo,
                {$exprTarjeta} AS tarjeta,
                {$exprCobradoTerminal} AS cobrado_terminal,
                {$exprRecargo} AS recargo_cliente_tarjeta,
                {$exprTransferencia} AS transferencia,
                {$exprFiado} AS fiado,
                {$exprOtro} AS otro
            FROM ventas v
            {$joinPagos}
            WHERE v.fecha_venta >= ? AND v.fecha_venta < ?
            {$groupBy}";

    $stmt = mysqli_prepare($conexion, $sql);
    if (!$stmt) {
        throw new RuntimeException('No se pudo preparar el resumen de métodos: ' . mysqli_error($conexion));
    }

    if ($tienePagosVenta) {
        mysqli_stmt_bind_param($stmt, 'ssss', $desdeSql, $hastaSql, $desdeSql, $hastaSql);
    } else {
        mysqli_stmt_bind_param($stmt, 'ss', $desdeSql, $hastaSql);
    }

    if (!mysqli_stmt_execute($stmt)) {
        $error = mysqli_stmt_error($stmt);
        mysqli_stmt_close($stmt);
        throw new RuntimeException('No se pudo consultar el resumen de métodos: ' . $error);
    }

    $resultado = mysqli_stmt_get_result($stmt);
    if (!$agruparPorDiaOperativo) {
        $fila = $resultado ? mysqli_fetch_assoc($resultado) : null;
        mysqli_stmt_close($stmt);
        if (!$fila) {
            return $vacio;
        }
        return [
            'total_general' => (float) ($fila['total_general'] ?? 0),
            'efectivo' => (float) ($fila['efectivo'] ?? 0),
            'tarjeta' => (float) ($fila['tarjeta'] ?? 0),
            'cobrado_terminal' => (float) ($fila['cobrado_terminal'] ?? 0),
            'recargo_cliente_tarjeta' => (float) ($fila['recargo_cliente_tarjeta'] ?? 0),
            'transferencia' => (float) ($fila['transferencia'] ?? 0),
            'fiado' => (float) ($fila['fiado'] ?? 0),
            'otro' => (float) ($fila['otro'] ?? 0),
        ];
    }

    $porFecha = [];
    while ($resultado && ($fila = mysqli_fetch_assoc($resultado))) {
        $fecha = (string) ($fila['fecha_operativa'] ?? '');
        if ($fecha === '') {
            continue;
        }
        $porFecha[$fecha] = [
            'total_general' => (float) ($fila['total_general'] ?? 0),
            'efectivo' => (float) ($fila['efectivo'] ?? 0),
            'tarjeta' => (float) ($fila['tarjeta'] ?? 0),
            'cobrado_terminal' => (float) ($fila['cobrado_terminal'] ?? 0),
            'recargo_cliente_tarjeta' => (float) ($fila['recargo_cliente_tarjeta'] ?? 0),
            'transferencia' => (float) ($fila['transferencia'] ?? 0),
            'fiado' => (float) ($fila['fiado'] ?? 0),
            'otro' => (float) ($fila['otro'] ?? 0),
        ];
    }
    mysqli_stmt_close($stmt);
    return $porFecha;
}

function nuviAsegurarTablaPagosVenta(mysqli $conexion): void
{
    if (nuviPagosVentaTablaExiste($conexion)) {
        return;
    }

    $sql = "CREATE TABLE IF NOT EXISTS pagos_venta (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        id_venta INT UNSIGNED NOT NULL,
        metodo VARCHAR(20) NOT NULL,
        monto DECIMAL(12,2) NOT NULL,
        monto_recibido DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        cambio DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        id_terminal_pago INT UNSIGNED NOT NULL DEFAULT 0,
        terminal_nombre VARCHAR(80) NOT NULL DEFAULT '',
        monto_cobrado_tarjeta DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        recargo_cliente_tarjeta DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_pagos_venta_id_venta (id_venta),
        KEY idx_pagos_venta_metodo (metodo)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    if (!mysqli_query($conexion, $sql)) {
        throw new RuntimeException('No se pudo preparar el desglose de pagos: ' . mysqli_error($conexion));
    }

}

/** @param array<int, array<string, mixed>> $pagos */
function nuviGuardarPagosVenta(mysqli $conexion, int $idVenta, array $pagos): void
{
    if ($idVenta <= 0 || !$pagos) {
        throw new InvalidArgumentException('El desglose de pago es inválido.');
    }

    $stmt = mysqli_prepare(
        $conexion,
        'INSERT INTO pagos_venta
            (id_venta, metodo, monto, monto_recibido, cambio, id_terminal_pago, terminal_nombre, monto_cobrado_tarjeta, recargo_cliente_tarjeta)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    if (!$stmt) {
        throw new RuntimeException('No se pudo preparar el desglose de pagos.');
    }

    foreach ($pagos as $pago) {
        $metodo = trim((string) ($pago['metodo'] ?? ''));
        $monto = round((float) ($pago['monto'] ?? 0), 2);
        $montoRecibido = round((float) ($pago['monto_recibido'] ?? 0), 2);
        $cambio = round((float) ($pago['cambio'] ?? 0), 2);
        $idTerminal = max(0, (int) ($pago['id_terminal_pago'] ?? 0));
        $terminalNombre = substr(trim((string) ($pago['terminal_nombre'] ?? '')), 0, 80);
        $montoCobrado = round((float) ($pago['monto_cobrado_tarjeta'] ?? 0), 2);
        $recargo = round((float) ($pago['recargo_cliente_tarjeta'] ?? 0), 2);
        if (!in_array($metodo, ['efectivo', 'tarjeta', 'transferencia', 'otro'], true) || $monto <= 0) {
            throw new InvalidArgumentException('El desglose de pago contiene un método o importe inválido.');
        }
        if ($montoRecibido < 0 || $cambio < 0 || $montoCobrado < 0 || $recargo < 0) {
            throw new InvalidArgumentException('El desglose de pago contiene importes inválidos.');
        }

        mysqli_stmt_bind_param(
            $stmt,
            'isdddisdd',
            $idVenta,
            $metodo,
            $monto,
            $montoRecibido,
            $cambio,
            $idTerminal,
            $terminalNombre,
            $montoCobrado,
            $recargo
        );
        if (!mysqli_stmt_execute($stmt)) {
            throw new RuntimeException('No se pudo guardar el desglose de pago.');
        }
    }
    mysqli_stmt_close($stmt);
}

/** @return array<int, array<string, mixed>> */
function nuviObtenerPagosVenta(mysqli $conexion, int $idVenta): array
{
    if ($idVenta <= 0 || !nuviPagosVentaTablaExiste($conexion)) {
        return [];
    }

    $stmt = mysqli_prepare(
        $conexion,
        'SELECT metodo, monto, monto_recibido, cambio, id_terminal_pago, terminal_nombre, monto_cobrado_tarjeta, recargo_cliente_tarjeta
         FROM pagos_venta WHERE id_venta = ? ORDER BY id ASC'
    );
    if (!$stmt) {
        return [];
    }
    mysqli_stmt_bind_param($stmt, 'i', $idVenta);
    if (!mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);
        return [];
    }
    $resultado = mysqli_stmt_get_result($stmt);
    $pagos = [];
    while ($resultado && ($fila = mysqli_fetch_assoc($resultado))) {
        $pagos[] = $fila;
    }
    mysqli_stmt_close($stmt);
    return $pagos;
}
