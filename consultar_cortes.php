<?php
include("auth.php");
tienePermiso(['admin']);
require_once("csrf_utils.php");
nuviTokenCsrf();
session_write_close();

include("conexion.php");
require_once("app_header.php");
require_once("comisiones_terminal.php");
require_once("pagos_venta_utils.php");
require_once("fecha_corte_utils.php");

function nuviFechaOperativaCorte(?string $fechaCierre, ?string $fechaCorte = null): string
{
    try {
        $fechaOperativaGuardada = trim((string) $fechaCorte);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaOperativaGuardada)) {
            $fecha = DateTime::createFromFormat('!Y-m-d', $fechaOperativaGuardada);
            if ($fecha && $fecha->format('Y-m-d') === $fechaOperativaGuardada) {
                return $fechaOperativaGuardada;
            }
        }

        $textoCierre = trim((string) $fechaCierre);
        if ($textoCierre === '') {
            return date('Y-m-d');
        }
        $fecha = new DateTime($textoCierre);
        if ((int) $fecha->format('H') < 6) {
            $fecha->modify('-1 day');
        }
        return $fecha->format('Y-m-d');
    } catch (Throwable $error) {
        $ts = $fechaCierre ? strtotime($fechaCierre) : false;
        return $ts !== false ? date('Y-m-d', $ts) : date('Y-m-d');
    }
}

function nuviFormatearFechaCorte(?string $fechaRaw, string $formato = 'd/m/Y H:i'): string
{
    $texto = trim((string) $fechaRaw);
    if ($texto === '') {
        return 'Sin fecha';
    }
    $ts = strtotime($texto);
    return $ts !== false ? date($formato, $ts) : 'Sin fecha';
}

$errorCargaDatos = false;
$corteDestacado = null;
$cortesListado = [];
$metodosPorFecha = [];
$stats = [
    'total_cortes' => 0,
    'ventas_acumuladas' => 0,
    'efectivo_contado' => 0,
    'diferencia_promedio' => 0,
    'cortes_con_faltante' => 0,
];
$trendLabels = [];
$trendVentas = [];
$trendContado = [];
$trendDif = [];
$metodosStats = [
    'efectivo' => 0.0,
    'tarjeta' => 0.0,
    'cobrado_terminal' => 0.0,
    'recargo_cliente_tarjeta' => 0.0,
    'transferencia' => 0.0,
    'fiado' => 0.0,
    'otro' => 0.0,
];
$inventario = [
    'productos_activos' => 0,
    'valor_costo' => 0,
    'valor_venta' => 0,
];
$terminalesResumen = [];
$mensual = [
    'total_cortes' => 0,
    'ventas_acumuladas' => 0,
    'ticket_promedio' => 0,
    'cortes_con_faltante' => 0,
    'cortes_sin_faltante' => 0,
];
$ventasMesLabels = [];
$ventasMesTotales = [];
$metodosMes = $metodosStats;
$topCategoriasLabels = [];
$topCategoriasTotales = [];

$busquedaHistorial = trim((string) ($_GET['q'] ?? ''));
$paginaActual = max(1, (int) ($_GET['pagina'] ?? 1));
$porPagina = 25;
$totalRegistrosHistorial = 0;
$totalPaginasHistorial = 1;

if (!isset($conexion) || !($conexion instanceof mysqli)) {
    $errorCargaDatos = true;
} else {
    try {
        $colsVentas = nuviColumnasTabla($conexion, 'ventas');
        $colsProductos = nuviColumnasTabla($conexion, 'productos');
        $tieneMetodoPago = isset($colsVentas['metodo_pago']);
        $tieneMontoCobradoTarjeta = isset($colsVentas['monto_cobrado_tarjeta']);
        $tieneRecargoClienteTarjeta = isset($colsVentas['recargo_cliente_tarjeta']);
        $tieneTerminalNombre = isset($colsVentas['terminal_nombre']);

        $horaBase = nuviHoraBaseDatos($conexion);
        $fechaBase = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $horaBase) ?: new DateTimeImmutable();
        $ahoraSql = $fechaBase->modify('+1 second')->format('Y-m-d H:i:s');
        $hace14DiasSql = $fechaBase->modify('-14 days')->format('Y-m-d H:i:s');
        $hace30DiasSql = $fechaBase->modify('-30 days')->format('Y-m-d H:i:s');
        $mesActual = $fechaBase->format('Y-m-01 00:00:00');
        $siguienteMes = $fechaBase->modify('first day of next month')->format('Y-m-01 00:00:00');

        // Si se llega desde Guardar corte, se prioriza el ID recibido para que el
        // encargado pueda verificar exactamente ese corte. Al entrar normalmente,
        // se muestra el último corte real registrado.
        $idCorteSolicitado = filter_input(INPUT_GET, 'corte', FILTER_VALIDATE_INT);
        $idCorteSolicitado = $idCorteSolicitado && $idCorteSolicitado > 0 ? (int) $idCorteSolicitado : 0;

        if ($idCorteSolicitado > 0) {
            $stmtSolicitado = mysqli_prepare(
                $conexion,
                "SELECT c.*, COALESCE(NULLIF(u.nombre, ''), 'Usuario no disponible') AS cajero
                 FROM cortes_caja c
                 LEFT JOIN usuarios u ON c.id_usuario = u.id
                 WHERE c.id = ?
                 LIMIT 1"
            );
            if ($stmtSolicitado) {
                mysqli_stmt_bind_param($stmtSolicitado, 'i', $idCorteSolicitado);
                mysqli_stmt_execute($stmtSolicitado);
                $resSolicitado = mysqli_stmt_get_result($stmtSolicitado);
                $corteDestacado = $resSolicitado ? mysqli_fetch_assoc($resSolicitado) : null;
                mysqli_stmt_close($stmtSolicitado);
            }
        }

        if (!$corteDestacado) {
            $resUltimoCorte = mysqli_query(
                $conexion,
                "SELECT c.*, COALESCE(NULLIF(u.nombre, ''), 'Usuario no disponible') AS cajero
                 FROM cortes_caja c
                 LEFT JOIN usuarios u ON c.id_usuario = u.id
                 ORDER BY c.fecha_cierre DESC, c.id DESC
                 LIMIT 1"
            );
            $corteDestacado = $resUltimoCorte ? mysqli_fetch_assoc($resUltimoCorte) : null;
        }

        $idCorteDestacado = (int) ($corteDestacado['id'] ?? 0);
        $condicionesHistorial = [];
        $tiposHistorial = '';
        $paramsHistorial = [];
        if ($idCorteDestacado > 0) {
            $condicionesHistorial[] = 'c.id <> ?';
            $tiposHistorial .= 'i';
            $paramsHistorial[] = $idCorteDestacado;
        }
        if ($busquedaHistorial !== '') {
            $condicionesHistorial[] = "(COALESCE(u.nombre, '') LIKE ? OR COALESCE(c.observaciones, '') LIKE ? OR CAST(c.fecha_cierre AS CHAR) LIKE ?)";
            $likeBusqueda = '%' . $busquedaHistorial . '%';
            $tiposHistorial .= 'sss';
            $paramsHistorial[] = $likeBusqueda;
            $paramsHistorial[] = $likeBusqueda;
            $paramsHistorial[] = $likeBusqueda;
        }
        $whereHistorial = $condicionesHistorial ? ('WHERE ' . implode(' AND ', $condicionesHistorial)) : '';

        $sqlConteo = "SELECT COUNT(*) AS total
                      FROM cortes_caja c
                      LEFT JOIN usuarios u ON c.id_usuario = u.id
                      {$whereHistorial}";
        $stmtConteo = mysqli_prepare($conexion, $sqlConteo);
        if ($stmtConteo) {
            if ($tiposHistorial !== '') {
                mysqli_stmt_bind_param($stmtConteo, $tiposHistorial, ...$paramsHistorial);
            }
            mysqli_stmt_execute($stmtConteo);
            $resConteo = mysqli_stmt_get_result($stmtConteo);
            $filaConteo = $resConteo ? mysqli_fetch_assoc($resConteo) : null;
            $totalRegistrosHistorial = (int) ($filaConteo['total'] ?? 0);
            mysqli_stmt_close($stmtConteo);
        }

        $totalPaginasHistorial = max(1, (int) ceil($totalRegistrosHistorial / $porPagina));
        if ($paginaActual > $totalPaginasHistorial) {
            $paginaActual = $totalPaginasHistorial;
        }
        $offsetHistorial = ($paginaActual - 1) * $porPagina;

        $sqlListado = "SELECT c.*, COALESCE(NULLIF(u.nombre, ''), 'Usuario no disponible') AS cajero
                       FROM cortes_caja c
                       LEFT JOIN usuarios u ON c.id_usuario = u.id
                       {$whereHistorial}
                       ORDER BY c.fecha_cierre DESC, c.id DESC
                       LIMIT ? OFFSET ?";
        $stmtListado = mysqli_prepare($conexion, $sqlListado);
        if ($stmtListado) {
            $tiposListado = $tiposHistorial . 'ii';
            $paramsListado = array_merge($paramsHistorial, [$porPagina, $offsetHistorial]);
            mysqli_stmt_bind_param($stmtListado, $tiposListado, ...$paramsListado);
            mysqli_stmt_execute($stmtListado);
            $resListado = mysqli_stmt_get_result($stmtListado);
            while ($resListado && ($fila = mysqli_fetch_assoc($resListado))) {
                $cortesListado[] = $fila;
            }
            mysqli_stmt_close($stmtListado);
        }

        // Sólo consultamos el desglose de ventas para los días operativos visibles
        // en esta página (más el corte destacado), evitando escanear toda la tabla
        // histórica de ventas en cada carga.
        $fechasVisibles = [];
        if ($corteDestacado) {
            $fechasVisibles[] = nuviFechaOperativaCorte(
                $corteDestacado['fecha_cierre'] ?? null,
                $corteDestacado['fecha_corte'] ?? null
            );
        }
        foreach ($cortesListado as $filaCorte) {
            $fechasVisibles[] = nuviFechaOperativaCorte(
                $filaCorte['fecha_cierre'] ?? null,
                $filaCorte['fecha_corte'] ?? null
            );
        }
        if ($fechasVisibles) {
            $minFechaOp = min($fechasVisibles);
            $maxFechaOp = max($fechasVisibles);
            $maxFechaMasUno = (new DateTimeImmutable($maxFechaOp))->modify('+1 day')->format('Y-m-d');
            $metodosPorFecha = nuviConsultarMetodosVentasRango(
                $conexion,
                $minFechaOp . ' 06:00:00',
                $maxFechaMasUno . ' 06:00:00',
                true
            );
        }

        // Estadísticas de los últimos 30 días y mes actual en una sola pasada sobre cortes_caja.
        $stmtCortesStats = mysqli_prepare(
            $conexion,
            "SELECT
                SUM(CASE WHEN fecha_cierre >= ? THEN 1 ELSE 0 END) AS total_cortes_30,
                COALESCE(SUM(CASE WHEN fecha_cierre >= ? THEN ventas_totales ELSE 0 END), 0) AS ventas_acumuladas_30,
                COALESCE(SUM(CASE WHEN fecha_cierre >= ? THEN monto_real_contado ELSE 0 END), 0) AS efectivo_contado_30,
                COALESCE(AVG(CASE WHEN fecha_cierre >= ? THEN diferencia ELSE NULL END), 0) AS diferencia_promedio_30,
                COALESCE(SUM(CASE WHEN fecha_cierre >= ? AND diferencia < 0 THEN 1 ELSE 0 END), 0) AS cortes_con_faltante_30,
                SUM(CASE WHEN fecha_cierre >= ? AND fecha_cierre < ? THEN 1 ELSE 0 END) AS total_cortes_mes,
                COALESCE(SUM(CASE WHEN fecha_cierre >= ? AND fecha_cierre < ? THEN ventas_totales ELSE 0 END), 0) AS ventas_acumuladas_mes,
                COALESCE(AVG(CASE WHEN fecha_cierre >= ? AND fecha_cierre < ? THEN ventas_totales ELSE NULL END), 0) AS ticket_promedio_mes,
                COALESCE(SUM(CASE WHEN fecha_cierre >= ? AND fecha_cierre < ? AND diferencia < 0 THEN 1 ELSE 0 END), 0) AS cortes_con_faltante_mes,
                COALESCE(SUM(CASE WHEN fecha_cierre >= ? AND fecha_cierre < ? AND diferencia >= 0 THEN 1 ELSE 0 END), 0) AS cortes_sin_faltante_mes
             FROM cortes_caja
             WHERE fecha_cierre >= ?"
        );
        if ($stmtCortesStats) {
            $fechaMinCortes = min($hace30DiasSql, $mesActual);
            mysqli_stmt_bind_param(
                $stmtCortesStats,
                'ssssssssssssssss',
                $hace30DiasSql, $hace30DiasSql, $hace30DiasSql, $hace30DiasSql, $hace30DiasSql,
                $mesActual, $siguienteMes,
                $mesActual, $siguienteMes,
                $mesActual, $siguienteMes,
                $mesActual, $siguienteMes,
                $mesActual, $siguienteMes,
                $fechaMinCortes
            );
            mysqli_stmt_execute($stmtCortesStats);
            $resCortesStats = mysqli_stmt_get_result($stmtCortesStats);
            $filaStats = $resCortesStats ? mysqli_fetch_assoc($resCortesStats) : null;
            mysqli_stmt_close($stmtCortesStats);
            if ($filaStats) {
                $stats = [
                    'total_cortes' => (int) ($filaStats['total_cortes_30'] ?? 0),
                    'ventas_acumuladas' => (float) ($filaStats['ventas_acumuladas_30'] ?? 0),
                    'efectivo_contado' => (float) ($filaStats['efectivo_contado_30'] ?? 0),
                    'diferencia_promedio' => (float) ($filaStats['diferencia_promedio_30'] ?? 0),
                    'cortes_con_faltante' => (int) ($filaStats['cortes_con_faltante_30'] ?? 0),
                ];
                $mensual = [
                    'total_cortes' => (int) ($filaStats['total_cortes_mes'] ?? 0),
                    'ventas_acumuladas' => (float) ($filaStats['ventas_acumuladas_mes'] ?? 0),
                    'ticket_promedio' => (float) ($filaStats['ticket_promedio_mes'] ?? 0),
                    'cortes_con_faltante' => (int) ($filaStats['cortes_con_faltante_mes'] ?? 0),
                    'cortes_sin_faltante' => (int) ($filaStats['cortes_sin_faltante_mes'] ?? 0),
                ];
            }
        }

        $stmtTrend = mysqli_prepare(
            $conexion,
            "SELECT
                DATE(fecha_cierre) AS fecha,
                COALESCE(SUM(ventas_totales), 0) AS ventas,
                COALESCE(SUM(monto_real_contado), 0) AS contado,
                COALESCE(SUM(diferencia), 0) AS diferencia
             FROM cortes_caja
             WHERE fecha_cierre >= ?
             GROUP BY DATE(fecha_cierre)
             ORDER BY DATE(fecha_cierre) ASC"
        );
        if ($stmtTrend) {
            mysqli_stmt_bind_param($stmtTrend, 's', $hace14DiasSql);
            mysqli_stmt_execute($stmtTrend);
            $trendRes = mysqli_stmt_get_result($stmtTrend);
            while ($trendRes && ($row = mysqli_fetch_assoc($trendRes))) {
                $trendLabels[] = date('d/m', strtotime($row['fecha']));
                $trendVentas[] = (float) ($row['ventas'] ?? 0);
                $trendContado[] = (float) ($row['contado'] ?? 0);
                $trendDif[] = (float) ($row['diferencia'] ?? 0);
            }
            mysqli_stmt_close($stmtTrend);
        }

        $metodosStats = nuviConsultarMetodosVentasRango($conexion, $hace14DiasSql, $ahoraSql, false);
        $metodosMes = nuviConsultarMetodosVentasRango($conexion, $mesActual, $siguienteMes, false);

        // Valor de la mercancía disponible. Se calcula aparte de ventas y cortes para
        // que sea una referencia patrimonial, no dinero contado en caja.
        $filtroInventarioActivo = isset($colsProductos['activo']) ? '(activo IS NULL OR activo = 1)' : '1 = 1';
        $inventarioRes = mysqli_query(
            $conexion,
            "SELECT
                COUNT(*) AS productos_activos,
                COALESCE(SUM(GREATEST(COALESCE(stock, 0), 0) * COALESCE(precio_compra, 0)), 0) AS valor_costo,
                COALESCE(SUM(GREATEST(COALESCE(stock, 0), 0) * COALESCE(precio_venta, 0)), 0) AS valor_venta
             FROM productos
             WHERE {$filtroInventarioActivo}"
        );
        if ($inventarioRes && ($filaInv = mysqli_fetch_assoc($inventarioRes))) {
            $inventario = $filaInv;
        }

        if ($tieneMetodoPago && $tieneTerminalNombre) {
            $exprCobroTerminal = $tieneMontoCobradoTarjeta ? 'COALESCE(monto_cobrado_tarjeta, total)' : 'total';
            $exprRecargoTerminal = $tieneRecargoClienteTarjeta ? 'COALESCE(recargo_cliente_tarjeta, 0)' : '0';
            $filtroTarjeta = $tieneMontoCobradoTarjeta
                ? "(metodo_pago = 'tarjeta' OR (metodo_pago = 'mixto' AND monto_cobrado_tarjeta > 0))"
                : "metodo_pago = 'tarjeta'";
            $stmtTerminales = mysqli_prepare(
                $conexion,
                "SELECT
                    COALESCE(NULLIF(terminal_nombre, ''), 'Sin asignar') AS terminal,
                    COUNT(*) AS operaciones,
                    COALESCE(SUM({$exprCobroTerminal}), 0) AS cobrado,
                    COALESCE(SUM({$exprRecargoTerminal}), 0) AS recargo
                 FROM ventas
                 WHERE {$filtroTarjeta}
                   AND fecha_venta >= ?
                 GROUP BY COALESCE(NULLIF(terminal_nombre, ''), 'Sin asignar')
                 ORDER BY cobrado DESC"
            );
            if ($stmtTerminales) {
                mysqli_stmt_bind_param($stmtTerminales, 's', $hace30DiasSql);
                mysqli_stmt_execute($stmtTerminales);
                $terminalesRes = mysqli_stmt_get_result($stmtTerminales);
                while ($terminalesRes && ($terminal = mysqli_fetch_assoc($terminalesRes))) {
                    $terminalesResumen[] = $terminal;
                }
                mysqli_stmt_close($stmtTerminales);
            }
        }

        $stmtVentasMes = mysqli_prepare(
            $conexion,
            "SELECT DATE(fecha_venta) AS fecha, COALESCE(SUM(total), 0) AS total
             FROM ventas
             WHERE fecha_venta >= ? AND fecha_venta < ?
             GROUP BY DATE(fecha_venta)
             ORDER BY DATE(fecha_venta) ASC"
        );
        if ($stmtVentasMes) {
            mysqli_stmt_bind_param($stmtVentasMes, 'ss', $mesActual, $siguienteMes);
            mysqli_stmt_execute($stmtVentasMes);
            $ventasMesRes = mysqli_stmt_get_result($stmtVentasMes);
            while ($ventasMesRes && ($row = mysqli_fetch_assoc($ventasMesRes))) {
                $ventasMesLabels[] = date('d', strtotime($row['fecha']));
                $ventasMesTotales[] = (float) $row['total'];
            }
            mysqli_stmt_close($stmtVentasMes);
        }

        $stmtTopCat = mysqli_prepare(
            $conexion,
            "SELECT COALESCE(NULLIF(p.categoria, ''), 'Sin categoría') AS categoria, COUNT(*) AS total
             FROM ventas v
             INNER JOIN detalle_ventas dv ON dv.id_venta = v.id_venta
             LEFT JOIN productos p ON p.id = dv.id_producto
             WHERE v.fecha_venta >= ? AND v.fecha_venta < ?
             GROUP BY COALESCE(NULLIF(p.categoria, ''), 'Sin categoría')
             ORDER BY total DESC
             LIMIT 6"
        );
        if ($stmtTopCat) {
            mysqli_stmt_bind_param($stmtTopCat, 'ss', $mesActual, $siguienteMes);
            mysqli_stmt_execute($stmtTopCat);
            $topCategoriasRes = mysqli_stmt_get_result($stmtTopCat);
            while ($topCategoriasRes && ($row = mysqli_fetch_assoc($topCategoriasRes))) {
                $topCategoriasLabels[] = $row['categoria'];
                $topCategoriasTotales[] = (int) $row['total'];
            }
            mysqli_stmt_close($stmtTopCat);
        }
    } catch (Throwable $error) {
        error_log('consultar_cortes.php: ' . $error->getMessage());
        $errorCargaDatos = true;
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Historial de Cortes | Nuvi</title>
    <style>
        body { font-family: 'Segoe UI', system-ui, sans-serif; background: #f4f6f8; padding: 10px; margin: 0; color: #1e293b; }
        .contenedor { max-width: 1200px; margin: auto; background: white; padding: 20px; border-radius: 15px; box-shadow: 0 4px 15px rgba(0,0,0,0.08); }

        /* Cabecera Responsiva */
        .header-flex { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }

        .card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 18px;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05);
        }

        /* Contenedor de tabla con scroll horizontal para móviles */
        .tabla-responsiva { width: 100%; overflow-x: auto; margin-top: 14px; -webkit-overflow-scrolling: touch; border: 1px solid #e2e8f0; border-radius: 10px; }

        table { width: 100%; border-collapse: collapse; min-width: 1050px; }
        th, td { padding: 12px; border-bottom: 1px solid #e2e8f0; text-align: left; vertical-align: top; }
        th { background: #f8fafc; color: #64748b; font-size: 0.75rem; text-transform: uppercase; }

        .btn-edit { text-decoration: none; background: #f3f4f6; padding: 6px 12px; border-radius: 6px; color: #374151; font-size: 0.8rem; border: 1px solid #d1d5db; display: inline-block; margin-bottom: 5px; font-weight: 600; }
        .acciones-historial { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
        .btn-terminales { text-decoration:none; background:#1d4ed8; color:#fff; padding:10px 14px; border-radius:9px; font-weight:700; box-shadow:0 4px 10px rgba(29,78,216,.18); }
        .btn-terminales:hover { background:#1e40af; }
        .btn-reportes { text-decoration:none; background:#0f766e; color:#fff; padding:10px 14px; border-radius:9px; font-weight:700; box-shadow:0 4px 10px rgba(15,118,110,.18); }
        .btn-reportes:hover { background:#115e59; }
        .badge { padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; background: #e2e8f0; display: block; width: fit-content; }

        .editable { background: #fffdf2; cursor: pointer; min-width: 60px; }
        .diferencia-positiva { color: #10b981; font-weight: bold; }
        .diferencia-negativa { color: #ef4444; font-weight: bold; }
        .metodos-resumen { font-size: 0.8rem; line-height: 1.5; color: #475569; }
        .metodos-resumen strong { color: #0f172a; }

        .aviso-corte-guardado {
            margin: 14px 0;
            padding: 12px 14px;
            border-radius: 10px;
            background: #ecfdf5;
            border: 1px solid #86efac;
            color: #166534;
            font-weight: 700;
        }

        .aviso-error-carga {
            margin: 14px 0;
            padding: 12px 14px;
            border-radius: 10px;
            background: #fef2f2;
            border: 1px solid #fca5a5;
            color: #991b1b;
            font-weight: 700;
        }

        .corte-destacado {
            scroll-margin-top: 14px;
            margin: 14px 0 22px;
            padding: 18px;
            border: 1px solid #bfdbfe;
            border-left: 5px solid #2563eb;
            border-radius: 14px;
            background: linear-gradient(135deg, #eff6ff, #ffffff);
            box-shadow: 0 8px 20px rgba(37, 99, 235, .10);
        }

        .corte-destacado-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }

        .corte-destacado h3 { margin: 0; color: #1d4ed8; }
        .corte-destacado-subtitulo { margin: 5px 0 0; color: #475569; font-size: .9rem; }
        .corte-destacado-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(145px, 1fr));
            gap: 10px;
        }

        .dato-corte {
            padding: 11px;
            border-radius: 10px;
            background: rgba(255, 255, 255, .76);
            border: 1px solid #dbeafe;
        }

        .dato-corte span { display: block; color: #64748b; font-size: .78rem; margin-bottom: 4px; }
        .dato-corte strong { color: #0f172a; font-size: 1rem; }
        .estado-corte { padding: 10px 12px; border-radius: 10px; font-weight: 800; }
        .estado-corte.cuadrado { background: #dcfce7; color: #166534; }
        .estado-corte.sobrante { background: #dbeafe; color: #1d4ed8; }
        .estado-corte.faltante { background: #fef2f2; color: #b91c1c; }
        .nota-corte { margin: 14px 0 0; color: #334155; font-size: .9rem; white-space: pre-wrap; }
        .sin-cortes { margin: 18px 0; padding: 14px; border-radius: 10px; background: #f8fafc; color: #475569; border: 1px solid #e2e8f0; }

        .corte-bars { display: grid; gap: 10px; margin-top: 12px; }
        .corte-bar { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 10px 12px; }
        .corte-bar-head { display: flex; justify-content: space-between; gap: 10px; margin-bottom: 8px; font-size: .88rem; color: #334155; }
        .corte-bar-track { width: 100%; height: 12px; background: #e2e8f0; border-radius: 999px; overflow: hidden; }
        .corte-bar-fill { height: 100%; border-radius: 999px; transition: width .35s ease; }
        .fill-efectivo { background: linear-gradient(90deg, #10b981, #059669); }
        .fill-tarjeta { background: linear-gradient(90deg, #2563eb, #1d4ed8); }
        .fill-transferencia { background: linear-gradient(90deg, #7c3aed, #6d28d9); }

        .buscador-historial { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin: 14px 0 4px; }
        .buscador-historial input { flex: 1 1 260px; padding: 11px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font: inherit; }
        .buscador-historial button, .btn-paginacion {
            padding: 10px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #f8fafc;
            color: #1e293b; font: inherit; font-weight: 700; cursor: pointer; text-decoration: none;
        }
        .buscador-historial button.primario { background: #2563eb; border-color: #2563eb; color: #fff; }
        .paginacion-historial { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-top: 14px; font-size: .9rem; color: #475569; }
        .paginacion-botones { display: flex; gap: 8px; align-items: center; }
        .btn-paginacion[aria-disabled="true"] { opacity: .45; pointer-events: none; }

        .svg-chart-wrap { width: 100%; overflow: hidden; }
        .svg-chart-wrap svg { width: 100%; height: auto; display: block; }
        .chart-legend { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 8px; font-size: .8rem; color: #475569; }
        .chart-legend-item { display: inline-flex; align-items: center; gap: 6px; }
        .chart-legend-dot { width: 10px; height: 10px; border-radius: 999px; display: inline-block; }

        html.nuvi-tema-oscuro .corte-destacado {
            background: linear-gradient(135deg, #172554, #172033) !important;
            border-color: #3b82f6 !important;
        }
        html.nuvi-tema-oscuro .aviso-corte-guardado { background: #123326 !important; border-color: #26834a !important; color: #bbf7d0 !important; }
        html.nuvi-tema-oscuro .aviso-error-carga { background: #4c1d27 !important; border-color: #dc2626 !important; color: #fecaca !important; }
        html.nuvi-tema-oscuro .corte-destacado h3 { color: #bfdbfe !important; }
        html.nuvi-tema-oscuro .corte-destacado-subtitulo,
        html.nuvi-tema-oscuro .nota-corte,
        html.nuvi-tema-oscuro .dato-corte span,
        html.nuvi-tema-oscuro .metodos-resumen,
        html.nuvi-tema-oscuro .chart-legend,
        html.nuvi-tema-oscuro .paginacion-historial { color: #cbd5e1 !important; }
        html.nuvi-tema-oscuro .metodos-resumen strong { color: #f8fafc !important; }
        html.nuvi-tema-oscuro .dato-corte { background: #1e293b !important; border-color: #334155 !important; }
        html.nuvi-tema-oscuro .dato-corte strong { color: #f8fafc !important; }
        html.nuvi-tema-oscuro .estado-corte.cuadrado { background: #143c2c !important; color: #bbf7d0 !important; }
        html.nuvi-tema-oscuro .estado-corte.sobrante { background: #1e3a5f !important; color: #bfdbfe !important; }
        html.nuvi-tema-oscuro .estado-corte.faltante { background: #4c1d27 !important; color: #fecaca !important; }
        html.nuvi-tema-oscuro .sin-cortes,
        html.nuvi-tema-oscuro .tabla-responsiva { border-color: #334155 !important; }
        html.nuvi-tema-oscuro .sin-cortes { background: #1e293b !important; color: #cbd5e1 !important; }
        html.nuvi-tema-oscuro .btn-paginacion,
        html.nuvi-tema-oscuro .buscador-historial button:not(.primario) { background: #1e293b !important; color: #e2e8f0 !important; border-color: #475569 !important; }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
            margin: 8px 0 18px;
        }

        .kpi-card {
            background: linear-gradient(135deg, #0f172a, #1e293b);
            color: #fff;
            padding: 14px;
            border-radius: 12px;
            box-shadow: 0 10px 22px rgba(15, 23, 42, 0.20);
            animation: slideIn .25s ease both;
        }

        .kpi-label { font-size: .8rem; opacity: .82; margin-bottom: 8px; }
        .kpi-value { font-size: 1.4rem; font-weight: 800; letter-spacing: .3px; }
        .kpi-sub { font-size: .78rem; opacity: .82; margin-top: 6px; }

        .charts-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 12px;
            margin: 8px 0 22px;
        }

        .chart-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 14px;
            box-shadow: 0 8px 18px rgba(15, 23, 42, 0.06);
        }

        .chart-title {
            margin: 0 0 10px;
            font-size: .95rem;
            color: #0f172a;
        }

        @keyframes slideIn {
            from { opacity: 0; transform: translateY(6px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @media (prefers-reduced-motion: reduce) {
            .kpi-card, .corte-bar-fill { animation: none; transition: none; }
        }

        @media (max-width: 600px) {
            h2 { font-size: 1.2rem; }
            .contenedor { padding: 15px; }
        }

        @media (max-width: 900px) {
            .charts-grid { grid-template-columns: 1fr; }
        }
    </style>
    <?php renderAppHeaderStyles(); ?>
</head>
<body>
<?php renderAppHeader('historial_cortes', true); ?>

<div class="contenedor">
    <div class="header-flex">
        <h2>📋 Historial de Cortes y Estadísticas</h2>
        <div class="acciones-historial">
            <a class="btn-reportes" href="reportes.php">📤 Reportes</a>
            <a class="btn-terminales" href="configurar_terminal.php">💳 Configurar terminales</a>
        </div>
    </div>

    <?php if ($errorCargaDatos): ?>
        <div class="aviso-error-carga" role="alert">
            No se pudo consultar toda la información de cortes en este momento. Verifica la conexión a la base de datos o recarga la página.
        </div>
    <?php endif; ?>

    <?php
        $mensajeHistorial = (string) ($_GET['msj'] ?? '');
        $mensajeExito = $mensajeHistorial === 'ok'
            ? 'Corte guardado correctamente. Revisa aquí mismo el resultado y la diferencia.'
            : ($mensajeHistorial === 'corte_actualizado'
                ? 'Cambios del corte guardados correctamente.'
                : '');
    ?>
    <?php if ($mensajeExito !== ''): ?>
        <div class="aviso-corte-guardado" role="status">✓ <?php echo $mensajeExito; ?></div>
    <?php endif; ?>

    <?php if ($corteDestacado): ?>
        <?php
            $diferenciaDestacada = (float) ($corteDestacado['diferencia'] ?? 0);
            if ($diferenciaDestacada < -0.004) {
                $estadoDiferencia = 'faltante';
                $textoDiferencia = 'Faltante de $' . number_format(abs($diferenciaDestacada), 2);
            } elseif ($diferenciaDestacada > 0.004) {
                $estadoDiferencia = 'sobrante';
                $textoDiferencia = 'Sobrante de $' . number_format($diferenciaDestacada, 2);
            } else {
                $estadoDiferencia = 'cuadrado';
                $textoDiferencia = 'Sin diferencia: caja cuadrada';
            }
            $fechaOperativaDestacada = nuviFechaOperativaCorte(
                $corteDestacado['fecha_cierre'] ?? null,
                $corteDestacado['fecha_corte'] ?? null
            );
            $metodosDestacados = $metodosPorFecha[$fechaOperativaDestacada] ?? [
                'efectivo' => 0,
                'tarjeta' => 0,
                'cobrado_terminal' => 0,
                'transferencia' => 0,
                'fiado' => 0,
            ];
            $esperadoDestacado = (float) ($corteDestacado['monto_inicial'] ?? 0)
                + (float) ($corteDestacado['ventas_totales'] ?? 0)
                + (float) ($corteDestacado['dinero_personal_inyeccion'] ?? 0)
                - (float) ($corteDestacado['gastos_dia'] ?? 0);
        ?>
        <section id="ultimo-corte" class="corte-destacado" aria-labelledby="titulo-ultimo-corte">
            <div class="corte-destacado-head">
                <div>
                    <h3 id="titulo-ultimo-corte">✓ Último corte realizado</h3>
                    <p class="corte-destacado-subtitulo">
                        <?php echo htmlspecialchars(nuviFormatearFechaCorte($corteDestacado['fecha_cierre'] ?? null, 'd/m/Y H:i')); ?>
                        · Cajero: <?php echo htmlspecialchars((string) $corteDestacado['cajero']); ?>
                        · Día operativo: <?php echo date('d/m/Y', strtotime($fechaOperativaDestacada)); ?>
                    </p>
                </div>
                <a href="corte_caja.php?editar_id=<?php echo (int) $corteDestacado['id']; ?>" class="btn-edit">✏️ Ver / editar corte</a>
            </div>
            <div class="corte-destacado-grid">
                <div class="dato-corte"><span>Fondo inicial</span><strong>$<?php echo number_format((float) ($corteDestacado['monto_inicial'] ?? 0), 2); ?></strong></div>
                <div class="dato-corte"><span>Ventas en efectivo</span><strong>$<?php echo number_format((float) ($corteDestacado['ventas_totales'] ?? 0), 2); ?></strong></div>
                <div class="dato-corte"><span>Gastos</span><strong>$<?php echo number_format((float) ($corteDestacado['gastos_dia'] ?? 0), 2); ?></strong></div>
                <div class="dato-corte"><span>Esperado en caja</span><strong>$<?php echo number_format($esperadoDestacado, 2); ?></strong></div>
                <div class="dato-corte"><span>Contado físicamente</span><strong>$<?php echo number_format((float) ($corteDestacado['monto_real_contado'] ?? 0), 2); ?></strong></div>
                <div class="estado-corte <?php echo $estadoDiferencia; ?>"><?php echo $textoDiferencia; ?></div>
            </div>
            <p class="nota-corte"><strong>Desglose del día:</strong> Efectivo $<?php echo number_format((float) ($metodosDestacados['efectivo'] ?? 0), 2); ?> · Tarjeta $<?php echo number_format((float) ($metodosDestacados['tarjeta'] ?? 0), 2); ?> · Terminal $<?php echo number_format((float) ($metodosDestacados['cobrado_terminal'] ?? 0), 2); ?> · Transferencia $<?php echo number_format((float) ($metodosDestacados['transferencia'] ?? 0), 2); ?> · Fiado $<?php echo number_format((float) ($metodosDestacados['fiado'] ?? 0), 2); ?></p>
            <?php if (trim((string) ($corteDestacado['observaciones'] ?? '')) !== ''): ?>
                <p class="nota-corte"><strong>Notas:</strong> <?php echo htmlspecialchars((string) $corteDestacado['observaciones']); ?></p>
            <?php endif; ?>
        </section>
    <?php elseif (!$errorCargaDatos): ?>
        <div id="ultimo-corte" class="sin-cortes">Aún no hay cortes guardados. Cuando generes el primero aparecerá aquí para revisarlo de inmediato.</div>
    <?php endif; ?>

    <div class="stats-grid">
        <div class="kpi-card">
            <div class="kpi-label">Cortes (30 días)</div>
            <div class="kpi-value" data-kpi="<?php echo (int) ($stats['total_cortes'] ?? 0); ?>"><?php echo (int) ($stats['total_cortes'] ?? 0); ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Ventas Acumuladas</div>
            <div class="kpi-value" data-kpi="<?php echo (float) ($stats['ventas_acumuladas'] ?? 0); ?>">$<?php echo number_format((float) ($stats['ventas_acumuladas'] ?? 0), 2); ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Efectivo Contado</div>
            <div class="kpi-value" data-kpi="<?php echo (float) ($stats['efectivo_contado'] ?? 0); ?>">$<?php echo number_format((float) ($stats['efectivo_contado'] ?? 0), 2); ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Diferencia Promedio</div>
            <div class="kpi-value" data-kpi="<?php echo (float) ($stats['diferencia_promedio'] ?? 0); ?>">$<?php echo number_format((float) ($stats['diferencia_promedio'] ?? 0), 2); ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Cortes con Faltante</div>
            <div class="kpi-value" data-kpi="<?php echo (int) ($stats['cortes_con_faltante'] ?? 0); ?>"><?php echo (int) ($stats['cortes_con_faltante'] ?? 0); ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Cobrado en terminal (14 días)</div>
            <div class="kpi-value" data-kpi="<?php echo (float) ($metodosStats['cobrado_terminal'] ?? 0); ?>">$<?php echo number_format((float) ($metodosStats['cobrado_terminal'] ?? 0), 2); ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Comisión pagada por clientes (14 días)</div>
            <div class="kpi-value" data-kpi="<?php echo (float) ($metodosStats['recargo_cliente_tarjeta'] ?? 0); ?>">$<?php echo number_format((float) ($metodosStats['recargo_cliente_tarjeta'] ?? 0), 2); ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Inventario activo (a costo)</div>
            <div class="kpi-value" data-kpi="<?php echo (float) ($inventario['valor_costo'] ?? 0); ?>">$<?php echo number_format((float) ($inventario['valor_costo'] ?? 0), 2); ?></div>
            <div class="kpi-sub"><?php echo (int) ($inventario['productos_activos'] ?? 0); ?> productos · Potencial de venta: $<?php echo number_format((float) ($inventario['valor_venta'] ?? 0), 2); ?></div>
        </div>
    </div>

    <div class="charts-grid">
        <div class="chart-card">
            <h3 class="chart-title">Tendencia 14 días (Ventas vs Contado)</h3>
            <div id="chartTrendWrap" class="svg-chart-wrap"></div>
        </div>
        <div class="chart-card">
            <h3 class="chart-title">Mix de Cobro 14 días</h3>
            <div id="chartMetodosWrap" class="svg-chart-wrap"></div>
        </div>
    </div>

    <?php if (!empty($terminalesResumen)): ?>
        <div class="card" style="margin:0 0 20px;">
            <h3 style="margin-top:0; color:#1e3a8a;">Cobros por terminal (últimos 30 días)</h3>
            <div class="stats-grid" style="margin-bottom:0;">
                <?php foreach ($terminalesResumen as $terminal): ?>
                    <div class="kpi-card">
                        <div class="kpi-label"><?php echo htmlspecialchars((string) $terminal['terminal']); ?></div>
                        <div class="kpi-value">$<?php echo number_format((float) $terminal['cobrado'], 2); ?></div>
                        <div class="kpi-sub"><?php echo (int) $terminal['operaciones']; ?> operación(es) · Comisión cliente: $<?php echo number_format((float) $terminal['recargo'], 2); ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="card" style="margin: 0 0 20px;">
        <h3 style="margin-top: 0; color: #1e3a8a;">Estadísticas mensuales</h3>
        <div class="stats-grid">
            <div class="kpi-card">
                <div class="kpi-label">Ventas acumuladas</div>
                <div class="kpi-value">$<?php echo number_format((float) ($mensual['ventas_acumuladas'] ?? 0), 2); ?></div>
            </div>
            <div class="kpi-card">
                <div class="kpi-label">Ticket promedio</div>
                <div class="kpi-value">$<?php echo number_format((float) ($mensual['ticket_promedio'] ?? 0), 2); ?></div>
            </div>
            <div class="kpi-card">
                <div class="kpi-label">Cortes del mes</div>
                <div class="kpi-value"><?php echo (int) ($mensual['total_cortes'] ?? 0); ?></div>
            </div>
            <div class="kpi-card">
                <div class="kpi-label">Cortes con faltante</div>
                <div class="kpi-value"><?php echo (int) ($mensual['cortes_con_faltante'] ?? 0); ?></div>
            </div>
            <div class="kpi-card">
                <div class="kpi-label">Cobrado en terminal</div>
                <div class="kpi-value">$<?php echo number_format((float) ($metodosMes['cobrado_terminal'] ?? 0), 2); ?></div>
            </div>
            <div class="kpi-card">
                <div class="kpi-label">Comisión pagada por clientes</div>
                <div class="kpi-value">$<?php echo number_format((float) ($metodosMes['recargo_cliente_tarjeta'] ?? 0), 2); ?></div>
            </div>
        </div>

        <div class="charts-grid">
            <div class="chart-card">
                <h3 class="chart-title">Ventas diarias del mes</h3>
                <?php if (!empty($ventasMesTotales)): ?>
                    <?php $maxVentasMes = max($ventasMesTotales); ?>
                    <div style="display:grid; gap:10px;">
                        <?php foreach ($ventasMesLabels as $idx => $dia): ?>
                            <?php $valor = (float) $ventasMesTotales[$idx]; ?>
                            <div>
                                <div style="display:flex;justify-content:space-between;font-size:.82rem;color:#475569;margin-bottom:4px;"><span>Día <?php echo $dia; ?></span><strong>$<?php echo number_format($valor, 2); ?></strong></div>
                                <div style="height:12px;background:#e2e8f0;border-radius:999px;overflow:hidden;"><div style="height:100%;width:<?php echo $maxVentasMes > 0 ? max(8, ($valor / $maxVentasMes) * 100) : 0; ?>%;background:linear-gradient(90deg,#2563eb,#1d4ed8);border-radius:999px;"></div></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p style="color:#64748b;">Aún no hay ventas registradas este mes.</p>
                <?php endif; ?>
            </div>

            <div class="chart-card">
                <h3 class="chart-title">Top categorías del mes</h3>
                <?php if (!empty($topCategoriasTotales)): ?>
                    <?php $maxCat = max($topCategoriasTotales); ?>
                    <div style="display:grid; gap:10px;">
                        <?php foreach ($topCategoriasLabels as $idx => $cat): ?>
                            <?php $valor = (int) $topCategoriasTotales[$idx]; ?>
                            <div>
                                <div style="display:flex;justify-content:space-between;font-size:.82rem;color:#475569;margin-bottom:4px;"><span><?php echo htmlspecialchars($cat); ?></span><strong><?php echo $valor; ?></strong></div>
                                <div style="height:12px;background:#e2e8f0;border-radius:999px;overflow:hidden;"><div style="height:100%;width:<?php echo $maxCat > 0 ? max(8, ($valor / $maxCat) * 100) : 0; ?>%;background:linear-gradient(90deg,#10b981,#059669);border-radius:999px;"></div></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p style="color:#64748b;">Aún no hay suficientes datos para categorías este mes.</p>
                <?php endif; ?>
            </div>
        </div>

        <div class="corte-bars">
            <?php
                $totalMetodosMes = max(
                    (float) ($metodosMes['efectivo'] ?? 0)
                    + (float) ($metodosMes['tarjeta'] ?? 0)
                    + (float) ($metodosMes['transferencia'] ?? 0),
                    (float) ($mensual['ventas_acumuladas'] ?? 0),
                    1.0
                );
            ?>
            <div class="corte-bar">
                <div class="corte-bar-head"><span>Efectivo del mes</span><strong>$<?php echo number_format((float) ($metodosMes['efectivo'] ?? 0), 2); ?></strong></div>
                <div class="corte-bar-track"><div class="corte-bar-fill fill-efectivo" style="width: <?php echo (float) ($metodosMes['efectivo'] ?? 0) > 0 ? max(5, min(100, ((float) $metodosMes['efectivo'] / $totalMetodosMes) * 100)) : 0; ?>%;"></div></div>
            </div>
            <div class="corte-bar">
                <div class="corte-bar-head"><span>Tarjeta del mes</span><strong>$<?php echo number_format((float) ($metodosMes['tarjeta'] ?? 0), 2); ?></strong></div>
                <div class="corte-bar-track"><div class="corte-bar-fill fill-tarjeta" style="width: <?php echo (float) ($metodosMes['tarjeta'] ?? 0) > 0 ? max(5, min(100, ((float) $metodosMes['tarjeta'] / $totalMetodosMes) * 100)) : 0; ?>%;"></div></div>
            </div>
            <div class="corte-bar">
                <div class="corte-bar-head"><span>Transferencia del mes</span><strong>$<?php echo number_format((float) ($metodosMes['transferencia'] ?? 0), 2); ?></strong></div>
                <div class="corte-bar-track"><div class="corte-bar-fill fill-transferencia" style="width: <?php echo (float) ($metodosMes['transferencia'] ?? 0) > 0 ? max(5, min(100, ((float) $metodosMes['transferencia'] / $totalMetodosMes) * 100)) : 0; ?>%;"></div></div>
            </div>
        </div>
    </div>

    <h3 style="margin: 4px 0 0; color: #1e3a8a;">Cortes anteriores</h3>
    <form class="buscador-historial" method="get" action="consultar_cortes.php">
        <input type="text" id="buscador" name="q" value="<?php echo htmlspecialchars($busquedaHistorial, ENT_QUOTES, 'UTF-8'); ?>" placeholder="🔍 Buscar por cajero, fecha o nota..." autocomplete="off">
        <button type="submit" class="primario">Buscar</button>
        <?php if ($busquedaHistorial !== ''): ?>
            <a class="btn-paginacion" href="consultar_cortes.php">Limpiar</a>
        <?php endif; ?>
    </form>

    <div class="tabla-responsiva">
        <table>
            <thead>
                <tr>
                    <th>Fecha/Hora</th>
                    <th>Cajero</th>
                    <th>Inicial</th>
                    <th>Ventas</th>
                    <th>Desglose</th>
                    <th>Gastos</th>
                    <th>Inyección</th>
                    <th>Real</th>
                    <th>Diferencia</th>
                    <th>Notas</th>
                </tr>
            </thead>
            <tbody id="tabla-cuerpos">
                <?php if (!empty($cortesListado)): ?>
                <?php foreach ($cortesListado as $c):
                    $clase_dif = (float) ($c['diferencia'] ?? 0) >= 0 ? 'diferencia-positiva' : 'diferencia-negativa';
                    $fechaOperativa = nuviFechaOperativaCorte(
                        $c['fecha_cierre'] ?? null,
                        $c['fecha_corte'] ?? null
                    );
                    $metodos = $metodosPorFecha[$fechaOperativa] ?? [
                        'efectivo' => 0,
                        'tarjeta' => 0,
                        'cobrado_terminal' => 0,
                        'recargo_cliente_tarjeta' => 0,
                        'transferencia' => 0,
                        'fiado' => 0,
                        'otro' => 0,
                    ];
                ?>
                <tr data-id="<?php echo (int) $c['id']; ?>">
                    <td>
                        <a href="corte_caja.php?editar_id=<?php echo (int) $c['id']; ?>" class="btn-edit">✏️ Editar</a>
                        <span class="badge"><?php echo htmlspecialchars(nuviFormatearFechaCorte($c['fecha_cierre'] ?? null, 'd/m/y H:i')); ?></span>
                    </td>
                    <td><?php echo htmlspecialchars((string) $c['cajero']); ?></td>
                    <td>$<?php echo number_format((float) ($c['monto_inicial'] ?? 0), 2); ?></td>
                    <td>$<?php echo number_format((float) ($c['ventas_totales'] ?? 0), 2); ?></td>
                    <td class="metodos-resumen">
                        <strong>Efe:</strong> $<?php echo number_format((float) ($metodos['efectivo'] ?? 0), 2); ?><br>
                        <strong>Tar:</strong> $<?php echo number_format((float) ($metodos['tarjeta'] ?? 0), 2); ?><br>
                        <strong>Terminal:</strong> $<?php echo number_format((float) ($metodos['cobrado_terminal'] ?? 0), 2); ?><br>
                        <strong>Com. cliente:</strong> $<?php echo number_format((float) ($metodos['recargo_cliente_tarjeta'] ?? 0), 2); ?><br>
                        <strong>Trans:</strong> $<?php echo number_format((float) ($metodos['transferencia'] ?? 0), 2); ?><br>
                        <strong>Fiado:</strong> $<?php echo number_format((float) ($metodos['fiado'] ?? 0), 2); ?><br>
                        <strong>Otro:</strong> $<?php echo number_format((float) ($metodos['otro'] ?? 0), 2); ?>
                    </td>
                    <td class="editable" contenteditable="true" onblur="guardarCambioCorte(this, 'gastos_dia')"><?php echo htmlspecialchars((string) ($c['gastos_dia'] ?? '0.00')); ?></td>
                    <td class="editable" contenteditable="true" onblur="guardarCambioCorte(this, 'dinero_personal_inyeccion')"><?php echo htmlspecialchars((string) ($c['dinero_personal_inyeccion'] ?? '0.00')); ?></td>
                    <td><strong>$<?php echo number_format((float) ($c['monto_real_contado'] ?? 0), 2); ?></strong></td>
                    <td class="<?php echo $clase_dif; ?>">$<?php echo number_format((float) ($c['diferencia'] ?? 0), 2); ?></td>
                    <td class="editable" contenteditable="true" onblur="guardarCambioCorte(this, 'observaciones')"><?php echo htmlspecialchars((string) ($c['observaciones'] ?? '')); ?></td>
                </tr>
                <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="10" style="text-align:center; color:#64748b; padding:22px;">No hay cortes anteriores por mostrar.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalRegistrosHistorial > 0): ?>
        <?php
            $queryBase = $busquedaHistorial !== '' ? '&q=' . rawurlencode($busquedaHistorial) : '';
            $hayAnterior = $paginaActual > 1;
            $haySiguiente = $paginaActual < $totalPaginasHistorial;
        ?>
        <div class="paginacion-historial">
            <span>Mostrando <?php echo count($cortesListado); ?> de <?php echo $totalRegistrosHistorial; ?> corte(s) · Página <?php echo $paginaActual; ?> de <?php echo $totalPaginasHistorial; ?></span>
            <div class="paginacion-botones">
                <a class="btn-paginacion" href="consultar_cortes.php?pagina=<?php echo max(1, $paginaActual - 1) . $queryBase; ?>" aria-disabled="<?php echo $hayAnterior ? 'false' : 'true'; ?>"<?php echo $hayAnterior ? '' : ' tabindex="-1"'; ?>>← Anterior</a>
                <a class="btn-paginacion" href="consultar_cortes.php?pagina=<?php echo min($totalPaginasHistorial, $paginaActual + 1) . $queryBase; ?>" aria-disabled="<?php echo $haySiguiente ? 'false' : 'true'; ?>"<?php echo $haySiguiente ? '' : ' tabindex="-1"'; ?>>Siguiente →</a>
            </div>
        </div>
    <?php endif; ?>

</div>

<script>
const trendLabels = <?php echo json_encode($trendLabels, JSON_UNESCAPED_UNICODE); ?>;
const trendVentas = <?php echo json_encode($trendVentas); ?>;
const trendContado = <?php echo json_encode($trendContado); ?>;
const trendDiferencia = <?php echo json_encode($trendDif); ?>;

const metodosLabels = ['Efectivo', 'Tarjeta', 'Transferencia', 'Fiado', 'Otro'];
const metodosValues = [
    <?php echo (float) ($metodosStats['efectivo'] ?? 0); ?>,
    <?php echo (float) ($metodosStats['tarjeta'] ?? 0); ?>,
    <?php echo (float) ($metodosStats['transferencia'] ?? 0); ?>,
    <?php echo (float) ($metodosStats['fiado'] ?? 0); ?>,
    <?php echo (float) ($metodosStats['otro'] ?? 0); ?>
];

function formatMoney(v) {
    return '$' + Number(v || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function animateKPIs() {
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    document.querySelectorAll('[data-kpi]').forEach(el => {
        const target = Number(el.getAttribute('data-kpi') || 0);
        if (!Number.isFinite(target) || target === 0) return;
        const isMoney = String(el.textContent || '').includes('$') || Math.abs(target) > 999;
        const duration = 320;
        const start = performance.now();

        function frame(now) {
            const progress = Math.min((now - start) / duration, 1);
            const value = target * progress;
            el.textContent = isMoney ? formatMoney(value) : Math.round(value).toLocaleString('es-MX');
            if (progress < 1) requestAnimationFrame(frame);
        }

        requestAnimationFrame(frame);
    });
}

function svgEl(tag, attrs = {}, text = null) {
    const el = document.createElementNS('http://www.w3.org/2000/svg', tag);
    Object.entries(attrs).forEach(([k, v]) => el.setAttribute(k, String(v)));
    if (text !== null) el.textContent = text;
    return el;
}

function renderTrendSvg() {
    const wrap = document.getElementById('chartTrendWrap');
    if (!wrap) return;
    wrap.replaceChildren();
    if (!trendLabels.length) {
        const p = document.createElement('p');
        p.style.cssText = 'color:#64748b; margin:12px 0;';
        p.textContent = 'Sin cortes en los últimos 14 días para graficar.';
        wrap.appendChild(p);
        return;
    }

    const oscuro = document.documentElement.classList.contains('nuvi-tema-oscuro');
    const colorTexto = oscuro ? '#cbd5e1' : '#475569';
    const colorGrid = oscuro ? '#334155' : '#e2e8f0';
    const w = 640, h = 230, padL = 56, padR = 16, padT = 16, padB = 30;
    const innerW = w - padL - padR, innerH = h - padT - padB;
    const allVals = [...trendVentas, ...trendContado, ...trendDiferencia, 0];
    let minVal = Math.min(...allVals);
    let maxVal = Math.max(...allVals);
    if (maxVal === minVal) maxVal = minVal + 100;

    const svg = svgEl('svg', { viewBox: `0 0 ${w} ${h}`, role: 'img', 'aria-label': 'Tendencia 14 días' });
    const yFor = v => padT + ((maxVal - v) / (maxVal - minVal)) * innerH;
    const xFor = i => trendLabels.length === 1 ? padL + innerW / 2 : padL + (i / (trendLabels.length - 1)) * innerW;

    for (let step = 0; step <= 4; step++) {
        const val = minVal + ((maxVal - minVal) * step / 4);
        const y = yFor(val);
        svg.appendChild(svgEl('line', { x1: padL, y1: y, x2: w - padR, y2: y, stroke: colorGrid, 'stroke-width': 1 }));
        svg.appendChild(svgEl('text', { x: padL - 6, y: y + 4, 'text-anchor': 'end', fill: colorTexto, 'font-size': 10 }, '$' + Math.round(val).toLocaleString('es-MX')));
    }

    const pasoLabel = Math.max(1, Math.ceil(trendLabels.length / 7));
    trendLabels.forEach((lbl, idx) => {
        if (idx % pasoLabel === 0 || idx === trendLabels.length - 1) {
            svg.appendChild(svgEl('text', { x: xFor(idx), y: h - 8, 'text-anchor': 'middle', fill: colorTexto, 'font-size': 10 }, lbl));
        }
    });

    const series = [
        { name: 'Ventas', data: trendVentas, color: '#2563eb', dash: '' },
        { name: 'Contado', data: trendContado, color: '#10b981', dash: '' },
        { name: 'Diferencia', data: trendDiferencia, color: '#f59e0b', dash: '5 4' }
    ];

    series.forEach(s => {
        const pts = s.data.map((v, i) => `${xFor(i).toFixed(1)},${yFor(v).toFixed(1)}`).join(' ');
        const polyAttrs = { fill: 'none', stroke: s.color, 'stroke-width': 2.5, 'stroke-linejoin': 'round', 'stroke-linecap': 'round', points: pts };
        if (s.dash) polyAttrs['stroke-dasharray'] = s.dash;
        svg.appendChild(svgEl('polyline', polyAttrs));

        s.data.forEach((v, i) => {
            const c = svgEl('circle', { cx: xFor(i).toFixed(1), cy: yFor(v).toFixed(1), r: 3.5, fill: s.color });
            c.appendChild(svgEl('title', {}, `${trendLabels[i]} · ${s.name}: ${formatMoney(v)}`));
            svg.appendChild(c);
        });
    });

    wrap.appendChild(svg);
    const legend = document.createElement('div');
    legend.className = 'chart-legend';
    series.forEach(s => {
        const item = document.createElement('span');
        item.className = 'chart-legend-item';
        const dot = document.createElement('span');
        dot.className = 'chart-legend-dot';
        dot.style.background = s.color;
        item.append(dot, document.createTextNode(s.name));
        legend.appendChild(item);
    });
    wrap.appendChild(legend);
}

function renderMetodosSvg() {
    const wrap = document.getElementById('chartMetodosWrap');
    if (!wrap) return;
    wrap.replaceChildren();
    const total = metodosValues.reduce((acc, v) => acc + Math.max(0, v), 0);
    if (total <= 0) {
        const p = document.createElement('p');
        p.style.cssText = 'color:#64748b; margin:12px 0;';
        p.textContent = 'Sin ventas registradas en los últimos 14 días.';
        wrap.appendChild(p);
        return;
    }

    const colores = ['#10b981', '#2563eb', '#7c3aed', '#f59e0b', '#64748b'];
    const oscuro = document.documentElement.classList.contains('nuvi-tema-oscuro');
    const colorTexto = oscuro ? '#f8fafc' : '#0f172a';
    const size = 210, cx = size / 2, cy = size / 2, r = 74, circ = 2 * Math.PI * r;
    const svg = svgEl('svg', { viewBox: `0 0 ${size} ${size}`, style: 'max-width:210px;margin:auto;', role: 'img', 'aria-label': 'Mix de cobro 14 días' });

    let offset = 0;
    metodosValues.forEach((val, idx) => {
        const positivo = Math.max(0, val);
        if (positivo <= 0) return;
        const frac = positivo / total;
        const dash = frac * circ;
        const seg = svgEl('circle', {
            cx, cy, r,
            fill: 'none',
            stroke: colores[idx],
            'stroke-width': 26,
            'stroke-dasharray': `${dash.toFixed(2)} ${(circ - dash).toFixed(2)}`,
            'stroke-dashoffset': (-offset).toFixed(2),
            transform: `rotate(-90 ${cx} ${cy})`
        });
        seg.appendChild(svgEl('title', {}, `${metodosLabels[idx]}: ${formatMoney(positivo)} (${(frac * 100).toFixed(1)}%)`));
        svg.appendChild(seg);
        offset += dash;
    });

    svg.appendChild(svgEl('text', { x: cx, y: cy - 4, 'text-anchor': 'middle', fill: colorTexto, 'font-size': 11, opacity: 0.75 }, 'Total 14d'));
    svg.appendChild(svgEl('text', { x: cx, y: cy + 14, 'text-anchor': 'middle', fill: colorTexto, 'font-size': 13, 'font-weight': 800 }, formatMoney(total)));
    wrap.appendChild(svg);

    const legend = document.createElement('div');
    legend.className = 'chart-legend';
    metodosLabels.forEach((lbl, idx) => {
        const item = document.createElement('span');
        item.className = 'chart-legend-item';
        const dot = document.createElement('span');
        dot.className = 'chart-legend-dot';
        dot.style.background = colores[idx];
        item.append(dot, document.createTextNode(`${lbl}: ${formatMoney(metodosValues[idx])}`));
        legend.appendChild(item);
    });
    wrap.appendChild(legend);
}

const NUVI_CSRF_TOKEN = <?php echo json_encode(nuviTokenCsrf()); ?>;

function guardarCambioCorte(elemento, columna) {
    const idCorte = elemento.parentElement.getAttribute('data-id');
    const nuevoValor = elemento.innerText.trim();
    const datos = new FormData();
    datos.append('id', idCorte);
    datos.append('columna', columna);
    datos.append('valor', nuevoValor);

    fetch('actualizar_corte.php', {
        method: 'POST',
        headers: { 'X-Nuvi-CSRF': NUVI_CSRF_TOKEN },
        body: datos
    })
    .then(res => res.json())
    .then(res => {
        if (res.success) {
            elemento.style.backgroundColor = '#dcfce7';
            setTimeout(() => {
                elemento.style.backgroundColor = '';
                if (columna !== 'observaciones') location.reload();
            }, 600);
        } else {
            alert(res.message || 'No se pudo guardar el corte.');
        }
    }).catch(() => alert('No se pudo guardar el corte.'));
}

const inputBuscador = document.getElementById('buscador');
if (inputBuscador) {
    const filas = Array.from(document.querySelectorAll('#tabla-cuerpos tr[data-id]'));
    filas.forEach(f => { f.dataset.searchText = (f.textContent || '').toLowerCase(); });
    inputBuscador.addEventListener('input', function() {
        const filtro = this.value.toLowerCase().trim();
        filas.forEach(f => {
            f.style.display = !filtro || f.dataset.searchText.includes(filtro) ? '' : 'none';
        });
    });
}

animateKPIs();
renderTrendSvg();
renderMetodosSvg();
document.getElementById('nuvi-theme-toggle')?.addEventListener('click', () => {
    setTimeout(() => { renderTrendSvg(); renderMetodosSvg(); }, 0);
});
</script>
</body>
</html>
