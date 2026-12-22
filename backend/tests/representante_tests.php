<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\SupabaseClient;
use App\Controllers\RepresentanteController;
use App\Core\Http;

$checks = 0;
$failures = 0;
$requests = [];
$scenario = 'success';

function verifyRepresentante(bool $condition, string $message): void
{
    global $checks, $failures;

    $checks++;

    if (!$condition) {
        $failures++;
        fwrite(STDERR, "[FAIL] {$message}\n");
    } else {
        fwrite(STDOUT, "[OK] {$message}\n");
    }
}

function respuestaRepresentante(): array
{
    return Http::getLastTestResponse() ?? ['status' => 0, 'body' => []];
}

$transport = function (
    string $method,
    string $url,
    ?string $body,
    array $headers
) use (&$requests, &$scenario): array {
    $requests[] = compact('method', 'url', 'body', 'headers');
    $path = (string) parse_url($url, PHP_URL_PATH);

    if ($path === '/rest/v1/representantes' && $method === 'GET') {
        if ($scenario === 'no_profile') {
            return ['data' => [], 'error' => null, 'status' => 200];
        }
        if ($scenario === 'profile_error') {
            return ['data' => null, 'error' => 'Simulated profile failure', 'status' => 500];
        }
        return ['data' => [[
            'id_representante' => 20,
            'id_usuario' => 4,
            'nombres' => 'Representante',
            'apellidos' => 'Prueba',
            'correo' => 'representante@example.test',
        ]], 'error' => null, 'status' => 200];
    }

    if ($path === '/rest/v1/estudiante_representante' && $method === 'GET') {
        if ($scenario === 'no_links') {
            return ['data' => [], 'error' => null, 'status' => 200];
        }
        return ['data' => [
            [
                'id_estudiante_representante' => 1,
                'id_estudiante' => 101,
                'parentesco' => 'MADRE',
                'es_principal' => true,
                'estudiantes' => ['id_estudiante' => 101, 'nombres' => 'Ana', 'apellidos' => 'Prueba'],
            ],
            [
                'id_estudiante_representante' => 2,
                'id_estudiante' => 102,
                'parentesco' => 'PADRE',
                'es_principal' => false,
                'estudiantes' => ['id_estudiante' => 102, 'nombres' => 'Luis', 'apellidos' => 'Prueba'],
            ],
        ], 'error' => null, 'status' => 200];
    }

    if ($path === '/rest/v1/reportes' && $method === 'GET') {
        if ($scenario === 'reports_error') {
            return ['data' => null, 'error' => 'Simulated reports failure', 'status' => 500];
        }

        $query = (string) parse_url($url, PHP_URL_QUERY);
        if (str_contains($query, 'id_reporte=eq.999')) {
            return ['data' => [], 'error' => null, 'status' => 200];
        }
        if (str_contains($query, 'id_reporte=eq.888')) {
            return ['data' => [[
                'id_reporte' => 888,
                'id_estudiante' => 999,
                'id_representante' => 99,
                'estado_lectura' => 'PENDIENTE',
            ]], 'error' => null, 'status' => 200];
        }

        return ['data' => [[
            'id_reporte' => 50,
            'id_estudiante' => 101,
            'id_representante' => null,
            'titulo' => 'Reporte académico',
            'estado_lectura' => 'PENDIENTE',
        ]], 'error' => null, 'status' => 200];
    }

    if ($path === '/rest/v1/inscripciones' && $method === 'GET') {
        if ($scenario === 'enrollments_error') {
            return ['data' => null, 'error' => 'Simulated enrollment failure', 'status' => 500];
        }

        return ['data' => [
            [
                'id_inscripcion' => 301,
                'id_estudiante' => 101,
                'id_seccion' => 10,
                'id_periodo' => 1,
                'id_grado' => 1,
                'estado' => 'ACTIVA',
            ],
            [
                'id_inscripcion' => 302,
                'id_estudiante' => 102,
                'id_seccion' => 11,
                'id_periodo' => 1,
                'id_grado' => 2,
                'estado' => 'ACTIVA',
            ],
        ], 'error' => null, 'status' => 200];
    }

    if ($path === '/rest/v1/calificaciones' && $method === 'GET') {
        if ($scenario === 'grades_error') {
            return ['data' => null, 'error' => 'Simulated grades failure', 'status' => 500];
        }
        return ['data' => [[
            'id_calificacion' => 70,
            'id_estudiante' => 101,
            'id_asignatura' => 2,
            'calificacion' => 'A',
        ]], 'error' => null, 'status' => 200];
    }

    if ($path === '/rest/v1/grados' && $method === 'GET') {
        return ['data' => [
            ['id_grado' => 1, 'nombre_grado' => 'Primero'],
            ['id_grado' => 2, 'nombre_grado' => 'Segundo'],
        ], 'error' => null, 'status' => 200];
    }

    if ($path === '/rest/v1/secciones' && $method === 'GET') {
        return ['data' => [
            ['id_seccion' => 10, 'id_grado' => 1, 'nombre_seccion' => 'A', 'id_aula' => 4],
            ['id_seccion' => 11, 'id_grado' => 2, 'nombre_seccion' => 'B', 'id_aula' => 5],
        ], 'error' => null, 'status' => 200];
    }

    if ($path === '/rest/v1/periodos_academicos' && $method === 'GET') {
        return ['data' => [
            ['id_periodo' => 1, 'nombre_periodo' => '2026-2027'],
        ], 'error' => null, 'status' => 200];
    }

    if ($path === '/rest/v1/asignaturas' && $method === 'GET') {
        return ['data' => [
            ['id_asignatura' => 2, 'nombre_asignatura' => 'Matemática'],
        ], 'error' => null, 'status' => 200];
    }

    if ($path === '/rest/v1/inscripcion_documentos' && $method === 'GET') {
        if ($scenario === 'documents_error') {
            return ['data' => null, 'error' => 'Simulated documents failure', 'status' => 500];
        }
        return ['data' => [[
            'id_inscripcion_documento' => 401,
            'id_inscripcion' => 301,
            'nombre_documento' => 'Partida de nacimiento',
            'estado' => 'ENTREGADO',
            'ruta_archivo' => '301/documento.pdf',
        ]], 'error' => null, 'status' => 200];
    }

    if ($path === '/rest/v1/asignaciones_docentes' && $method === 'GET') {
        if ($scenario === 'assignments_error') {
            return ['data' => null, 'error' => 'Simulated assignments failure', 'status' => 500];
        }
        return ['data' => [
            [
                'id_asignacion' => 701,
                'id_seccion' => 10,
                'id_periodo' => 1,
                'id_asignatura' => 2,
                'es_docente_guia' => true,
                'estado' => true,
            ],
            [
                // Debe excluirse: no coincide con una pareja sección/período inscrita.
                'id_asignacion' => 702,
                'id_seccion' => 10,
                'id_periodo' => 99,
                'id_asignatura' => 2,
                'es_docente_guia' => false,
                'estado' => true,
            ],
        ], 'error' => null, 'status' => 200];
    }

    if ($path === '/rest/v1/horarios' && $method === 'GET') {
        if ($scenario === 'schedules_error') {
            return ['data' => null, 'error' => 'Simulated schedules failure', 'status' => 500];
        }
        return ['data' => [[
            'id_horario' => 801,
            'id_asignacion' => 701,
            'id_aula' => 4,
            'id_turno' => 3,
            'dia_semana' => 'LUNES',
            'hora_inicio' => '07:00:00',
            'hora_fin' => '07:45:00',
            'estado' => true,
        ]], 'error' => null, 'status' => 200];
    }

    if ($path === '/rest/v1/aulas' && $method === 'GET') {
        return ['data' => [['id_aula' => 4, 'nombre_aula' => 'Aula 4']], 'error' => null, 'status' => 200];
    }

    if ($path === '/rest/v1/turnos' && $method === 'GET') {
        return ['data' => [['id_turno' => 3, 'nombre_turno' => 'Mañana']], 'error' => null, 'status' => 200];
    }

    if ($path === '/rest/v1/reportes' && $method === 'PATCH') {
        if ($scenario === 'report_update_error') {
            return ['data' => null, 'error' => 'Simulated report update failure', 'status' => 500];
        }
        return ['data' => [[
            'id_reporte' => 50,
            'id_estudiante' => 101,
            'estado_lectura' => 'LEIDO',
        ]], 'error' => null, 'status' => 200];
    }

    return ['data' => [], 'error' => null, 'status' => 200];
};

$client = new SupabaseClient(
    'https://project.supabase.co',
    'sb_publishable_test_key',
    $transport
);
$controller = new RepresentanteController($client);
Http::enableTestMode();

$req = [
    'usuario' => [
        'id_usuario' => 4,
        'rol' => 'representante',
    ],
];

fwrite(STDOUT, "\n=== RESUMEN DEL REPRESENTANTE ===\n");

$response = $controller->obtenerResumenRepresentante($req);
$body = $response['body'] ?? [];
verifyRepresentante($response['status'] === 200, 'Consulta el resumen del representante.');
verifyRepresentante(count($body['estudiantes'] ?? []) === 2, 'Devuelve únicamente los estudiantes vinculados.');
verifyRepresentante(count($body['inscripciones'] ?? []) === 2, 'Devuelve las inscripciones de los estudiantes vinculados.');
verifyRepresentante(count($body['calificaciones'] ?? []) === 1, 'Devuelve las calificaciones visibles de sus representados.');
verifyRepresentante(($body['calificaciones'][0]['nombre_asignatura'] ?? null) === 'Matemática', 'Enriquece las calificaciones con el nombre de la asignatura.');
verifyRepresentante(count($body['reportes'] ?? []) === 1, 'Devuelve los reportes visibles del representante.');

$requestsResumen = array_slice($requests, 0);
$consultaInscripciones = array_values(array_filter(
    $requestsResumen,
    static fn (array $r): bool =>
        str_contains($r['url'], '/rest/v1/inscripciones?')
));
verifyRepresentante(
    $consultaInscripciones !== []
    && str_contains($consultaInscripciones[0]['url'], 'id_estudiante=in.%28%22101%22%2C%22102%22%29'),
    'Filtra las inscripciones por los IDs de estudiantes vinculados.'
);

fwrite(STDOUT, "\n=== HORARIOS DEL REPRESENTADO ===\n");

$requests = [];
$response = $controller->obtenerHorariosRepresentado($req);
$body = $response['body'] ?? [];
verifyRepresentante($response['status'] === 200, 'Consulta los horarios de los estudiantes vinculados.');
verifyRepresentante(count($body['horarios'] ?? []) === 1, 'Devuelve los horarios de las asignaciones autorizadas.');
verifyRepresentante(($body['horarios'][0]['id_horario'] ?? null) === 801, 'Incluye el identificador del horario.');
verifyRepresentante(($body['horarios'][0]['asignacion']['id_asignacion'] ?? null) === 701, 'Incluye la asignación docente del horario.');
verifyRepresentante(($body['horarios'][0]['seccion']['nombre_seccion'] ?? null) === 'A', 'Enriquece el horario con la sección inscrita.');
verifyRepresentante(($body['horarios'][0]['grado']['nombre_grado'] ?? null) === 'Primero', 'Enriquece el horario con el grado.');
verifyRepresentante(($body['horarios'][0]['aula']['nombre_aula'] ?? null) === 'Aula 4', 'Enriquece el horario con el aula.');
verifyRepresentante(($body['horarios'][0]['turno']['nombre_turno'] ?? null) === 'Mañana', 'Enriquece el horario con el turno.');
verifyRepresentante(($body['horarios'][0]['asignatura']['nombre_asignatura'] ?? null) === 'Matemática', 'Enriquece el horario con la asignatura.');
$consultaHorarios = array_values(array_filter(
    $requests,
    static fn (array $r): bool =>
        str_contains($r['url'], '/rest/v1/horarios?')
));
$horariosUrl = $consultaHorarios[0]['url'] ?? '';
verifyRepresentante(
    str_contains($horariosUrl, 'id_asignacion=in.(701)')
    && !str_contains($horariosUrl, '702'),
    'Solicita horarios únicamente para las asignaciones vinculadas a inscripciones activas.'
);

fwrite(STDOUT, "\n=== RECAUDOS ===\n");

$response = $controller->obtenerRecaudosRepresentado($req);
$body = $response['body'] ?? [];
verifyRepresentante($response['status'] === 200, 'Consulta los recaudos de los representados.');
verifyRepresentante(count($body['recaudos'] ?? []) === 1, 'Devuelve los recaudos asociados a sus inscripciones.');

fwrite(STDOUT, "\n=== MARCAR REPORTES COMO LEÍDOS ===\n");

$response = $controller->marcarReporteLeido([
    'usuario' => $req['usuario'],
    'params' => ['id' => '50'],
]);
verifyRepresentante($response['status'] === 200, 'Permite marcar como leído un reporte de su estudiante.');
verifyRepresentante(
    ($response['body']['reporte'][0]['estado_lectura'] ?? null) === 'LEIDO',
    'Actualiza el estado de lectura del reporte.'
);

$response = $controller->marcarReporteLeido([
    'usuario' => $req['usuario'],
    'params' => ['id' => '888'],
]);
verifyRepresentante($response['status'] === 403, 'Impide modificar reportes de estudiantes ajenos.');

$response = $controller->marcarReporteLeido([
    'usuario' => $req['usuario'],
    'params' => ['id' => '999'],
]);
verifyRepresentante($response['status'] === 404, 'Devuelve 404 cuando el reporte no existe.');

$response = $controller->marcarReporteLeido([
    'usuario' => $req['usuario'],
    'params' => ['id' => '0'],
]);
verifyRepresentante($response['status'] === 400, 'Rechaza identificadores de reporte inválidos.');

fwrite(STDOUT, "\n=== PERFILES Y VÍNCULOS ===\n");

$scenario = 'no_profile';
$response = $controller->obtenerResumenRepresentante($req);
verifyRepresentante($response['status'] === 200, 'Responde sin datos académicos cuando no existe perfil.');
verifyRepresentante(($response['body']['estudiantes'] ?? null) === [], 'No expone estudiantes cuando no existe perfil.');

$scenario = 'no_links';
$response = $controller->obtenerHorariosRepresentado($req);
verifyRepresentante($response['status'] === 200, 'Permite consultar horarios sin vínculos.');
verifyRepresentante(($response['body']['horarios'] ?? null) === [], 'Devuelve horarios vacíos cuando no existen vínculos.');

$scenario = 'success';
$requests = [];
$response = $controller->obtenerRecaudosRepresentado($req);
$recaudosUrl = implode("\n", array_column($requests, 'url'));
verifyRepresentante(
    str_contains($recaudosUrl, '/rest/v1/inscripcion_documentos?')
    && str_contains($recaudosUrl, 'id_inscripcion=in.'),
    'Consulta los recaudos por IDs de inscripción, no por IDs de estudiante.'
);

fwrite(STDOUT, "\n=== MANEJO DE ERRORES ===\n");

$scenario = 'profile_error';
$response = $controller->obtenerResumenRepresentante($req);
verifyRepresentante($response['status'] === 500, 'Devuelve 500 si falla la consulta del perfil.');

$scenario = 'reports_error';
$response = $controller->obtenerResumenRepresentante($req);
verifyRepresentante($response['status'] === 500, 'Devuelve 500 si falla la consulta de reportes.');

$scenario = 'enrollments_error';
$response = $controller->obtenerResumenRepresentante($req);
verifyRepresentante($response['status'] === 500, 'Devuelve 500 si falla la consulta de inscripciones.');

$scenario = 'grades_error';
$response = $controller->obtenerResumenRepresentante($req);
verifyRepresentante($response['status'] === 500, 'Devuelve 500 si falla la consulta de calificaciones.');

$scenario = 'assignments_error';
$response = $controller->obtenerHorariosRepresentado($req);
verifyRepresentante($response['status'] === 500, 'Devuelve 500 si falla la consulta de asignaciones.');

$scenario = 'schedules_error';
$response = $controller->obtenerHorariosRepresentado($req);
verifyRepresentante($response['status'] === 500, 'Devuelve 500 si falla la consulta de horarios.');

$scenario = 'documents_error';
$response = $controller->obtenerRecaudosRepresentado($req);
verifyRepresentante($response['status'] === 500, 'Devuelve 500 si falla la consulta de recaudos.');

$scenario = 'report_update_error';
$response = $controller->marcarReporteLeido([
    'usuario' => $req['usuario'],
    'params' => ['id' => '50'],
]);
verifyRepresentante($response['status'] === 400, 'Informa cuando Supabase rechaza marcar el reporte como leído.');

Http::disableTestMode();

fwrite(STDOUT, "\n========================================\n");
fwrite(STDOUT, "PRUEBAS DEL MÓDULO REPRESENTANTE\n");
fwrite(STDOUT, "========================================\n");
fwrite(STDOUT, "Comprobaciones: {$checks}\n");
fwrite(STDOUT, "Fallos: {$failures}\n");

if ($failures > 0) {
    fwrite(STDERR, "RESULTADO: EXISTEN PRUEBAS FALLIDAS\n");
    exit(1);
}

fwrite(STDOUT, "RESULTADO: TODAS LAS PRUEBAS APROBADAS\n");
fwrite(STDOUT, "========================================\n");
