<?php
header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: no-cache');

$nombre = 'Tienda Nuvi POS';
$descripcion = 'Punto de venta e inventario.';

try {
    require_once __DIR__ . '/identidad_negocio_utils.php';
    $identidad = nuviObtenerIdentidadNegocio();
    $nombreConfig = trim((string) ($identidad['nombre'] ?? ''));
    if ($nombreConfig !== '') {
        $nombre = $nombreConfig;
    }
    $eslogan = trim((string) ($identidad['eslogan'] ?? ''));
    $descripcion = $eslogan !== ''
        ? $eslogan
        : ('Punto de venta e inventario · ' . $nombre);
} catch (Throwable $error) {
    error_log('Nuvi manifest: ' . $error->getMessage());
}

$nombreCorto = function_exists('mb_substr')
    ? trim((string) mb_substr($nombre, 0, 18, 'UTF-8'))
    : trim((string) substr($nombre, 0, 18));
if ($nombreCorto === '') {
    $nombreCorto = 'Nuvi POS';
}

echo json_encode([
    'id' => './',
    'name' => $nombre,
    'short_name' => $nombreCorto,
    'description' => $descripcion,
    'lang' => 'es-MX',
    'start_url' => './punto_de_venta.php',
    'scope' => './',
    'display' => 'standalone',
    'background_color' => '#0f172a',
    'theme_color' => '#0f766e',
    'orientation' => 'any',
    'icons' => [
        [
            'src' => 'assets/nuvi-pwa-192.png',
            'sizes' => '192x192',
            'type' => 'image/png',
            'purpose' => 'any',
        ],
        [
            'src' => 'assets/nuvi-pwa-512.png',
            'sizes' => '512x512',
            'type' => 'image/png',
            'purpose' => 'any maskable',
        ],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
