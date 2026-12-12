<?php
/**
 * Detección y reparación segura del esquema de la tabla `pos_scores`.
 * Evita errores "Unknown column 'producto_id'" en instalaciones antiguas
 * donde la tabla tenía `id_producto` o el esquema legado `(user_id, product_key, score)`.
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
        foreach (['id_usuario', 'user_id', 'usuario_id'] as $candidato) {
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

if (!function_exists('nuviDefinicionTablaPosScoresEstandar')) {
    function nuviDefinicionTablaPosScoresEstandar(string $nombreTabla = 'pos_scores'): string
    {
        return "CREATE TABLE IF NOT EXISTS `{$nombreTabla}` (
            id INT AUTO_INCREMENT PRIMARY KEY,
            id_usuario INT NOT NULL,
            producto_id INT NOT NULL,
            score DECIMAL(12,2) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY usuario_producto (id_usuario, producto_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    }
}

if (!function_exists('nuviRepararTablaPosScores')) {
    function nuviRepararTablaPosScores(mysqli $conexion): array
    {
        $cambios = [];
        $cols = nuviColumnasPosScores($conexion);

        if ($cols === null) {
            if (!mysqli_query($conexion, nuviDefinicionTablaPosScoresEstandar('pos_scores'))) {
                throw new RuntimeException('No se pudo crear pos_scores: ' . mysqli_error($conexion));
            }
            return ['✓ Tabla pos_scores creada con el esquema estándar.'];
        }

        $tieneColumnasEstandar = isset($cols['id'], $cols['id_usuario'], $cols['producto_id'], $cols['score']);
        $tieneColumnasLegadas = isset($cols['user_id']) || isset($cols['usuario_id']) || isset($cols['product_key']) || isset($cols['id_producto']);
        $resIndice = mysqli_query($conexion, "SHOW INDEX FROM pos_scores WHERE Key_name = 'usuario_producto'");
        $tieneIndiceUnico = $resIndice && mysqli_num_rows($resIndice) > 0;

        if ($tieneColumnasEstandar && !$tieneColumnasLegadas && $tieneIndiceUnico) {
            return ['✓ Tabla pos_scores ya tenía el esquema esperado.'];
        }

        // Reconstrucción atómica en tabla nueva: soporta cualquier esquema previo
        // (incluido user_id + product_key sin columna id, o columnas parciales).
        mysqli_query($conexion, 'DROP TABLE IF EXISTS pos_scores_nueva');
        if (!mysqli_query($conexion, nuviDefinicionTablaPosScoresEstandar('pos_scores_nueva'))) {
            throw new RuntimeException('No se pudo crear pos_scores_nueva: ' . mysqli_error($conexion));
        }

        $exprUid = '1';
        if (isset($cols['user_id'], $cols['id_usuario'])) {
            $exprUid = 'CASE WHEN `user_id` > 0 THEN `user_id` ELSE `id_usuario` END';
        } elseif (isset($cols['id_usuario'])) {
            $exprUid = '`id_usuario`';
        } elseif (isset($cols['user_id'])) {
            $exprUid = '`user_id`';
        } elseif (isset($cols['usuario_id'])) {
            $exprUid = '`usuario_id`';
        }

        $exprScore = '0';
        foreach (['score', 'puntos', 'conteo', 'cantidad'] as $candScore) {
            if (isset($cols[$candScore])) {
                $exprScore = "`{$candScore}`";
                break;
            }
        }

        $migrados = 0;
        try {
            $resProductos = mysqli_query($conexion, "SHOW TABLES LIKE 'productos'");
            $hayProductos = $resProductos && mysqli_num_rows($resProductos) > 0;

            if (isset($cols['product_key']) && $hayProductos) {
                $exprKey = isset($cols['producto_id'])
                    ? "COALESCE(NULLIF(CAST(`producto_id` AS CHAR), '0'), TRIM(CAST(`product_key` AS CHAR)))"
                    : 'TRIM(CAST(`product_key` AS CHAR))';
                $sqlMigrar = "INSERT INTO pos_scores_nueva (id_usuario, producto_id, score)
                    SELECT src.uid, p.id, SUM(src.sc)
                    FROM (
                        SELECT {$exprUid} AS uid,
                               {$exprKey} AS pkey,
                               GREATEST(COALESCE({$exprScore}, 0), 0) AS sc
                        FROM pos_scores
                    ) src
                    INNER JOIN productos p
                        ON (src.pkey REGEXP '^[0-9]+$' AND p.id = CAST(src.pkey AS UNSIGNED))
                        OR p.codigo_barras = CONVERT(src.pkey USING utf8mb4)
                    WHERE src.uid > 0 AND src.sc > 0 AND src.pkey <> ''
                    GROUP BY src.uid, p.id";
                if (mysqli_query($conexion, $sqlMigrar)) {
                    $migrados = (int) mysqli_affected_rows($conexion);
                }
            } else {
                $colProd = isset($cols['producto_id']) ? 'producto_id' : (isset($cols['id_producto']) ? 'id_producto' : null);
                if ($colProd !== null) {
                    $sqlMigrar = "INSERT INTO pos_scores_nueva (id_usuario, producto_id, score)
                        SELECT src.uid, src.pid, SUM(src.sc)
                        FROM (
                            SELECT {$exprUid} AS uid,
                                   `{$colProd}` AS pid,
                                   GREATEST(COALESCE({$exprScore}, 0), 0) AS sc
                            FROM pos_scores
                        ) src
                        WHERE src.uid > 0 AND src.pid > 0 AND src.sc > 0
                        GROUP BY src.uid, src.pid";
                    if (mysqli_query($conexion, $sqlMigrar)) {
                        $migrados = (int) mysqli_affected_rows($conexion);
                    }
                }
            }
        } catch (Throwable $errorMigracion) {
            error_log('nuviRepararTablaPosScores migración parcial: ' . $errorMigracion->getMessage());
            $cambios[] = '⚠ Datos previos de pos_scores no compatibles al 100%; se creó tabla limpia (' . $errorMigracion->getMessage() . ').';
        }

        mysqli_query($conexion, 'DROP TABLE IF EXISTS pos_scores_legacy_tmp');
        if (!mysqli_query($conexion, 'RENAME TABLE pos_scores TO pos_scores_legacy_tmp, pos_scores_nueva TO pos_scores')) {
            $errRename = mysqli_error($conexion);
            mysqli_query($conexion, 'DROP TABLE IF EXISTS pos_scores_nueva');
            throw new RuntimeException('No se pudo reemplazar pos_scores: ' . $errRename);
        }
        mysqli_query($conexion, 'DROP TABLE IF EXISTS pos_scores_legacy_tmp');

        $cambios[] = "✓ Tabla pos_scores reconstruida con el esquema estándar (filas conservadas: {$migrados}).";
        return $cambios;
    }
}
