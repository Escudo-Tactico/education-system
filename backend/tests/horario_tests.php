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
            [
                'id_asignacion' => 13,
                'id_docente' => 1,
                'id_asignatura' => 2,
                'id_seccion' => 2,
                'id_periodo' => 2,
                'es_docente_guia' => false,
                'estado' => true,
            ],
        ],
        'aulas' => [
            ['id_aula' => 1, 'nombre_aula' => 'Aula 1', 'descripcion' => 'Principal', 'estado' => true],
            ['id_aula' => 2, 'nombre_aula' => 'Aula 2', 'descripcion' => 'Secundaria', 'estado' => true],
            ['id_aula' => 3, 'nombre_aula' => 'Aula 3', 'descripcion' => 'Terciaria', 'estado' => true],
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
            ['id_seccion' => 1, 'nombre_seccion' => 'A', 'id_grado' => 1, 'id_aula' => 1, 'estado' => true],
            ['id_seccion' => 2, 'nombre_seccion' => 'B', 'id_grado' => 2, 'id_aula' => 2, 'estado' => true],
            ['id_seccion' => 3, 'nombre_seccion' => 'C', 'id_grado' => 3, 'id_aula' => 3, 'estado' => true],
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
            [
                'id_periodo' => 2,
                'nombre_periodo' => '2027',
                'fecha_inicio' => '2027-01-01',
                'fecha_fin' => '2027-12-31',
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

    /*
     * SupabaseClient::insert() envuelve los registros
     * asociativos dentro de una lista.
     *
     * El transporte simulado debe extraer el registro
     * para reproducir correctamente el comportamiento
     * esperado por el controlador.
     */
    if (
        array_is_list($payload)
        && isset($payload[0])
        && is_array($payload[0])
    ) {
        $payload = $payload[0];
    }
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
                        $nextId = max(
                            $nextId,
                            (int) $row[$idField] + 1
                        );
                    }
                }
            }

            /*
             * SupabaseClient::insert() envía los registros
             * como una lista, incluso cuando se inserta uno solo.
             *
             * El transporte simulado debe extraer el registro
             * antes de simular los triggers y persistirlo.
             */
            if ($table === 'horarios') {
                if (array_is_list($payload)) {
                    $payload = $payload[0] ?? [];
                }

                if (!is_array($payload)) {
                    return [
                        'data' => null,
                        'error' => [
                            'code' => '22023',
                            'message' => 'Payload de horario inválido.',
                        ],
                        'status' => 400,
                    ];
                }

                $payload['id_horario'] = $nextId;

                /*
                 * Simula el trigger de PostgreSQL:
                 * el horario hereda el aula de su sección.
                 */
                $idAsignacion = (int) (
                    $payload['id_asignacion'] ?? 0
                );

                foreach ($db['asignaciones_docentes'] as $asignacion) {
                    if (
                        (int) $asignacion['id_asignacion']
                        !== $idAsignacion
                    ) {
                        continue;
                    }

                    foreach ($db['secciones'] as $seccion) {
                        if (
                            (int) $seccion['id_seccion']
                            === (int) $asignacion['id_seccion']
                        ) {
                            $payload['id_aula'] =
                                $seccion['id_aula'] ?? null;

                            break 2;
                        }
                    }
                }

                // Persiste un registro asociativo.
                $db[$table][] = $payload;

                // PostgREST devuelve la representación como lista.
                return [
                    'data' => [$payload],
                    'error' => null,
                    'status' => 201,
                ];
            }

            // Comportamiento genérico para otras tablas.
            $db[$table][] = $payload;

            return [
                'data' => $payload,
                'error' => null,
                'status' => 201,
            ];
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
                if ($table === 'horarios' && array_key_exists('id_asignacion', $payload)) {
                    foreach ($db['asignaciones_docentes'] as $asignacion) {
                        if ((int) $asignacion['id_asignacion'] === (int) $row['id_asignacion']) {
                            foreach ($db['secciones'] as $seccion) {
                                if ((int) $seccion['id_seccion'] === (int) $asignacion['id_seccion']) {
                                    $row['id_aula'] = $seccion['id_aula'] ?? null;
                                    break 2;
                                }
                            }
                        }
                    }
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
        $env['controller']->crearHorario(['body' => datosNuevoHorario(['id_aula' => 1])]),
        400,
        'Rechaza el envío manual del aula durante la creación'
    );

    // Creación válida y normalización.
    $result = ejecutarCrearHorario(datosNuevoHorario(['dia_semana' => 'miércoles', 'hora_inicio' => '08:15', 'hora_fin' => '09:45']));
    verificarEstadoHorario($result['response'], 201, 'Registra un horario válido');
    $created = $result['response']['body']['horario'] ?? [];
    verificarHorario(($created['dia_semana'] ?? null) === 'MIERCOLES', 'Normaliza el día de la semana');
    verificarHorario(($created['hora_inicio'] ?? null) === '08:15:00', 'Normaliza la hora de inicio a HH:MM:SS');
    verificarHorario(($created['hora_fin'] ?? null) === '09:45:00', 'Normaliza la hora final a HH:MM:SS');
    verificarHorario(count($result['env']['db']['horarios']) === 1, 'Persiste el horario en el transporte simulado');
    verificarHorario((int) ($created['id_aula'] ?? 0) === 1, 'La base de datos asigna automáticamente el aula de la sección');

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

    $horarioInactivoConflicto = $horarioConflicto(97, 10, 1);
    $horarioInactivoConflicto['estado'] = false;
    $result = ejecutarCrearHorario(datosNuevoHorario(), [
        'horarios' => [$horarioInactivoConflicto],
    ]);
    verificarEstadoHorario(
        $result['response'],
        201,
        'No considera un horario inactivo como conflicto'
    );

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
    verificarHorario((int) ($env['db']['horarios'][0]['id_aula'] ?? 0) === 1, 'Conserva el aula heredada al actualizar otros campos');

    // La actualización no puede seleccionar un aula independiente.
    $env = crearEntornoHorario(['horarios' => [$registro]]);
    verificarEstadoHorario(
        $env['controller']->actualizarHorario([
            'params' => ['id' => 5],
            'body' => ['id_aula' => 2],
        ]),
        400,
        'Rechaza modificar id_aula directamente durante la actualización'
    );

    // Cambiar la asignación válida cambia el aula heredada desde su sección.
    $env = crearEntornoHorario(['horarios' => [$registro]]);
    $cambioAsignacion = $env['controller']->actualizarHorario([
        'params' => ['id' => 5],
        'body' => ['id_asignacion' => 12],
    ]);
    verificarEstadoHorario($cambioAsignacion, 200, 'Permite cambiar la asignación cuando es válida');
    verificarHorario(
        (int) ($env['db']['horarios'][0]['id_aula'] ?? 0) === 3,
        'Sincroniza el aula al cambiar a una asignación de otra sección'
    );

    // Un horario no debe entrar en conflicto consigo mismo al editarse.
    $env = crearEntornoHorario(['horarios' => [$registro]]);
    verificarEstadoHorario(
        $env['controller']->actualizarHorario([
            'params' => ['id' => 5],
            'body' => ['hora_inicio' => '08:15'],
        ]),
        200,
        'Permite actualizar un horario sin considerarlo conflicto consigo mismo'
    );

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

    // La validación de entidades activas se comprueba individualmente.
    $casosInactivos = [
        'asignaciones_docentes' => 'Rechaza una asignación docente inactiva',
        'turnos' => 'Rechaza un turno inactivo',
        'docentes' => 'Rechaza un docente inactivo',
        'asignaturas' => 'Rechaza una asignatura inactiva',
        'secciones' => 'Rechaza una sección inactiva',
        'periodos_academicos' => 'Rechaza un período académico inactivo',
        'aulas' => 'Rechaza un aula inactiva asignada a la sección',
    ];
    foreach ($casosInactivos as $tabla => $descripcion) {
        $entorno = crearEntornoHorario();
        $entorno['db'][$tabla][0]['estado'] = false;
        verificarEstadoHorario(
            $entorno['controller']->crearHorario(['body' => datosNuevoHorario()]),
            409,
            $descripcion
        );
    }

    // La comparación de períodos evita falsos conflictos entre ciclos distintos.
    $horarioPeriodo2 = [
        'id_horario' => 80,
        'id_asignacion' => 13,
        'id_aula' => 2,
        'id_turno' => 1,
        'dia_semana' => 'LUNES',
        'hora_inicio' => '08:30:00',
        'hora_fin' => '09:30:00',
        'estado' => true,
    ];
    $result = ejecutarCrearHorario(datosNuevoHorario(), [
        'horarios' => [$horarioPeriodo2],
    ]);
    verificarEstadoHorario(
        $result['response'],
        201,
        'Permite el mismo docente en períodos académicos sin solapamiento'
    );

    $periodosSolapados = [
        [
            'id_periodo' => 1,
            'nombre_periodo' => '2026',
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => '2026-12-31',
            'estado' => true,
        ],
        [
            'id_periodo' => 2,
            'nombre_periodo' => '2026-2027',
            'fecha_inicio' => '2026-06-01',
            'fecha_fin' => '2027-05-31',
            'estado' => true,
        ],
    ];
    $result = ejecutarCrearHorario(datosNuevoHorario(), [
        'horarios' => [$horarioPeriodo2],
        'periodos_academicos' => $periodosSolapados,
    ]);
    verificarEstadoHorario(
        $result['response'],
        409,
        'Detecta conflicto de docente cuando los períodos académicos se solapan'
    );

    // Fechas incompletas, imposibles o invertidas no se aceptan para validar conflictos.
    foreach ([
        ['fecha_inicio' => '2026-02-30', 'fecha_fin' => '2026-12-31'],
        ['fecha_inicio' => '2026-12-31', 'fecha_fin' => '2026-01-01'],
    ] as $fechasInvalidas) {
        $periodoInvalido = array_merge([
            'id_periodo' => 1,
            'nombre_periodo' => 'Período inválido',
            'estado' => true,
        ], $fechasInvalidas);
        $result = ejecutarCrearHorario(datosNuevoHorario(), [
            'horarios' => [$horarioPeriodo2],
            'periodos_academicos' => [
                $periodoInvalido,
                $periodosSolapados[1],
            ],
        ]);
        verificarEstadoHorario(
            $result['response'],
            500,
            'Rechaza fechas académicas imposibles o invertidas al comprobar conflictos'
        );
    }

    // Fallos de las consultas auxiliares del listado deben responder HTTP 500.
    $tablasRelacionadas = [
        'asignaciones_docentes',
        'aulas',
        'turnos',
        'docentes',
        'asignaturas',
        'secciones',
        'periodos_academicos',
        'grados',
    ];
    foreach ($tablasRelacionadas as $tabla) {
        $entorno = crearEntornoHorario(
            ['horarios' => [[
                'id_horario' => 81,
                'id_asignacion' => 10,
                'id_aula' => 1,
                'id_turno' => 1,
                'dia_semana' => 'LUNES',
                'hora_inicio' => '08:00:00',
                'hora_fin' => '09:00:00',
                'estado' => true,
            ]]],
            ["GET:{$tabla}" => [
                'code' => 'XX000',
                'message' => 'Fallo simulado de relación',
                'status' => 500,
            ]]
        );
        verificarEstadoHorario(
            $entorno['controller']->listarHorarios(['query' => []]),
            500,
            "Devuelve HTTP 500 cuando falla la consulta relacionada de {$tabla}"
        );
    }

    // También se controlan errores al validar entidades durante la creación.
    $entorno = crearEntornoHorario([], [
        'GET:docentes' => [
            'code' => 'XX000',
            'message' => 'Fallo simulado de docente',
            'status' => 500,
        ],
    ]);
    verificarEstadoHorario(
        $entorno['controller']->crearHorario(['body' => datosNuevoHorario()]),
        500,
        'Devuelve HTTP 500 si falla la consulta del docente'
    );

    // Cambiar la asignación debe detectar conflictos con el nuevo docente/sección.
    $horarioActual = [
        'id_horario' => 5,
        'id_asignacion' => 10,
        'id_aula' => 1,
        'id_turno' => 1,
        'dia_semana' => 'LUNES',
        'hora_inicio' => '08:00:00',
        'hora_fin' => '09:00:00',
        'estado' => true,
    ];
    $horarioOtro = [
        'id_horario' => 6,
        'id_asignacion' => 11,
        'id_aula' => 1,
        'id_turno' => 1,
        'dia_semana' => 'LUNES',
        'hora_inicio' => '08:30:00',
        'hora_fin' => '09:30:00',
        'estado' => true,
    ];
    $entorno = crearEntornoHorario([
        'horarios' => [$horarioActual, $horarioOtro],
    ]);
    verificarEstadoHorario(
        $entorno['controller']->actualizarHorario([
            'params' => ['id' => 5],
            'body' => ['id_asignacion' => 11],
        ]),
        409,
        'Rechaza cambiar la asignación cuando la nueva sección tiene un horario conflictivo'
    );

    // Un horario inactivo puede editarse sin participar en conflictos preventivos.
    $horarioInactivo = $horarioActual;
    $horarioInactivo['estado'] = false;
    $entorno = crearEntornoHorario([
        'horarios' => [$horarioInactivo, $horarioOtro],
    ]);
    $respuestaInactivo = $entorno['controller']->actualizarHorario([
        'params' => ['id' => 5],
        'body' => ['dia_semana' => 'MARTES'],
    ]);
    verificarEstadoHorario(
        $respuestaInactivo,
        200,
        'Permite actualizar datos de un horario que permanece inactivo'
    );
    verificarHorario(
        ($entorno['db']['horarios'][0]['estado'] ?? null) === false
        && ($entorno['db']['horarios'][0]['dia_semana'] ?? null) === 'MARTES',
        'Conserva el estado inactivo al actualizar sus datos'
    );

    // No se permite reactivar un horario cuya asignación esté inactiva.
    $entorno = crearEntornoHorario([
        'horarios' => [$horarioInactivo],
        'asignaciones_docentes' => [[
            'id_asignacion' => 10,
            'id_docente' => 1,
            'id_asignatura' => 1,
            'id_seccion' => 1,
            'id_periodo' => 1,
            'es_docente_guia' => false,
            'estado' => false,
        ]],
    ]);
    verificarEstadoHorario(
        $entorno['controller']->cambiarEstadoHorario([
            'params' => ['id' => 5],
            'body' => ['estado' => true],
        ]),
        409,
        'Rechaza reactivar un horario cuya asignación está inactiva'
    );

    // Descarta el JSON emitido internamente por Http::json() durante
    // las pruebas y presenta únicamente el resumen de la suite.
    if (ob_get_level() > 0) {
        ob_end_clean();
    }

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
