<?php
declare(strict_types=1);

require_once __DIR__ . '/../csrf_utils.php';
require_once __DIR__ . '/../pos_scores_utils.php';

$_SESSION = [];
$token = nuviTokenCsrf();
if (strlen($token) !== 64) {
    fwrite(STDERR, "Token CSRF inválido.\n");
    exit(1);
}

$_SERVER['HTTP_X_NUVI_CSRF'] = $token;
if (!nuviValidarCsrfToken()) {
    fwrite(STDERR, "Debe aceptar HTTP_X_NUVI_CSRF válido.\n");
    exit(1);
}

unset($_SERVER['HTTP_X_NUVI_CSRF']);
$_POST['csrf_token'] = $token;
if (!nuviValidarCsrfToken()) {
    fwrite(STDERR, "Debe aceptar csrf_token por POST.\n");
    exit(1);
}

$_POST['csrf_token'] = 'invalido';
if (nuviValidarCsrfToken()) {
    fwrite(STDERR, "Debe rechazar token CSRF inválido.\n");
    exit(1);
}
unset($_POST['csrf_token']);

// Verificar protección CSRF en los endpoints críticos endurecidos.
$endpointsJson = [
    'actualizar_inventario.php' => 'nuviRequerirCsrf()',
    'actualizar_corte.php' => 'nuviRequerirCsrf()',
    'guardar_terminal_pago.php' => 'nuviRequerirCsrf()',
    'guardar_config_impresora.php' => 'nuviRequerirCsrf()',
    'probar_impresora_ticket.php' => 'nuviRequerirCsrf()',
    'imprimir_lista_surtido.php' => 'nuviRequerirCsrf()',
    'guardar_corte.php' => 'nuviRequerirCsrfFormulario(',
];

foreach ($endpointsJson as $archivo => $firma) {
    $contenido = file_get_contents(__DIR__ . '/../' . $archivo);
    if ($contenido === false || strpos($contenido, $firma) === false) {
        fwrite(STDERR, "Falta verificación CSRF ({$firma}) en {$archivo}.\n");
        exit(1);
    }
}

// Verificar que los formularios/llamadores envían el token.
$corteCaja = file_get_contents(__DIR__ . '/../corte_caja.php');
if ($corteCaja === false || strpos($corteCaja, 'name="csrf_token"') === false) {
    fwrite(STDERR, "corte_caja.php debe incluir input oculto csrf_token.\n");
    exit(1);
}

foreach (['consultar_cortes.php', 'configurar_terminal.php', 'consultar_productos.php', 'js/buscar_productos.js'] as $llamador) {
    $contenido = file_get_contents(__DIR__ . '/../' . $llamador);
    if ($contenido === false || strpos($contenido, 'X-Nuvi-CSRF') === false) {
        fwrite(STDERR, "Falta encabezado X-Nuvi-CSRF en {$llamador}.\n");
        exit(1);
    }
}

// Verificar soporte de "Por completar" y paginación en Inventario.
$apiBuscar = file_get_contents(__DIR__ . '/../api/buscar_productos.php');
foreach (['por_completar', 'paginar', 'total_paginas', 'ORDER BY id DESC'] as $marcador) {
    if ($apiBuscar === false || strpos($apiBuscar, $marcador) === false) {
        fwrite(STDERR, "Falta '{$marcador}' en api/buscar_productos.php.\n");
        exit(1);
    }
}

$invHtml = file_get_contents(__DIR__ . '/../consultar_productos.php');
$invJs = file_get_contents(__DIR__ . '/../js/buscar_productos.js');
foreach (['btnPorCompletar', 'avisoPorCompletar', 'paginacionInventario'] as $idDom) {
    if ($invHtml === false || strpos($invHtml, $idDom) === false) {
        fwrite(STDERR, "Falta #{$idDom} en consultar_productos.php.\n");
        exit(1);
    }
    if ($invJs === false || strpos($invJs, $idDom) === false) {
        fwrite(STDERR, "Falta manejo de {$idDom} en js/buscar_productos.js.\n");
        exit(1);
    }
}

// Verificar pos_scores_utils, librería local html5-qrcode y POS modularizado.
if (!function_exists('nuviEsquemaPosScores') || !function_exists('nuviRepararTablaPosScores')) {
    fwrite(STDERR, "Faltan helpers en pos_scores_utils.php.\n");
    exit(1);
}
$posScoresUtils = file_get_contents(__DIR__ . '/../pos_scores_utils.php');
if ($posScoresUtils === false
    || strpos($posScoresUtils, 'user_id') === false
    || strpos($posScoresUtils, 'product_key') === false
    || strpos($posScoresUtils, 'p1.id < p2.id') !== false
) {
    fwrite(STDERR, "pos_scores_utils.php debe migrar user_id/product_key sin asumir columna id previa.\n");
    exit(1);
}
$qrcodePath = __DIR__ . '/../js/html5-qrcode.min.js';
if (!is_file($qrcodePath) || filesize($qrcodePath) < 100000) {
    fwrite(STDERR, "Falta js/html5-qrcode.min.js válido.\n");
    exit(1);
}
$tamPos = filesize(__DIR__ . '/../punto_de_venta.php');
if ($tamPos === false || $tamPos >= 40000) {
    fwrite(STDERR, "punto_de_venta.php debería quedar modularizado (<40 KB).\n");
    exit(1);
}

// Verificar contraste oscuro en avisos de inventario, scripts sin datos personales e instalador Windows v1.3.0.
foreach (['html.nuvi-tema-oscuro #avisoStockNegativo', 'html.nuvi-tema-oscuro #avisoPorCompletar'] as $reglaOscura) {
    if (strpos($invHtml, $reglaOscura) === false) {
        fwrite(STDERR, "Falta regla de tema oscuro {$reglaOscura} en consultar_productos.php.\n");
        exit(1);
    }
}
foreach (['tools/optimizar_servidor_ubuntu.sh', 'tools/desplegar_servidor.sh'] as $scriptPublico) {
    $contenidoScript = file_get_contents(__DIR__ . '/../' . $scriptPublico);
    if ($contenidoScript === false
        || stripos($contenidoScript, 'cristian') !== false
        || strpos($contenidoScript, '192.168.1.100') !== false
    ) {
        fwrite(STDERR, "El script público {$scriptPublico} no debe contener datos personales o IP fija.\n");
        exit(1);
    }
}
$iss = file_get_contents(__DIR__ . '/../installer/windows/setup_POS_nuvi.iss');
if ($iss === false || preg_match('/^AppVersion=\d+\.\d+\.\d+/m', $iss) !== 1) {
    fwrite(STDERR, "installer/windows/setup_POS_nuvi.iss debe definir AppVersion semver.\n");
    exit(1);
}

$readme = file_get_contents(__DIR__ . '/../README.md');
foreach ([
    'releases/latest/download/setup_POS_nuvi.exe',
    'releases/latest/download/tienda-nuvi-linux.tar.gz',
    'documentacion/INSTALACION_RAPIDA.md',
] as $enlaceEsperado) {
    if ($readme === false || strpos($readme, $enlaceEsperado) === false) {
        fwrite(STDERR, "README.md debe enlazar a {$enlaceEsperado}.\n");
        exit(1);
    }
}
if (!is_file(__DIR__ . '/../documentacion/INSTALACION_RAPIDA.md') || !is_file(__DIR__ . '/../.github/release.yml')) {
    fwrite(STDERR, "Faltan documentacion/INSTALACION_RAPIDA.md o .github/release.yml.\n");
    exit(1);
}

echo "OK: CSRF unificado, filtro Por completar, paginación, html5-qrcode local, tema oscuro, instaladores y POS modular.\n";
