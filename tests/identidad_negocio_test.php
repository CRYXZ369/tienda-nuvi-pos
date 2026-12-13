<?php
declare(strict_types=1);

require_once __DIR__ . '/../identidad_negocio_utils.php';
require_once __DIR__ . '/../impresion_ticket_utils.php';

// 1. Valores predeterminados seguros y sin nombre de tienda fijo de otro negocio en UI genérica.
$predeterminada = nuviIdentidadPredeterminada();
if (($predeterminada['nombre'] ?? '') === '') {
    fwrite(STDERR, "La identidad predeterminada debe tener nombre.\n");
    exit(1);
}

// 2. Normalización y validación de estilo/campos.
$normalizada = nuviIdentidadNormalizar([
    'nombre' => "  Abarrotes\tEl Sol  ",
    'eslogan' => 'Frutas y abarrotes',
    'ubicacion' => 'Av. Reforma #120',
    'telefono' => '55 9999 0000',
    'rfc' => 'XAXX010101000',
    'horario' => '8:00 a 21:00',
    'leyenda_ticket' => '¡Vuelva pronto!',
    'estilo_ticket' => 'moderno',
    'icono_emoji' => '🛒',
    'logo_data_uri' => '',
    'mostrar_mariposa_termica' => false,
]);
if ($normalizada['nombre'] !== 'Abarrotes El Sol' || $normalizada['estilo_ticket'] !== 'moderno') {
    fwrite(STDERR, "Falló normalización de identidad.\n");
    exit(1);
}

// Estilo inválido cae en 'clasico'.
$estiloInvalido = nuviIdentidadNormalizar(['nombre' => 'Tienda Demo', 'estilo_ticket' => 'inexistente']);
if ($estiloInvalido['estilo_ticket'] !== 'clasico') {
    fwrite(STDERR, "Un estilo desconocido debe caer en clasico.\n");
    exit(1);
}

// 3. Validación de logo data URI: rechaza SVG/texto, acepta PNG real en base64.
$rechazoSvg = false;
try {
    nuviValidarLogoDataUri('data:image/svg+xml;base64,' . base64_encode('<svg></svg>'));
} catch (InvalidArgumentException $e) {
    $rechazoSvg = true;
}
if (!$rechazoSvg) {
    fwrite(STDERR, "Debe rechazar logos SVG.\n");
    exit(1);
}

$pngBase64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';
$logoValido = nuviValidarLogoDataUri('data:image/png;base64,' . $pngBase64);
if (strpos($logoValido, 'data:image/png;base64,') !== 0) {
    fwrite(STDERR, "Debe aceptar PNG válido en data URI.\n");
    exit(1);
}

// 4. Mapeo hacia configuración de ticket y ESC/POS con/sin mariposa.
$ticketCfg = nuviIdentidadConfigTicket($normalizada);
if ($ticketCfg['direccion'] !== 'Av. Reforma #120' || $ticketCfg['estilo_ticket'] !== 'moderno') {
    fwrite(STDERR, "Mapeo de ticket incorrecto.\n");
    exit(1);
}

$escPosSinMariposa = nuviImpresionEncabezadoEscPos($ticketCfg);
if (strpos($escPosSinMariposa, "\x1B*") !== false || strpos($escPosSinMariposa, 'ABARROTES EL SOL') === false) {
    fwrite(STDERR, "ESC/POS no debe incluir mariposa cuando mostrar_mariposa_termica es false.\n");
    exit(1);
}

$ticketCfg['mostrar_icono_termico'] = true;
$ticketCfg['mostrar_mariposa_termica'] = true;
$ticketCfg['icono_emoji'] = '💊';
$escPosConIconoFarmacia = nuviImpresionEncabezadoEscPos($ticketCfg);
if (strpos($escPosConIconoFarmacia, "\x1B*") === false) {
    fwrite(STDERR, "ESC/POS debe incluir icono elegido cuando mostrar_icono_termico es true.\n");
    exit(1);
}
if (strpos($escPosConIconoFarmacia, nuviImpresionIconoEscPos('🦋')) !== false) {
    fwrite(STDERR, "ESC/POS no debe imprimir mariposa cuando se eligió otro icono (💊).\n");
    exit(1);
}

// Verificar que los 10 iconos del selector generan bitmaps ESC/POS válidos y distintos.
$bitmapsVistos = [];
foreach (['🏪', '🛒', '🍎', '🥖', '☕', '💊', '🧰', '🐾', '🛍️', '🦋'] as $emojiTest) {
    $bmp = nuviImpresionIconoEscPos($emojiTest);
    if (strpos($bmp, "\x1B* ") !== 0 || strlen($bmp) < 76) {
        fwrite(STDERR, "Bitmap ESC/POS inválido para {$emojiTest}.\n");
        exit(1);
    }
    if (isset($bitmapsVistos[$bmp])) {
        fwrite(STDERR, "Bitmap duplicado para {$emojiTest}.\n");
        exit(1);
    }
    $bitmapsVistos[$bmp] = true;
}
if (nuviImpresionIconoEscPos('') !== '' || nuviImpresionIconoEscPos('🚀') !== '') {
    fwrite(STDERR, "Icono vacío o no soportado debe devolver cadena vacía.\n");
    exit(1);
}

// Verificar textos genéricos en configurar_terminal.php (sin nombre/modelo fijo de sucursal).
$configUiSrc = file_get_contents(__DIR__ . '/../configurar_terminal.php');
if ($configUiSrc === false
    || stripos($configUiSrc, 'Kinwodon') !== false
    || stripos($configUiSrc, 'mariposas decorativas') !== false
) {
    fwrite(STDERR, "configurar_terminal.php debe usar textos genéricos para cualquier negocio.\n");
    exit(1);
}

// 4b. Diferenciación real entre estilos (clasico, moderno, minimalista) en ticket completo ESC/POS.
$datosVentaMock = [
    'venta' => ['id_venta' => 99, 'fecha_venta' => '2026-12-12 18:00:00', 'total' => 45.50, 'metodo_pago' => 'efectivo', 'cajero' => 'Ana'],
    'detalles' => [['nombre' => 'Refresco 600ml', 'cantidad' => 2, 'precio_unitario' => 22.75, 'subtotal' => 45.50]],
    'pagos' => [['metodo' => 'efectivo', 'monto' => 45.50, 'monto_recibido' => 50.00, 'cambio' => 4.50]],
];
$encBase = $ticketCfg;
$encBase['mostrar_icono_termico'] = false;
$encBase['mostrar_mariposa_termica'] = false;

$encModerno = $encBase;
$encModerno['estilo_ticket'] = 'moderno';
$rawModerno = nuviConstruirTicketEscPos($datosVentaMock, ['encabezado' => $encModerno]);
if (strpos($rawModerno, str_repeat('=', 42)) === false
    || strpos($rawModerno, 'ABARROTES EL SOL') === false
    || strpos($rawModerno, "\x1B*") !== false
) {
    fwrite(STDERR, "Estilo moderno en ESC/POS debe usar barras '=', mayúsculas y sin mariposa.\n");
    exit(1);
}

$encMinimal = $encBase;
$encMinimal['estilo_ticket'] = 'minimalista';
$rawMinimal = nuviConstruirTicketEscPos($datosVentaMock, ['encabezado' => $encMinimal]);
if (strpos($rawMinimal, '. . . . .') === false
    || strpos($rawMinimal, "\x1B!\x08Abarrotes El Sol") === false
    || strpos($rawMinimal, "\x1B*") !== false
) {
    fwrite(STDERR, "Estilo minimalista en ESC/POS debe usar puntos '. .' y título compacto.\n");
    exit(1);
}

$encClasico = $encBase;
$encClasico['estilo_ticket'] = 'clasico';
$rawClasico = nuviConstruirTicketEscPos($datosVentaMock, ['encabezado' => $encClasico]);
if (strpos($rawClasico, str_repeat('-', 42)) === false || strpos($rawClasico, "\x1B*") !== false) {
    fwrite(STDERR, "Estilo clasico en ESC/POS debe usar guiones '-' y sin mariposa.\n");
    exit(1);
}

// 5. Endpoint guardar_identidad_negocio protegido por rol + CSRF.
$guardarSrc = file_get_contents(__DIR__ . '/../guardar_identidad_negocio.php');
if ($guardarSrc === false
    || strpos($guardarSrc, "tienePermiso(['admin'])") === false
    || strpos($guardarSrc, 'nuviRequerirCsrf()') === false
) {
    fwrite(STDERR, "guardar_identidad_negocio.php debe exigir rol admin y CSRF.\n");
    exit(1);
}

// 6. Correcciones de rutas y respaldo en scripts de VM/servidor.
$httpsScript = file_get_contents(__DIR__ . '/../tools/instalar_https_local_nuvi.sh');
if ($httpsScript === false || strpos($httpsScript, '$WEB_DIR/Tienda') !== false || strpos($httpsScript, 'APP_DIR="$ROOT_DIR"') === false) {
    fwrite(STDERR, "tools/instalar_https_local_nuvi.sh debe detectar ROOT_DIR dinámicamente.\n");
    exit(1);
}
$backupScript = file_get_contents(__DIR__ . '/../tools/instalar_respaldo_local.sh');
if ($backupScript === false || strpos($backupScript, 'NUVI_LOCAL_PHP') === false) {
    fwrite(STDERR, "tools/instalar_respaldo_local.sh debe autogenerar backup.local.env desde local.php.\n");
    exit(1);
}

// 7. Manifest dinámico, manifest genérico y caja de emergencia con nombre configurable.
$manifestPhp = file_get_contents(__DIR__ . '/../manifest.php');
if ($manifestPhp === false || strpos($manifestPhp, 'nuviObtenerIdentidadNegocio') === false) {
    fwrite(STDERR, "manifest.php debe consultar nuviObtenerIdentidadNegocio().\n");
    exit(1);
}
$manifestStatic = file_get_contents(__DIR__ . '/../manifest.webmanifest');
if ($manifestStatic === false || stripos($manifestStatic, 'Miscelánea Nuvi') !== false) {
    fwrite(STDERR, "manifest.webmanifest debe ser genérico.\n");
    exit(1);
}
$appHeaderSrc = file_get_contents(__DIR__ . '/../app_header.php');
$offlineHtml = file_get_contents(__DIR__ . '/../offline.html');
$cajaJs = file_get_contents(__DIR__ . '/../js/caja-emergencia.js');
if ($appHeaderSrc === false || strpos($appHeaderSrc, 'href="manifest.php"') === false
    || strpos($appHeaderSrc, 'nuvi_identidad_nombre') === false
    || $offlineHtml === false || strpos($offlineHtml, 'id="titulo-emergencia"') === false
    || $cajaJs === false || strpos($cajaJs, 'nuvi_identidad_nombre') === false
) {
    fwrite(STDERR, "Falta integración de identidad PWA y Caja de emergencia.\n");
    exit(1);
}

echo "OK: identidad del negocio, validación de logos, tickets dinámicos, PWA y scripts portables.\n";
