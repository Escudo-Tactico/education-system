<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\SupabaseClient;
use App\Controllers\DirectorController;
use App\Core\Http;
use App\Core\Router;

$checks = 0;
$failures = [];

function verifyAsignacion(
    bool $condition,
    string $description
): void {
    global $checks, $failures;

    $checks++;

    if (!$condition) {
        $failures[] = $description;
        echo "[FALLO] {$description}" . PHP_EOL;
        return;
    }

    echo "[OK] {$description}" . PHP_EOL;
}

function verificarEstadoAsignacion(
    array $response,
    int $expected,
    string $description
): void {
    verifyAsignacion(
        ($response['status'] ?? null) === $expected,
        $description . ' (HTTP esperado: ' . $expected .
        ', recibido: ' . ($response['status'] ?? 'sin estado') . ').'
    );
}

/**
 * Construye un entorno aislado con transporte simulado de Supabase.
 *
 * Permite inyectar errores PostgreSQL sin solicitudes reales.
 */
function crearEntornoAsignacion(): array
{
    $db = [
        'docentes' => [
            ['id_docente' => 1, 'estado' => true],
            ['id_docente' => 2, 'estado' => false],
            ['id_docente' => 3, 'estado' => true],
        ],

        'asignaturas' => [
            ['id_asignatura' => 1, 'estado' => true],
            ['id_asignatura' => 2, 'estado' => false],
            ['id_asignatura' => 3, 'estado' => true],
            ['id_asignatura' => 4, 'estado' => true],
        ],

        'secciones' => [
            ['id_seccion' => 1, 'estado' => true],
            ['id_seccion' => 2, 'estado' => false],
            ['id_seccion' => 3, 'estado' => true],
        ],

        'periodos_academicos' => [
            [
                'id_periodo' => 1,
                'estado' => true,
                'fecha_inicio' => '2026-01-01',
                'fecha_fin' => '2027-12-31',
            ],
            [
                'id_periodo' => 2,
                'estado' => false,
                'fecha_inicio' => '2025-01-01',
                'fecha_fin' => '2025-12-31',
            ],
        ],

        'asignaciones_docentes' => [
            [
                'id_asignacion' => 10,
                'id_docente' => 1,
                'id_asignatura' => 1,
                'id_seccion' => 1,
                'id_periodo' => 1,
                'es_docente_guia' => false,
                'estado' => true,
            ],
            [
                'id_asignacion' => 11,
                'id_docente' => 3,
                'id_asignatura' => 2,
                'id_seccion' => 1,
                'id_periodo' => 1,
                'es_docente_guia' => true,
                'estado' => true,
            ],
        ],
    ];

    $forcedErrors = [];

    $transport = static function (
        string $method,
        string $url,
        ?string $body,
        array $headers
    ) use (&$db, &$forcedErrors): array {
        $parsed = parse_url($url);

        $path = $parsed['path'] ?? '';
        $query = [];

        parse_str($parsed['query'] ?? '', $query);

        $segments = explode('/', trim($path, '/'));
        $table = (string) end($segments);

        /*
         * Inyección controlada de errores PostgreSQL.
         */
        $errorKey = strtoupper($method) . ':' . $table;

        if (isset($forcedErrors[$errorKey])) {
            $error = $forcedErrors[$errorKey];

            unset($forcedErrors[$errorKey]);

            return [
                'data' => null,
                'error' => [
                    'code' => $error['code'],
                    'message' => $error['message'],
                    'details' => $error['details'] ?? '',
                    'hint' => '',
                ],
                'status' => $error['status'] ?? 409,
            ];
        }

        if (!array_key_exists($table, $db)) {
            return [
                'data' => [],
                'error' => null,
                'status' => 200,
            ];
        }

        /*
         * Identificar si Supabase solicita un único objeto.
         */
        $single = false;

        foreach ($headers as $key => $value) {
            if (
                strtolower((string) $key) === 'accept' &&
                str_contains(
                    strtolower((string) $value),
                    'application/vnd.pgrst.object'
                )
            ) {
                $single = true;
            }
        }

        /*
         * Decodificar el cuerpo de la solicitud.
         */
        $payload = [];

        if ($body !== null && $body !== '') {
            $decoded = json_decode($body, true);

            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }

        /*
         * INSERT simulado.
         */
        if ($method === 'POST' && $table === 'asignaciones_docentes') {
            $nextId = 1;

            foreach ($db[$table] as $row) {
                $nextId = max(
                    $nextId,
                    ((int) ($row['id_asignacion'] ?? 0)) + 1
                );
            }

            $payload['id_asignacion'] = $nextId;
            $db[$table][] = $payload;

            return [
                'data' => [$payload],
                'error' => null,
                'status' => 201,
            ];
        }

        /*
         * Selección y filtrado simulado.
         */
        if ($method === 'GET') {
            $rows = $db[$table];

            foreach ($query as $field => $filter) {
                if (!is_string($filter)) {
                    continue;
                }

                if (str_starts_with($filter, 'eq.')) {
                    $expected = substr($filter, 3);

                    $rows = array_values(array_filter(
                        $rows,
                        static function (array $row) use (
                            $field,
                            $expected
                        ): bool {
                            if (!array_key_exists($field, $row)) {
                                return false;
                            }

                            $actual = $row[$field];

                            if (is_bool($actual)) {
                                $actual = $actual ? 'true' : 'false';
                            }

                            return (string) $actual === $expected;
                        }
                    ));
                }
            }

            if (isset($query['limit'])) {
                $rows = array_slice(
                    $rows,
                    0,
                    max(0, (int) $query['limit'])
                );
            }

            if ($single) {
                return [
                    'data' => $rows[0] ?? null,
                    'error' => null,
                    'status' => 200,
                ];
            }

            return [
                'data' => $rows,
                'error' => null,
                'status' => 200,
            ];
        }

        /*
         * UPDATE simulado.
         */
        if (
            ($method === 'PATCH' || $method === 'PUT') &&
            $table === 'asignaciones_docentes'
        ) {
            $updated = [];

            foreach ($db[$table] as &$row) {
                $matches = true;

                foreach ($query as $field => $filter) {
                    if (
                        !is_string($filter) ||
                        !str_starts_with($filter, 'eq.')
                    ) {
                        continue;
                    }

                    $expected = substr($filter, 3);

                    if (!array_key_exists($field, $row)) {
                        $matches = false;
                        break;
                    }

                    $actual = $row[$field];

                    if (is_bool($actual)) {
                        $actual = $actual ? 'true' : 'false';
                    }

                    if ((string) $actual !== $expected) {
                        $matches = false;
                        break;
                    }
                }

                if (!$matches) {
                    continue;
                }

                foreach ($payload as $field => $value) {
                    $row[$field] = $value;
                }

                $updated[] = $row;
            }

            unset($row);

            return [
                'data' => $updated,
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

    $controller = new DirectorController($client);

    return [
        'controller' => $controller,
        'db' => &$db,
        'errors' => &$forcedErrors,
    ];
}

/**
 * Datos válidos para crear una asignación.
 */
function datosNuevaAsignacion(array $overrides = []): array
{
    return array_merge([
        'id_docente' => 1,
        'id_asignatura' => 3,
        'id_seccion' => 2,
        'id_periodo' => 1,
        'es_docente_guia' => false,
        'estado' => true,
    ], $overrides);
}

/**
 * Ejecuta la creación de una asignación en un entorno nuevo.
 */
function ejecutarCrearAsignacion(array $datos): array
{
    $env = crearEntornoAsignacion();

    return $env['controller']->crearAsignacion([
        'body' => $datos,
    ]);
}

function runAsignacionTests(): void
{
    global $checks, $failures;

    echo PHP_EOL;
    echo "=== asignacion_tests.php ===" . PHP_EOL;

    Http::enableTestMode();

    /*
     * PARTE 1. PRUEBAS DEL ROUTER.
     */

    $router = new Router();

    $router->get(
        '/api/director/asignaciones',
        fn (array $req): array => Http::json([
            'mensaje' => 'Listado de asignaciones',
        ], 200)
    );

    $router->post(
        '/api/director/asignaciones',
        fn (array $req): array => Http::json([
            'mensaje' => 'Asignacion creada',
        ], 201)
    );

    $router->put(
        '/api/director/asignaciones/:id',
        fn (array $req): array => Http::json([
            'id' => $req['params']['id'] ?? null,
            'mensaje' => 'Asignacion actualizada',
        ], 200)
    );

    $router->patch(
        '/api/director/asignaciones/:id/estado',
        fn (array $req): array => Http::json([
            'id' => $req['params']['id'] ?? null,
            'mensaje' => 'Estado actualizado',
        ], 200)
    );

    $response = $router->dispatch([
        'method' => 'GET',
        'path' => '/api/director/asignaciones',
    ]);

    verifyAsignacion(
        ($response['status'] ?? null) === 200,
        'GET permite consultar asignaciones.'
    );

    $response = $router->dispatch([
        'method' => 'POST',
        'path' => '/api/director/asignaciones',
        'body' => datosNuevaAsignacion(),
    ]);

    verifyAsignacion(
        ($response['status'] ?? null) === 201,
        'POST permite registrar una asignacion.'
    );

    $response = $router->dispatch([
        'method' => 'PUT',
        'path' => '/api/director/asignaciones/15',
    ]);

    verifyAsignacion(
        ($response['status'] ?? null) === 200,
        'PUT permite actualizar una asignacion.'
    );

    verifyAsignacion(
        ($response['body']['id'] ?? null) === '15',
        'PUT interpreta correctamente el parametro dinamico ID.'
    );

    $response = $router->dispatch([
        'method' => 'PATCH',
        'path' => '/api/director/asignaciones/15/estado',
        'body' => ['estado' => false],
    ]);

    verifyAsignacion(
        ($response['status'] ?? null) === 200,
        'PATCH permite cambiar el estado de una asignacion.'
    );

    verifyAsignacion(
        ($response['body']['id'] ?? null) === '15',
        'PATCH interpreta correctamente el parametro dinamico ID.'
    );

    $response = $router->dispatch([
        'method' => 'DELETE',
        'path' => '/api/director/asignaciones/15',
    ]);

    verifyAsignacion(
        ($response['status'] ?? null) === 404,
        'Una ruta no registrada devuelve HTTP 404.'
    );

    $response = $router->dispatch([
        'method' => 'PUT',
        'path' => '/api/director/asignaciones/20',
    ]);

    verifyAsignacion(
        ($response['body']['id'] ?? null) === '20',
        'PUT continua funcionando despues de incorporar PATCH.'
    );

    $response = $router->dispatch([
        'method' => 'POST',
        'path' => '/api/director/asignaciones/20',
    ]);

    verifyAsignacion(
        ($response['status'] ?? null) === 404,
        'Los metodos HTTP se distinguen correctamente.'
    );

    /*
     * PARTE 2. VALIDACIONES DE CREACION.
     */

    echo PHP_EOL . "--- Validaciones de creacion ---" . PHP_EOL;

    $response = ejecutarCrearAsignacion(
        datosNuevaAsignacion(['id_docente' => 999])
    );

    verificarEstadoAsignacion(
        $response,
        404,
        'Se rechaza un docente inexistente.'
    );

    $response = ejecutarCrearAsignacion(
        datosNuevaAsignacion(['id_docente' => 2])
    );

    verificarEstadoAsignacion(
        $response,
        409,
        'Se rechaza un docente inactivo.'
    );

    $response = ejecutarCrearAsignacion(
        datosNuevaAsignacion(['id_asignatura' => 2])
    );

    verificarEstadoAsignacion(
        $response,
        409,
        'Se rechaza una asignatura inactiva.'
    );

    $response = ejecutarCrearAsignacion(
        datosNuevaAsignacion(['id_seccion' => 2])
    );

    verificarEstadoAsignacion(
        $response,
        409,
        'Se rechaza una sección inactiva.'
    );

    $response = ejecutarCrearAsignacion(
        datosNuevaAsignacion(['id_periodo' => 2])
    );

    verificarEstadoAsignacion(
        $response,
        409,
        'Se rechaza un período académico inactivo.'
    );

    /*
     * PARTE 3. HISTORIAL Y REASIGNACIONES.
     */

    echo PHP_EOL . "--- Historial y reasignaciones ---" . PHP_EOL;

    $env = crearEntornoAsignacion();

    $env['db']['asignaciones_docentes'][] = [
        'id_asignacion' => 12,
        'id_docente' => 3,
        'id_asignatura' => 4,
        'id_seccion' => 3,
        'id_periodo' => 1,
        'es_docente_guia' => false,
        'estado' => false,
    ];

    $response = $env['controller']->crearAsignacion([
        'body' => datosNuevaAsignacion([
            'id_docente' => 1,
            'id_asignatura' => 4,
            'id_seccion' => 3,
            'id_periodo' => 1,
        ]),
    ]);

    verificarEstadoAsignacion(
        $response,
        201,
        'Permite sustituir una asignación histórica inactiva.'
    );

    $env = crearEntornoAsignacion();

    $response = $env['controller']->cambiarEstadoAsignacion([
        'params' => ['id' => '10'],
        'body' => ['estado' => false],
    ]);

    verificarEstadoAsignacion(
        $response,
        200,
        'Permite desactivar la asignación anterior.'
    );

    $response = $env['controller']->crearAsignacion([
        'body' => datosNuevaAsignacion([
            'id_docente' => 3,
            'id_asignatura' => 1,
            'id_seccion' => 1,
            'id_periodo' => 1,
        ]),
    ]);

    verificarEstadoAsignacion(
        $response,
        201,
        'Permite asignar otro docente después de desactivar al anterior.'
    );

    $env = crearEntornoAsignacion();

    $response = $env['controller']->crearAsignacion([
        'body' => datosNuevaAsignacion([
            'id_asignatura' => 1,
            'id_seccion' => 1,
            'id_periodo' => 1,
            'estado' => false,
        ]),
    ]);

    verificarEstadoAsignacion(
        $response,
        201,
        'Permite registrar una asignación inactiva sin bloquear la activa.'
    );

    $env = crearEntornoAsignacion();

    $response = $env['controller']->cambiarEstadoAsignacion([
        'params' => ['id' => '11'],
        'body' => ['estado' => false],
    ]);

    verificarEstadoAsignacion(
        $response,
        200,
        'Permite desactivar al docente guía anterior.'
    );

    $response = $env['controller']->crearAsignacion([
        'body' => datosNuevaAsignacion([
            'id_docente' => 1,
            'id_asignatura' => 4,
            'id_seccion' => 1,
            'id_periodo' => 1,
            'es_docente_guia' => true,
        ]),
    ]);

    verificarEstadoAsignacion(
        $response,
        201,
        'Permite registrar un nuevo docente guía cuando el anterior está inactivo.'
    );

    /*
     * PARTE 4. CONFLICTOS.
     */

    echo PHP_EOL . "--- Conflictos de asignaciones ---" . PHP_EOL;

    $response = ejecutarCrearAsignacion(
        datosNuevaAsignacion([
            'id_asignatura' => 1,
            'id_seccion' => 1,
            'id_periodo' => 1,
        ])
    );

    verificarEstadoAsignacion(
        $response,
        409,
        'Se rechaza repetir una asignatura en la misma sección y período.'
    );

    $response = ejecutarCrearAsignacion(
        datosNuevaAsignacion([
            'id_asignatura' => 3,
            'id_seccion' => 1,
            'id_periodo' => 1,
            'es_docente_guia' => true,
        ])
    );

    verificarEstadoAsignacion(
        $response,
        409,
        'Se rechaza un segundo docente guía activo.'
    );

    $response = ejecutarCrearAsignacion(
        datosNuevaAsignacion([
            'id_asignatura' => 3,
            'id_seccion' => 3,
            'id_periodo' => 1,
        ])
    );

    verificarEstadoAsignacion(
        $response,
        201,
        'Se permite crear una asignación válida sin conflictos.'
    );

    /*
     * PARTE 5. VALIDACION DE ENTRADAS.
     */

    echo PHP_EOL . "--- Validacion de entradas ---" . PHP_EOL;

    $response = ejecutarCrearAsignacion(
        datosNuevaAsignacion(['id_docente' => 0])
    );

    verificarEstadoAsignacion(
        $response,
        400,
        'Se rechaza un identificador de docente no positivo.'
    );

    $response = ejecutarCrearAsignacion(
        datosNuevaAsignacion(['estado' => 'valor-invalido'])
    );

    verificarEstadoAsignacion(
        $response,
        400,
        'Se rechaza un estado que no puede normalizarse.'
    );

    /*
     * PARTE 6. CAMBIO DE ESTADO.
     */

    echo PHP_EOL . "--- Cambio de estado ---" . PHP_EOL;

    $env = crearEntornoAsignacion();

    $env['db']['docentes'][0]['estado'] = false;

    $response = $env['controller']->cambiarEstadoAsignacion([
        'params' => ['id' => '10'],
        'body' => ['estado' => false],
    ]);

    verificarEstadoAsignacion(
        $response,
        200,
        'Se permite desactivar una asignación aunque el docente esté inactivo.'
    );

    $env = crearEntornoAsignacion();

    $response = $env['controller']->cambiarEstadoAsignacion([
        'params' => ['id' => '10'],
        'body' => ['estado' => true],
    ]);

    verificarEstadoAsignacion(
        $response,
        409,
        'Se rechaza cambiar al mismo estado de una asignación.'
    );

    $env = crearEntornoAsignacion();

    $response = $env['controller']->cambiarEstadoAsignacion([
        'params' => ['id' => '999'],
        'body' => ['estado' => false],
    ]);

    verificarEstadoAsignacion(
        $response,
        404,
        'Se informa cuando la asignación que se desea cambiar no existe.'
    );

    /*
     * PARTE 7. ACTUALIZACION.
     */

    echo PHP_EOL . "--- Actualizacion de asignaciones ---" . PHP_EOL;

    $env = crearEntornoAsignacion();

    $response = $env['controller']->actualizarAsignacion([
        'params' => ['id' => '10'],
        'body' => [
            'id_docente' => 3,
        ],
    ]);

    verificarEstadoAsignacion(
        $response,
        200,
        'Se permite actualizar una asignación con datos válidos.'
    );

    $env = crearEntornoAsignacion();

    $response = $env['controller']->actualizarAsignacion([
        'params' => ['id' => '10'],
        'body' => [
            'campo_no_permitido' => 'valor',
        ],
    ]);

    verificarEstadoAsignacion(
        $response,
        400,
        'Se rechazan campos no permitidos durante la actualización.'
    );

    /*
     * PARTE 8. ERRORES DE INTEGRIDAD POSTGRESQL.
     */

    echo PHP_EOL . "--- Errores de integridad PostgreSQL ---" . PHP_EOL;

    /*
     * 23505: unique_violation al crear.
     */
    $env = crearEntornoAsignacion();

    $env['errors']['POST:asignaciones_docentes'] = [
        'code' => '23505',
        'message' => 'duplicate key value violates unique constraint',
        'details' => 'internal database detail',
        'status' => 409,
    ];

    $response = $env['controller']->crearAsignacion([
        'body' => datosNuevaAsignacion([
            'id_asignatura' => 4,
            'id_seccion' => 3,
            'id_periodo' => 1,
        ]),
    ]);

    verificarEstadoAsignacion(
        $response,
        409,
        'Convierte el error PostgreSQL 23505 al crear una asignación en HTTP 409.'
    );

    verifyAsignacion(
        !str_contains(
            json_encode($response['body'] ?? []),
            'duplicate key value'
        ),
        'No expone el mensaje interno de PostgreSQL ante 23505.'
    );

    /*
     * 23514: check_violation al crear.
     */
    $env = crearEntornoAsignacion();

    $env['errors']['POST:asignaciones_docentes'] = [
        'code' => '23514',
        'message' => 'new row violates check constraint',
        'details' => 'internal database detail',
        'status' => 409,
    ];

    $response = $env['controller']->crearAsignacion([
        'body' => datosNuevaAsignacion([
            'id_asignatura' => 4,
            'id_seccion' => 3,
            'id_periodo' => 1,
        ]),
    ]);

    verificarEstadoAsignacion(
        $response,
        409,
        'Convierte el error PostgreSQL 23514 al crear una asignación en HTTP 409.'
    );

    verifyAsignacion(
        !str_contains(
            json_encode($response['body'] ?? []),
            'new row violates check constraint'
        ),
        'No expone el mensaje interno de PostgreSQL ante 23514.'
    );

    /*
     * 23505: unique_violation al actualizar.
     */
    $env = crearEntornoAsignacion();

    $env['errors']['PATCH:asignaciones_docentes'] = [
        'code' => '23505',
        'message' => 'duplicate key value violates unique constraint',
        'details' => 'internal database detail',
        'status' => 409,
    ];

    $response = $env['controller']->actualizarAsignacion([
        'params' => ['id' => '10'],
        'body' => [
            'id_asignatura' => 4,
        ],
    ]);

    verificarEstadoAsignacion(
        $response,
        409,
        'Convierte el error PostgreSQL 23505 al actualizar una asignación en HTTP 409.'
    );

    /*
     * 23514: check_violation al actualizar.
     */
    $env = crearEntornoAsignacion();

    $env['errors']['PATCH:asignaciones_docentes'] = [
        'code' => '23514',
        'message' => 'new row violates check constraint',
        'details' => 'internal database detail',
        'status' => 409,
    ];

    $response = $env['controller']->actualizarAsignacion([
        'params' => ['id' => '10'],
        'body' => [
            'id_asignatura' => 4,
        ],
    ]);

    verificarEstadoAsignacion(
        $response,
        409,
        'Convierte el error PostgreSQL 23514 al actualizar una asignación en HTTP 409.'
    );

    /*
     * 23514: check_violation al activar.
     */
    $env = crearEntornoAsignacion();

    $env['db']['asignaciones_docentes'][] = [
    'id_asignacion' => 12,
    'id_docente' => 1,
    'id_asignatura' => 4,
    'id_seccion' => 3,
    'id_periodo' => 1,
    'es_docente_guia' => false,
    'estado' => false,
    ];

    $env['errors']['PATCH:asignaciones_docentes'] = [
        'code' => '23514',
        'message' => 'new row violates check constraint',
        'details' => 'internal database detail',
        'status' => 409,
    ];

    $response = $env['controller']->cambiarEstadoAsignacion([
        'params' => ['id' => '12'],
        'body' => [
            'estado' => true,
        ],
    ]);

    verificarEstadoAsignacion(
        $response,
        409,
        'Convierte el error PostgreSQL 23514 al activar una asignación en HTTP 409.'
    );
        /*
     * PGRST116: registro inexistente durante la actualización.
     */
    echo PHP_EOL . "--- Errores PostgREST PGRST116 ---" . PHP_EOL;

    $env = crearEntornoAsignacion();

    $env['errors']['PATCH:asignaciones_docentes'] = [
        'code' => 'PGRST116',
        'message' => 'JSON object requested, multiple (or no) rows returned',
        'details' => 'Internal PostgREST detail',
        'status' => 406,
    ];

    $response = $env['controller']->actualizarAsignacion([
        'params' => ['id' => '10'],
        'body' => [
            'id_docente' => 3,
        ],
    ]);

    verificarEstadoAsignacion(
        $response,
        404,
        'Convierte 406/PGRST116 al actualizar una asignación en HTTP 404.'
    );

    verifyAsignacion(
        !str_contains(
            json_encode($response['body'] ?? []),
            'Internal PostgREST detail'
        )
        && !str_contains(
            json_encode($response['body'] ?? []),
            'JSON object requested'
        ),
        'No expone detalles internos de PostgREST al actualizar una asignación.'
    );

    /*
     * PGRST116: registro inexistente durante el cambio de estado.
     */
    $env = crearEntornoAsignacion();

    $env['db']['asignaciones_docentes'][] = [
        'id_asignacion' => 12,
        'id_docente' => 1,
        'id_asignatura' => 4,
        'id_seccion' => 3,
        'id_periodo' => 1,
        'es_docente_guia' => false,
        'estado' => false,
    ];

    $env['errors']['PATCH:asignaciones_docentes'] = [
        'code' => 'PGRST116',
        'message' => 'JSON object requested, multiple (or no) rows returned',
        'details' => 'Internal PostgREST detail',
        'status' => 406,
    ];

    $response = $env['controller']->cambiarEstadoAsignacion([
        'params' => ['id' => '12'],
        'body' => [
            'estado' => true,
        ],
    ]);

    verificarEstadoAsignacion(
        $response,
        404,
        'Convierte 406/PGRST116 al cambiar el estado de una asignación en HTTP 404.'
    );

    verifyAsignacion(
        !str_contains(
            json_encode($response['body'] ?? []),
            'Internal PostgREST detail'
        )
        && !str_contains(
            json_encode($response['body'] ?? []),
            'JSON object requested'
        ),
        'No expone detalles internos de PostgREST al cambiar el estado.'
    );
    
    /*
     * RESULTADO FINAL.
     */

    echo PHP_EOL;

    if ($failures === []) {
        echo "OK: {$checks} comprobaciones de asignaciones superadas."
            . PHP_EOL;

        Http::disableTestMode();
        return;
    }

    echo "ERROR: " . count($failures)
        . " de {$checks} comprobaciones fallaron."
        . PHP_EOL;

    foreach ($failures as $failure) {
        echo " - {$failure}" . PHP_EOL;
    }

    Http::disableTestMode();

    throw new RuntimeException(
        'Fallaron las pruebas del modulo de asignaciones docentes.'
    );
}

runAsignacionTests();
