<?php
/**
 * Detección y reparación segura del esquema de la tabla `pos_scores`.
 * Evita errores "Unknown column 'producto_id'" en instalaciones antiguas
 * donde la tabla tenía `id_producto` u otro nombre equivalente.
 */

if (!function_exists('nuviColumnasPosScores')) {
    function nuviColumnasPosScores(mysqli $conexion): ?array
    {
        $resTabla = mysqli_query($conexion, "SHOW TABLES LIKE 'pos_scores'");
        if (!$resTabla || mysqli_num_rows($resTabla) === 0) {
            return null;
        }
        $cols = [];
        $resCols = mysqli_query($conexion, 'SHOW COLUMNS FROM pos_scores');
        if (!$resCols) {
            return null;
        }
        while ($fila = mysqli_fetch_assoc($resCols)) {
            $cols[(string) $fila['Field']] = $fila;
        }
        return $cols;
    }
}

if (!function_exists('nuviEsquemaPosScores')) {
    function nuviEsquemaPosScores(mysqli $conexion): ?array
    {
        $cols = nuviColumnasPosScores($conexion);
        if (!$cols) {
            return null;
        }

        $colUsuario = null;
        foreach (['id_usuario', 'usuario_id'] as $candidato) {
            if (isset($cols[$candidato])) {
                $colUsuario = $candidato;
                break;
            }
        }

        $colProducto = null;
        foreach (['producto_id', 'id_producto'] as $candidato) {
            if (isset($cols[$candidato])) {
                $colProducto = $candidato;
                break;
            }
        }

        $colScore = null;
        foreach (['score', 'puntos', 'conteo', 'cantidad'] as $candidato) {
            if (isset($cols[$candidato])) {
                $colScore = $candidato;
                break;
            }
        }

        if ($colUsuario === null || $colProducto === null || $colScore === null) {
            return null;
        }

        return [
            'usuario' => $colUsuario,
            'producto' => $colProducto,
            'score' => $colScore,
        ];
    }
}

if (!function_exists('nuviRepararTablaPosScores')) {
    function nuviRepararTablaPosScores(mysqli $conexion): array
    {
        $cambios = [];
        $cols = nuviColumnasPosScores($conexion);

        if ($cols === null) {
            $sqlCrear = "CREATE TABLE IF NOT EXISTS pos_scores (
                id INT AUTO_INCREMENT PRIMARY KEY,
                id_usuario INT NOT NULL,
                producto_id INT NOT NULL,
                score DECIMAL(12,2) NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY usuario_producto (id_usuario, producto_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
            if (!mysqli_query($conexion, $sqlCrear)) {
                throw new RuntimeException('No se pudo crear pos_scores: ' . mysqli_error($conexion));
            }
            $cambios[] = '✓ Tabla pos_scores creada con el esquema estándar.';
            return $cambios;
        }

        if (!isset($cols['id_usuario']) && isset($cols['usuario_id'])) {
            if (!mysqli_query($conexion, 'ALTER TABLE pos_scores CHANGE COLUMN usuario_id id_usuario INT NOT NULL')) {
                throw new RuntimeException('No se pudo renombrar usuario_id en pos_scores: ' . mysqli_error($conexion));
            }
            $cambios[] = '✓ Columna usuario_id renombrada a id_usuario en pos_scores.';
            $cols = nuviColumnasPosScores($conexion) ?? $cols;
        } elseif (!isset($cols['id_usuario'])) {
            if (!mysqli_query($conexion, 'ALTER TABLE pos_scores ADD COLUMN id_usuario INT NOT NULL DEFAULT 1')) {
                throw new RuntimeException('No se pudo agregar id_usuario en pos_scores: ' . mysqli_error($conexion));
            }
            $cambios[] = '✓ Columna id_usuario agregada en pos_scores.';
            $cols = nuviColumnasPosScores($conexion) ?? $cols;
        }

        if (!isset($cols['producto_id']) && isset($cols['id_producto'])) {
            if (!mysqli_query($conexion, 'ALTER TABLE pos_scores CHANGE COLUMN id_producto producto_id INT NOT NULL')) {
                throw new RuntimeException('No se pudo renombrar id_producto en pos_scores: ' . mysqli_error($conexion));
            }
            $cambios[] = '✓ Columna id_producto renombrada a producto_id en pos_scores.';
            $cols = nuviColumnasPosScores($conexion) ?? $cols;
        } elseif (!isset($cols['producto_id'])) {
            if (!mysqli_query($conexion, 'ALTER TABLE pos_scores ADD COLUMN producto_id INT NOT NULL DEFAULT 0')) {
                throw new RuntimeException('No se pudo agregar producto_id en pos_scores: ' . mysqli_error($conexion));
            }
            $cambios[] = '✓ Columna producto_id agregada en pos_scores.';
            $cols = nuviColumnasPosScores($conexion) ?? $cols;
        }

        if (!isset($cols['score'])) {
            $origenScore = null;
            foreach (['puntos', 'conteo', 'cantidad'] as $candidato) {
                if (isset($cols[$candidato])) {
                    $origenScore = $candidato;
                    break;
                }
            }
            if ($origenScore !== null) {
                if (!mysqli_query($conexion, "ALTER TABLE pos_scores CHANGE COLUMN `{$origenScore}` score DECIMAL(12,2) NOT NULL DEFAULT 0")) {
                    throw new RuntimeException("No se pudo renombrar {$origenScore} a score en pos_scores: " . mysqli_error($conexion));
                }
                $cambios[] = "✓ Columna {$origenScore} renombrada a score en pos_scores.";
            } else {
                if (!mysqli_query($conexion, 'ALTER TABLE pos_scores ADD COLUMN score DECIMAL(12,2) NOT NULL DEFAULT 0')) {
                    throw new RuntimeException('No se pudo agregar score en pos_scores: ' . mysqli_error($conexion));
                }
                $cambios[] = '✓ Columna score agregada en pos_scores.';
            }
        }

        $resIndice = mysqli_query($conexion, "SHOW INDEX FROM pos_scores WHERE Key_name = 'usuario_producto'");
        if (!$resIndice || mysqli_num_rows($resIndice) === 0) {
            // Consolidar posibles duplicados antes de crear la clave única.
            mysqli_query(
                $conexion,
                'DELETE p1 FROM pos_scores p1
                 INNER JOIN pos_scores p2
                 WHERE p1.id_usuario = p2.id_usuario
                   AND p1.producto_id = p2.producto_id
                   AND p1.id < p2.id'
            );
            if (!mysqli_query($conexion, 'ALTER TABLE pos_scores ADD UNIQUE KEY usuario_producto (id_usuario, producto_id)')) {
                $cambios[] = '⚠ No se pudo crear índice usuario_producto: ' . mysqli_error($conexion);
            } else {
                $cambios[] = '✓ Índice único usuario_producto creado en pos_scores.';
            }
        }

        if (!$cambios) {
            $cambios[] = '✓ Tabla pos_scores ya tenía el esquema esperado.';
        }

        return $cambios;
    }
}
