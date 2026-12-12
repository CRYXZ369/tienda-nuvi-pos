<?php
/**
 * Validación y generación de códigos provisionales para Venta Libre.
 */

if (!function_exists('nuviValidarDatosVentaLibre')) {
    /**
     * Valida los datos de un producto provisional registrado desde Venta Libre.
     *
     * @param array<string, mixed> $entrada
     * @return array{precio_venta: float, nombre: string, codigo_barras: string}
     */
    function nuviValidarDatosVentaLibre(array $entrada, int $maxCodigo = 20): array
    {
        $maxCodigo = max(12, min(80, $maxCodigo));

        $precioRaw = str_replace(',', '.', trim((string) ($entrada['precio_venta'] ?? $entrada['monto'] ?? '')));
        if ($precioRaw === '' || !is_numeric($precioRaw)) {
            throw new InvalidArgumentException('Indica un monto de venta válido mayor a cero.');
        }
        $precio = (float) $precioRaw;
        if (!is_finite($precio) || $precio <= 0 || $precio > 999999.99) {
            throw new InvalidArgumentException('El monto debe ser mayor a $0.00 y menor o igual a $999,999.99.');
        }
        $precio = round($precio, 2);
        if ($precio <= 0) {
            throw new InvalidArgumentException('El monto de venta debe ser mayor a $0.00.');
        }

        $nombre = preg_replace('/\s+/u', ' ', trim((string) ($entrada['nombre'] ?? '')));
        if ($nombre === null || $nombre === '') {
            throw new InvalidArgumentException('Escribe un nombre provisional para el producto.');
        }
        $nombre = function_exists('mb_substr')
            ? mb_substr($nombre, 0, 100, 'UTF-8')
            : substr($nombre, 0, 100);

        $codigo = trim((string) ($entrada['codigo_barras'] ?? ''));
        if ($codigo !== '') {
            if (strlen($codigo) > $maxCodigo || preg_match('/^[\x21-\x7E]+$/', $codigo) !== 1) {
                throw new InvalidArgumentException("El código de barras debe tener hasta {$maxCodigo} caracteres visibles y sin espacios.");
            }
        }

        return [
            'precio_venta' => $precio,
            'nombre' => $nombre,
            'codigo_barras' => $codigo,
        ];
    }
}

if (!function_exists('nuviGenerarCodigoVentaLibre')) {
    /**
     * Genera un código provisional único compatible con VARCHAR(20):
     * prefijo VL + fecha YYMMDD + 4 dígitos hexadecimales (12 caracteres).
     */
    function nuviGenerarCodigoVentaLibre(): string
    {
        return 'VL' . date('ymd') . strtoupper(bin2hex(random_bytes(2)));
    }
}

if (!function_exists('nuviLimiteCodigoBarrasProductos')) {
    function nuviLimiteCodigoBarrasProductos(mysqli $conexion): int
    {
        $res = @mysqli_query($conexion, "SHOW COLUMNS FROM productos LIKE 'codigo_barras'");
        $col = $res instanceof mysqli_result ? mysqli_fetch_assoc($res) : null;
        $tipo = strtolower((string) ($col['Type'] ?? ''));
        if (preg_match('/varchar\((\d+)\)/', $tipo, $m) === 1) {
            return max(20, min(80, (int) $m[1]));
        }
        return 20;
    }
}
