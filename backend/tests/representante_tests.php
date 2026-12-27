<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\SupabaseClient;
use App\Controllers\RepresentanteController;
use App\Core\Http;

$checks = 0;
$failures = [];

$scenario = 'success';
$requests = [];
$db = [];

/*
|--------------------------------------------------------------------------
| FUNCIONES DE VALIDACIÓN
|--------------------------------------------------------------------------
*/

function verificarRepresentante(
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

function verificarEstadoRepresentante(
    array $response,
    int $expected,
    string $description
): void {
    verificarRepresentante(
        ($response['status'] ?? null) === $expected,
        $description
        . ' (esperado: '
        . $expected
        . ', recibido: '
        . ($response['status'] ?? 'sin estado')
        . ').'
    );
}

/*
|--------------------------------------------------------------------------
| FILTROS POSTGREST
|--------------------------------------------------------------------------
*/

function coincideFiltroRepresentante(
    array $row,
    string $field,
    string $filter
): bool {
    if (str_starts_with($filter, 'eq.')) {
        $expected = rawurldecode(substr($filter, 3));

        if (!array_key_exists($field, $row)) {
            return false;
        }

        $actual = $row[$field];

        if (is_bool($actual)) {
            $actual = $actual ? 'true' : 'false';
        }

        return (string) $actual === $expected;
    }

    if (str_starts_with($filter, 'in.(')) {
        $values = substr($filter, 4);

        if (str_ends_with($values, ')')) {
            $values = substr($values, 0, -1);
        }

        $allowed = array_map(
            static fn ($value) => trim(
                rawurldecode(trim($value)),
                '"'
            ),
            explode(',', $values)
        );

        return array_key_exists($field, $row)
            && in_array((string) $row[$field], $allowed, true);
    }

    return true;
}

function coincideOrRepresentante(
    array $row,
    string $filter
): bool {
    $filter = rawurldecode($filter);

    if (
        preg_match(
            '/id_estudiante\.in\.\(([^)]*)\)/',
            $filter,
            $matches
        ) === 1
    ) {
        $ids = array_map(
            'trim',
            explode(',', $matches[1])
        );

        if (
            isset($row['id_estudiante'])
            && in_array(
                (string) $row['id_estudiante'],
                $ids,
                true
            )
        ) {
            return true;
        }
    }

    if (
        preg_match(
            '/id_representante\.eq\.([0-9]+)/',
            $filter,
            $matches
        ) === 1
    ) {
        if (
            isset($row['id_representante'])
            && (string) $row['id_representante'] === $matches[1]
        ) {
            return true;
        }
    }

    return false;
}

function filtrarFilasRepresentante(
    array $rows,
    array $query
): array {
    foreach ($query as $field => $filter) {
        if (!is_string($filter)) {
            continue;
        }

        if (in_array($field, ['select', 'order', 'limit'], true)) {
            continue;
        }

        if ($field === 'or') {
            $rows = array_values(array_filter(
                $rows,
                static fn (array $row): bool =>
                    coincideOrRepresentante($row, $filter)
            ));

            continue;
        }

        $rows = array_values(array_filter(
            $rows,
            static fn (array $row): bool =>
                coincideFiltroRepresentante(
                    $row,
                    (string) $field,
                    $filter
                )
        ));
    }

    return $rows;
}

/*
|--------------------------------------------------------------------------
| DATOS DE PRUEBA
|--------------------------------------------------------------------------
*/

function crearEntornoRepresentante(): array
{
    global $scenario, $requests, $db;

    $scenario = 'success';
    $requests = [];

    $db = [
        'representantes' => [
            [
                'id_representante' => 7,
                'id_usuario' => 9,
                'cedula' => 'REP-001',
                'nombres' => 'Representante',
                'apellidos' => 'Prueba',
                'telefono' => '0000000000',
                'correo' => 'representante@example.test',
            ],
        ],

        'estudiante_representante' => [
            [
                'id_estudiante_representante' => 1,
                'id_representante' => 7,
                'id_estudiante' => 1,
                'parentesco' => 'MADRE',
                'es_principal' => true,
                'estudiantes' => [
                    'id_estudiante' => 1,
                    'cedula_escolar' => 'EST-001',
                    'nombres' => 'Estudiante',
                    'apellidos' => 'Uno',
                    'estado' => true,
                ],
            ],
            [
                'id_estudiante_representante' => 2,
                'id_representante' => 7,
                'id_estudiante' => 2,
                'parentesco' => 'PADRE',
                'es_principal' => false,
                'estudiantes' => [
                    'id_estudiante' => 2,
                    'cedula_escolar' => 'EST-002',
                    'nombres' => 'Estudiante',
                    'apellidos' => 'Dos',
                    'estado' => true,
                ],
            ],
        ],

        'inscripciones' => [
            [
                'id_inscripcion' => 1,
                'id_estudiante' => 1,
                'id_seccion' => 1,
                'id_periodo' => 1,
                'id_grado' => 1,
                'estado' => 'ACTIVA',
            ],
            [
                'id_inscripcion' => 2,
                'id_estudiante' => 2,
                'id_seccion' => 1,
                'id_periodo' => 1,
                'id_grado' => 1,
                'estado' => 'ACTIVA',
            ],
        ],

        'calificaciones' => [
            [
                'id_calificacion' => 1,
                'id_estudiante' => 1,
                'id_asignatura' => 1,
                'id_periodo' => 1,
                'id_seccion' => 1,
                'id_lapso' => 1,
                'calificacion' => 'B',
                'actividad' => 'Evaluación inicial',
                'observacion' => 'Observación de prueba',
                'fecha_registro' => '2026-12-20',
            ],
        ],

        'reportes' => [
            [
                'id_reporte' => 1,
                'id_estudiante' => 1,
                'id_representante' => null,
                'id_usuario_autor' => 4,
                'titulo' => 'Reporte académico',
                'tipo_reporte' => 'academico',
                'comentario' => 'Reporte de prueba.',
                'fecha_creacion' => '2026-12-20T10:00:00Z',
                'estado_lectura' => false,
                'fecha_lectura' => null,
            ],
            [
                'id_reporte' => 2,
                'id_estudiante' => 999,
                'id_representante' => 99,
                'id_usuario_autor' => 4,
                'titulo' => 'Reporte ajeno',
                'tipo_reporte' => 'academico',
                'comentario' => 'Reporte no autorizado.',
                'fecha_creacion' => '2026-12-20T11:00:00Z',
                'estado_lectura' => false,
                'fecha_lectura' => null,
            ],
            [
                'id_reporte' => 3,
                'id_estudiante' => null,
                'id_representante' => 7,
                'id_usuario_autor' => 4,
                'titulo' => 'Reporte del representante',
                'tipo_reporte' => 'institucional',
                'comentario' => 'Reporte dirigido al representante.',
                'fecha_creacion' => '2026-12-20T12:00:00Z',
                'estado_lectura' => false,
                'fecha_lectura' => null,
            ],
        ],

        'asignaciones_docentes' => [
            [
                'id_asignacion' => 10,
                'id_docente' => 1,
                'id_asignatura' => 1,
                'id_seccion' => 1,
                'id_periodo' => 1,
                'es_docente_guia' => true,
                'estado' => true,
            ],
            [
                'id_asignacion' => 11,
                'id_docente' => 2,
                'id_asignatura' => 2,
                'id_seccion' => 1,
                'id_periodo' => 2,
                'es_docente_guia' => false,
                'estado' => true,
            ],
        ],

        'horarios' => [
            [
                'id_horario' => 1,
                'id_asignacion' => 10,
                'id_aula' => 1,
                'id_turno' => 1,
                'dia_semana' => 'LUNES',
                'hora_inicio' => '08:00:00',
                'hora_fin' => '09:00:00',
                'estado' => true,
            ],
            [
                'id_horario' => 2,
                'id_asignacion' => 11,
                'id_aula' => 1,
                'id_turno' => 1,
                'dia_semana' => 'MARTES',
                'hora_inicio' => '09:00:00',
                'hora_fin' => '10:00:00',
                'estado' => true,
            ],
        ],

        'secciones' => [
            [
                'id_seccion' => 1,
                'id_grado' => 1,
                'nombre_seccion' => 'A',
                'capacidad' => 30,
                'id_aula' => 1,
                'estado' => true,
            ],
        ],

        'grados' => [
            [
                'id_grado' => 1,
                'nombre_grado' => 'Primer grado',
                'estado' => true,
            ],
        ],

        'aulas' => [
            [
                'id_aula' => 1,
                'nombre_aula' => 'Aula 1',
                'estado' => true,
            ],
        ],

        'turnos' => [
            [
                'id_turno' => 1,
                'nombre_turno' => 'Mañana',
                'hora_inicio' => '07:00:00',
                'hora_fin' => '12:00:00',
                'estado' => true,
            ],
        ],

        'asignaturas' => [
            [
                'id_asignatura' => 1,
                'nombre_asignatura' => 'Matemática',
                'estado' => true,
            ],
            [
                'id_asignatura' => 2,
                'nombre_asignatura' => 'Lengua',
                'estado' => true,
            ],
        ],

        'periodos_academicos' => [
            [
                'id_periodo' => 1,
                'nombre_periodo' => '2026-2027',
                'estado' => true,
            ],
            [
                'id_periodo' => 2,
                'nombre_periodo' => '2025-2026',
                'estado' => false,
            ],
        ],

        'inscripcion_documentos' => [
            [
                'id_inscripcion_documento' => 1,
                'id_inscripcion' => 1,
                'id_documento' => 1,
                'estado' => 'ENTREGADO',
            ],
            [
                'id_inscripcion_documento' => 2,
                'id_inscripcion' => 2,
                'id_documento' => 1,
                'estado' => 'PENDIENTE',
            ],
        ],
    ];

    /*
    |--------------------------------------------------------------------------
    | TRANSPORTE SIMULADO
    |--------------------------------------------------------------------------
    */

    $transport = static function (
        string $method,
        string $url,
        ?string $body,
        array $headers
    ) use (&$scenario, &$requests, &$db): array {
        $requests[] = [
            'method' => $method,
            'url' => $url,
            'body' => $body,
            'headers' => $headers,
        ];

        $parsed = parse_url($url);
        $path = $parsed['path'] ?? '';
        $query = [];

        parse_str($parsed['query'] ?? '', $query);

        $segments = explode('/', trim($path, '/'));
        $table = (string) end($segments);

        if (!isset($db[$table])) {
            return [
                'data' => [],
                'error' => null,
                'status' => 200,
            ];
        }

        $payload = [];

        if ($body !== null && $body !== '') {
            $decoded = json_decode($body, true);
            $payload = is_array($decoded) ? $decoded : [];
        }

        /*
         * ERRORES SIMULADOS.
         */
        $errors = [
            'representantes' => [
                'profile_error' => 'Representative profile query failed',
            ],
            'estudiante_representante' => [
                'links_error' => 'Representative links query failed',
            ],
            'reportes' => [
                'reports_error' => 'Reports query failed',
                'report_update_error' => 'Report update failed',
            ],
            'inscripciones' => [
                'inscriptions_error' => 'Inscriptions query failed',
            ],
            'calificaciones' => [
                'grades_error' => 'Grades query failed',
            ],
            'asignaciones_docentes' => [
                'assignments_error' => 'Assignments query failed',
            ],
            'horarios' => [
                'schedules_error' => 'Schedules query failed',
            ],
            'inscripcion_documentos' => [
                'documents_error' => 'Enrollment documents query failed',
            ],
        ];

       if (
    isset($errors[$table][$scenario])
    && (
        (
            $method === 'GET'
            && $scenario !== 'report_update_error'
        )
        || (
            $method === 'PATCH'
            && $scenario === 'report_update_error'
        )
    )
) {
    return [
        'data' => null,
        'error' => $errors[$table][$scenario],
        'status' => 500,
    ];
}

        /*
         * PERFILES O VÍNCULOS INEXISTENTES.
         */
        if (
            $method === 'GET'
            && $table === 'representantes'
            && $scenario === 'no_profile'
        ) {
            return [
                'data' => [],
                'error' => null,
                'status' => 200,
            ];
        }

        if (
            $method === 'GET'
            && $table === 'estudiante_representante'
            && $scenario === 'no_links'
        ) {
            return [
                'data' => [],
                'error' => null,
                'status' => 200,
            ];
        }

        /*
         * CONSULTAS SIN RESULTADOS.
         */
        if (
            $method === 'GET'
            && $table === 'inscripciones'
            && $scenario === 'no_inscriptions'
        ) {
            return [
                'data' => [],
                'error' => null,
                'status' => 200,
            ];
        }

        if (
            $method === 'GET'
            && $table === 'asignaciones_docentes'
            && $scenario === 'no_assignments'
        ) {
            return [
                'data' => [],
                'error' => null,
                'status' => 200,
            ];
        }

        /*
         * INSERT.
         */
        if ($method === 'POST') {
            $rows = array_is_list($payload)
                ? $payload
                : [$payload];

            foreach ($rows as $row) {
                if (is_array($row)) {
                    $db[$table][] = $row;
                }
            }

            return [
                'data' => $rows,
                'error' => null,
                'status' => 201,
            ];
        }

        /*
         * UPDATE / PATCH.
         *
         * SupabaseClient::update(..., true) solicita
         * una respuesta de objeto mediante Accept.
         */
        if ($method === 'PATCH') {
            $updated = [];

            foreach ($db[$table] as $index => $row) {
                $matches = true;

                foreach ($query as $field => $filter) {
                    if (
                        !is_string($filter)
                        || in_array(
                            $field,
                            ['select', 'order', 'limit'],
                            true
                        )
                    ) {
                        continue;
                    }

                    if (
                        !coincideFiltroRepresentante(
                            $row,
                            (string) $field,
                            $filter
                        )
                    ) {
                        $matches = false;
                        break;
                    }
                }

                if (!$matches) {
                    continue;
                }

                $db[$table][$index] = array_merge(
                    $row,
                    $payload
                );

                $updated[] = $db[$table][$index];
            }

            $single = false;

            foreach ($headers as $header) {
                if (
                    stripos(
                        $header,
                        'Accept: application/vnd.pgrst.object+json'
                    ) === 0
                ) {
                    $single = true;
                    break;
                }
            }

            return [
                'data' => $single
                    ? ($updated[0] ?? null)
                    : $updated,
                'error' => null,
                'status' => 200,
            ];
        }

        /*
         * SELECT.
         */
        if ($method === 'GET') {
            $rows = filtrarFilasRepresentante(
                $db[$table],
                $query
            );

            return [
                'data' => $rows,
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
        $transport
    );

    return [
        'controller' => new RepresentanteController($client),
        'client' => $client,
    ];
}

/*
|--------------------------------------------------------------------------
| AUTENTICACIÓN DE PRUEBA
|--------------------------------------------------------------------------
*/

function usuarioRepresentantePrueba(): array
{
    return [
        'usuario' => [
            'id_usuario' => 9,
            'rol' => 'representante',
            'Nombre_rol' => 'REPRESENTANTE',
        ],
    ];
}

/*
|--------------------------------------------------------------------------
| INICIO DE LAS PRUEBAS
|--------------------------------------------------------------------------
*/

Http::enableTestMode();

$req = usuarioRepresentantePrueba();

/*
|--------------------------------------------------------------------------
| 1. PERFIL Y VÍNCULOS
|--------------------------------------------------------------------------
*/

echo PHP_EOL . "=== PERFIL Y VÍNCULOS ===" . PHP_EOL;

$env = crearEntornoRepresentante();

$response = $env['controller']->obtenerResumenRepresentante($req);

verificarEstadoRepresentante(
    $response,
    200,
    'Consulta el resumen del representante.'
);

verificarRepresentante(
    ($response['body']['representante']['id_representante'] ?? null) === 7,
    'Devuelve el perfil del representante autenticado.'
);

verificarRepresentante(
    count($response['body']['estudiantes'] ?? []) === 2,
    'Devuelve los estudiantes vinculados al representante.'
);

$env = crearEntornoRepresentante();
$scenario = 'no_profile';

$response = $env['controller']->obtenerResumenRepresentante($req);

verificarEstadoRepresentante(
    $response,
    200,
    'Responde correctamente cuando el usuario no tiene perfil de representante.'
);

verificarRepresentante(
    array_key_exists('representante', $response['body'] ?? [])
    && $response['body']['representante'] === null,
    'Devuelve representante null cuando no existe el perfil.'
);

verificarRepresentante(
    count($response['body']['estudiantes'] ?? []) === 0,
    'No devuelve estudiantes cuando no existe el perfil.'
);

verificarRepresentante(
    count($response['body']['inscripciones'] ?? []) === 0,
    'No devuelve inscripciones cuando no existe el perfil.'
);

$env = crearEntornoRepresentante();
$scenario = 'profile_error';

$response = $env['controller']->obtenerResumenRepresentante($req);

verificarEstadoRepresentante(
    $response,
    500,
    'Devuelve error cuando falla la consulta del perfil.'
);

$env = crearEntornoRepresentante();
$scenario = 'links_error';

$response = $env['controller']->obtenerResumenRepresentante($req);

verificarEstadoRepresentante(
    $response,
    500,
    'Devuelve error cuando falla la consulta de vínculos.'
);

/*
|--------------------------------------------------------------------------
| 2. RESUMEN ACADÉMICO
|--------------------------------------------------------------------------
*/

echo PHP_EOL . "=== RESUMEN ACADÉMICO ===" . PHP_EOL;

$env = crearEntornoRepresentante();

$response = $env['controller']->obtenerResumenRepresentante($req);

verificarEstadoRepresentante(
    $response,
    200,
    'Obtiene el resumen académico.'
);

verificarRepresentante(
    count($response['body']['inscripciones'] ?? []) === 2,
    'Devuelve las inscripciones de los estudiantes vinculados.'
);

verificarRepresentante(
    count($response['body']['calificaciones'] ?? []) === 1,
    'Devuelve las calificaciones de los estudiantes vinculados.'
);

verificarRepresentante(
    ($response['body']['calificaciones'][0]['nombre_asignatura'] ?? null)
        === 'Matemática',
    'Enriquece las calificaciones con el nombre de la asignatura.'
);

verificarRepresentante(
    ($response['body']['inscripciones'][0]['nombre_grado'] ?? null)
        === 'Primer grado',
    'Enriquece las inscripciones con el nombre del grado.'
);

verificarRepresentante(
    ($response['body']['inscripciones'][0]['nombre_seccion'] ?? null)
        === 'A',
    'Enriquece las inscripciones con el nombre de la sección.'
);

verificarRepresentante(
    ($response['body']['inscripciones'][0]['nombre_periodo'] ?? null)
        === '2026-2027',
    'Enriquece las inscripciones con el período académico.'
);

verificarRepresentante(
    count($response['body']['reportes'] ?? []) === 2,
    'Devuelve los reportes asociados al representante o sus estudiantes.'
);

$env = crearEntornoRepresentante();
$scenario = 'reports_error';

$response = $env['controller']->obtenerResumenRepresentante($req);

verificarEstadoRepresentante(
    $response,
    500,
    'Devuelve error cuando falla la consulta de reportes.'
);

$env = crearEntornoRepresentante();
$scenario = 'inscriptions_error';

$response = $env['controller']->obtenerResumenRepresentante($req);

verificarEstadoRepresentante(
    $response,
    500,
    'Devuelve error cuando falla la consulta de inscripciones.'
);

$env = crearEntornoRepresentante();
$scenario = 'grades_error';

$response = $env['controller']->obtenerResumenRepresentante($req);

verificarEstadoRepresentante(
    $response,
    500,
    'Devuelve error cuando falla la consulta de calificaciones.'
);

/*
|--------------------------------------------------------------------------
| 3. HORARIOS
|--------------------------------------------------------------------------
*/

echo PHP_EOL . "=== HORARIOS ===" . PHP_EOL;

$env = crearEntornoRepresentante();

$response = $env['controller']->obtenerHorariosRepresentado($req);

verificarEstadoRepresentante(
    $response,
    200,
    'Consulta los horarios de los estudiantes vinculados.'
);

verificarRepresentante(
    count($response['body']['horarios'] ?? []) === 1,
    'Devuelve únicamente el horario del período inscrito.'
);

$horario = $response['body']['horarios'][0] ?? [];

verificarRepresentante(
    (int) ($horario['id_horario'] ?? 0) === 1,
    'Incluye el identificador del horario.'
);

verificarRepresentante(
    (int) ($horario['asignacion']['id_asignacion'] ?? 0) === 10,
    'Incluye la asignación docente correspondiente.'
);

verificarRepresentante(
    (int) ($horario['seccion']['id_seccion'] ?? 0) === 1,
    'Incluye la sección del estudiante.'
);

verificarRepresentante(
    (int) ($horario['grado']['id_grado'] ?? 0) === 1,
    'Incluye el grado de la sección.'
);

verificarRepresentante(
    (int) ($horario['aula']['id_aula'] ?? 0) === 1,
    'Incluye el aula asignada.'
);

verificarRepresentante(
    (int) ($horario['turno']['id_turno'] ?? 0) === 1,
    'Incluye el turno del horario.'
);

verificarRepresentante(
    (int) ($horario['asignatura']['id_asignatura'] ?? 0) === 1,
    'Incluye la asignatura correspondiente.'
);

verificarRepresentante(
    ($horario['dia_semana'] ?? null) === 'LUNES',
    'Conserva el día de la semana del horario.'
);

verificarRepresentante(
    ($horario['hora_inicio'] ?? null) === '08:00:00',
    'Conserva la hora de inicio del horario.'
);

verificarRepresentante(
    ($horario['hora_fin'] ?? null) === '09:00:00',
    'Conserva la hora de finalización del horario.'
);

/*
 * Comprobar consulta de asignaciones.
 */
$env = crearEntornoRepresentante();

$response = $env['controller']->obtenerHorariosRepresentado($req);

$assignmentQuery = null;

foreach ($requests as $request) {
    if (
        $request['method'] === 'GET'
        && str_contains($request['url'], '/asignaciones_docentes')
    ) {
        $assignmentQuery = $request['url'];
        break;
    }
}

verificarRepresentante(
    $assignmentQuery !== null
    && str_contains($assignmentQuery, 'id_seccion=in.')
    && str_contains($assignmentQuery, 'id_periodo=in.')
    && str_contains($assignmentQuery, 'estado=eq.true'),
    'Consulta asignaciones por sección y estado activo.'
);

/*
 * Comprobar filtro de horarios por asignación.
 */
$scheduleQuery = null;

foreach ($requests as $request) {
    if (
        $request['method'] === 'GET'
        && str_contains($request['url'], '/horarios')
    ) {
        $scheduleQuery = $request['url'];
        break;
    }
}

verificarRepresentante(
    $scheduleQuery !== null
    && str_contains($scheduleQuery, 'id_asignacion=in.')
    && str_contains($scheduleQuery, 'estado=eq.true'),
    'Consulta horarios por asignaciones activas.'
);

/*
 * Sin asignaciones.
 */
$env = crearEntornoRepresentante();
$scenario = 'no_assignments';

$response = $env['controller']->obtenerHorariosRepresentado($req);

verificarEstadoRepresentante(
    $response,
    200,
    'Responde correctamente cuando no existen asignaciones.'
);

verificarRepresentante(
    count($response['body']['horarios'] ?? []) === 0,
    'No devuelve horarios cuando no existen asignaciones.'
);

/*
 * Error de asignaciones.
 */
$env = crearEntornoRepresentante();
$scenario = 'assignments_error';

$response = $env['controller']->obtenerHorariosRepresentado($req);

verificarEstadoRepresentante(
    $response,
    500,
    'Devuelve error cuando falla la consulta de asignaciones.'
);

/*
 * Error de inscripciones.
 */
$env = crearEntornoRepresentante();
$scenario = 'inscriptions_error';

$response = $env['controller']->obtenerHorariosRepresentado($req);

verificarEstadoRepresentante(
    $response,
    500,
    'Devuelve error cuando falla la consulta de inscripciones para horarios.'
);

/*
 * Error de horarios.
 */
$env = crearEntornoRepresentante();
$scenario = 'schedules_error';

$response = $env['controller']->obtenerHorariosRepresentado($req);

verificarEstadoRepresentante(
    $response,
    500,
    'Devuelve error cuando falla la consulta de horarios.'
);

/*
|--------------------------------------------------------------------------
| 4. RECAUDOS
|--------------------------------------------------------------------------
*/

echo PHP_EOL . "=== RECAUDOS ===" . PHP_EOL;

$env = crearEntornoRepresentante();

$response = $env['controller']->obtenerRecaudosRepresentado($req);

verificarEstadoRepresentante(
    $response,
    200,
    'Consulta los recaudos de las inscripciones.'
);

verificarRepresentante(
    count($response['body']['recaudos'] ?? []) === 2,
    'Devuelve los documentos asociados a las inscripciones vinculadas.'
);

$env = crearEntornoRepresentante();
$scenario = 'inscriptions_error';

$response = $env['controller']->obtenerRecaudosRepresentado($req);

verificarEstadoRepresentante(
    $response,
    500,
    'Devuelve error cuando falla la consulta de inscripciones.'
);

$env = crearEntornoRepresentante();
$scenario = 'documents_error';

$response = $env['controller']->obtenerRecaudosRepresentado($req);

verificarEstadoRepresentante(
    $response,
    500,
    'Devuelve error cuando falla la consulta de documentos.'
);

/*
|--------------------------------------------------------------------------
| 5. MARCAR REPORTES COMO LEÍDOS
|--------------------------------------------------------------------------
*/

echo PHP_EOL . "=== MARCAR REPORTES COMO LEÍDOS ===" . PHP_EOL;

$env = crearEntornoRepresentante();

$response = $env['controller']->marcarReporteLeido(array_merge($req, [
    'params' => [
        'id' => 1,
    ],
]));

verificarEstadoRepresentante(
    $response,
    200,
    'Permite marcar como leído un reporte de un estudiante vinculado.'
);

verificarRepresentante(
    ($response['body']['reporte']['estado_lectura'] ?? null) === 'LEIDO',
    'Actualiza el estado de lectura del reporte.'
);

verificarRepresentante(
    !empty($db['reportes'][0]['fecha_lectura']),
    'Registra la fecha de lectura del reporte.'
);

/*
 * Reporte dirigido directamente al representante.
 */
$env = crearEntornoRepresentante();

$response = $env['controller']->marcarReporteLeido(array_merge($req, [
    'params' => [
        'id' => 3,
    ],
]));

verificarEstadoRepresentante(
    $response,
    200,
    'Permite marcar como leído un reporte dirigido al representante.'
);

verificarRepresentante(
    ($response['body']['reporte']['estado_lectura'] ?? null) === 'LEIDO',
    'Actualiza el estado de lectura del reporte directo.'
);

/*
 * Reporte ajeno.
 */
$env = crearEntornoRepresentante();

$response = $env['controller']->marcarReporteLeido(array_merge($req, [
    'params' => [
        'id' => 2,
    ],
]));

verificarEstadoRepresentante(
    $response,
    403,
    'Impide marcar como leído un reporte ajeno.'
);

/*
 * Identificador inválido.
 */
$env = crearEntornoRepresentante();

$response = $env['controller']->marcarReporteLeido(array_merge($req, [
    'params' => [
        'id' => 'abc',
    ],
]));

verificarEstadoRepresentante(
    $response,
    400,
    'Rechaza identificadores de reporte inválidos.'
);

/*
 * Reporte inexistente.
 */
$env = crearEntornoRepresentante();

$response = $env['controller']->marcarReporteLeido(array_merge($req, [
    'params' => [
        'id' => 999,
    ],
]));

verificarEstadoRepresentante(
    $response,
    404,
    'Devuelve 404 cuando el reporte no existe.'
);

/*
 * Error al actualizar el reporte.
 */
$env = crearEntornoRepresentante();
$scenario = 'report_update_error';

$response = $env['controller']->marcarReporteLeido(array_merge($req, [
    'params' => [
        'id' => 1,
    ],
]));

verificarEstadoRepresentante(
    $response,
    400,
    'Devuelve error cuando falla la actualización del reporte.'
);

/*
 * Sesión sin usuario.
 */
$env = crearEntornoRepresentante();

$response = $env['controller']->marcarReporteLeido([
    'usuario' => [],
    'params' => [
        'id' => 1,
    ],
]);

verificarEstadoRepresentante(
    $response,
    401,
    'Rechaza una sesión sin identificador de usuario.'
);

/*
|--------------------------------------------------------------------------
| 6. REPRESENTANTE SIN ESTUDIANTES VINCULADOS
|--------------------------------------------------------------------------
*/

echo PHP_EOL . "=== REPRESENTANTE SIN ESTUDIANTES ===" . PHP_EOL;

$env = crearEntornoRepresentante();
$scenario = 'no_links';

$response = $env['controller']->obtenerHorariosRepresentado($req);

verificarEstadoRepresentante(
    $response,
    200,
    'Consulta horarios aunque el representante no tenga estudiantes.'
);

verificarRepresentante(
    count($response['body']['horarios'] ?? []) === 0,
    'Devuelve horarios vacíos cuando no existen vínculos.'
);

$env = crearEntornoRepresentante();
$scenario = 'no_links';

$response = $env['controller']->obtenerRecaudosRepresentado($req);

verificarEstadoRepresentante(
    $response,
    200,
    'Consulta recaudos aunque no existan estudiantes vinculados.'
);

verificarRepresentante(
    count($response['body']['recaudos'] ?? []) === 0,
    'Devuelve recaudos vacíos cuando no existen vínculos.'
);

/*
 * Resumen académico sin estudiantes.
 */
$env = crearEntornoRepresentante();
$scenario = 'no_links';

$response = $env['controller']->obtenerResumenRepresentante($req);

verificarEstadoRepresentante(
    $response,
    200,
    'Obtiene el resumen cuando el representante no tiene estudiantes.'
);

verificarRepresentante(
    count($response['body']['estudiantes'] ?? []) === 0
    && count($response['body']['inscripciones'] ?? []) === 0
    && count($response['body']['calificaciones'] ?? []) === 0,
    'No devuelve información académica cuando no existen vínculos.'
);

/*
|--------------------------------------------------------------------------
| 7. VALIDACIÓN DE CONSULTAS Y SEGURIDAD
|--------------------------------------------------------------------------
*/

echo PHP_EOL . "=== SEGURIDAD Y AISLAMIENTO ===" . PHP_EOL;

$env = crearEntornoRepresentante();

$response = $env['controller']->obtenerResumenRepresentante($req);

$inscriptionQuery = null;

foreach ($requests as $request) {
    if (
        $request['method'] === 'GET'
        && str_contains($request['url'], '/inscripciones')
    ) {
        $inscriptionQuery = $request['url'];
        break;
    }
}

verificarRepresentante(
    $inscriptionQuery !== null
    && str_contains($inscriptionQuery, 'id_estudiante=in.'),
    'Limita la consulta de inscripciones a los estudiantes vinculados.'
);

$env = crearEntornoRepresentante();

$response = $env['controller']->obtenerResumenRepresentante($req);

$gradesQuery = null;

foreach ($requests as $request) {
    if (
        $request['method'] === 'GET'
        && str_contains($request['url'], '/calificaciones')
    ) {
        $gradesQuery = $request['url'];
        break;
    }
}

verificarRepresentante(
    $gradesQuery !== null
    && str_contains($gradesQuery, 'id_estudiante=in.'),
    'Limita la consulta de calificaciones a los estudiantes vinculados.'
);

/*
 * Verificar el filtro OR de los reportes.
 */
$env = crearEntornoRepresentante();

$response = $env['controller']->obtenerResumenRepresentante($req);

$reportsQuery = null;

foreach ($requests as $request) {
    if (
        $request['method'] === 'GET'
        && str_contains($request['url'], '/reportes')
    ) {
        $reportsQuery = $request['url'];
        break;
    }
}

verificarRepresentante(
    $reportsQuery !== null
    && str_contains($reportsQuery, 'or='),
    'Consulta reportes mediante el filtro OR de PostgREST.'
);

/*
 * Verificar que la actualización de reportes tenga filtro.
 */
$env = crearEntornoRepresentante();

$response = $env['controller']->marcarReporteLeido(array_merge($req, [
    'params' => [
        'id' => 1,
    ],
]));

$patchReport = null;

foreach ($requests as $request) {
    if (
        $request['method'] === 'PATCH'
        && str_contains($request['url'], '/reportes')
    ) {
        $patchReport = $request;
        break;
    }
}

verificarRepresentante(
    $patchReport !== null
    && str_contains($patchReport['url'], 'id_reporte=eq.1'),
    'Actualiza el reporte utilizando su identificador específico.'
);

verificarRepresentante(
    $patchReport !== null
    && is_string($patchReport['body'])
    && str_contains($patchReport['body'], 'LEIDO'),
    'Envía el estado LEIDO en la actualización del reporte.'
);

/*
|--------------------------------------------------------------------------
| RESULTADO FINAL
|--------------------------------------------------------------------------
*/

Http::disableTestMode();

echo PHP_EOL;
echo "========================================" . PHP_EOL;
echo "PRUEBAS DEL MÓDULO REPRESENTANTE" . PHP_EOL;
echo "========================================" . PHP_EOL;
echo "Comprobaciones: {$checks}" . PHP_EOL;
echo "Fallos: " . count($failures) . PHP_EOL;

if ($failures !== []) {
    echo PHP_EOL . "DETALLE DE FALLOS:" . PHP_EOL;

    foreach ($failures as $failure) {
        echo " - {$failure}" . PHP_EOL;
    }

    fwrite(
        STDERR,
        "RESULTADO: PRUEBAS FALLIDAS" . PHP_EOL
    );

    exit(1);
}

echo "RESULTADO: TODAS LAS PRUEBAS APROBADAS" . PHP_EOL;
echo "========================================" . PHP_EOL;

exit(0);
