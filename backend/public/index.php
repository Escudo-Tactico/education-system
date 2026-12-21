<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__) . '/src/Routes/api.php';

use App\Config\SupabaseClient;
use App\Core\Http;
use App\Core\Router;

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$origin = $_SERVER['HTTP_ORIGIN'] ?? null;

// Configurar CORS y atender solicitudes OPTIONS.
if (Http::applyCors($origin, $method)) {
    exit;
}

// Obtener la ruta solicitada, sin incluir los parámetros GET.
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($requestUri, PHP_URL_PATH) ?: '/';

// Soportar despliegue en subcarpeta bajo Apache/XAMPP.
$scriptDir = rtrim(
    str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')),
    '/'
);

if (
    $scriptDir !== ''
    && $scriptDir !== '/'
    && str_starts_with($path, $scriptDir)
) {
    $path = substr($path, strlen($scriptDir)) ?: '/';
}

// Obtener encabezados HTTP.
$headers = function_exists('getallheaders')
    ? (getallheaders() ?: [])
    : [];

// Compatibilidad con servidores que exponen Authorization en $_SERVER.
if (
    !isset($headers['Authorization'])
    && isset($_SERVER['HTTP_AUTHORIZATION'])
) {
    $headers['Authorization'] = $_SERVER['HTTP_AUTHORIZATION'];
}

// Inicializar cliente de Supabase.
$supabase = SupabaseClient::fromEnv();

if ($supabase === null) {
    error_log(
        'Advertencia: faltan SUPABASE_URL o SUPABASE_PUBLISHABLE_KEY en el entorno.'
    );
}

// Registrar rutas de la API.
$router = new Router();
registrarRutasApi($router, $supabase);

// Preparar datos de la solicitud.
// Para multipart/form-data, PHP coloca los campos en $_POST
// y los archivos temporales en $_FILES.
$body = Http::readRequestBody(
    (string) ($_SERVER['CONTENT_TYPE'] ?? '')
);

$files = is_array($_FILES ?? null)
    ? $_FILES
    : [];

// Despachar solicitud.
try {
    $router->dispatch([
        'method' => $method,
        'path' => $path,
        'query' => $_GET,
        'headers' => $headers,
        'body' => $body,
        'files' => $files,
        'params' => [],
    ]);
} catch (Throwable $e) {
    error_log('[API Fatal] ' . $e->getMessage());

    Http::json([
        'mensaje' => 'Error interno al procesar la solicitud.',
    ], 500);
}
