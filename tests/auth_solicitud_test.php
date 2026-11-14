<?php
session_start();
$_SESSION['id_usuario'] = 1;
require __DIR__ . '/../auth.php';

$casos = [
    [['HTTP_SEC_FETCH_MODE' => 'same-origin', 'HTTP_ACCEPT' => 'text/html,application/xhtml+xml,*/*;q=0.8'], false],
    [['HTTP_SEC_FETCH_MODE' => 'navigate', 'HTTP_ACCEPT' => 'text/html,*/*'], false],
    [[], false],
    [['HTTP_SEC_FETCH_MODE' => 'cors', 'HTTP_ACCEPT' => '*/*'], true],
    [['HTTP_SEC_FETCH_MODE' => 'same-origin', 'HTTP_ACCEPT' => 'application/json'], true],
    [['HTTP_SEC_FETCH_MODE' => 'same-origin', 'HTTP_ACCEPT' => 'text/html', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'], true],
    [['HTTP_SEC_FETCH_MODE' => 'navigate', 'HTTP_ACCEPT' => 'application/json'], true],
];
foreach ($casos as [$cabeceras, $esperado]) {
    unset($_SERVER['HTTP_ACCEPT'], $_SERVER['HTTP_X_REQUESTED_WITH'], $_SERVER['HTTP_SEC_FETCH_MODE']);
    foreach ($cabeceras as $clave => $valor) $_SERVER[$clave] = $valor;
    if (nuviEsSolicitudAsincrona() !== $esperado) {
        throw new RuntimeException('Clasificación incorrecta: ' . json_encode($cabeceras));
    }
}
echo "OK: navegación directa y PWA, peticiones JSON y AJAX.\n";
