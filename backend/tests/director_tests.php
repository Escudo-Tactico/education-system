<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\SupabaseClient;
use App\Controllers\DirectorController;
use App\Core\Http;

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
    ?array &$requests = null,
    ?array &$forcedErrors = null
): DirectorController {
    $requests = [];
    $forcedErrors ??= [];

    $transport = static function (
        string $method,
        string $url,
        ?string $body,
        array $headers
    ) use (&$requests, &$forcedErrors, $rpcResponse): array {
        $requests[] = [
            'method' => $method,
            'url' => $url,
            'body' => $body,
            'headers' => $headers,
        ];

        // Permite simular errores específicos por método y tabla.
        $ruta = parse_url($url, PHP_URL_PATH) ?: '';
        $tabla = basename($ruta);
        $errorKey = strtoupper($method) . ':' . $tabla;

        if (isset($forcedErrors[$errorKey])) {
            $error = $forcedErrors[$errorKey];
            unset($forcedErrors[$errorKey]);

            return [
                'data' => null,
                'error' => [
                    'code' => $error['code'] ?? '',
                    'message' => $error['message'] ?? '',
                    'details' => $error['details'] ?? '',
                    'hint' => '',
                ],
                'status' => $error['status'] ?? 400,
            ];
        }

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

    $client->setAccessToken('test_user_access_token');

    return new DirectorController($client);
}

/**
 * Ejecuta una resolución de solicitud.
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
 * Extrae el estado HTTP de la respuesta.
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
 * Invoca un método privado para pruebas unitarias.
 */
function invocarMetodoPrivadoDirector(
    DirectorController $controller,
    string $metodo,
    array $argumentos
): mixed {
    $reflection = new ReflectionClass($controller);
    $method = $reflection->getMethod($metodo);

    // PHP 8.0 exige habilitar el acceso a métodos privados para invocarlos.
    $method->setAccessible(true);

    return $method->invokeArgs($controller, $argumentos);
}

/**
 * Comprueba que una respuesta no exponga detalles internos.
 */
function respuestaNoExponeDirector(
    array $response,
    string $textoInterno
): bool {
    $contenido = json_encode(
        cuerpoDirector($response),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    return !str_contains((string) $contenido, $textoInterno);
}

echo "\n=== PRUEBAS DEL DIRECTOR ===\n\n";

Http::enableTestMode();

try {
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
    | 5. ERROR: CONFLICTO DE UNICIDAD (23505)
    |--------------------------------------------------------------------------
    */

    $mensajeInterno23505 = 'DETALLE_INTERNO_UNIQUE_CONSTRAINT_23505';

    $response = ejecutarResolucionDirector(
        4,
        'APROBADA',
        [
            'data' => [
                'code' => '23505',
                'message' => $mensajeInterno23505,
                'details' => 'Detalle interno de unicidad.',
            ],
            'error' => [
                'code' => '23505',
                'message' => $mensajeInterno23505,
                'details' => 'Detalle interno de unicidad.',
            ],
            'status' => 400,
        ]
    );

    verificarDirector(
        estadoHttpDirector($response) === 409,
        'Convierte el error 23505 en HTTP 409.'
    );

    verificarDirector(
        respuestaNoExponeDirector($response, $mensajeInterno23505),
        'No expone el mensaje interno de PostgreSQL para el error 23505.'
    );

    /*
    |--------------------------------------------------------------------------
    | 6. ERROR: RESTRICCIÓN DE INTEGRIDAD (23514)
    |--------------------------------------------------------------------------
    */

    $mensajeInterno23514 = 'DETALLE_INTERNO_CHECK_CONSTRAINT_23514';

    $response = ejecutarResolucionDirector(
        8,
        'APROBADA',
        [
            'data' => [
                'code' => '23514',
                'message' => $mensajeInterno23514,
                'details' => 'Detalle interno de la restricción.',
            ],
            'error' => [
                'code' => '23514',
                'message' => $mensajeInterno23514,
                'details' => 'Detalle interno de la restricción.',
            ],
            'status' => 400,
        ]
    );

    verificarDirector(
        estadoHttpDirector($response) === 409,
        'Convierte el error 23514 en HTTP 409.'
    );

    verificarDirector(
        respuestaNoExponeDirector($response, $mensajeInterno23514),
        'No expone el mensaje interno de PostgreSQL para el error 23514.'
    );

    /*
    |--------------------------------------------------------------------------
    | 7. ERROR DE PERMISOS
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
    | 8. ERROR INTERNO DE SUPABASE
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
    | 9. VALIDACIÓN DEL ID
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
    | 10. VALIDACIÓN DE LA DECISIÓN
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
    | 11. EXTRACCIÓN DEL SQLSTATE
    |--------------------------------------------------------------------------
    */

    $controller = crearEntornoDirector();

       $casosCodigo = [
        [
            'respuesta' => [
                'data' => ['code' => '23505'],
                'error' => null,
            ],
            'esperado' => '23505',
            'descripcion' => 'Extrae SQLSTATE 23505 desde data.',
        ],
        [
            'respuesta' => [
                'data' => null,
                'error' => ['code' => '23514'],
            ],
            'esperado' => '23514',
            'descripcion' => 'Extrae SQLSTATE 23514 desde error.',
        ],
        [
            'respuesta' => [
                'data' => null,
                'error' => '{"code":"P0002","message":"No existe"}',
            ],
            'esperado' => 'P0002',
            'descripcion' => 'Extrae SQLSTATE desde un error JSON.',
        ],
        [
            'respuesta' => [
                'data' => null,
                'error' => 'PostgreSQL error 42501: permiso denegado',
            ],
            'esperado' => '42501',
            'descripcion' => 'Extrae SQLSTATE desde un mensaje de texto.',
        ],
        [
            'respuesta' => [
                'data' => ['code' => 'PGRST116'],
                'error' => null,
            ],
            'esperado' => 'PGRST116',
            'descripcion' => 'Extrae PGRST116 directamente desde data.',
        ],
        [
            'respuesta' => [
                'data' => null,
                'error' => ['code' => 'PGRST116'],
            ],
            'esperado' => 'PGRST116',
            'descripcion' => 'Extrae PGRST116 desde error.',
        ],
        [
            'respuesta' => [
                'data' => null,
                'error' => '{"code":"PGRST116","message":"JSON object requested"}',
            ],
            'esperado' => 'PGRST116',
            'descripcion' => 'Extrae PGRST116 desde un error JSON.',
        ],
        [
            'respuesta' => [
                'data' => null,
                'error' => 'PostgREST error PGRST116: JSON object requested',
            ],
            'esperado' => 'PGRST116',
            'descripcion' => 'Extrae PGRST116 desde un mensaje de texto.',
        ],
        [
            'respuesta' => [
                'data' => null,
                'error' => ['code' => 'PGRSTABC'],
            ],
            'esperado' => null,
            'descripcion' => 'Rechaza un código PostgREST con formato inválido.',
        ],
        [
            'respuesta' => [
                'data' => null,
                'error' => ['message' => 'Error sin código'],
            ],
            'esperado' => null,
            'descripcion' => 'Devuelve null cuando no existe SQLSTATE.',
        ],
    ];
    
    foreach ($casosCodigo as $caso) {
        $resultado = invocarMetodoPrivadoDirector(
            $controller,
            'codigoErrorPostgres',
            [$caso['respuesta']]
        );

        verificarDirector(
            $resultado === $caso['esperado'],
            $caso['descripcion']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 12. EXTRACCIÓN DEL NOMBRE DE LA RESTRICCIÓN
    |--------------------------------------------------------------------------
    */

    $casosRestriccion = [
        [
            'respuesta' => [
                'error' => [
                    'code' => '23514',
                    'message' => 'new row violates check constraint "ck_asignacion_entidades_activas"',
                ],
            ],
            'esperado' => 'ck_asignacion_entidades_activas',
            'descripcion' => 'Identifica la restricción de entidades activas.',
        ],
        [
            'respuesta' => [
                'error' => [
                    'code' => '23514',
                    'message' => 'violates check constraint "ck_entidad_sin_asignaciones_activas"',
                ],
            ],
            'esperado' => 'ck_entidad_sin_asignaciones_activas',
            'descripcion' => 'Identifica la restricción de entidades asignadas.',
        ],
        [
            'respuesta' => [
                'error' => [
                    'code' => '23514',
                    'constraint' => 'ck_asignacion_entidades_activas',
                ],
            ],
            'esperado' => 'ck_asignacion_entidades_activas',
            'descripcion' => 'Extrae la restricción desde el campo constraint.',
        ],
        [
            'respuesta' => [
                'error' => 'ERROR: violates check constraint "ck_entidad_sin_asignaciones_activas"',
            ],
            'esperado' => 'ck_entidad_sin_asignaciones_activas',
            'descripcion' => 'Extrae la restricción desde un error de texto.',
        ],
        [
            'respuesta' => [
                'error' => [
                    'code' => '23514',
                    'message' => 'Error sin nombre de restricción.',
                ],
            ],
            'esperado' => null,
            'descripcion' => 'Devuelve null si no identifica la restricción.',
        ],
    ];

    foreach ($casosRestriccion as $caso) {
        $resultado = invocarMetodoPrivadoDirector(
            $controller,
            'restriccionErrorPostgres',
            [$caso['respuesta']]
        );

        verificarDirector(
            $resultado === $caso['esperado'],
            $caso['descripcion']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 13. NORMALIZACIÓN DE ESTADOS
    |--------------------------------------------------------------------------
    */

    $casosEstado = [
        [true, true],
        [false, false],
        ['1', true],
        ['0', false],
        ['true', true],
        ['false', false],
        ['activo', true],
        ['inactivo', false],
        ['activa', true],
        ['inactiva', false],
        ['si', true],
        ['no', false],
        ['yes', true],
        ['desconocido', null],
        ['', null],
    ];

    foreach ($casosEstado as [$entrada, $esperado]) {
        $resultado = invocarMetodoPrivadoDirector(
            $controller,
            'normalizarEstadoBool',
            [$entrada]
        );

        verificarDirector(
            $resultado === $esperado,
            'Normaliza correctamente el estado ' . var_export($entrada, true) . '.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 14. VALIDACIÓN DE RANGOS HORARIOS
    |--------------------------------------------------------------------------
    */

    $casosHorario = [
        [
            'body' => [
                'hora_inicio' => '07:00',
                'hora_fin' => '12:00',
            ],
            'esperado' => true,
            'descripcion' => 'Acepta un rango horario válido.',
        ],
        [
            'body' => [
                'hora_inicio' => '07:00:00',
                'hora_fin' => '12:00:00',
            ],
            'esperado' => true,
            'descripcion' => 'Acepta horas con segundos.',
        ],
        [
            'body' => [
                'hora_inicio' => '12:00',
                'hora_fin' => '07:00',
            ],
            'esperado' => false,
            'descripcion' => 'Rechaza una hora de fin anterior al inicio.',
        ],
        [
            'body' => [
                'hora_inicio' => '07:00',
                'hora_fin' => '07:00',
            ],
            'esperado' => false,
            'descripcion' => 'Rechaza horas de inicio y fin iguales.',
        ],
        [
            'body' => [
                'hora_inicio' => '25:00',
                'hora_fin' => '26:00',
            ],
            'esperado' => false,
            'descripcion' => 'Rechaza horas fuera del rango permitido.',
        ],
        [
            'body' => [
                'hora_inicio' => '07:00',
            ],
            'esperado' => false,
            'descripcion' => 'Rechaza un rango con hora de fin ausente.',
        ],
    ];

    foreach ($casosHorario as $caso) {
        $resultado = invocarMetodoPrivadoDirector(
            $controller,
            'validarRangoHorario',
            [$caso['body']]
        );

        $valido = $resultado === null;

        verificarDirector(
            $valido === $caso['esperado'],
            $caso['descripcion']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 15. ERRORES DE INTEGRIDAD Y MENSAJES
    |--------------------------------------------------------------------------
    */

    $casosIntegridad = [
        [
            'codigo' => '23505',
            'restriccion' => null,
            'mensajeEsperado' => 'DUPLICADO_TEST',
            'descripcion' => 'Devuelve el mensaje de duplicidad para 23505.',
        ],
        [
            'codigo' => '23514',
            'restriccion' => 'ck_asignacion_entidades_activas',
            'mensajeEsperado' => 'No se puede activar la asignación porque el docente, la asignatura, la sección o el período académico no está activo.',
            'descripcion' => 'Identifica el conflicto de entidades inactivas.',
        ],
        [
            'codigo' => '23514',
            'restriccion' => 'ck_entidad_sin_asignaciones_activas',
            'mensajeEsperado' => 'No se puede desactivar esta entidad porque todavía tiene asignaciones docentes activas.',
            'descripcion' => 'Identifica el bloqueo por asignaciones activas.',
        ],
        [
            'codigo' => '23514',
            'restriccion' => null,
            'mensajeEsperado' => 'INTEGRIDAD_TEST',
            'descripcion' => 'Usa el mensaje genérico si no identifica la restricción.',
        ],
    ];

    foreach ($casosIntegridad as $caso) {
        $error = [
            'code' => $caso['codigo'],
            'message' => 'DETALLE_INTERNO_NO_PUBLICAR',
        ];

        if ($caso['restriccion'] !== null) {
            $error['message'] .= ' constraint "' . $caso['restriccion'] . '"';
        }

        $respuesta = [
            'data' => [
                'code' => $caso['codigo'],
                'message' => $error['message'],
            ],
            'error' => $error,
            'status' => 400,
        ];

        $resultado = invocarMetodoPrivadoDirector(
            $controller,
            'responderErrorIntegridadPostgres',
            [
                'DirectorController::pruebas',
                $respuesta,
                'DUPLICADO_TEST',
                'INTEGRIDAD_TEST',
            ]
        );

        verificarDirector(
            is_array($resultado)
            && estadoHttpDirector($resultado) === 409,
            $caso['descripcion'] . ' HTTP 409.'
        );

        $cuerpo = cuerpoDirector($resultado ?? []);

        verificarDirector(
            ($cuerpo['mensaje'] ?? null) === $caso['mensajeEsperado'],
            $caso['descripcion'] . ' Mensaje esperado.'
        );

        verificarDirector(
            respuestaNoExponeDirector(
                $resultado ?? [],
                'DETALLE_INTERNO_NO_PUBLICAR'
            ),
            $caso['descripcion'] . ' No expone detalles internos.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 16. ERRORES QUE NO SON DE INTEGRIDAD
    |--------------------------------------------------------------------------
    */

    $resultado = invocarMetodoPrivadoDirector(
        $controller,
        'responderErrorIntegridadPostgres',
        [
            'DirectorController::pruebas',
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
            ],
            'DUPLICADO_TEST',
            'INTEGRIDAD_TEST',
        ]
    );

     verificarDirector(
        $resultado === null,
        'No intercepta errores que no sean 23505 o 23514.'
    );

    /*
    |--------------------------------------------------------------------------
    | 17. ERRORES POSTGREST PGRST116 EN DOCENTES Y CATÁLOGO
    |--------------------------------------------------------------------------
    */

    echo "\n--- Errores PostgREST PGRST116: docentes y catálogo ---\n";

    /*
     * Docente: el registro desaparece antes de completar el PATCH.
     */
    $requests = [];
    $forcedErrors = [];

    $controller = crearEntornoDirector(
        [],
        $requests,
        $forcedErrors
    );

    $forcedErrors['PATCH:docentes'] = [
        'code' => 'PGRST116',
        'message' => 'JSON object requested, multiple (or no) rows returned',
        'details' => 'Internal PostgREST detail',
        'status' => 406,
    ];

    $response = $controller->actualizarDocente([
        'params' => [
            'id' => '10',
        ],
        'body' => [
            'nombres' => 'Nombre actualizado',
        ],
    ]);

    verificarDirector(
        estadoHttpDirector($response) === 404,
        'Convierte 406/PGRST116 al actualizar un docente en HTTP 404.'
    );

    verificarDirector(
        respuestaNoExponeDirector(
            $response,
            'Internal PostgREST detail'
        )
        && respuestaNoExponeDirector(
            $response,
            'JSON object requested'
        ),
        'No expone detalles internos de PostgREST al actualizar un docente.'
    );

    verificarDirector(
        count(array_filter(
            $requests,
            static fn (array $request): bool =>
                strtoupper($request['method'] ?? '') === 'PATCH'
                && str_contains($request['url'] ?? '', '/docentes')
        )) === 1,
        'Envía una única petición PATCH a docentes.'
    );

    /*
     * Catálogo: se utiliza actualizarAsignatura(), que delega
     * en actualizarItemCatalogo().
     */
    $requests = [];
    $forcedErrors = [];

    $controller = crearEntornoDirector(
        [],
        $requests,
        $forcedErrors
    );

    $forcedErrors['PATCH:asignaturas'] = [
        'code' => 'PGRST116',
        'message' => 'JSON object requested, multiple (or no) rows returned',
        'details' => 'Internal PostgREST detail',
        'status' => 406,
    ];

    $response = $controller->actualizarAsignatura([
        'params' => [
            'id' => '7',
        ],
        'body' => [
            'nombre_asignatura' => 'Asignatura actualizada',
        ],
    ]);

    verificarDirector(
        estadoHttpDirector($response) === 404,
        'Convierte 406/PGRST116 al actualizar una asignatura en HTTP 404.'
    );

    verificarDirector(
        respuestaNoExponeDirector(
            $response,
            'Internal PostgREST detail'
        )
        && respuestaNoExponeDirector(
            $response,
            'JSON object requested'
        ),
        'No expone detalles internos de PostgREST al actualizar el catálogo.'
    );

    verificarDirector(
        count(array_filter(
            $requests,
            static fn (array $request): bool =>
                strtoupper($request['method'] ?? '') === 'PATCH'
                && str_contains($request['url'] ?? '', '/asignaturas')
        )) === 1,
        'Envía una única petición PATCH a asignaturas.'
    );
    /*
    |--------------------------------------------------------------------------
    | 18. GESTIÓN DE AULAS
    |--------------------------------------------------------------------------
    */

    echo "\n--- Gestión de aulas ---\n";

    /*
     * Creación válida: estado se omite para que PostgreSQL aplique
     * el DEFAULT TRUE configurado en la tabla aulas.
     */
    $requests = [];
    $forcedErrors = [];

    $controller = crearEntornoDirector(
        [],
        $requests,
        $forcedErrors
    );

    $response = $controller->crearAula([
        'body' => [
            'nombre_aula' => 'Aula de prueba',
        ],
    ]);

    verificarDirector(
        estadoHttpDirector($response) === 201,
        'Crea un aula válida con HTTP 201.'
    );

    $requestAula = $requests[0] ?? [];

$bodyAula = json_decode(
    (string) ($requestAula['body'] ?? ''),
    true
);

$registroAula = is_array($bodyAula[0] ?? null)
    ? $bodyAula[0]
    : $bodyAula;

verificarDirector(
    strtoupper($requestAula['method'] ?? '') === 'POST'
    && str_contains($requestAula['url'] ?? '', '/aulas'),
    'Envía una única petición POST a la tabla aulas.'
);

verificarDirector(
    is_array($registroAula)
    && ($registroAula['nombre_aula'] ?? null) === 'Aula de prueba'
    && !array_key_exists('estado', $registroAula),
    'Omite estado al crear un aula para utilizar DEFAULT TRUE de PostgreSQL.'
);

    /*
     * Nombre obligatorio.
     */
    foreach (
        [
            ['body' => []],
            ['body' => ['nombre_aula' => '']],
            ['body' => ['nombre_aula' => '   ']],
        ] as $casoAulaInvalida
    ) {
        $requests = [];
        $forcedErrors = [];

        $controller = crearEntornoDirector(
            [],
            $requests,
            $forcedErrors
        );

        $response = $controller->crearAula($casoAulaInvalida);

        verificarDirector(
            estadoHttpDirector($response) === 400,
            'Rechaza la creación de un aula sin nombre válido.'
        );

        verificarDirector(
            $requests === [],
            'No consulta Supabase cuando el nombre del aula es inválido.'
        );
    }

    /*
     * Campo no permitido.
     */
    $requests = [];
    $forcedErrors = [];

    $controller = crearEntornoDirector(
        [],
        $requests,
        $forcedErrors
    );

    $response = $controller->crearAula([
        'body' => [
            'nombre_aula' => 'Aula de prueba',
            'id_seccion' => 1,
        ],
    ]);

    verificarDirector(
        estadoHttpDirector($response) === 400,
        'Rechaza campos no permitidos al crear un aula.'
    );

    verificarDirector(
        $requests === [],
        'No envía campos no permitidos a Supabase.'
    );

    /*
     * Identificador inválido al actualizar.
     */
    $requests = [];
    $forcedErrors = [];

    $controller = crearEntornoDirector(
        [],
        $requests,
        $forcedErrors
    );

    $response = $controller->actualizarAula([
        'params' => [
            'id' => '0',
        ],
        'body' => [
            'nombre_aula' => 'Aula actualizada',
        ],
    ]);

    verificarDirector(
        estadoHttpDirector($response) === 400,
        'Rechaza un identificador inválido al actualizar un aula.'
    );

    verificarDirector(
        $requests === [],
        'No ejecuta PATCH cuando el identificador del aula es inválido.'
    );

    /*
     * No se permite desactivar un aula asignada a una sección.
     * Se simula el SQLSTATE y el nombre real de la restricción.
     */
    $requests = [];
    $forcedErrors = [];

    $controller = crearEntornoDirector(
        [],
        $requests,
        $forcedErrors
    );

    $mensajeInternoAula = 'No se puede desactivar un aula mientras esté asignada a una sección.';
    $detalleInternoAula = 'INTERNAL_DATABASE_DETAIL_AULA';

    $forcedErrors['PATCH:aulas'] = [
        'code' => '23514',
        'message' => $mensajeInternoAula
            . ' violates check constraint "ck_aula_sin_secciones_asignadas"',
        'details' => $detalleInternoAula,
        'status' => 400,
    ];

    $response = $controller->actualizarAula([
        'params' => [
            'id' => '1',
        ],
        'body' => [
            'estado' => false,
        ],
    ]);

    verificarDirector(
        estadoHttpDirector($response) === 409,
        'Convierte el bloqueo de desactivación de un aula asignada en HTTP 409.'
    );

    $cuerpoAula = cuerpoDirector($response);

    verificarDirector(
        ($cuerpoAula['mensaje'] ?? null)
            === 'No se puede desactivar el aula porque está asignada a una sección. Primero debe asignarse otra aula libre y activa a esa sección.',
        'Devuelve el mensaje específico para un aula asignada.'
    );

    verificarDirector(
        respuestaNoExponeDirector($response, $mensajeInternoAula)
        && respuestaNoExponeDirector($response, $detalleInternoAula)
        && respuestaNoExponeDirector($response, 'ck_aula_sin_secciones_asignadas'),
        'No expone el mensaje, detalle ni nombre interno de la restricción de PostgreSQL.'
    );

    verificarDirector(
        count(array_filter(
            $requests,
            static fn (array $request): bool =>
                strtoupper($request['method'] ?? '') === 'PATCH'
                && str_contains($request['url'] ?? '', '/aulas')
        )) === 1,
        'Envía una única petición PATCH al intentar desactivar el aula.'
    );

    } finally {
    Http::disableTestMode();
}

/*
|--------------------------------------------------------------------------
| RESULTADO FINAL
|--------------------------------------------------------------------------
*/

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
