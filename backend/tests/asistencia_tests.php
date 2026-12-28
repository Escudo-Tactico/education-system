<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\SupabaseClient;
use App\Controllers\AsistenciaController;
use App\Core\Http;

$checks = 0;
$failures = 0;
$requests = [];
$scenario = 'success';

function verifyAsistencia(bool $condition, string $message): void
{
    global $checks, $failures;

    $checks++;

    if (!$condition) {
        $failures++;
        fwrite(STDERR, "[FAIL] {$message}\n");
    }
}

$transport = function (
    string $method,
    string $url,
    ?string $body,
    array $headers
) use (&$requests, &$scenario): array {
    $requests[] = compact('method', 'url', 'body', 'headers');

    $path = (string) parse_url($url, PHP_URL_PATH);

    // Perfil docente.
    if ($path === '/rest/v1/docentes' && $method === 'GET') {
        if ($scenario === 'no_teacher_profile') {
            return ['data' => [], 'error' => null, 'status' => 200];
        }

        return [
            'data' => [['id_docente' => 10]],
            'error' => null,
            'status' => 200,
        ];
    }

    // Asignaciones docentes.
    if ($path === '/rest/v1/asignaciones_docentes' && $method === 'GET') {
        if ($scenario === 'no_assignment') {
            return ['data' => [], 'error' => null, 'status' => 200];
        }

        return [
            'data' => [[
                'id_asignacion' => 1,
                'id_seccion' => 1,
                'id_periodo' => 1,
            ]],
            'error' => null,
            'status' => 200,
        ];
    }

    // Períodos académicos.
    if ($path === '/rest/v1/periodos_academicos' && $method === 'GET') {
        if ($scenario === 'period_missing') {
            return ['data' => [], 'error' => null, 'status' => 200];
        }

        $inactivo = in_array($scenario, [
            'period_inactive',
            'register_period_inactive',
            'update_period_inactive',
            'director_period_inactive',
            'representante_period_inactive',
        ], true);

        return [
            'data' => [[
                'id_periodo' => 1,
                'fecha_inicio' => '2026-09-01',
                'fecha_fin' => '2027-07-15',
                'estado' => !$inactivo,
            ]],
            'error' => null,
            'status' => 200,
        ];
    }

    // Inscripciones.
    if ($path === '/rest/v1/inscripciones' && $method === 'GET') {
        if (
            $scenario === 'student_not_enrolled'
            || $scenario === 'director_no_inscriptions'
        ) {
            return ['data' => [], 'error' => null, 'status' => 200];
        }

        if ($scenario === 'director_success') {
            return [
                'data' => [
                    ['id_estudiante' => 1, 'id_seccion' => 1, 'id_periodo' => 1, 'estado' => 'ACTIVA'],
                    ['id_estudiante' => 2, 'id_seccion' => 1, 'id_periodo' => 1, 'estado' => 'ACTIVA'],
                    ['id_estudiante' => 3, 'id_seccion' => 2, 'id_periodo' => 1, 'estado' => 'ACTIVA'],
                ],
                'error' => null,
                'status' => 200,
            ];
        }

        if ($scenario === 'director_period_inactive') {
            return [
                'data' => [
                    ['id_estudiante' => 1, 'id_seccion' => 1, 'id_periodo' => 1, 'estado' => 'INACTIVA'],
                    ['id_estudiante' => 2, 'id_seccion' => 1, 'id_periodo' => 1, 'estado' => 'INACTIVA'],
                ],
                'error' => null,
                'status' => 200,
            ];
        }

        return [
            'data' => [
                ['id_estudiante' => 1],
                ['id_estudiante' => 2],
            ],
            'error' => null,
            'status' => 200,
        ];
    }

    // Perfil del representante.
    if ($path === '/rest/v1/representantes' && $method === 'GET') {
        if ($scenario === 'representante_no_profile') {
            return ['data' => [], 'error' => null, 'status' => 200];
        }

        return [
            'data' => [['id_representante' => 20]],
            'error' => null,
            'status' => 200,
        ];
    }

    // Relación entre representante y estudiantes.
    if ($path === '/rest/v1/estudiante_representante' && $method === 'GET') {
        if ($scenario === 'representante_no_links') {
            return ['data' => [], 'error' => null, 'status' => 200];
        }

        return [
            'data' => [
                ['id_estudiante' => 1],
                ['id_estudiante' => 2],
            ],
            'error' => null,
            'status' => 200,
        ];
    }

    // Datos de estudiantes.
    if ($path === '/rest/v1/estudiantes' && $method === 'GET') {
        $ids = [1, 2];

        if ($scenario === 'director_success') {
            $ids = [1, 2, 3];
        }

        $nombres = [
            1 => ['Ana', 'Prueba'],
            2 => ['Luis', 'Prueba'],
            3 => ['Marta', 'Prueba'],
        ];

        $data = [];

        foreach ($ids as $id) {
            $data[] = [
                'id_estudiante' => $id,
                'nombres' => $nombres[$id][0],
                'apellidos' => $nombres[$id][1],
                'estado' => true,
                'foto_url' => null,
            ];
        }

        return [
            'data' => $data,
            'error' => null,
            'status' => 200,
        ];
    }

    // Consulta de asistencia.
    if ($path === '/rest/v1/asistencia' && $method === 'GET') {
        $fechaAsistencia = '2026-12-18';

        if ($scenario === 'update_date_before_period') {
            $fechaAsistencia = '2025-01-01';
        }

        if ($scenario === 'update_date_after_period') {
            $fechaAsistencia = '2027-08-01';
        }

        return [
            'data' => [[
                'id_asistencia' => 15,
                'id_estudiante' => 1,
                'id_seccion' => 1,
                'id_periodo' => 1,
                'fecha' => $fechaAsistencia,
                'estado' => 'PRESENTE',
                'observacion' => null,
            ]],
            'error' => null,
            'status' => 200,
        ];
    }

    // Registro de asistencia.
    if ($path === '/rest/v1/asistencia' && $method === 'POST') {
        if ($scenario === 'duplicate_database') {
            return [
                'data' => ['code' => '23505'],
                'error' => 'Duplicate key value violates unique constraint',
                'status' => 409,
            ];
        }

        $rows = json_decode((string) $body, true);

        return [
            'data' => array_map(
                static fn (array $row, int $index): array =>
                    array_merge(['id_asistencia' => 20 + $index], $row),
                $rows,
                array_keys($rows)
            ),
            'error' => null,
            'status' => 201,
        ];
    }

    // Actualización de asistencia.
    if ($path === '/rest/v1/asistencia' && $method === 'PATCH') {
        $changes = json_decode((string) $body, true);

        return [
            'data' => [[
                'id_asistencia' => 15,
                'id_estudiante' => 1,
                'id_seccion' => 1,
                'id_periodo' => 1,
                'estado' => $changes['estado'] ?? 'PRESENTE',
                'observacion' => $changes['observacion'] ?? null,
            ]],
            'error' => null,
            'status' => 200,
        ];
    }

    return ['data' => [], 'error' => null, 'status' => 200];
};

$client = new SupabaseClient(
    'https://project.supabase.co',
    'sb_publishable_test_key',
    $transport
);

$controller = new AsistenciaController($client);

Http::enableTestMode();

$docente = [
    'usuario' => [
        'id_usuario' => 4,
        'rol' => 'docente',
    ],
];

$director = [
    'usuario' => [
        'id_usuario' => 2,
        'rol' => 'director',
    ],
];

$representante = [
    'usuario' => [
        'id_usuario' => 6,
        'rol' => 'representante',
    ],
];

$fecha = '2026-12-18';


// ============================================================
// PRUEBAS DEL DOCENTE
// ============================================================

// 1. Validación de parámetros.

$response = $controller->listarAsistencia([
    'query' => [],
]);

verifyAsistencia(
    ($response['status'] ?? 0) === 400,
    'GET rechaza parámetros obligatorios ausentes.'
);


// 2. Restricción por rol.

$response = $controller->registrarAsistencia([
    'usuario' => [
        'id_usuario' => 2,
        'rol' => 'director',
    ],
    'body' => [
        'id_seccion' => 1,
        'id_periodo' => 1,
        'fecha' => $fecha,
        'asistencias' => [
            ['id_estudiante' => 1, 'estado' => 'PRESENTE'],
        ],
    ],
]);

verifyAsistencia(
    ($response['status'] ?? 0) === 403,
    'Impide registrar asistencia a usuarios que no sean docentes.'
);


// 3. Perfil docente inexistente.

$scenario = 'no_teacher_profile';

$response = $controller->listarAsistencia(array_merge($docente, [
    'query' => [
        'seccion_id' => 1,
        'periodo_id' => 1,
        'fecha' => $fecha,
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 403,
    'Rechaza docentes sin perfil institucional asociado.'
);


// 4. Asignación inexistente.

$scenario = 'no_assignment';

$response = $controller->listarAsistencia(array_merge($docente, [
    'query' => [
        'seccion_id' => 1,
        'periodo_id' => 1,
        'fecha' => $fecha,
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 403,
    'Rechaza docentes sin asignación activa en la sección y período.'
);


// 5. Período inactivo.

$scenario = 'period_inactive';

$response = $controller->listarAsistencia(array_merge($docente, [
    'query' => [
        'seccion_id' => 1,
        'periodo_id' => 1,
        'fecha' => $fecha,
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 403,
    'Rechaza períodos académicos inactivos para docentes.'
);


// 6. Fecha fuera del período.

$scenario = 'success';

$response = $controller->listarAsistencia(array_merge($docente, [
    'query' => [
        'seccion_id' => 1,
        'periodo_id' => 1,
        'fecha' => '2025-01-01',
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 400,
    'Rechaza fechas fuera del período académico.'
);


// 7. Consulta correcta.

$response = $controller->listarAsistencia(array_merge($docente, [
    'query' => [
        'seccion_id' => 1,
        'periodo_id' => 1,
        'fecha' => $fecha,
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 200,
    'Consulta correctamente la asistencia de una sección.'
);

verifyAsistencia(
    count($response['body']['alumnos'] ?? []) === 2,
    'Devuelve los estudiantes inscritos.'
);

verifyAsistencia(
    ($response['body']['alumnos'][0]['asistencia']['estado'] ?? '') === 'PRESENTE',
    'Asocia la asistencia registrada al estudiante correspondiente.'
);


// 8. Registro correcto.

$scenario = 'success';

$bodyRegistro = [
    'id_seccion' => 1,
    'id_periodo' => 1,
    'fecha' => $fecha,
    'asistencias' => [
        ['id_estudiante' => 1, 'estado' => 'PRESENTE'],
        ['id_estudiante' => 2, 'estado' => 'TARDANZA'],
    ],
];

$response = $controller->registrarAsistencia(array_merge($docente, [
    'body' => $bodyRegistro,
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 201,
    'Registra correctamente varias asistencias.'
);

verifyAsistencia(
    ($response['body']['cantidad'] ?? 0) === 2,
    'Devuelve la cantidad de asistencias registradas.'
);

$insertRequest = null;

foreach ($requests as $request) {
    if (
        $request['method'] === 'POST'
        && str_contains($request['url'], '/rest/v1/asistencia')
    ) {
        $insertRequest = $request;
    }
}

$insertRows = json_decode(
    (string) ($insertRequest['body'] ?? ''),
    true
) ?? [];

verifyAsistencia(
    ($insertRows[0]['id_usuario_registro'] ?? null) === 4,
    'Registra el ID del usuario autenticado como responsable.'
);


// 9. Registro con fecha anterior al período.

$scenario = 'success';

$response = $controller->registrarAsistencia(array_merge($docente, [
    'body' => [
        'id_seccion' => 1,
        'id_periodo' => 1,
        'fecha' => '2025-01-01',
        'asistencias' => [
            ['id_estudiante' => 1, 'estado' => 'PRESENTE'],
        ],
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 400,
    'Rechaza registrar asistencia antes del inicio del período.'
);


// 10. Registro con fecha posterior al período.

$response = $controller->registrarAsistencia(array_merge($docente, [
    'body' => [
        'id_seccion' => 1,
        'id_periodo' => 1,
        'fecha' => '2027-08-01',
        'asistencias' => [
            ['id_estudiante' => 1, 'estado' => 'PRESENTE'],
        ],
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 400,
    'Rechaza registrar asistencia después del fin del período.'
);


// 11. Registro en período inactivo.

$scenario = 'register_period_inactive';

$response = $controller->registrarAsistencia(array_merge($docente, [
    'body' => [
        'id_seccion' => 1,
        'id_periodo' => 1,
        'fecha' => $fecha,
        'asistencias' => [
            ['id_estudiante' => 1, 'estado' => 'PRESENTE'],
        ],
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 403,
    'Rechaza registrar asistencia en un período inactivo.'
);

$scenario = 'success';


// 12. Estado inválido.

$response = $controller->registrarAsistencia(array_merge($docente, [
    'body' => [
        'id_seccion' => 1,
        'id_periodo' => 1,
        'fecha' => $fecha,
        'asistencias' => [
            ['id_estudiante' => 1, 'estado' => 'RETRASADO'],
        ],
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 400,
    'Rechaza estados de asistencia no permitidos.'
);


// 13. Estudiantes duplicados en la petición.

$response = $controller->registrarAsistencia(array_merge($docente, [
    'body' => [
        'id_seccion' => 1,
        'id_periodo' => 1,
        'fecha' => $fecha,
        'asistencias' => [
            ['id_estudiante' => 1, 'estado' => 'PRESENTE'],
            ['id_estudiante' => 1, 'estado' => 'AUSENTE'],
        ],
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 400,
    'Rechaza estudiantes duplicados en una misma petición.'
);


// 14. Estudiante sin inscripción activa.

$scenario = 'student_not_enrolled';

$response = $controller->registrarAsistencia(array_merge($docente, [
    'body' => [
        'id_seccion' => 1,
        'id_periodo' => 1,
        'fecha' => $fecha,
        'asistencias' => [
            ['id_estudiante' => 99, 'estado' => 'PRESENTE'],
        ],
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 400,
    'Rechaza estudiantes sin inscripción activa.'
);


// 15. Duplicado detectado por PostgreSQL.

$scenario = 'duplicate_database';

$response = $controller->registrarAsistencia(array_merge($docente, [
    'body' => $bodyRegistro,
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 409,
    'Traduce la restricción UNIQUE de PostgreSQL a conflicto HTTP 409.'
);


// 16. Actualización correcta.

$scenario = 'success';

$response = $controller->actualizarAsistencia(array_merge($docente, [
    'params' => ['id' => 15],
    'body' => [
        'estado' => 'JUSTIFICADO',
        'observacion' => 'Justificación de prueba',
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 200,
    'Actualiza correctamente un registro de asistencia.'
);

$updateRequest = null;

foreach ($requests as $request) {
    if (
        $request['method'] === 'PATCH'
        && str_contains($request['url'], '/rest/v1/asistencia')
    ) {
        $updateRequest = $request;
    }
}

$updatePayload = json_decode(
    (string) ($updateRequest['body'] ?? ''),
    true
) ?? [];

verifyAsistencia(
    array_diff(array_keys($updatePayload), ['estado', 'observacion']) === [],
    'La actualización solo envía estado y observación.'
);


// 17. Actualización con fecha anterior al período.

$scenario = 'update_date_before_period';

$response = $controller->actualizarAsistencia(array_merge($docente, [
    'params' => ['id' => 15],
    'body' => [
        'estado' => 'AUSENTE',
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 400,
    'Rechaza actualizar asistencia con fecha anterior al período.'
);


// 18. Actualización con fecha posterior al período.

$scenario = 'update_date_after_period';

$response = $controller->actualizarAsistencia(array_merge($docente, [
    'params' => ['id' => 15],
    'body' => [
        'estado' => 'AUSENTE',
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 400,
    'Rechaza actualizar asistencia con fecha posterior al período.'
);


// 19. Actualización en período inactivo.

$scenario = 'update_period_inactive';

$response = $controller->actualizarAsistencia(array_merge($docente, [
    'params' => ['id' => 15],
    'body' => [
        'estado' => 'AUSENTE',
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 403,
    'Rechaza actualizar asistencia en un período inactivo.'
);

$scenario = 'success';


// 20. Protección de campos.

$response = $controller->actualizarAsistencia(array_merge($docente, [
    'params' => ['id' => 15],
    'body' => [
        'id_estudiante' => 99,
        'estado' => 'PRESENTE',
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 400,
    'Impide modificar campos protegidos de asistencia.'
);


// 21. Estado inválido en actualización.

$response = $controller->actualizarAsistencia(array_merge($docente, [
    'params' => ['id' => 15],
    'body' => [
        'estado' => 'RETRASADO',
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 400,
    'Rechaza estados inválidos durante la actualización.'
);


// ============================================================
// PRUEBAS DEL DIRECTOR
// ============================================================

// 22. Rechaza usuarios que no sean Director.

$response = $controller->listarAsistenciaDirector(array_merge($docente, [
    'query' => [
        'periodo_id' => 1,
        'fecha' => $fecha,
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 403,
    'Impide que un docente utilice la consulta de Dirección.'
);


// 23. Parámetros obligatorios.

$response = $controller->listarAsistenciaDirector(array_merge($director, [
    'query' => [],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 400,
    'Director debe enviar período y fecha.'
);


// 24. Identificador de sección inválido.

$response = $controller->listarAsistenciaDirector(array_merge($director, [
    'query' => [
        'periodo_id' => 1,
        'fecha' => $fecha,
        'seccion_id' => 'abc',
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 400,
    'Director no puede consultar con un identificador de sección inválido.'
);


// 25. Consulta general de todas las secciones.

$scenario = 'director_success';

$response = $controller->listarAsistenciaDirector(array_merge($director, [
    'query' => [
        'periodo_id' => 1,
        'fecha' => $fecha,
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 200,
    'Director puede consultar asistencia de todas las secciones del período.'
);

verifyAsistencia(
    array_key_exists('seccion_id', $response['body'])
        && $response['body']['seccion_id'] === null,
    'La consulta general devuelve seccion_id nulo.'
);

verifyAsistencia(
    count($response['body']['alumnos'] ?? []) === 3,
    'La consulta general incluye estudiantes de distintas secciones.'
);


// 26. Consulta de una sección específica.

$response = $controller->listarAsistenciaDirector(array_merge($director, [
    'query' => [
        'periodo_id' => 1,
        'fecha' => $fecha,
        'seccion_id' => 1,
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 200,
    'Director puede consultar una sección específica.'
);

verifyAsistencia(
    ($response['body']['seccion_id'] ?? null) === 1,
    'La respuesta identifica la sección solicitada.'
);


// 27. Permite consultar períodos históricos inactivos.

$scenario = 'director_period_inactive';

$response = $controller->listarAsistenciaDirector(array_merge($director, [
    'query' => [
        'periodo_id' => 1,
        'fecha' => $fecha,
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 200,
    'Director puede consultar un período académico inactivo.'
);


// 28. Rechaza fechas fuera del período.

$scenario = 'director_success';

$response = $controller->listarAsistenciaDirector(array_merge($director, [
    'query' => [
        'periodo_id' => 1,
        'fecha' => '2025-01-01',
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 400,
    'Director no puede consultar fechas fuera del rango académico.'
);


// 29. Período inexistente.

$scenario = 'period_missing';

$response = $controller->listarAsistenciaDirector(array_merge($director, [
    'query' => [
        'periodo_id' => 1,
        'fecha' => $fecha,
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 404,
    'Director recibe respuesta 404 cuando el período no existe.'
);


// 30. Período sin inscripciones.

$scenario = 'director_no_inscriptions';

$response = $controller->listarAsistenciaDirector(array_merge($director, [
    'query' => [
        'periodo_id' => 1,
        'fecha' => $fecha,
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 200,
    'Director recibe una respuesta válida cuando el período no tiene inscripciones.'
);

verifyAsistencia(
    count($response['body']['alumnos'] ?? []) === 0,
    'La consulta de un período sin inscripciones devuelve una lista vacía.'
);


// ============================================================
// PRUEBAS DEL REPRESENTANTE
// ============================================================

// 31. Rechaza usuarios que no sean representantes.

$response = $controller->listarAsistenciaRepresentante(array_merge($docente, [
    'query' => [
        'periodo_id' => 1,
        'fecha' => $fecha,
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 403,
    'Impide que un docente utilice la consulta del representante.'
);


// 32. Parámetros obligatorios.

$response = $controller->listarAsistenciaRepresentante(array_merge($representante, [
    'query' => [],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 400,
    'Representante debe enviar período y fecha.'
);


// 33. Identidad institucional obligatoria.

$response = $controller->listarAsistenciaRepresentante([
    'usuario' => [
        'rol' => 'representante',
    ],
    'query' => [
        'periodo_id' => 1,
        'fecha' => $fecha,
    ],
]);

verifyAsistencia(
    ($response['status'] ?? 0) === 401,
    'Rechaza representantes sin identificador de usuario.'
);


// 34. Perfil de representante inexistente.

$scenario = 'representante_no_profile';

$response = $controller->listarAsistenciaRepresentante(array_merge($representante, [
    'query' => [
        'periodo_id' => 1,
        'fecha' => $fecha,
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 403,
    'Rechaza usuarios sin perfil de representante asociado.'
);


// 35. Representante sin estudiantes vinculados.

$scenario = 'representante_no_links';

$response = $controller->listarAsistenciaRepresentante(array_merge($representante, [
    'query' => [
        'periodo_id' => 1,
        'fecha' => $fecha,
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 200,
    'Representante sin vínculos recibe una respuesta válida.'
);

verifyAsistencia(
    count($response['body']['alumnos'] ?? []) === 0,
    'Representante sin vínculos recibe una lista vacía.'
);


// 36. Consulta correcta del representante.

$scenario = 'success';

$response = $controller->listarAsistenciaRepresentante(array_merge($representante, [
    'query' => [
        'periodo_id' => 1,
        'fecha' => $fecha,
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 200,
    'Representante consulta correctamente la asistencia.'
);

verifyAsistencia(
    count($response['body']['alumnos'] ?? []) === 2,
    'Representante recibe únicamente los dos estudiantes vinculados en la simulación.'
);

verifyAsistencia(
    ($response['body']['alumnos'][0]['asistencia']['estado'] ?? '') === 'PRESENTE',
    'Representante recibe el registro de asistencia correspondiente.'
);


// 37. No acepta IDs de estudiantes enviados por el cliente.

$response = $controller->listarAsistenciaRepresentante(array_merge($representante, [
    'query' => [
        'periodo_id' => 1,
        'fecha' => $fecha,
        'estudiante_id' => 999,
        'id_estudiante' => 999,
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 200,
    'La consulta ignora IDs de estudiantes enviados por el cliente.'
);

verifyAsistencia(
    count($response['body']['alumnos'] ?? []) === 2,
    'Los IDs enviados por el cliente no amplían el alcance del representante.'
);


// 38. Permite consultar períodos históricos inactivos.

$scenario = 'representante_period_inactive';

$response = $controller->listarAsistenciaRepresentante(array_merge($representante, [
    'query' => [
        'periodo_id' => 1,
        'fecha' => $fecha,
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 200,
    'Representante puede consultar asistencia de períodos históricos inactivos.'
);


// 39. Rechaza fechas fuera del período.

$scenario = 'success';

$response = $controller->listarAsistenciaRepresentante(array_merge($representante, [
    'query' => [
        'periodo_id' => 1,
        'fecha' => '2025-01-01',
    ],
]));

verifyAsistencia(
    ($response['status'] ?? 0) === 400,
    'Representante no puede consultar fechas fuera del rango del período académico.'
);


Http::disableTestMode();

if ($failures > 0) {
    fwrite(
        STDERR,
        "\nResultado: {$failures} fallos de {$checks} comprobaciones.\n"
    );
    exit(1);
}

echo "OK: {$checks} comprobaciones de asistencia completadas.\n";
