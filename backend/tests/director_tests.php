<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\SupabaseClient;
use App\Controllers\DirectorController;
use App\Core\Http;
use App\Core\Router;

$checks = 0;
$failures = 0;

function verificarDirector(bool $condition, string $message): void
{
    global $checks, $failures;

    $checks++;

    if ($condition) {
        echo "[OK] {$message}\n";
        return;
    }

    $failures++;
    echo "[FALLO] {$message}\n";
}

/**
 * Crea el entorno simulado para probar DirectorController.
 */

function crearEntornoDirector(
    array $rpcResponse = [],
    ?array &$requests = null
): DirectorController {
    $requests = [];

    $transport = static function (
        string $method,
        string $url,
        ?string $body,
        array $headers
    ) use (&$requests, $rpcResponse): array {
        $requests[] = [
            'method' => $method,
            'url' => $url,
            'body' => $body,
            'headers' => $headers,
        ];

        if (str_contains($url, '/rpc/resolver_solicitud_modificacion_nota')) {
            return $rpcResponse ?: [
                'data' => [
                    'id_solicitud' => 1,
                    'estado' => 'APROBADA',
                ],
                'error' => null,
                'status' => 200,
            ];
        }

        return [
            'data' => [],
            'error' => null,
            'status' => 200,
        ];
    };

    $client = new SupabaseClient(
        'https://project.supabase.co',
        'sb_publishable_test_key',
        $transport,
        'test_secret_key'
    );

    // Simula una sesión autenticada de un usuario.
    // Es necesario para superar la validación de sesión del controlador.
    $client->setAccessToken('test_user_access_token');

    return new DirectorController($client);
}


/**
 * Ejecuta una resolución de solicitud con los datos que realmente
 * espera DirectorController: params.id y body.estado.
 */
function ejecutarResolucionDirector(
    int|string|null $id,
    string $estado,
    array $rpcResponse = [],
    ?array &$requests = null
): array {
    $controller = crearEntornoDirector($rpcResponse, $requests);

    return $controller->resolverSolicitudModificacion([
        'params' => [
            'id' => $id,
        ],
        'body' => [
            'estado' => $estado,
        ],
    ]);
}

/**
 * Extrae el estado HTTP de la respuesta de Http::json().
 */
function estadoHttpDirector(array $response): ?int
{
    return $response['status'] ?? $response['statusCode'] ?? null;
}

/**
 * Extrae el cuerpo JSON de la respuesta.
 */
function cuerpoDirector(array $response): array
{
    if (isset($response['body']) && is_array($response['body'])) {
        return $response['body'];
    }

    if (isset($response['data']) && is_array($response['data'])) {
        return $response['data'];
    }

    return $response;
}

/**
 * Busca un encabezado HTTP sin depender de mayúsculas.
 */
function buscarHeaderDirector(array $headers, string $name): ?string
{
    foreach ($headers as $key => $value) {
        if (is_string($key) && strtolower($key) === strtolower($name)) {
            return is_string($value) ? $value : null;
        }

        if (
            is_string($value)
            && stripos($value, $name . ':') === 0
        ) {
            return trim(substr($value, strlen($name) + 1));
        }
    }

    return null;
}

echo "\n=== PRUEBAS DEL DIRECTOR ===\n\n";

Http::enableTestMode();

/*
|--------------------------------------------------------------------------
| 1. APROBAR SOLICITUD
|--------------------------------------------------------------------------
*/

$requests = [];

$response = ejecutarResolucionDirector(
    1,
    'APROBADA',
    [],
    $requests
);

verificarDirector(
    estadoHttpDirector($response) === 200,
    'Aprueba una solicitud correctamente.'
);

verificarDirector(
    count($requests) === 1,
    'Envía una única petición a Supabase.'
);

$request = $requests[0] ?? [];

verificarDirector(
    isset($request['url'])
    && str_contains(
        $request['url'],
        '/rpc/resolver_solicitud_modificacion_nota'
    ),
    'Utiliza la función RPC de aprobación.'
);

verificarDirector(
    ($request['method'] ?? '') === 'POST',
    'La llamada RPC utiliza el método POST.'
);

$body = json_decode(
    (string) ($request['body'] ?? ''),
    true
);

verificarDirector(
    is_array($body)
    && ($body['p_id_solicitud'] ?? null) === 1
    && ($body['p_decision'] ?? null) === 'APROBADA',
    'Envía los parámetros correctos a la RPC.'
);

/*
|--------------------------------------------------------------------------
| 2. RECHAZAR SOLICITUD
|--------------------------------------------------------------------------
*/

$requests = [];

$response = ejecutarResolucionDirector(
    2,
    'RECHAZADA',
    [
        'data' => [
            'id_solicitud' => 2,
            'estado' => 'RECHAZADA',
        ],
        'error' => null,
        'status' => 200,
    ],
    $requests
);

verificarDirector(
    estadoHttpDirector($response) === 200,
    'Rechaza una solicitud correctamente.'
);

$body = json_decode(
    (string) ($requests[0]['body'] ?? ''),
    true
);

verificarDirector(
    is_array($body)
    && ($body['p_id_solicitud'] ?? null) === 2
    && ($body['p_decision'] ?? null) === 'RECHAZADA',
    'Envía correctamente la decisión de rechazo.'
);

/*
|--------------------------------------------------------------------------
| 3. ENCABEZADOS DE LA PETICIÓN
|--------------------------------------------------------------------------
*/

$headers = $requests[0]['headers'] ?? [];

$headersText = '';

foreach ($headers as $key => $value) {
    $headersText .= is_string($key)
        ? $key . ': ' . (string) $value . "\n"
        : (string) $value . "\n";
}

verificarDirector(
    stripos($headersText, 'apikey:') !== false,
    'Envía la clave pública de Supabase.'
);

verificarDirector(
    stripos($headersText, 'content-type: application/json') !== false,
    'Envía el contenido como JSON.'
);

/*
|--------------------------------------------------------------------------
| 4. ERROR: SOLICITUD NO ENCONTRADA
|--------------------------------------------------------------------------
*/

$requests = [];

$response = ejecutarResolucionDirector(
    3,
    'APROBADA',
    [
        'data' => [
            'code' => 'P0002',
            'message' => 'Solicitud no encontrada.',
        ],
        'error' => [
            'code' => 'P0002',
            'message' => 'Solicitud no encontrada.',
        ],
        'status' => 400,
    ],
    $requests
);

verificarDirector(
    estadoHttpDirector($response) === 404,
    'Convierte el error P0002 en HTTP 404.'
);

verificarDirector(
    count($requests) === 1,
    'Consulta Supabase antes de responder el error P0002.'
);

/*
|--------------------------------------------------------------------------
| 5. ERROR: CONFLICTO
|--------------------------------------------------------------------------
*/

$response = ejecutarResolucionDirector(
    4,
    'APROBADA',
    [
        'data' => [
            'code' => '23505',
            'message' => 'Conflicto de datos.',
        ],
        'error' => [
            'code' => '23505',
            'message' => 'Conflicto de datos.',
        ],
        'status' => 400,
    ]
);

verificarDirector(
    estadoHttpDirector($response) === 409,
    'Convierte el error 23505 en HTTP 409.'
);

/*
|--------------------------------------------------------------------------
| 6. ERROR DE PERMISOS
|--------------------------------------------------------------------------
*/

$response = ejecutarResolucionDirector(
    5,
    'APROBADA',
    [
        'data' => [
            'code' => '42501',
            'message' => 'Permiso denegado.',
        ],
        'error' => [
            'code' => '42501',
            'message' => 'Permiso denegado.',
        ],
        'status' => 403,
    ]
);

verificarDirector(
    estadoHttpDirector($response) === 403,
    'Conserva el HTTP 403 cuando Supabase deniega permisos.'
);

/*
|--------------------------------------------------------------------------
| 7. ERROR INTERNO DE SUPABASE
|--------------------------------------------------------------------------
*/

$response = ejecutarResolucionDirector(
    6,
    'APROBADA',
    [
        'data' => [
            'code' => 'XX000',
            'message' => 'Error interno.',
        ],
        'error' => [
            'code' => 'XX000',
            'message' => 'Error interno.',
        ],
        'status' => 500,
    ]
);

verificarDirector(
    estadoHttpDirector($response) === 500,
    'Conserva el HTTP 500 ante errores internos.'
);

/*
|--------------------------------------------------------------------------
| 8. VALIDACIÓN DEL ID
|--------------------------------------------------------------------------
*/

$response = ejecutarResolucionDirector(
    null,
    'APROBADA',
    [],
    $requests
);

verificarDirector(
    estadoHttpDirector($response) === 400,
    'Rechaza un ID nulo.'
);

$response = ejecutarResolucionDirector(
    0,
    'APROBADA',
    [],
    $requests
);

verificarDirector(
    estadoHttpDirector($response) === 400,
    'Rechaza un ID igual a cero.'
);

$response = ejecutarResolucionDirector(
    -1,
    'APROBADA',
    [],
    $requests
);

verificarDirector(
    estadoHttpDirector($response) === 400,
    'Rechaza un ID negativo.'
);

/*
|--------------------------------------------------------------------------
| 9. VALIDACIÓN DE LA DECISIÓN
|--------------------------------------------------------------------------
*/

$response = ejecutarResolucionDirector(
    7,
    'PENDIENTE',
    [],
    $requests
);

verificarDirector(
    estadoHttpDirector($response) === 400,
    'Rechaza una decisión PENDIENTE.'
);

$response = ejecutarResolucionDirector(
    7,
    'INVALIDA',
    [],
    $requests
);

verificarDirector(
    estadoHttpDirector($response) === 400,
    'Rechaza una decisión no permitida.'
);

$response = ejecutarResolucionDirector(
    7,
    '',
    [],
    $requests
);

verificarDirector(
    estadoHttpDirector($response) === 400,
    'Rechaza una decisión vacía.'
);

/*
|--------------------------------------------------------------------------
| 10. RESULTADO FINAL
|--------------------------------------------------------------------------
*/

Http::disableTestMode();

echo "\n====================================\n";
echo "RESULTADOS DE PRUEBAS DEL DIRECTOR\n";
echo "====================================\n";
echo "Comprobaciones: {$checks}\n";
echo "Fallos: {$failures}\n";

if ($failures === 0) {
    echo "\nOK: todas las pruebas del Director finalizaron correctamente.\n";
} else {
    echo "\nERROR: existen pruebas del Director que deben corregirse.\n";
}

exit($failures === 0 ? 0 : 1);
