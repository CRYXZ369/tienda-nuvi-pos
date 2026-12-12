<?php
/** Protección CSRF para operaciones JSON y formularios autenticados de Nuvi. */

if (!function_exists('nuviTokenCsrf')) {
    function nuviTokenCsrf(): string
    {
        if (empty($_SESSION['nuvi_csrf_token']) || !is_string($_SESSION['nuvi_csrf_token'])) {
            $_SESSION['nuvi_csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['nuvi_csrf_token'];
    }
}

if (!function_exists('nuviValidarCsrfToken')) {
    function nuviValidarCsrfToken(?string $recibido = null): bool
    {
        $candidato = $recibido !== null
            ? trim($recibido)
            : trim((string) ($_SERVER['HTTP_X_NUVI_CSRF'] ?? $_POST['csrf_token'] ?? ''));

        if ($candidato === '') {
            return false;
        }

        return hash_equals(nuviTokenCsrf(), $candidato);
    }
}

if (!function_exists('nuviRequerirCsrf')) {
    function nuviRequerirCsrf(): void
    {
        if (nuviValidarCsrfToken()) {
            return;
        }

        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        echo json_encode([
            'success' => false,
            'error' => 'CSRF_INVALID',
            'message' => 'La solicitud no pudo verificarse. Recarga Nuvi e inténtalo de nuevo.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

if (!function_exists('nuviRequerirCsrfFormulario')) {
    function nuviRequerirCsrfFormulario(string $destinoError): void
    {
        if (nuviValidarCsrfToken()) {
            return;
        }

        http_response_code(403);
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Location: ' . $destinoError, true, 303);
        exit;
    }
}
