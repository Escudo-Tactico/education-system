<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\SupabaseClient;
use App\Controllers\DocenteController;
use App\Core\Http;
use App\Middlewares\AuthMiddleware;

$checks = 0;
$failures = [];

$scenario = 'success';
$requests = [];
$db = [];

function verifyDocente(bool $condition, string $description): void
{
    global $checks, $failures;

    $checks++;

    if (!$condition) {
        $failures[] = $description;
        echo "[FALLO] {$description}" . PHP_EOL;
        return;
    }

    echo "[OK] {$description}" . PHP_EOL;
}

function verificarEstadoDocente(
    array $response,
    int $expected,
    string $description
): void {
    verifyDocente(
        ($response['status'] ?? null) === $expected,
        $description . ' (esperado: ' . $expected .
        ', recibido: ' . ($response['status'] ?? 'sin estado') . ').'
    );
}

/**
 * Interpreta filtros PostgREST del tipo:
 * campo=eq.valor
 * campo=in.(1,2,3)
 */
function coincideFiltroDocente(array $row, string $field, string $filter): bool
{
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

/**
 * Entorno aislado. No realiza peticiones reales.
 */
function crearEntornoDocente(): array
{
    global $scenario, $requests, $db;

    $scenario = 'success';
    $requests = [];

    $db = [
        'docentes' => [
            [
                'id_docente' => 1,
                'id_usuario' => 4,
                'cedula' => 'DOC-001',
                'nombres' => 'Docente',
                'apellidos' => 'Prueba',
                'telefono' => '0000000000',
                'correo' => 'docente@example.test',
                'direccion' => 'Dirección de prueba',
                'estado' => true,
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

        'secciones' => [
            [
                'id_seccion' => 1,
                'nombre_seccion' => 'A',
                'id_grado' => 1,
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

        'inscripciones' => [
            [
                'id_inscripcion' => 1,
                'id_estudiante' => 1,
                'id_seccion' => 1,
                'id_periodo' => 1,
                'estado' => 'ACTIVA',
            ],
            [
                'id_inscripcion' => 2,
                'id_estudiante' => 2,
                'id_seccion' => 1,
                'id_periodo' => 1,
                'estado' => 'ACTIVA',
            ],
        ],

        'estudiantes' => [
            [
                'id_estudiante' => 1,
                'cedula_escolar' => 'EST-001',
                'nombres' => 'Estudiante',
                'apellidos' => 'Uno',
                'estado' => true,
            ],
            [
                'id_estudiante' => 2,
                'cedula_escolar' => 'EST-002',
                'nombres' => 'Estudiante',
                'apellidos' => 'Dos',
                'estado' => true,
            ],
        ],

        'calificaciones' => [
            [
                'id_calificacion' => 1,
                'id_estudiante' => 1,
                'id_asignatura' => 1,
                'calificacion' => 'B',
                'actividad' => 'Evaluación inicial',
                'observacion' => '',
                'fecha_registro' => '2026-12-20',
                'id_usuario_registro' => 4,
                'id_asignacion' => 10,
                'id_lapso' => 1,
                'id_periodo' => 1,
                'id_seccion' => 1,
            ],
        ],

        'lapsos_academicos' => [
            [
                'id_lapso' => 1,
                'id_periodo' => 1,
                'estado' => true,
            ],
        ],

        'solicitudes_modificacion_notas' => [
            [
                'id_solicitud' => 1,
                'id_calificacion' => 1,
                'id_usuario_solicitante' => 4,
                'id_usuario_autorizador' => null,
                'nota_anterior' => 'B',
                'nota_nueva' => 'A',
                'motivo' => 'Corrección de evaluación',
                'estado' => 'PENDIENTE',
            ],
        ],

        'reportes' => [
            [
                'id_reporte' => 1,
                'id_estudiante' => 1,
                'id_representante' => null,
                'id_usuario_autor' => 4,
                'titulo' => 'Reporte de prueba',
                'tipo_reporte' => 'academico',
                'comentario' => 'Comentario de prueba',
                'fecha_creacion' => '2026-12-20T10:00:00Z',
                'estado_lectura' => false,
                'fecha_lectura' => null,
            ],
        ],
    ];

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
         * ESCENARIOS DE ERROR DE CONSULTA.
         */
        $errors = [
            'docentes' => [
                'profile_error' => 'Profile query failed',
            ],
            'asignaciones_docentes' => [
                'assignments_error' => 'Assignments query failed',
            ],
            'inscripciones' => [
                'inscriptions_error' => 'Inscriptions query failed',
            ],
            'estudiantes' => [
                'students_error' => 'Students query failed',
            ],
            'calificaciones' => [
                'grades_error' => 'Grades query failed',
            ],
            'solicitudes_modificacion_notas' => [
                'requests_error' => 'Requests query failed',
            ],
            'reportes' => [
                'reports_error' => 'Reports query failed',
            ],
        ];

        if (
            $method === 'GET'
            && isset($errors[$table][$scenario])
        ) {
            return [
                'data' => null,
                'error' => $errors[$table][$scenario],
                'status' => 500,
            ];
        }

        if (
            $method === 'POST'
            && $table === 'calificaciones'
            && $scenario === 'grade_insert_error'
        ) {
            return [
                'data' => null,
                'error' => 'Grade insert failed',
                'status' => 400,
            ];
        }

        if (
            $method === 'POST'
            && $table === 'solicitudes_modificacion_notas'
            && $scenario === 'request_insert_error'
        ) {
            return [
                'data' => null,
                'error' => 'Request insert failed',
                'status' => 400,
            ];
        }

        if (
            $method === 'POST'
            && $table === 'reportes'
            && $scenario === 'report_insert_error'
        ) {
            return [
                'data' => null,
                'error' => 'Report insert failed',
                'status' => 400,
            ];
        }

        /*
         * ESCENARIOS SIN RESULTADOS.
         */
        if (
            $method === 'GET'
            && $table === 'docentes'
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
            && $table === 'asignaciones_docentes'
            && $scenario === 'no_assignments'
        ) {
            return [
                'data' => [],
                'error' => null,
                'status' => 200,
            ];
        }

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
            && $table === 'calificaciones'
            && $scenario === 'no_grades'
        ) {
            return [
                'data' => [],
                'error' => null,
                'status' => 200,
            ];
        }

        if (
            $method === 'GET'
            && $table === 'lapsos_academicos'
            && $scenario === 'no_lapso'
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

            $inserted = [];

            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $nextId = 1;

                foreach ($db[$table] as $existing) {
                    $idField = match ($table) {
                        'calificaciones' => 'id_calificacion',
                        'solicitudes_modificacion_notas' => 'id_solicitud',
                        'reportes' => 'id_reporte',
                        default => 'id',
                    };

                    $nextId = max(
                        $nextId,
                        ((int) ($existing[$idField] ?? 0)) + 1
                    );
                }

                $idField = match ($table) {
                    'calificaciones' => 'id_calificacion',
                    'solicitudes_modificacion_notas' => 'id_solicitud',
                    'reportes' => 'id_reporte',
                    default => 'id',
                };

                $row[$idField] = $nextId;
                $db[$table][] = $row;
                $inserted[] = $row;
            }

            return [
                'data' => $inserted,
                'error' => null,
                'status' => 201,
            ];
        }

        /*
         * SELECT.
         */
        if ($method === 'GET') {
            $rows = $db[$table];

            foreach ($query as $field => $filter) {
                if (!is_string($filter)) {
                    continue;
                }

                $rows = array_values(array_filter(
                    $rows,
                    static fn (array $row): bool =>
                        coincideFiltroDocente($row, $field, $filter)
                ));
            }

            if ($table === 'calificaciones' && $scenario === 'no_grades') {
                $rows = [];
            }

            if (
                $table === 'inscripciones'
                && $scenario === 'no_inscriptions'
            ) {
                $rows = [];
            }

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
        'controller' => new DocenteController($client),
        'client' => $client,
    ];
}

function ejecutarDocente(callable $callback): array
{
    $env = crearEntornoDocente();

    return $callback($env['controller']);
}

function usuarioDocentePrueba(): array
{
    return [
        'usuario' => [
            'id_usuario' => 4,
            'rol' => 'docente',
            'Nombre_rol' => 'DOCENTE',
        ],
    ];
}

function bodyCalificacionDocente(array $overrides = []): array
{
    return array_merge([
        'id_estudiante' => 1,
        'id_asignatura' => 1,
        'id_asignacion' => 10,
        'id_lapso' => 1,
        'id_periodo' => 1,
        'id_seccion' => 1,
        'calificacion' => 'A',
        'actividad' => 'Evaluación de prueba',
        'observacion' => 'Observación de prueba',
    ], $overrides);
}

function bodySolicitudDocente(array $overrides = []): array
{
    return array_merge([
        'id_calificacion' => 1,
        'nota_nueva' => 'A',
        'motivo' => 'Corrección de evaluación',
    ], $overrides);
}

function bodyReporteDocente(array $overrides = []): array
{
    return array_merge([
        'id_estudiante' => 1,
        'titulo' => 'Reporte académico',
        'comentario' => 'Seguimiento académico de prueba.',
        'tipo_reporte' => 'academico',
    ], $overrides);
}

/*
|--------------------------------------------------------------------------
| INICIO DE LAS PRUEBAS
|--------------------------------------------------------------------------
*/

Http::enableTestMode();

$req = usuarioDocentePrueba();

/*
|--------------------------------------------------------------------------
| 1. VALIDACIÓN DE CALIFICACIONES
|--------------------------------------------------------------------------
*/

echo PHP_EOL . "=== VALIDACIÓN DE CALIFICACIONES ===" . PHP_EOL;

$env = crearEntornoDocente();

$response = $env['controller']->registrarCalificacion(array_merge($req, [
    'body' => [],
]));

verificarEstadoDocente(
    $response,
    400,
    'Rechaza registrar una calificación sin campos obligatorios.'
);

$env = crearEntornoDocente();

$response = $env['controller']->registrarCalificacion(array_merge($req, [
    'body' => bodyCalificacionDocente([
        'calificacion' => 'Z',
    ]),
]));

verificarEstadoDocente(
    $response,
    400,
    'Rechaza calificaciones fuera de la escala A-F.'
);

$env = crearEntornoDocente();

$response = $env['controller']->registrarCalificacion(array_merge($req, [
    'body' => bodyCalificacionDocente([
        'id_estudiante' => -1,
    ]),
]));

verificarEstadoDocente(
    $response,
    400,
    'Rechaza identificadores no positivos.'
);

$env = crearEntornoDocente();

$response = $env['controller']->registrarCalificacion(array_merge($req, [
    'body' => bodyCalificacionDocente([
        'actividad' => '',
    ]),
]));

verificarEstadoDocente(
    $response,
    400,
    'Rechaza una actividad vacía.'
);

/*
|--------------------------------------------------------------------------
| 2. PERFIL DOCENTE Y ASIGNACIONES
|--------------------------------------------------------------------------
*/

echo PHP_EOL . "=== PERFIL Y ASIGNACIONES ===" . PHP_EOL;

$env = crearEntornoDocente();
$scenario = 'no_profile';

$response = $env['controller']->listarCalificaciones($req);

verificarEstadoDocente(
    $response,
    403,
    'Rechaza consultar calificaciones sin perfil docente.'
);

$env = crearEntornoDocente();
$scenario = 'profile_error';

$response = $env['controller']->listarCalificaciones($req);

verificarEstadoDocente(
    $response,
    500,
    'Devuelve error cuando falla la consulta del perfil.'
);

$env = crearEntornoDocente();
$scenario = 'assignments_error';

$response = $env['controller']->listarCalificaciones($req);

verificarEstadoDocente(
    $response,
    500,
    'Devuelve error cuando falla la consulta de asignaciones.'
);

$env = crearEntornoDocente();
$scenario = 'no_assignments';

$response = $env['controller']->listarCalificaciones($req);

verificarEstadoDocente(
    $response,
    200,
    'Permite consultar calificaciones sin asignaciones.'
);

verifyDocente(
    count($response['body']['calificaciones'] ?? []) === 0,
    'Devuelve una lista vacía cuando no existen asignaciones.'
);

/*
|--------------------------------------------------------------------------
| 3. HORARIOS
|--------------------------------------------------------------------------
*/

echo PHP_EOL . "=== HORARIOS ===" . PHP_EOL;

$env = crearEntornoDocente();

$response = $env['controller']->listarHorariosDocente($req);

verificarEstadoDocente(
    $response,
    200,
    'Consulta los horarios del docente.'
);

verifyDocente(
    count($response['body']['horarios'] ?? []) === 1,
    'Devuelve el horario de la asignación.'
);

$horario = $response['body']['horarios'][0] ?? [];

verifyDocente(
    (int) ($horario['id_horario'] ?? 0) === 1,
    'Incluye el identificador del horario.'
);

verifyDocente(
    (int) ($horario['asignacion']['id_asignacion'] ?? 0) === 10,
    'Incluye la asignación dentro del horario.'
);

verifyDocente(
    (int) ($horario['aula']['id_aula'] ?? 0) === 1,
    'Incluye el aula dentro del horario.'
);

verifyDocente(
    (int) ($horario['turno']['id_turno'] ?? 0) === 1,
    'Incluye el turno dentro del horario.'
);

verifyDocente(
    (int) ($horario['seccion']['id_seccion'] ?? 0) === 1,
    'Incluye la sección dentro del horario.'
);

verifyDocente(
    (int) ($horario['grado']['id_grado'] ?? 0) === 1,
    'Incluye el grado dentro del horario.'
);

$env = crearEntornoDocente();
$scenario = 'no_assignments';

$response = $env['controller']->listarHorariosDocente($req);

verificarEstadoDocente(
    $response,
    200,
    'Consulta horarios aunque no tenga asignaciones.'
);

verifyDocente(
    count($response['body']['horarios'] ?? []) === 0,
    'No devuelve horarios sin asignaciones.'
);

/*
|--------------------------------------------------------------------------
| 4. ALUMNOS
|--------------------------------------------------------------------------
*/

echo PHP_EOL . "=== ALUMNOS ===" . PHP_EOL;

$env = crearEntornoDocente();

$response = $env['controller']->listarAlumnosDocente($req);

verificarEstadoDocente(
    $response,
    200,
    'Consulta los alumnos asignados al docente.'
);

verifyDocente(
    count($response['body']['alumnos'] ?? []) === 2,
    'Devuelve los estudiantes con inscripción activa.'
);

$alumno = $response['body']['alumnos'][0] ?? [];

verifyDocente(
    (int) ($alumno['id_seccion'] ?? 0) === 1,
    'Asocia el alumno con la sección de su inscripción.'
);

verifyDocente(
    (int) ($alumno['id_periodo'] ?? 0) === 1,
    'Asocia el alumno con el período de su inscripción.'
);

verifyDocente(
    isset($alumno['id_inscripcion']),
    'Incluye el identificador de la inscripción.'
);

$env = crearEntornoDocente();
$scenario = 'no_assignments';

$response = $env['controller']->listarAlumnosDocente($req);

verificarEstadoDocente(
    $response,
    200,
    'Consulta alumnos sin asignaciones.'
);

verifyDocente(
    count($response['body']['alumnos'] ?? []) === 0,
    'Devuelve lista vacía sin secciones asignadas.'
);

$env = crearEntornoDocente();
$scenario = 'no_inscriptions';

$response = $env['controller']->listarAlumnosDocente($req);

verifyDocente(
    count($response['body']['alumnos'] ?? []) === 0,
    'Devuelve lista vacía sin inscripciones activas.'
);

$env = crearEntornoDocente();
$scenario = 'inscriptions_error';

$response = $env['controller']->listarAlumnosDocente($req);

verificarEstadoDocente(
    $response,
    500,
    'Devuelve error cuando falla la consulta de inscripciones.'
);

$env = crearEntornoDocente();
$scenario = 'students_error';

$response = $env['controller']->listarAlumnosDocente($req);

verificarEstadoDocente(
    $response,
    500,
    'Devuelve error cuando falla la consulta de estudiantes.'
);

/*
|--------------------------------------------------------------------------
| 5. CALIFICACIONES
|--------------------------------------------------------------------------
*/

echo PHP_EOL . "=== CALIFICACIONES ===" . PHP_EOL;

$env = crearEntornoDocente();

$response = $env['controller']->listarCalificaciones($req);

verificarEstadoDocente(
    $response,
    200,
    'Consulta las calificaciones del docente.'
);

verifyDocente(
    count($response['body']['calificaciones'] ?? []) === 1,
    'Devuelve las calificaciones de sus asignaciones.'
);

verifyDocente(
    ($response['body']['calificaciones'][0]['calificacion'] ?? '') === 'B',
    'Devuelve la nota almacenada.'
);

$env = crearEntornoDocente();
$scenario = 'no_grades';

$response = $env['controller']->listarCalificaciones($req);

verifyDocente(
    count($response['body']['calificaciones'] ?? []) === 0,
    'Devuelve lista vacía cuando no hay calificaciones.'
);

$env = crearEntornoDocente();
$scenario = 'grades_error';

$response = $env['controller']->listarCalificaciones($req);

verificarEstadoDocente(
    $response,
    500,
    'Devuelve error cuando falla la consulta de calificaciones.'
);

/*
|--------------------------------------------------------------------------
| 6. REGISTRO DE CALIFICACIONES
|--------------------------------------------------------------------------
*/

echo PHP_EOL . "=== REGISTRO DE CALIFICACIONES ===" . PHP_EOL;

$env = crearEntornoDocente();

$response = $env['controller']->registrarCalificacion(array_merge($req, [
    'body' => bodyCalificacionDocente([
        'calificacion' => 'a',
    ]),
]));

verificarEstadoDocente(
    $response,
    201,
    'Registra una calificación válida.'
);

verifyDocente(
    ($response['body']['calificacion'][0]['calificacion'] ?? '') === 'A',
    'Normaliza la calificación a mayúscula.'
);

$gradeRequest = null;

foreach ($requests as $request) {
    if (
        $request['method'] === 'POST'
        && str_contains($request['url'], '/calificaciones')
    ) {
        $gradeRequest = $request;
        break;
    }
}

$gradePayload = json_decode(
    (string) ($gradeRequest['body'] ?? ''),
    true
) ?? [];

$gradeRow = $gradePayload[0] ?? [];

verifyDocente(
    (int) ($gradeRow['id_usuario_registro'] ?? 0) === 4,
    'Asocia la calificación con el usuario autenticado.'
);

verifyDocente(
    (int) ($gradeRow['id_asignacion'] ?? 0) === 10,
    'Guarda la asignación docente.'
);

verifyDocente(
    (int) ($gradeRow['id_lapso'] ?? 0) === 1,
    'Guarda el lapso académico.'
);

verifyDocente(
    (int) ($gradeRow['id_periodo'] ?? 0) === 1,
    'Guarda el período académico.'
);

verifyDocente(
    (int) ($gradeRow['id_seccion'] ?? 0) === 1,
    'Guarda la sección correspondiente.'
);

$env = crearEntornoDocente();
$scenario = 'no_profile';

$response = $env['controller']->registrarCalificacion(array_merge($req, [
    'body' => bodyCalificacionDocente(),
]));

verificarEstadoDocente(
    $response,
    403,
    'Impide registrar calificaciones sin perfil docente.'
);

$env = crearEntornoDocente();

$db['asignaciones_docentes'][0]['id_asignatura'] = 2;

$response = $env['controller']->registrarCalificacion(array_merge($req, [
    'body' => bodyCalificacionDocente(),
]));

verificarEstadoDocente(
    $response,
    403,
    'Impide registrar notas con una asignación que no coincide.'
);

$env = crearEntornoDocente();
$scenario = 'no_inscriptions';

$response = $env['controller']->registrarCalificacion(array_merge($req, [
    'body' => bodyCalificacionDocente(),
]));

verificarEstadoDocente(
    $response,
    400,
    'Impide calificar estudiantes sin inscripción activa.'
);

$env = crearEntornoDocente();
$scenario = 'no_lapso';

$response = $env['controller']->registrarCalificacion(array_merge($req, [
    'body' => bodyCalificacionDocente(),
]));

verificarEstadoDocente(
    $response,
    400,
    'Impide registrar notas en lapsos inexistentes o inactivos.'
);

$env = crearEntornoDocente();
$scenario = 'grade_insert_error';

$response = $env['controller']->registrarCalificacion(array_merge($req, [
    'body' => bodyCalificacionDocente(),
]));

verificarEstadoDocente(
    $response,
    400,
    'Devuelve error cuando Supabase rechaza la calificación.'
);

/*
|--------------------------------------------------------------------------
| 7. SOLICITUDES DE MODIFICACIÓN
|--------------------------------------------------------------------------
*/

echo PHP_EOL . "=== SOLICITUDES DE MODIFICACIÓN ===" . PHP_EOL;

$env = crearEntornoDocente();

$response = $env['controller']->listarSolicitudesDocente($req);

verificarEstadoDocente(
    $response,
    200,
    'Consulta las solicitudes del docente.'
);

verifyDocente(
    count($response['body']['solicitudes'] ?? []) === 1,
    'Devuelve las solicitudes registradas.'
);

$requestQuery = null;

foreach ($requests as $request) {
    if (
        $request['method'] === 'GET'
        && str_contains(
            $request['url'],
            '/solicitudes_modificacion_notas'
        )
    ) {
        $requestQuery = $request['url'];
        break;
    }
}

verifyDocente(
    $requestQuery !== null
    && str_contains(
        $requestQuery,
        'id_usuario_solicitante=eq.4'
    ),
    'Limita las solicitudes al usuario autenticado.'
);

$env = crearEntornoDocente();
$scenario = 'requests_error';

$response = $env['controller']->listarSolicitudesDocente($req);

verificarEstadoDocente(
    $response,
    500,
    'Devuelve error cuando falla la consulta de solicitudes.'
);

/*
|--------------------------------------------------------------------------
| 8. SOLICITAR MODIFICACIÓN DE NOTA
|--------------------------------------------------------------------------
*/

echo PHP_EOL . "=== SOLICITAR MODIFICACIÓN ===" . PHP_EOL;

$env = crearEntornoDocente();

$response = $env['controller']->solicitarModificacionNota(array_merge($req, [
    'body' => [],
]));

verificarEstadoDocente(
    $response,
    400,
    'Rechaza solicitudes sin campos obligatorios.'
);

$env = crearEntornoDocente();

$response = $env['controller']->solicitarModificacionNota(array_merge($req, [
    'body' => bodySolicitudDocente([
        'nota_nueva' => 'Z',
    ]),
]));

verificarEstadoDocente(
    $response,
    400,
    'Rechaza notas nuevas fuera de la escala A-F.'
);

$env = crearEntornoDocente();

$response = $env['controller']->solicitarModificacionNota(array_merge($req, [
    'body' => bodySolicitudDocente([
        'motivo' => '   ',
    ]),
]));

verificarEstadoDocente(
    $response,
    400,
    'Rechaza solicitudes sin motivo.'
);

$env = crearEntornoDocente();
$scenario = 'no_profile';

$response = $env['controller']->solicitarModificacionNota(array_merge($req, [
    'body' => bodySolicitudDocente(),
]));

verificarEstadoDocente(
    $response,
    403,
    'Impide solicitar cambios sin perfil docente.'
);

$env = crearEntornoDocente();

$response = $env['controller']->solicitarModificacionNota(array_merge($req, [
    'body' => bodySolicitudDocente([
        'id_calificacion' => 999,
    ]),
]));

verificarEstadoDocente(
    $response,
    404,
    'Devuelve 404 cuando la calificación no existe.'
);

$env = crearEntornoDocente();

$response = $env['controller']->solicitarModificacionNota(array_merge($req, [
    'body' => bodySolicitudDocente([
        'nota_nueva' => 'B',
    ]),
]));

verificarEstadoDocente(
    $response,
    400,
    'Rechaza una nota nueva igual a la nota actual.'
);

$env = crearEntornoDocente();

$response = $env['controller']->solicitarModificacionNota(array_merge($req, [
    'body' => bodySolicitudDocente(),
]));

verificarEstadoDocente(
    $response,
    201,
    'Registra correctamente una solicitud de modificación.'
);

$requestInsert = null;

foreach ($requests as $request) {
    if (
        $request['method'] === 'POST'
        && str_contains(
            $request['url'],
            '/solicitudes_modificacion_notas'
        )
    ) {
        $requestInsert = $request;
        break;
    }
}

$requestPayload = json_decode(
    (string) ($requestInsert['body'] ?? ''),
    true
) ?? [];

$requestRow = $requestPayload[0] ?? [];

verifyDocente(
    (int) ($requestRow['id_usuario_solicitante'] ?? 0) === 4,
    'Asocia la solicitud con el usuario autenticado.'
);

verifyDocente(
    ($requestRow['estado'] ?? '') === 'PENDIENTE',
    'Crea la solicitud en estado PENDIENTE.'
);

verifyDocente(
    ($requestRow['nota_anterior'] ?? '') === 'B',
    'Guarda la nota anterior.'
);

verifyDocente(
    ($requestRow['nota_nueva'] ?? '') === 'A',
    'Guarda la nueva nota solicitada.'
);

$env = crearEntornoDocente();
$scenario = 'request_insert_error';

$response = $env['controller']->solicitarModificacionNota(array_merge($req, [
    'body' => bodySolicitudDocente(),
]));

verificarEstadoDocente(
    $response,
    400,
    'Devuelve error cuando Supabase rechaza la solicitud.'
);

/*
|--------------------------------------------------------------------------
| 9. REPORTES
|--------------------------------------------------------------------------
*/

echo PHP_EOL . "=== REPORTES ===" . PHP_EOL;

$env = crearEntornoDocente();

$response = $env['controller']->listarReportesDocente($req);

verificarEstadoDocente(
    $response,
    200,
    'Consulta los reportes del docente.'
);

verifyDocente(
    count($response['body']['reportes'] ?? []) === 1,
    'Devuelve los reportes disponibles.'
);

$reportQuery = null;

foreach ($requests as $request) {
    if (
        $request['method'] === 'GET'
        && str_contains($request['url'], '/reportes')
    ) {
        $reportQuery = $request['url'];
        break;
    }
}

verifyDocente(
    $reportQuery !== null
    && str_contains(
        $reportQuery,
        'id_usuario_autor=eq.4'
    ),
    'Limita los reportes al usuario docente autenticado.'
);

$env = crearEntornoDocente();
$scenario = 'reports_error';

$response = $env['controller']->listarReportesDocente($req);

verificarEstadoDocente(
    $response,
    500,
    'Devuelve error cuando falla la consulta de reportes.'
);

/*
|--------------------------------------------------------------------------
| 10. VALIDACIÓN DE CREACIÓN DE REPORTES
|--------------------------------------------------------------------------
*/

echo PHP_EOL . "=== CREACIÓN DE REPORTES ===" . PHP_EOL;

$env = crearEntornoDocente();

$response = $env['controller']->crearReporteDocente(array_merge($req, [
    'body' => [],
]));

verificarEstadoDocente(
    $response,
    400,
    'Rechaza reportes sin estudiante.'
);

$env = crearEntornoDocente();

$response = $env['controller']->crearReporteDocente(array_merge($req, [
    'body' => bodyReporteDocente([
        'id_estudiante' => -1,
    ]),
]));

verificarEstadoDocente(
    $response,
    400,
    'Rechaza identificadores de estudiante no válidos.'
);

$env = crearEntornoDocente();

$response = $env['controller']->crearReporteDocente(array_merge($req, [
    'body' => bodyReporteDocente([
        'titulo' => '',
    ]),
]));

verificarEstadoDocente(
    $response,
    400,
    'Rechaza reportes sin título.'
);

$env = crearEntornoDocente();

$response = $env['controller']->crearReporteDocente(array_merge($req, [
    'body' => bodyReporteDocente([
        'comentario' => '',
    ]),
]));

verificarEstadoDocente(
    $response,
    400,
    'Rechaza reportes sin comentario.'
);

$env = crearEntornoDocente();

$response = $env['controller']->crearReporteDocente(array_merge($req, [
    'body' => bodyReporteDocente([
        'tipo_reporte' => 'tipo_inexistente',
    ]),
]));

verificarEstadoDocente(
    $response,
    400,
    'Rechaza tipos de reporte no permitidos.'
);

$env = crearEntornoDocente();
$scenario = 'no_inscriptions';

$response = $env['controller']->crearReporteDocente(array_merge($req, [
    'body' => bodyReporteDocente(),
]));

verificarEstadoDocente(
    $response,
    403,
    'Impide reportar estudiantes sin inscripción activa asignada.'
);

/*
|--------------------------------------------------------------------------
| 11. CREACIÓN CORRECTA DE REPORTES
|--------------------------------------------------------------------------
*/

echo PHP_EOL . "=== CREACIÓN CORRECTA DE REPORTES ===" . PHP_EOL;

$env = crearEntornoDocente();

$response = $env['controller']->crearReporteDocente(array_merge($req, [
    'body' => bodyReporteDocente(),
]));

verificarEstadoDocente(
    $response,
    201,
    'Crea correctamente un reporte académico.'
);

$reportInsert = null;

foreach ($requests as $request) {
    if (
        $request['method'] === 'POST'
        && str_contains($request['url'], '/reportes')
    ) {
        $reportInsert = $request;
        break;
    }
}

$reportPayload = json_decode(
    (string) ($reportInsert['body'] ?? ''),
    true
) ?? [];

$reportRow = $reportPayload[0] ?? [];

verifyDocente(
    (int) ($reportRow['id_usuario_autor'] ?? 0) === 4,
    'Asocia el reporte con el usuario autenticado.'
);

verifyDocente(
    (int) ($reportRow['id_estudiante'] ?? 0) === 1,
    'Asocia el reporte con el estudiante indicado.'
);

verifyDocente(
    ($reportRow['tipo_reporte'] ?? '') === 'academico',
    'Guarda el tipo de reporte seleccionado.'
);

$env = crearEntornoDocente();
$scenario = 'report_insert_error';

$response = $env['controller']->crearReporteDocente(array_merge($req, [
    'body' => bodyReporteDocente(),
]));

verificarEstadoDocente(
    $response,
    400,
    'Devuelve error cuando Supabase rechaza el reporte.'
);

/*
|--------------------------------------------------------------------------
| 12. ROLES
|--------------------------------------------------------------------------
*/

echo PHP_EOL . "=== NORMALIZACIÓN DE ROLES ===" . PHP_EOL;

verifyDocente(
    AuthMiddleware::normalizarRol('DOCENTE') === 'docente',
    'Normaliza el rol DOCENTE.'
);

verifyDocente(
    AuthMiddleware::normalizarRol('Docentes') === 'docente',
    'Normaliza el alias DOCENTES.'
);

verifyDocente(
    AuthMiddleware::normalizarRol('DIRECTOR') === 'direccion',
    'Normaliza el rol DIRECTOR.'
);

/*
|--------------------------------------------------------------------------
| RESULTADO FINAL
|--------------------------------------------------------------------------
*/

Http::disableTestMode();

echo PHP_EOL;
echo "========================================" . PHP_EOL;
echo "PRUEBAS DEL MÓDULO DOCENTE" . PHP_EOL;
echo "========================================" . PHP_EOL;
echo "Comprobaciones: {$checks}" . PHP_EOL;
echo "Fallos: " . count($failures) . PHP_EOL;

if ($failures !== []) {
    echo PHP_EOL . "DETALLE DE FALLOS:" . PHP_EOL;

    foreach ($failures as $failure) {
        echo " - {$failure}" . PHP_EOL;
    }

    fwrite(STDERR, "RESULTADO: PRUEBAS FALLIDAS" . PHP_EOL);
    exit(1);
}

echo "RESULTADO: TODAS LAS PRUEBAS APROBADAS" . PHP_EOL;
echo "========================================" . PHP_EOL;

exit(0);
