<?php
if (PHP_SAPI !== 'cli') {
    exit(1);
}

require_once __DIR__ . '/../venta_libre_utils.php';

// 1. Casos válidos (coma decimal, espacios múltiples, código opcional)
$uno = nuviValidarDatosVentaLibre([
    'precio_venta' => '18,50',
    'nombre' => "  Galletas   nuevas \n chocolate  ",
    'codigo_barras' => '',
]);
if ($uno['precio_venta'] !== 18.5 || $uno['nombre'] !== 'Galletas nuevas chocolate' || $uno['codigo_barras'] !== '') {
    throw new RuntimeException('Validación incorrecta para venta libre con coma y sin código.');
}

$dos = nuviValidarDatosVentaLibre([
    'monto' => '25.00',
    'nombre' => 'Dulce provisional',
    'codigo_barras' => '7501055300075',
], 20);
if ($dos['precio_venta'] !== 25.0 || $dos['codigo_barras'] !== '7501055300075') {
    throw new RuntimeException('Validación incorrecta para venta libre con código.');
}

// 2. Casos inválidos
$invalidos = [
    ['precio_venta' => '0', 'nombre' => 'Producto', 'codigo_barras' => ''],
    ['precio_venta' => '-10', 'nombre' => 'Producto', 'codigo_barras' => ''],
    ['precio_venta' => 'abc', 'nombre' => 'Producto', 'codigo_barras' => ''],
    ['precio_venta' => '1000000', 'nombre' => 'Producto', 'codigo_barras' => ''],
    ['precio_venta' => '10', 'nombre' => '   ', 'codigo_barras' => ''],
    ['precio_venta' => '10', 'nombre' => 'Producto', 'codigo_barras' => '123 456'],
    ['precio_venta' => '10', 'nombre' => 'Producto', 'codigo_barras' => str_repeat('9', 21)],
];
foreach ($invalidos as $idx => $caso) {
    $fallo = false;
    try {
        nuviValidarDatosVentaLibre($caso, 20);
    } catch (InvalidArgumentException $error) {
        $fallo = true;
    }
    if (!$fallo) {
        throw new RuntimeException("Se aceptó un caso inválido en índice {$idx}.");
    }
}

// 3. Generador de código provisional
$codigos = [];
for ($i = 0; $i < 10; $i++) {
    $codigo = nuviGenerarCodigoVentaLibre();
    if (!preg_match('/^VL\d{6}[0-9A-F]{4}$/', $codigo) || strlen($codigo) > 20) {
        throw new RuntimeException("Código generado inválido: {$codigo}");
    }
    $codigos[$codigo] = true;
}
if (count($codigos) < 5) {
    throw new RuntimeException('El generador de códigos provisionales tuvo colisiones inesperadas.');
}

echo "OK: validación de Venta Libre y generación de código provisional.\n";
