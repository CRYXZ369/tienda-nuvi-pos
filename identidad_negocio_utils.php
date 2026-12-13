<?php
/**
 * Identidad del negocio configurable para encabezado, pantalla de acceso,
 * tickets impresos en navegador y tickets térmicos ESC/POS.
 */

if (!function_exists('nuviIdentidadTextoCorto')) {
    function nuviIdentidadTextoCorto(string $texto, int $limite): string
    {
        $limpio = preg_replace('/[\r\n\t]+/u', ' ', trim($texto)) ?? '';
        $limpio = preg_replace('/\s+/u', ' ', $limpio) ?? '';
        return function_exists('mb_substr')
            ? mb_substr($limpio, 0, $limite, 'UTF-8')
            : substr($limpio, 0, $limite);
    }
}

if (!function_exists('nuviIdentidadPredeterminada')) {
    function nuviIdentidadPredeterminada(): array
    {
        $identidad = [
            'nombre' => 'Tienda Nuvi',
            'eslogan' => 'Punto de venta e inventario',
            'ubicacion' => '',
            'telefono' => '',
            'rfc' => '',
            'horario' => '',
            'leyenda_ticket' => '¡Gracias por su compra!',
            'estilo_ticket' => 'clasico',
            'icono_emoji' => '',
            'logo_data_uri' => '',
            'mostrar_icono_termico' => false,
            'mostrar_mariposa_termica' => false,
        ];

        $archivoLocal = __DIR__ . '/config/ticket.local.php';
        if (is_file($archivoLocal)) {
            $local = @require $archivoLocal;
            if (is_array($local)) {
                if (!empty($local['nombre']) && is_scalar($local['nombre'])) {
                    $identidad['nombre'] = nuviIdentidadTextoCorto((string) $local['nombre'], 80) ?: $identidad['nombre'];
                }
                if (isset($local['direccion']) && is_scalar($local['direccion'])) {
                    $identidad['ubicacion'] = nuviIdentidadTextoCorto((string) $local['direccion'], 180);
                } elseif (isset($local['ubicacion']) && is_scalar($local['ubicacion'])) {
                    $identidad['ubicacion'] = nuviIdentidadTextoCorto((string) $local['ubicacion'], 180);
                }
                if (isset($local['telefono']) && is_scalar($local['telefono'])) {
                    $identidad['telefono'] = nuviIdentidadTextoCorto((string) $local['telefono'], 40);
                }
                if (isset($local['leyenda']) && is_scalar($local['leyenda'])) {
                    $identidad['leyenda_ticket'] = nuviIdentidadTextoCorto((string) $local['leyenda'], 160);
                }
            }
        }

        return $identidad;
    }
}

if (!function_exists('nuviValidarLogoDataUri')) {
    function nuviValidarLogoDataUri(string $valor): string
    {
        $valor = trim($valor);
        if ($valor === '') {
            return '';
        }

        if (!preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,([A-Za-z0-9+\/=\r\n]+)$/i', $valor, $coincidencia)) {
            throw new InvalidArgumentException('La foto del negocio debe ser PNG, JPG o WEBP.');
        }

        $binario = base64_decode(str_replace(["\r", "\n"], '', $coincidencia[2]), true);
        if ($binario === false || strlen($binario) === 0 || strlen($binario) > 350000) {
            throw new InvalidArgumentException('La foto del negocio supera el tamaño máximo permitido (350 KB).');
        }

        if (function_exists('getimagesizefromstring')) {
            $info = @getimagesizefromstring($binario);
            if (!is_array($info) || !in_array($info[2] ?? 0, [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
                throw new InvalidArgumentException('El archivo de logo no es una imagen válida (PNG, JPG o WEBP).');
            }
        }

        $mime = strtolower($coincidencia[1]) === 'jpg' ? 'jpeg' : strtolower($coincidencia[1]);
        return 'data:image/' . $mime . ';base64,' . base64_encode($binario);
    }
}

if (!function_exists('nuviIdentidadNormalizar')) {
    function nuviIdentidadNormalizar(array $datos): array
    {
        $base = nuviIdentidadPredeterminada();
        $nombre = nuviIdentidadTextoCorto((string) ($datos['nombre'] ?? ''), 80);
        if ($nombre === '') {
            throw new InvalidArgumentException('Escribe el nombre de tu negocio.');
        }

        $estilo = strtolower(trim((string) ($datos['estilo_ticket'] ?? 'clasico')));
        if (!in_array($estilo, ['clasico', 'moderno', 'minimalista'], true)) {
            $estilo = 'clasico';
        }

        $icono = nuviIdentidadTextoCorto((string) ($datos['icono_emoji'] ?? ''), 16);
        $logo = nuviValidarLogoDataUri((string) ($datos['logo_data_uri'] ?? ''));

        $ubicacionRaw = $datos['ubicacion'] ?? ($datos['direccion'] ?? $base['ubicacion']);
        $leyendaRaw = $datos['leyenda_ticket'] ?? ($datos['leyenda'] ?? $base['leyenda_ticket']);
        $mostrarIconoTermico = array_key_exists('mostrar_icono_termico', $datos)
            ? !empty($datos['mostrar_icono_termico'])
            : !empty($datos['mostrar_mariposa_termica']);

        return [
            'nombre' => $nombre,
            'eslogan' => nuviIdentidadTextoCorto((string) ($datos['eslogan'] ?? ''), 100),
            'ubicacion' => nuviIdentidadTextoCorto((string) $ubicacionRaw, 180),
            'telefono' => nuviIdentidadTextoCorto((string) ($datos['telefono'] ?? ''), 40),
            'rfc' => nuviIdentidadTextoCorto((string) ($datos['rfc'] ?? ''), 30),
            'horario' => nuviIdentidadTextoCorto((string) ($datos['horario'] ?? ''), 80),
            'leyenda_ticket' => nuviIdentidadTextoCorto((string) $leyendaRaw, 160),
            'estilo_ticket' => $estilo,
            'icono_emoji' => $icono,
            'logo_data_uri' => $logo,
            'mostrar_icono_termico' => $mostrarIconoTermico,
            'mostrar_mariposa_termica' => $mostrarIconoTermico,
        ];
    }
}

if (!function_exists('nuviIdentidadAsegurarTabla')) {
    function nuviIdentidadAsegurarTabla(mysqli $conexion): bool
    {
        static $listo = null;
        if ($listo !== null) {
            return $listo;
        }
        $sql = "CREATE TABLE IF NOT EXISTS configuracion_negocio (
            id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            nombre VARCHAR(80) NOT NULL DEFAULT 'Tienda Nuvi',
            eslogan VARCHAR(100) NOT NULL DEFAULT '',
            ubicacion VARCHAR(180) NOT NULL DEFAULT '',
            telefono VARCHAR(40) NOT NULL DEFAULT '',
            rfc VARCHAR(30) NOT NULL DEFAULT '',
            horario VARCHAR(80) NOT NULL DEFAULT '',
            leyenda_ticket VARCHAR(160) NOT NULL DEFAULT '¡Gracias por su compra!',
            estilo_ticket VARCHAR(20) NOT NULL DEFAULT 'clasico',
            icono_emoji VARCHAR(16) NOT NULL DEFAULT '',
            logo_data_uri MEDIUMTEXT NULL,
            mostrar_mariposa_termica TINYINT(1) NOT NULL DEFAULT 0,
            id_usuario_actualizacion INT UNSIGNED DEFAULT NULL,
            actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $listo = mysqli_query($conexion, $sql) === true;
        if (!$listo) {
            error_log('Nuvi identidad: no se pudo preparar configuracion_negocio: ' . mysqli_error($conexion));
        }
        return $listo;
    }
}

if (!function_exists('nuviIdentidadCache')) {
    function &nuviIdentidadCache(): ?array
    {
        static $cache = null;
        return $cache;
    }
}

if (!function_exists('nuviObtenerIdentidadNegocio')) {
    function nuviObtenerIdentidadNegocio(?mysqli $conexion = null, bool $forzarRecarga = false): array
    {
        $cache =& nuviIdentidadCache();
        if (!$forzarRecarga && is_array($cache)) {
            return $cache;
        }

        $predeterminada = nuviIdentidadPredeterminada();
        if (!$conexion instanceof mysqli && isset($GLOBALS['conexion']) && $GLOBALS['conexion'] instanceof mysqli) {
            $conexion = $GLOBALS['conexion'];
        }
        if (!$conexion instanceof mysqli && is_file(__DIR__ . '/config/local.php')) {
            try {
                include_once __DIR__ . '/conexion.php';
                if (isset($GLOBALS['conexion']) && $GLOBALS['conexion'] instanceof mysqli) {
                    $conexion = $GLOBALS['conexion'];
                }
            } catch (Throwable $e) {
                $conexion = null;
            }
        }

        if (!$conexion instanceof mysqli) {
            $cache = $predeterminada;
            return $cache;
        }

        try {
            $resTabla = mysqli_query($conexion, "SHOW TABLES LIKE 'configuracion_negocio'");
            if (!$resTabla || mysqli_num_rows($resTabla) === 0) {
                $cache = $predeterminada;
                return $cache;
            }
            $res = mysqli_query(
                $conexion,
                'SELECT nombre, eslogan, ubicacion, telefono, rfc, horario, leyenda_ticket, estilo_ticket, icono_emoji, logo_data_uri, mostrar_mariposa_termica
                 FROM configuracion_negocio WHERE id = 1 LIMIT 1'
            );
            $fila = $res instanceof mysqli_result ? mysqli_fetch_assoc($res) : null;
            if (!$fila) {
                $cache = $predeterminada;
                return $cache;
            }
            $cache = nuviIdentidadNormalizar($fila);
            return $cache;
        } catch (Throwable $e) {
            error_log('nuviObtenerIdentidadNegocio: ' . $e->getMessage());
            $cache = $predeterminada;
            return $cache;
        }
    }
}

if (!function_exists('nuviGuardarIdentidadNegocio')) {
    function nuviGuardarIdentidadNegocio(mysqli $conexion, array $datos, int $idUsuario): array
    {
        if (!nuviIdentidadAsegurarTabla($conexion)) {
            throw new RuntimeException('No se pudo preparar la tabla de identidad del negocio.');
        }

        $identidad = nuviIdentidadNormalizar($datos);
        $sql = 'INSERT INTO configuracion_negocio
                (id, nombre, eslogan, ubicacion, telefono, rfc, horario, leyenda_ticket, estilo_ticket, icono_emoji, logo_data_uri, mostrar_mariposa_termica, id_usuario_actualizacion)
                VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    nombre = VALUES(nombre),
                    eslogan = VALUES(eslogan),
                    ubicacion = VALUES(ubicacion),
                    telefono = VALUES(telefono),
                    rfc = VALUES(rfc),
                    horario = VALUES(horario),
                    leyenda_ticket = VALUES(leyenda_ticket),
                    estilo_ticket = VALUES(estilo_ticket),
                    icono_emoji = VALUES(icono_emoji),
                    logo_data_uri = VALUES(logo_data_uri),
                    mostrar_mariposa_termica = VALUES(mostrar_mariposa_termica),
                    id_usuario_actualizacion = VALUES(id_usuario_actualizacion)';

        $stmt = mysqli_prepare($conexion, $sql);
        if (!$stmt) {
            throw new RuntimeException('No se pudo preparar el guardado de identidad.');
        }

        $mariposa = $identidad['mostrar_mariposa_termica'] ? 1 : 0;
        mysqli_stmt_bind_param(
            $stmt,
            'ssssssssssii',
            $identidad['nombre'],
            $identidad['eslogan'],
            $identidad['ubicacion'],
            $identidad['telefono'],
            $identidad['rfc'],
            $identidad['horario'],
            $identidad['leyenda_ticket'],
            $identidad['estilo_ticket'],
            $identidad['icono_emoji'],
            $identidad['logo_data_uri'],
            $mariposa,
            $idUsuario
        );
        if (!mysqli_stmt_execute($stmt)) {
            $err = mysqli_stmt_error($stmt);
            mysqli_stmt_close($stmt);
            throw new RuntimeException('No se pudo guardar la identidad del negocio: ' . $err);
        }
        mysqli_stmt_close($stmt);

        $cache =& nuviIdentidadCache();
        $cache = $identidad;
        return $identidad;
    }
}

if (!function_exists('nuviIdentidadConfigTicket')) {
    function nuviIdentidadConfigTicket(array $identidad): array
    {
        return [
            'nombre' => (string) ($identidad['nombre'] ?? 'Tienda Nuvi'),
            'eslogan' => (string) ($identidad['eslogan'] ?? ''),
            'direccion' => (string) ($identidad['ubicacion'] ?? ''),
            'ubicacion' => (string) ($identidad['ubicacion'] ?? ''),
            'telefono' => (string) ($identidad['telefono'] ?? ''),
            'rfc' => (string) ($identidad['rfc'] ?? ''),
            'horario' => (string) ($identidad['horario'] ?? ''),
            'leyenda' => (string) ($identidad['leyenda_ticket'] ?? '¡Gracias por su compra!'),
            'estilo_ticket' => (string) ($identidad['estilo_ticket'] ?? 'clasico'),
            'icono_emoji' => (string) ($identidad['icono_emoji'] ?? ''),
            'logo_data_uri' => (string) ($identidad['logo_data_uri'] ?? ''),
            'mostrar_icono_termico' => !empty($identidad['mostrar_icono_termico']) || !empty($identidad['mostrar_mariposa_termica']),
            'mostrar_mariposa_termica' => !empty($identidad['mostrar_icono_termico']) || !empty($identidad['mostrar_mariposa_termica']),
        ];
    }
}
