<?php

declare(strict_types=1);

// Evita que las respuestas JSON del controlador interfieran con la salida CLI.
ob_start();

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\SupabaseClient;
use App\Controllers\HorarioController;

$checks = 0;
$failures = [];
$results = [];

function verificarHorario(bool $condition, string $message): void
{
    global $checks, $failures, $results;

    $checks++;

    if ($condition) {
        $results[] = "[OK] {$message}";
        return;
    }

    $failures[] = $message;
    $results[] = "[FALLO] {$message}";
}

function verificarEstadoHorario(array $response, int $expected, string $message): void
{
    verificarHorario(
        ($response['status'] ?? null) === $expected,
        $message . ' (esperado: ' . $expected . ', recibido: '
        . ($response['status'] ?? 'sin estado') . ').'
    );
}

/**
 * Entorno aislado: todas las consultas se resuelven en memoria.
 * No se realizan solicitudes reales a Supabase.
 */
function crearEntornoHorario(array $overrides = [], array $forcedErrors = []): array
{
    $db = [
        'horarios' => [],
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
                'id_docente' => 2,
                'id_asignatura' => 2,
                'id_seccion' => 1,
                'id_periodo' => 1,
                'es_docente_guia' => false,
                'estado' => true,
            ],
            [
                'id_asignacion' => 12,
                'id_docente' => 3,
                'id_asignatura' => 3,
                'id_seccion' => 3,
                'id_periodo' => 1,
                'es_docente_guia' => false,
                'estado' => true,
            ],
        ],
        'aulas' => [
            ['id_aula' => 1, 'nombre_aula' => 'Aula 1', 'descripcion' => 'Principal', 'estado' => true],
            ['id_aula' => 2, 'nombre_aula' => 'Aula 2', 'descripcion' => 'Secundaria', 'estado' => true],
        ],
        'turnos' => [
            ['id_turno' => 1, 'nombre_turno' => 'Mañana', 'hora_inicio' => '07:00:00', 'hora_fin' => '12:00:00', 'estado' => true],
            ['id_turno' => 2, 'nombre_turno' => 'Tarde', 'hora_inicio' => '13:00:00', 'hora_fin' => '18:00:00', 'estado' => true],
        ],
        'docentes' => [
            ['id_docente' => 1, 'nombres' => 'Ana', 'apellidos' => 'Pérez', 'estado' => true],
            ['id_docente' => 2, 'nombres' => 'Luis', 'apellidos' => 'Rojas', 'estado' => true],
            ['id_docente' => 3, 'nombres' => 'Marta', 'apellidos' => 'Díaz', 'estado' => true],
        ],
        'asignaturas' => [
            ['id_asignatura' => 1, 'nombre_asignatura' => 'Matemática', 'estado' => true],
            ['id_asignatura' => 2, 'nombre_asignatura' => 'Lengua', 'estado' => true],
            ['id_asignatura' => 3, 'nombre_asignatura' => 'Historia', 'estado' => true],
        ],
        'secciones' => [
            ['id_seccion' => 1, 'nombre_seccion' => 'A', 'id_grado' => 1, 'estado' => true],
            ['id_seccion' => 2, 'nombre_seccion' => 'B', 'id_grado' => 2, 'estado' => true],
            ['id_seccion' => 3, 'nombre_seccion' => 'C', 'id_grado' => 3, 'estado' => true],
        ],
        'grados' => [
            ['id_grado' => 1, 'nombre_grado' => 'Primero', 'estado' => true],
            ['id_grado' => 2, 'nombre_grado' => 'Segundo', 'estado' => true],
            ['id_grado' => 3, 'nombre_grado' => 'Tercero', 'estado' => true],
        ],
        'periodos_academicos' => [
            [
                'id_periodo' => 1,
                'nombre_periodo' => '2026-2027',
                'fecha_inicio' => '2026-01-01',
                'fecha_fin' => '2026-12-31',
                'estado' => true,
            ],
        ],
    ];

    foreach ($overrides as $table => $rows) {
        $db[$table] = $rows;
    }

    $requests = [];

    $transport = static function (
        string $method,
        string $url,
        ?string $body,
        array $headers
    ) use (&$db, &$forcedErrors, &$requests): array {
        $requests[] = [
            'method' => strtoupper($method),
            'url' => $url,
            'body' => $body,
            'headers' => $headers,
        ];

        $path = (string) (parse_url($url, PHP_URL_PATH) ?? '');
        $table = basename($path);
        $query = [];
        parse_str((string) (parse_url($url, PHP_URL_QUERY) ?? ''), $query);

        $errorKey = strtoupper($method) . ':' . $table;
        if (isset($forcedErrors[$errorKey])) {
            $error = $forcedErrors[$errorKey];
            unset($forcedErrors[$errorKey]);

            return [
                'data' => null,
                'error' => [
                    'code' => $error['code'] ?? '',
                    'message' => $error['message'] ?? 'Error simulado',
                    'details' => $error['details'] ?? '',
                    'hint' => '',
                ],
                'status' => $error['status'] ?? 400,
            ];
        }

        if (!array_key_exists($table, $db)) {
            return ['data' => [], 'error' => null, 'status' => 200];
        }

        $payload = [];
        if ($body !== null && $body !== '') {
            $decoded = json_decode($body, true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }

        $single = false;
        foreach ($headers as $key => $value) {
            if (
                strtolower((string) $key) === 'accept'
                && str_contains(strtolower((string) $value), 'application/vnd.pgrst.object')
            ) {
                $single = true;
                break;
            }
        }

        $matches = static function (array $row) use ($query): bool {
            foreach ($query as $field => $filter) {
                if (!is_string($filter) || in_array($field, ['select', 'order', 'limit', 'offset'], true)) {
                    continue;
                }

                if (str_starts_with($filter, 'eq.')) {
                    $expected = substr($filter, 3);
                    if (!array_key_exists($field, $row)) {
                        return false;
                    }
                    $actual = $row[$field];
                    if (is_bool($actual)) {
                        $actual = $actual ? 'true' : 'false';
                    }
                    if ((string) $actual !== $expected) {
                        return false;
                    }
                    continue;
                }

                if (preg_match('/^in\.\((.*)\)$/', $filter, $m) === 1) {
                    $values = $m[1] === '' ? [] : explode(',', $m[1]);
                    if (!array_key_exists($field, $row) || !in_array((string) $row[$field], $values, true)) {
                        return false;
                    }
                }
            }

            return true;
        };

        if ($method === 'GET') {
            $rows = array_values(array_filter($db[$table], $matches));

            if (isset($query['order'])) {
                $orderParts = explode(',', (string) $query['order']);
                usort($rows, static function (array $a, array $b) use ($orderParts): int {
                    foreach ($orderParts as $part) {
                        [$field, $direction] = array_pad(explode('.', $part), 2, 'asc');
                        $comparison = ($a[$field] ?? '') <=> ($b[$field] ?? '');
                        if ($comparison !== 0) {
                            return strtolower($direction) === 'desc' ? -$comparison : $comparison;
                        }
                    }
                    return 0;
                });
            }

            if (isset($query['limit'])) {
                $rows = array_slice($rows, 0, max(0, (int) $query['limit']));
            }

            return [
                'data' => $single ? ($rows[0] ?? null) : $rows,
                'error' => null,
                'status' => 200,
            ];
        }

        if ($method === 'POST') {
            $nextId = 1;
            foreach ($db[$table] as $row) {
                foreach (['id_horario', 'id_asignacion'] as $idField) {
                    if (isset($row[$idField])) {
                        $nextId = max($nextId, (int) $row[$idField] + 1);
                    }
                }
            }

            if ($table === 'horarios') {
                $payload['id_horario'] = $nextId;
            }

            $db[$table][] = $payload;
            return ['data' => [$payload], 'error' => null, 'status' => 201];
        }

        if ($method === 'PATCH' || $method === 'PUT') {
            $updated = [];
            foreach ($db[$table] as &$row) {
                if (!$matches($row)) {
                    continue;
                }
                foreach ($payload as $field => $value) {
                    $row[$field] = $value;
                }
                $updated[] = $row;
            }
            unset($row);

            return [
                'data' => $single ? ($updated[0] ?? null) : $updated,
                'error' => null,
                'status' => 200,
            ];
        }

        return ['data' => [], 'error' => null, 'status' => 200];
    };

    $client = new SupabaseClient(
        'https://project.supabase.co',
        'sb_publishable_test_key',
        $transport,
        'test_secret_key'
    );
    $client->setAccessToken('test_user_access_token');

    return [
        'controller' => new HorarioController($client),
        'db' => &$db,
        'errors' => &$forcedErrors,
        'requests' => &$requests,
    ];
}

function datosNuevoHorario(array $overrides = []): array
{
    return array_merge([
        'id_asignacion' => 10,
        'id_aula' => 1,
        'id_turno' => 1,
        'dia_semana' => 'LUNES',
        'hora_inicio' => '08:00',
        'hora_fin' => '09:00',
        'estado' => true,
    ], $overrides);
}

function ejecutarCrearHorario(array $datos, array $overrides = [], array $errors = []): array
{
    $env = crearEntornoHorario($overrides, $errors);
    $response = $env['controller']->crearHorario(['body' => $datos]);
    return ['response' => $response, 'env' => $env];
}

function runHorarioTests(): void
{
    echo "\n=== PRUEBAS DEL MÓDULO HORARIOS ===\n\n";

    // Validaciones de entrada que deben detenerse antes de consultar la base.
    $env = crearEntornoHorario();
    verificarEstadoHorario(
        $env['controller']->crearHorario(['body' => ['id_asignacion' => 10]]),
        400,
        'Rechaza la creación sin los campos obligatorios'
    );

    $env = crearEntornoHorario();
    verificarEstadoHorario(
        $env['controller']->crearHorario(['body' => datosNuevoHorario(['dia_semana' => 'DOMINGO'])]),
        400,
        'Rechaza días fuera de lunes a viernes'
    );

    $env = crearEntornoHorario();
    verificarEstadoHorario(
        $env['controller']->crearHorario(['body' => datosNuevoHorario(['hora_inicio' => '25:00'])]),
        400,
        'Rechaza horas fuera del formato de 24 horas'
    );

    $env = crearEntornoHorario();
    verificarEstadoHorario(
        $env['controller']->crearHorario(['body' => datosNuevoHorario(['hora_inicio' => '09:00', 'hora_fin' => '09:00'])]),
        400,
        'Rechaza una hora final igual a la inicial'
    );

    $env = crearEntornoHorario();
    verificarEstadoHorario(
        $env['controller']->crearHorario(['body' => datosNuevoHorario(['id_aula' => 0])]),
        400,
        'Rechaza identificadores no positivos'
    );

    // Creación válida y normalización.
    $result = ejecutarCrearHorario(datosNuevoHorario([
    'dia_semana' => 'miércoles',
    'hora_inicio' => '08:15',
    'hora_fin' => '09:45',
]));

verificarEstadoHorario(
    $result['response'],
    201,
    'Registra un horario válido'
);

$created = $result['response']['body']['horario'] ?? [];

// Supabase puede devolver el registro insertado dentro de un arreglo.
$created = $created[0] ?? $created;
    echo "\n=== DIAGNÓSTICO DE NORMALIZACIÓN ===\n";
var_export([
    'horario_respuesta' => $created,
    'horario_persistido' => $result['env']['db']['horarios'],
]);
echo "\n==================================\n";

    verificarHorario(($created['dia_semana'] ?? null) === 'MIERCOLES', 'Normaliza el día de la semana');
    verificarHorario(($created['hora_inicio'] ?? null) === '08:15:00', 'Normaliza la hora de inicio a HH:MM:SS');
    verificarHorario(($created['hora_fin'] ?? null) === '09:45:00', 'Normaliza la hora final a HH:MM:SS');
    verificarHorario(count($result['env']['db']['horarios']) === 1, 'Persiste el horario en el transporte simulado');

    // Integridad de entidades y límites del turno.
    $result = ejecutarCrearHorario(datosNuevoHorario(), [
        'aulas' => [['id_aula' => 1, 'nombre_aula' => 'Aula 1', 'estado' => false]],
    ]);
    verificarEstadoHorario($result['response'], 409, 'Rechaza un aula inactiva');

    $result = ejecutarCrearHorario(datosNuevoHorario(['id_asignacion' => 999]));
    verificarEstadoHorario($result['response'], 404, 'Rechaza una asignación inexistente');

    $result = ejecutarCrearHorario(datosNuevoHorario(['hora_inicio' => '11:30', 'hora_fin' => '12:30']));
    verificarEstadoHorario($result['response'], 409, 'Rechaza un horario que excede los límites del turno');

    // Conflictos preventivos por docente, sección y aula.
    $horarioConflicto = static fn (int $id, int $asignacion, int $aula = 1): array => [
        'id_horario' => $id,
        'id_asignacion' => $asignacion,
        'id_aula' => $aula,
        'id_turno' => 1,
        'dia_semana' => 'LUNES',
        'hora_inicio' => '08:30:00',
        'hora_fin' => '09:30:00',
        'estado' => true,
    ];

    $result = ejecutarCrearHorario(datosNuevoHorario(), [
        'horarios' => [$horarioConflicto(90, 10, 2)],
    ]);
    verificarEstadoHorario($result['response'], 409, 'Detecta conflicto de horario del mismo docente');
    verificarHorario(($result['response']['body']['conflicto'] ?? null) === 'DOCENTE', 'Identifica el conflicto de docente');

    $result = ejecutarCrearHorario(datosNuevoHorario(), [
        'horarios' => [$horarioConflicto(91, 11, 2)],
    ]);
    verificarEstadoHorario($result['response'], 409, 'Detecta conflicto de horario de la misma sección');
    verificarHorario(($result['response']['body']['conflicto'] ?? null) === 'SECCION', 'Identifica el conflicto de sección');

    $result = ejecutarCrearHorario(datosNuevoHorario(), [
        'horarios' => [$horarioConflicto(92, 12, 1)],
    ]);
    verificarEstadoHorario($result['response'], 409, 'Detecta conflicto de ocupación del aula');
    verificarHorario(($result['response']['body']['conflicto'] ?? null) === 'AULA', 'Identifica el conflicto de aula');

    // Los recursos pueden reutilizarse cuando los intervalos no se solapan.
    $result = ejecutarCrearHorario(datosNuevoHorario([
        'hora_inicio' => '10:00',
        'hora_fin' => '11:00',
    ]), [
        'horarios' => [$horarioConflicto(93, 10, 2)],
    ]);
    verificarEstadoHorario($result['response'], 201, 'Permite al mismo docente otro horario en un intervalo separado');

    $result = ejecutarCrearHorario(datosNuevoHorario([
        'hora_inicio' => '10:00',
        'hora_fin' => '11:00',
    ]), [
        'horarios' => [$horarioConflicto(94, 11, 2)],
    ]);
    verificarEstadoHorario($result['response'], 201, 'Permite a la misma sección otra clase en un intervalo separado');

    $result = ejecutarCrearHorario(datosNuevoHorario([
        'hora_inicio' => '10:00',
        'hora_fin' => '11:00',
    ]), [
        'horarios' => [$horarioConflicto(95, 12, 1)],
    ]);
    verificarEstadoHorario($result['response'], 201, 'Permite reutilizar el aula en un intervalo separado');

    $result = ejecutarCrearHorario(datosNuevoHorario([
        'hora_inicio' => '09:30',
        'hora_fin' => '10:30',
    ]), [
        'horarios' => [$horarioConflicto(96, 10, 2)],
    ]);
    verificarEstadoHorario($result['response'], 201, 'Permite horarios contiguos sin solapamiento');

    // Errores de integridad devueltos por PostgreSQL.
    foreach (['23P01', '23505'] as $code) {
        $result = ejecutarCrearHorario(datosNuevoHorario(), [], [
            'POST:horarios' => [
                'code' => $code,
                'message' => 'DETALLE_INTERNO_NO_PUBLICAR',
                'details' => 'restricción interna',
                'status' => 409,
            ],
        ]);
        verificarEstadoHorario($result['response'], 409, "Convierte PostgreSQL {$code} en HTTP 409");
        $body = json_encode($result['response']['body'] ?? [], JSON_UNESCAPED_UNICODE);
        verificarHorario(!str_contains((string) $body, 'DETALLE_INTERNO_NO_PUBLICAR'), "No expone detalles internos de {$code}");
    }

    $result = ejecutarCrearHorario(datosNuevoHorario(), [], [
        'POST:horarios' => ['code' => '23514', 'message' => 'CHECK_INTERNO', 'status' => 409],
    ]);
    verificarEstadoHorario($result['response'], 409, 'Convierte PostgreSQL 23514 en HTTP 409');

    $result = ejecutarCrearHorario(datosNuevoHorario(), [], [
        'POST:horarios' => ['code' => '23503', 'message' => 'FK_INTERNA', 'status' => 409],
    ]);
    verificarEstadoHorario($result['response'], 409, 'Convierte PostgreSQL 23503 en HTTP 409');

    // Listado y enriquecimiento de relaciones.
    $horarioListado = [
        'id_horario' => 7,
        'id_asignacion' => 10,
        'id_aula' => 1,
        'id_turno' => 1,
        'dia_semana' => 'LUNES',
        'hora_inicio' => '08:00:00',
        'hora_fin' => '09:00:00',
        'estado' => true,
    ];
    $env = crearEntornoHorario(['horarios' => [$horarioListado]]);
    $listResponse = $env['controller']->listarHorarios(['query' => []]);
    verificarEstadoHorario($listResponse, 200, 'Consulta el listado de horarios');
    $listed = $listResponse['body']['horarios'][0] ?? [];
    verificarHorario(($listed['id_horario'] ?? null) === 7, 'Incluye el identificador del horario');
    verificarHorario(($listed['docente']['nombres'] ?? null) === 'Ana', 'Enriquece el horario con el docente');
    verificarHorario(($listed['asignatura']['nombre_asignatura'] ?? null) === 'Matemática', 'Enriquece el horario con la asignatura');
    verificarHorario(($listed['seccion']['nombre_seccion'] ?? null) === 'A', 'Enriquece el horario con la sección');
    verificarHorario(($listed['grado']['nombre_grado'] ?? null) === 'Primero', 'Enriquece el horario con el grado');
    verificarHorario(($listed['periodo']['nombre_periodo'] ?? null) === '2026-2027', 'Enriquece el horario con el período');
    verificarHorario(($listed['aula']['nombre_aula'] ?? null) === 'Aula 1', 'Enriquece el horario con el aula');
    verificarHorario(($listed['turno']['nombre_turno'] ?? null) === 'Mañana', 'Enriquece el horario con el turno');

    $env = crearEntornoHorario();
    $emptyResponse = $env['controller']->listarHorarios(['query' => []]);
    verificarEstadoHorario($emptyResponse, 200, 'Devuelve correctamente un listado vacío');
    verificarHorario(($emptyResponse['body']['horarios'] ?? null) === [], 'El listado vacío contiene un arreglo de horarios');

    $env = crearEntornoHorario();
    verificarEstadoHorario(
        $env['controller']->listarHorarios(['query' => ['id_docente' => 'abc']]),
        400,
        'Rechaza filtros académicos con identificadores inválidos'
    );

    $env = crearEntornoHorario([], [
        'GET:horarios' => ['code' => 'XX000', 'message' => 'Fallo simulado', 'status' => 500],
    ]);
    verificarEstadoHorario(
        $env['controller']->listarHorarios(['query' => []]),
        500,
        'Devuelve HTTP 500 cuando falla la consulta de horarios'
    );

    // Actualización y cambio de estado.
    $registro = [
        'id_horario' => 5,
        'id_asignacion' => 10,
        'id_aula' => 1,
        'id_turno' => 1,
        'dia_semana' => 'LUNES',
        'hora_inicio' => '08:00:00',
        'hora_fin' => '09:00:00',
        'estado' => true,
    ];
    $env = crearEntornoHorario(['horarios' => [$registro]]);
    $update = $env['controller']->actualizarHorario([
        'params' => ['id' => 5],
        'body' => ['dia_semana' => 'MARTES'],
    ]);
    verificarEstadoHorario($update, 200, 'Actualiza un horario existente');
    verificarHorario(($env['db']['horarios'][0]['dia_semana'] ?? null) === 'MARTES', 'Guarda el cambio de día del horario');

    $env = crearEntornoHorario(['horarios' => [$registro]]);
    verificarEstadoHorario(
        $env['controller']->actualizarHorario(['params' => ['id' => 5], 'body' => ['campo_no_permitido' => 1]]),
        400,
        'Rechaza campos no permitidos durante la actualización'
    );

    $env = crearEntornoHorario();
    verificarEstadoHorario(
        $env['controller']->actualizarHorario(['params' => ['id' => 999], 'body' => ['dia_semana' => 'MARTES']]),
        404,
        'Devuelve HTTP 404 al actualizar un horario inexistente'
    );

    $env = crearEntornoHorario(['horarios' => [$registro]]);
    $stateResponse = $env['controller']->cambiarEstadoHorario([
        'params' => ['id' => 5],
        'body' => ['estado' => false],
    ]);
    verificarEstadoHorario($stateResponse, 200, 'Permite desactivar un horario');
    verificarHorario(($env['db']['horarios'][0]['estado'] ?? null) === false, 'Persiste el estado inactivo del horario');

    $env = crearEntornoHorario(['horarios' => [$registro]]);
    verificarEstadoHorario(
        $env['controller']->cambiarEstadoHorario(['params' => ['id' => 5], 'body' => ['estado' => 'desconocido']]),
        400,
        'Rechaza un estado no reconocible'
    );

    // Descarta el JSON emitido internamente por Http::json() durante
    // las pruebas y presenta únicamente el resumen de la suite.
    if (ob_get_level() > 0) {
        ob_end_clean();
    }

    echo "\n=== PRUEBAS DEL MÓDULO HORARIOS ===\n\n";

    foreach ($GLOBALS['results'] as $result) {
        echo $result . "\n";
    }

    echo "\n========================================\n";
    echo "Comprobaciones de Horarios: {$GLOBALS['checks']}\n";
    echo 'Fallos: ' . count($GLOBALS['failures']) . "\n";
    echo "========================================\n";

    if ($GLOBALS['failures'] !== []) {
        echo "RESULTADO: HAY PRUEBAS FALLIDAS\n";
        exit(1);
    }

    echo "RESULTADO: TODAS LAS PRUEBAS APROBADAS\n";
}

runHorarioTests();
