<?php

declare(strict_types=1);

/**
 * Suite independiente de pruebas para los cambios de Superadministrador y Secretaría.
 * Compatible con PHP 8.0+. No realiza llamadas reales a Supabase.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\SupabaseClient;
use App\Controllers\SecretariaController;
use App\Controllers\SuperadminController;
use App\Core\Http;

Http::enableTestMode();

$total = 0;
$fallos = 0;

function verificar(bool $condicion, string $descripcion): void
{
    global $total, $fallos;
    $total++;

    if ($condicion) {
        echo "[OK] {$descripcion}\n";
        return;
    }

    $fallos++;
    fwrite(STDERR, "[FAIL] {$descripcion}\n");
}

function verificarIgual(mixed $esperado, mixed $actual, string $descripcion): void
{
    if ($esperado === $actual) {
        verificar(true, $descripcion);
        return;
    }

    verificar(
        false,
        $descripcion
        . ' (esperado: ' . var_export($esperado, true)
        . ', actual: ' . var_export($actual, true) . ')'
    );
}

function crearClienteMock(callable $handler, array &$log): SupabaseClient
{
    $transport = static function (
        string $method,
        string $url,
        ?string $jsonBody,
        array $headers
    ) use ($handler, &$log): array {
        $urlDecodificada = rawurldecode($url);
        $log[] = [
            'method' => $method,
            'url' => $urlDecodificada,
            'body' => $jsonBody !== null ? json_decode($jsonBody, true) : null,
        ];

        return $handler($method, $urlDecodificada, $jsonBody, $headers);
    };

    return new SupabaseClient(
        'https://mock.supabase.local',
        'mock_anon_key',
        $transport,
        'mock_secret_key'
    );
}

function reqSuperadmin(array $body = [], array $params = []): array
{
    return [
        'method' => 'POST',
        'path' => '/api/superadmin/usuarios',
        'headers' => [],
        'body' => $body,
        'params' => $params,
        'usuario' => [
            'id_usuario' => 1,
            'id_rol' => 1,
            'Nombre_rol' => 'SUPERADMINISTRADOR',
        ],
    ];
}

function datosUsuarioValido(int $idRol = 3, string $correo = 'nuevo@escuela.test'): array
{
    return [
        'nombres' => 'Carlos',
        'apellidos' => 'Ramírez',
        'nombre_usuario' => 'cramirez',
        'correo' => $correo,
        'password' => 'ClaveSegura2026!',
        'id_rol' => $idRol,
    ];
}

$uuidValido = 'c0a80123-4567-489a-8bcd-123456789abc';

echo "\n=== PRUEBAS SUPERADMINISTRADOR ===\n";

// 1. Creación exitosa
$log = [];
$supabase = crearClienteMock(static function (string $method, string $url) use ($uuidValido): array {
    if ($method === 'GET' && str_contains($url, '/rest/v1/roles')) {
        return ['data' => [['id_rol' => 3, 'nombre_rol' => 'SECRETARIA']], 'error' => null, 'status' => 200];
    }
    if ($method === 'GET' && str_contains($url, '/rest/v1/usuarios')) {
        return ['data' => [], 'error' => null, 'status' => 200];
    }
    if ($method === 'POST' && str_contains($url, '/auth/v1/admin/users')) {
        return ['data' => ['id' => $uuidValido, 'email' => 'nuevo@escuela.test'], 'error' => null, 'status' => 200];
    }
    if ($method === 'POST' && str_contains($url, '/rest/v1/usuarios')) {
        return ['data' => [['id_usuario' => 50, 'id_rol' => 3, 'correo' => 'nuevo@escuela.test', 'auth_user_id' => $uuidValido]], 'error' => null, 'status' => 201];
    }
    return ['data' => [], 'error' => null, 'status' => 200];
}, $log);

$sa = new SuperadminController($supabase);
$res = $sa->crearUsuario(reqSuperadmin(datosUsuarioValido()));
verificarIgual(201, $res['status'], 'SA: creación exitosa devuelve 201');
verificar(!isset($res['body']['usuario']['auth_user_id']), 'SA: respuesta no expone auth_user_id');

// 2. Error al crear identidad Auth sin UUID
$log = [];
$supabase = crearClienteMock(static function (string $method, string $url): array {
    if ($method === 'GET' && str_contains($url, '/rest/v1/roles')) {
        return ['data' => [['id_rol' => 3, 'nombre_rol' => 'SECRETARIA']], 'error' => null, 'status' => 200];
    }
    if ($method === 'GET' && str_contains($url, '/rest/v1/usuarios')) {
        return ['data' => [], 'error' => null, 'status' => 200];
    }
    if ($method === 'POST' && str_contains($url, '/auth/v1/admin/users')) {
        return ['data' => null, 'error' => 'Auth caído', 'status' => 500];
    }
    return ['data' => [], 'error' => null, 'status' => 200];
}, $log);

$sa = new SuperadminController($supabase);
$res = $sa->crearUsuario(reqSuperadmin(datosUsuarioValido()));
verificarIgual(502, $res['status'], 'SA: error de Auth devuelve 502');
$intentoDelete = array_filter($log, static fn (array $r): bool => $r['method'] === 'DELETE');
verificarIgual(0, count($intentoDelete), 'SA: no intenta eliminar si Auth no devolvió UUID');

// 3. Error de Auth acompañado de UUID válido -> intenta limpiar identidad
$log = [];
$supabase = crearClienteMock(static function (string $method, string $url) use ($uuidValido): array {
    if ($method === 'GET' && str_contains($url, '/rest/v1/roles')) {
        return ['data' => [['id_rol' => 3, 'nombre_rol' => 'SECRETARIA']], 'error' => null, 'status' => 200];
    }
    if ($method === 'GET' && str_contains($url, '/rest/v1/usuarios')) {
        return ['data' => [], 'error' => null, 'status' => 200];
    }
    if ($method === 'POST' && str_contains($url, '/auth/v1/admin/users')) {
        return ['data' => ['id' => $uuidValido], 'error' => 'Timeout parcial', 'status' => 500];
    }
    if ($method === 'DELETE' && str_contains($url, '/auth/v1/admin/users/' . $uuidValido)) {
        return ['data' => null, 'error' => null, 'status' => 200];
    }
    return ['data' => [], 'error' => null, 'status' => 200];
}, $log);

$sa = new SuperadminController($supabase);
$res = $sa->crearUsuario(reqSuperadmin(datosUsuarioValido()));
verificarIgual(502, $res['status'], 'SA: error de Auth con UUID válido devuelve 502');
$borroAuth = array_filter($log, static fn (array $r): bool => $r['method'] === 'DELETE' && str_contains($r['url'], '/auth/v1/admin/users/' . $uuidValido));
verificarIgual(1, count($borroAuth), 'SA: intenta limpiar identidad cuando Auth devuelve error con UUID válido');

// 4. Auth devuelve UUID inválido -> NO llama delete y devuelve 502
$log = [];
$supabase = crearClienteMock(static function (string $method, string $url): array {
    if ($method === 'GET' && str_contains($url, '/rest/v1/roles')) {
        return ['data' => [['id_rol' => 3, 'nombre_rol' => 'SECRETARIA']], 'error' => null, 'status' => 200];
    }
    if ($method === 'GET' && str_contains($url, '/rest/v1/usuarios')) {
        return ['data' => [], 'error' => null, 'status' => 200];
    }
    if ($method === 'POST' && str_contains($url, '/auth/v1/admin/users')) {
        return ['data' => ['id' => 'no-es-un-uuid'], 'error' => null, 'status' => 200];
    }
    return ['data' => [], 'error' => null, 'status' => 200];
}, $log);

$sa = new SuperadminController($supabase);
$res = $sa->crearUsuario(reqSuperadmin(datosUsuarioValido()));
verificarIgual(502, $res['status'], 'SA: UUID inválido devuelve 502');
$intentoDelete = array_filter($log, static fn (array $r): bool => $r['method'] === 'DELETE');
verificarIgual(0, count($intentoDelete), 'SA: no ejecuta eliminaciones con UUID inválido');

// 5. Falla insert en usuarios -> borra PRIMERO perfil por auth_user_id y DESPUES identidad Auth
$log = [];
$ordenDeletes = [];
$supabase = crearClienteMock(static function (string $method, string $url) use ($uuidValido, &$ordenDeletes): array {
    if ($method === 'GET' && str_contains($url, '/rest/v1/roles')) {
        return ['data' => [['id_rol' => 3, 'nombre_rol' => 'SECRETARIA']], 'error' => null, 'status' => 200];
    }
    if ($method === 'GET' && str_contains($url, '/rest/v1/usuarios')) {
        return ['data' => [], 'error' => null, 'status' => 200];
    }
    if ($method === 'POST' && str_contains($url, '/auth/v1/admin/users')) {
        return ['data' => ['id' => $uuidValido], 'error' => null, 'status' => 200];
    }
    if ($method === 'POST' && str_contains($url, '/rest/v1/usuarios')) {
        return ['data' => null, 'error' => 'Error DB al insertar perfil', 'status' => 500];
    }
    if ($method === 'DELETE' && str_contains($url, '/rest/v1/usuarios')) {
        $ordenDeletes[] = 'perfil';
        return ['data' => [], 'error' => null, 'status' => 200];
    }
    if ($method === 'DELETE' && str_contains($url, '/auth/v1/admin/users/' . $uuidValido)) {
        $ordenDeletes[] = 'auth';
        return ['data' => null, 'error' => null, 'status' => 200];
    }
    return ['data' => [], 'error' => null, 'status' => 200];
}, $log);

$sa = new SuperadminController($supabase);
$res = $sa->crearUsuario(reqSuperadmin(datosUsuarioValido()));
verificarIgual(500, $res['status'], 'SA: fallo al insertar perfil devuelve 500');
verificarIgual(['perfil', 'auth'], $ordenDeletes, 'SA: elimina primero el perfil por auth_user_id y luego la identidad Auth');

// 6. Falla delete de perfil -> AUN ASI intenta eliminar identidad Auth y no expone password
$log = [];
$ordenDeletes = [];
$supabase = crearClienteMock(static function (string $method, string $url) use ($uuidValido, &$ordenDeletes): array {
    if ($method === 'GET' && str_contains($url, '/rest/v1/roles')) {
        return ['data' => [['id_rol' => 3, 'nombre_rol' => 'SECRETARIA']], 'error' => null, 'status' => 200];
    }
    if ($method === 'GET' && str_contains($url, '/rest/v1/usuarios')) {
        return ['data' => [], 'error' => null, 'status' => 200];
    }
    if ($method === 'POST' && str_contains($url, '/auth/v1/admin/users')) {
        return ['data' => ['id' => $uuidValido], 'error' => null, 'status' => 200];
    }
    if ($method === 'POST' && str_contains($url, '/rest/v1/usuarios')) {
        return ['data' => null, 'error' => 'Error DB al insertar perfil', 'status' => 500];
    }
    if ($method === 'DELETE' && str_contains($url, '/rest/v1/usuarios')) {
        $ordenDeletes[] = 'perfil_fallo';
        return ['data' => null, 'error' => 'Fallo borrando perfil', 'status' => 500];
    }
    if ($method === 'DELETE' && str_contains($url, '/auth/v1/admin/users/' . $uuidValido)) {
        $ordenDeletes[] = 'auth_fallo';
        return ['data' => null, 'error' => 'Fallo borrando auth', 'status' => 500];
    }
    return ['data' => [], 'error' => null, 'status' => 200];
}, $log);

$sa = new SuperadminController($supabase);
$res = $sa->crearUsuario(reqSuperadmin(datosUsuarioValido()));
verificarIgual(500, $res['status'], 'SA: doble fallo de compensación devuelve 500');
verificarIgual(['perfil_fallo', 'auth_fallo'], $ordenDeletes, 'SA: aunque falle borrar perfil, igual intenta borrar Auth');
verificar(!str_contains(json_encode($res['body']) ?: '', 'ClaveSegura2026!'), 'SA: respuesta no expone contraseña');

// 7. Cambio de rol bloqueado cuando usuario tiene perfil docente asociado
$log = [];
$supabase = crearClienteMock(static function (string $method, string $url): array {
    if ($method === 'GET' && str_contains($url, '/rest/v1/usuarios')) {
        return ['data' => [['id_usuario' => 15, 'id_rol' => 4, 'estado' => 1]], 'error' => null, 'status' => 200];
    }
    if ($method === 'GET' && str_contains($url, '/rest/v1/roles')) {
        if (str_contains($url, 'id_rol=eq.4')) {
            return ['data' => [['id_rol' => 4, 'nombre_rol' => 'DOCENTE']], 'error' => null, 'status' => 200];
        }
        return ['data' => [['id_rol' => 3, 'nombre_rol' => 'SECRETARIA']], 'error' => null, 'status' => 200];
    }
    if ($method === 'GET' && str_contains($url, '/rest/v1/docentes')) {
        return ['data' => [['id_docente' => 8]], 'error' => null, 'status' => 200];
    }
    if ($method === 'GET' && str_contains($url, '/rest/v1/representantes')) {
        return ['data' => [], 'error' => null, 'status' => 200];
    }
    return ['data' => [], 'error' => null, 'status' => 200];
}, $log);

$sa = new SuperadminController($supabase);
$res = $sa->actualizarUsuario(reqSuperadmin(['id_rol' => 3], ['id' => '15']));
verificarIgual(409, $res['status'], 'SA: bloquea cambiar rol si el usuario tiene perfil docente');

// 8. Cambio de rol bloqueado cuando usuario tiene perfil representante asociado
$log = [];
$supabase = crearClienteMock(static function (string $method, string $url): array {
    if ($method === 'GET' && str_contains($url, '/rest/v1/usuarios')) {
        return ['data' => [['id_usuario' => 20, 'id_rol' => 5, 'estado' => 1]], 'error' => null, 'status' => 200];
    }
    if ($method === 'GET' && str_contains($url, '/rest/v1/roles')) {
        if (str_contains($url, 'id_rol=eq.5')) {
            return ['data' => [['id_rol' => 5, 'nombre_rol' => 'REPRESENTANTE']], 'error' => null, 'status' => 200];
        }
        return ['data' => [['id_rol' => 4, 'nombre_rol' => 'DOCENTE']], 'error' => null, 'status' => 200];
    }
    if ($method === 'GET' && str_contains($url, '/rest/v1/docentes')) {
        return ['data' => [], 'error' => null, 'status' => 200];
    }
    if ($method === 'GET' && str_contains($url, '/rest/v1/representantes')) {
        return ['data' => [['id_representante' => 12]], 'error' => null, 'status' => 200];
    }
    return ['data' => [], 'error' => null, 'status' => 200];
}, $log);

$sa = new SuperadminController($supabase);
$res = $sa->actualizarUsuario(reqSuperadmin(['id_rol' => 4], ['id' => '20']));
verificarIgual(409, $res['status'], 'SA: bloquea cambiar rol si el usuario tiene perfil representante');


echo "\n=== PRUEBAS SECRETARÍA (INSCRIPCIONES) ===\n";

function crearSecretariaConEstados(array $estados, array &$log): SecretariaController
{
    $supabase = crearClienteMock(static function (string $method, string $url) use ($estados): array {
        if ($method === 'GET' && str_contains($url, '/rest/v1/secciones')) {
            return ['data' => [['id_seccion' => 1, 'id_grado' => 1, 'capacidad' => $estados['capacidad'] ?? 30, 'estado' => $estados['seccion'] ?? 1]], 'error' => null, 'status' => 200];
        }
        if ($method === 'GET' && str_contains($url, '/rest/v1/estudiantes')) {
            return ['data' => [['id_estudiante' => 10, 'estado' => $estados['estudiante'] ?? 1]], 'error' => null, 'status' => 200];
        }
        if ($method === 'GET' && str_contains($url, '/rest/v1/periodos_academicos')) {
            return ['data' => [['id_periodo' => 2, 'estado' => $estados['periodo'] ?? 1]], 'error' => null, 'status' => 200];
        }
        if ($method === 'GET' && str_contains($url, '/rest/v1/grados')) {
            return ['data' => [['id_grado' => 1, 'estado' => $estados['grado'] ?? 1]], 'error' => null, 'status' => 200];
        }
        if ($method === 'GET' && str_contains($url, '/rest/v1/inscripciones')) {
            if (str_contains($url, 'id_inscripcion=eq.7')) {
                return ['data' => [['id_inscripcion' => 7, 'id_estudiante' => 10, 'id_periodo' => 2, 'id_grado' => 1, 'id_seccion' => 1, 'fecha_inscripcion' => '2026-10-01', 'estado' => 'INACTIVA']], 'error' => null, 'status' => 200];
            }
            if (!empty($estados['duplicada']) && str_contains($url, 'id_estudiante=eq.10')) {
                return ['data' => [['id_inscripcion' => 99]], 'error' => null, 'status' => 200];
            }
            if (!empty($estados['ocupadas']) && str_contains($url, 'id_seccion=eq.1')) {
                return ['data' => $estados['ocupadas'], 'error' => null, 'status' => 200];
            }
            return ['data' => [], 'error' => null, 'status' => 200];
        }
        if ($method === 'POST' && str_contains($url, '/rest/v1/inscripciones')) {
            return ['data' => ['id_inscripcion' => 101, 'id_estudiante' => 10, 'estado' => 'ACTIVA'], 'error' => null, 'status' => 201];
        }
        if ($method === 'PATCH' && str_contains($url, '/rest/v1/inscripciones')) {
            return ['data' => ['id_inscripcion' => 7, 'estado' => 'ACTIVA'], 'error' => null, 'status' => 200];
        }
        return ['data' => [], 'error' => null, 'status' => 200];
    }, $log);

    return new SecretariaController($supabase);
}

$bodyInsc = [
    'id_estudiante' => 10,
    'id_periodo' => 2,
    'id_grado' => 1,
    'id_seccion' => 1,
    'fecha_inscripcion' => '2026-12-27',
    'estado' => 'ACTIVA',
];

// 9. Inscripción válida cuando todas las entidades están activas
$log = [];
$sec = crearSecretariaConEstados(['estudiante' => 1, 'periodo' => 1, 'seccion' => 1, 'grado' => 1], $log);
$res = $sec->registrarInscripcion(['body' => $bodyInsc]);
verificarIgual(201, $res['status'], 'SEC: inscripción ACTIVA permitida con entidades activas');

// 10. Estudiante inactivo
$log = [];
$sec = crearSecretariaConEstados(['estudiante' => 0], $log);
$res = $sec->registrarInscripcion(['body' => $bodyInsc]);
verificarIgual(409, $res['status'], 'SEC: rechaza inscripción ACTIVA con estudiante inactivo');

// 11. Período académico inhabilitado
$log = [];
$sec = crearSecretariaConEstados(['periodo' => false], $log);
$res = $sec->registrarInscripcion(['body' => $bodyInsc]);
verificarIgual(409, $res['status'], 'SEC: rechaza inscripción ACTIVA con período inhabilitado');

// 12. Sección inactiva
$log = [];
$sec = crearSecretariaConEstados(['seccion' => 'INACTIVA'], $log);
$res = $sec->registrarInscripcion(['body' => $bodyInsc]);
verificarIgual(409, $res['status'], 'SEC: rechaza inscripción ACTIVA con sección inactiva');

// 13. Grado inactivo
$log = [];
$sec = crearSecretariaConEstados(['grado' => 0], $log);
$res = $sec->registrarInscripcion(['body' => $bodyInsc]);
verificarIgual(409, $res['status'], 'SEC: rechaza inscripción ACTIVA con grado inactivo');

// 14. Reactivación de inscripción con estudiante inactivo -> bloqueada
$log = [];
$sec = crearSecretariaConEstados(['estudiante' => 0], $log);
$res = $sec->actualizarInscripcion(['params' => ['id' => '7'], 'body' => ['estado' => 'ACTIVA']]);
verificarIgual(409, $res['status'], 'SEC: impide reactivar inscripción con estudiante inactivo');

// 15. Inscripción INACTIVA permitida aunque el estudiante esté inactivo
$log = [];
$bodyInactiva = $bodyInsc;
$bodyInactiva['estado'] = 'INACTIVA';
$sec = crearSecretariaConEstados(['estudiante' => 0, 'periodo' => 0], $log);
$res = $sec->registrarInscripcion(['body' => $bodyInactiva]);
verificarIgual(201, $res['status'], 'SEC: permite registrar inscripción INACTIVA');

// 16. Duplicidad en mismo período
$log = [];
$sec = crearSecretariaConEstados(['duplicada' => true], $log);
$res = $sec->registrarInscripcion(['body' => $bodyInsc]);
verificarIgual(409, $res['status'], 'SEC: rechaza inscripción ACTIVA duplicada en mismo período');

// 17. Capacidad máxima alcanzada
$log = [];
$sec = crearSecretariaConEstados(['capacidad' => 2, 'ocupadas' => [['id_inscripcion' => 1], ['id_inscripcion' => 2]]], $log);
$res = $sec->registrarInscripcion(['body' => $bodyInsc]);
verificarIgual(409, $res['status'], 'SEC: rechaza inscripción cuando la sección está llena');

echo "\n=== PRUEBAS SECRETARÍA (STORAGE Y REINTENTOS) ===\n";

$archivoColaTemp = sys_get_temp_dir() . '/siges_test_pendientes_' . bin2hex(random_bytes(6)) . '.json';
$rutaDoc = '10/0123456789abcdef0123456789abcdef.pdf';

try {
    // 18. Eliminación exitosa de archivo en Storage
    $log = [];
    $supabase = crearClienteMock(static function (string $method, string $url) use ($rutaDoc): array {
        if ($method === 'GET' && str_contains($url, '/rest/v1/inscripcion_documentos')) {
            return ['data' => [['id_inscripcion_documento' => 5, 'id_inscripcion' => 10, 'ruta_archivo' => $rutaDoc]], 'error' => null, 'status' => 200];
        }
        if ($method === 'PATCH' && str_contains($url, '/rest/v1/inscripcion_documentos')) {
            return ['data' => ['id_inscripcion_documento' => 5, 'id_inscripcion' => 10, 'ruta_archivo' => null], 'error' => null, 'status' => 200];
        }
        if ($method === 'DELETE' && str_contains($url, '/storage/v1/object/documentos-escolares/')) {
            return ['data' => null, 'error' => null, 'status' => 200];
        }
        return ['data' => [], 'error' => null, 'status' => 200];
    }, $log);
    $supabase->setAccessToken('mock-token');
    $sec = new SecretariaController($supabase);
    $sec->setArchivoPendientesStorage($archivoColaTemp);
    $res = $sec->eliminarArchivoRecaudo(['params' => ['id' => '10', 'idRecaudo' => '5']]);
    verificarIgual(200, $res['status'], 'STORAGE: eliminación exitosa devuelve 200');
    verificarIgual(true, $res['body']['archivo_eliminado'] ?? false, 'STORAGE: marca archivo_eliminado=true');

    // 19. Fallo de Storage al eliminar -> registra eliminación pendiente
    $log = [];
    $supabase = crearClienteMock(static function (string $method, string $url) use ($rutaDoc): array {
        if ($method === 'GET' && str_contains($url, '/rest/v1/inscripcion_documentos')) {
            return ['data' => [['id_inscripcion_documento' => 5, 'id_inscripcion' => 10, 'ruta_archivo' => $rutaDoc]], 'error' => null, 'status' => 200];
        }
        if ($method === 'PATCH' && str_contains($url, '/rest/v1/inscripcion_documentos')) {
            return ['data' => ['id_inscripcion_documento' => 5, 'id_inscripcion' => 10, 'ruta_archivo' => null], 'error' => null, 'status' => 200];
        }
        if ($method === 'DELETE' && str_contains($url, '/storage/v1/object/documentos-escolares/')) {
            return ['data' => null, 'error' => 'Storage temporalmente no disponible', 'status' => 502];
        }
        return ['data' => [], 'error' => null, 'status' => 200];
    }, $log);
    $supabase->setAccessToken('mock-token');
    $sec = new SecretariaController($supabase);
    $sec->setArchivoPendientesStorage($archivoColaTemp);
    $res = $sec->eliminarArchivoRecaudo(['params' => ['id' => '10', 'idRecaudo' => '5']]);
    verificarIgual(500, $res['status'], 'STORAGE: fallo al eliminar devuelve 500');
    verificarIgual(true, $res['body']['pendiente_reintento'] ?? false, 'STORAGE: marca pendiente_reintento=true');

    $listaPend = $sec->listarEliminacionesPendientes([]);
    verificarIgual(1, $listaPend['body']['total'] ?? 0, 'STORAGE: registra 1 archivo en cola de pendientes');
    verificarIgual($rutaDoc, $listaPend['body']['pendientes'][0]['ruta'] ?? '', 'STORAGE: conserva la ruta exacta del archivo huérfano');

    // 20. Reintento exitoso limpia la cola de pendientes
    $log = [];
    $supabase = crearClienteMock(static function (string $method, string $url): array {
        if ($method === 'DELETE' && str_contains($url, '/storage/v1/object/documentos-escolares/')) {
            return ['data' => null, 'error' => null, 'status' => 200];
        }
        return ['data' => [], 'error' => null, 'status' => 200];
    }, $log);
    $supabase->setAccessToken('mock-token');
    $sec = new SecretariaController($supabase);
    $sec->setArchivoPendientesStorage($archivoColaTemp);
    $resReintento = $sec->reintentarEliminacionesPendientes([]);
    verificarIgual(200, $resReintento['status'], 'STORAGE: reintento devuelve 200');
    verificarIgual(1, $resReintento['body']['eliminados'] ?? 0, 'STORAGE: reintento elimina el archivo pendiente');
    verificarIgual(0, $resReintento['body']['pendientes'] ?? -1, 'STORAGE: cola queda vacía tras reintento exitoso');

    // 21. Generación de enlace firmado con duración limitada
    $log = [];
    $supabase = crearClienteMock(static function (string $method, string $url) use ($rutaDoc): array {
        if ($method === 'GET' && str_contains($url, '/rest/v1/inscripcion_documentos')) {
            return ['data' => [['id_inscripcion_documento' => 5, 'id_inscripcion' => 10, 'ruta_archivo' => $rutaDoc]], 'error' => null, 'status' => 200];
        }
        if ($method === 'POST' && str_contains($url, '/storage/v1/object/sign/documentos-escolares/')) {
            return ['data' => ['signedURL' => '/storage/v1/object/sign/documentos-escolares/signed?token=abc'], 'error' => null, 'status' => 200];
        }
        return ['data' => [], 'error' => null, 'status' => 200];
    }, $log);
    $sec = new SecretariaController($supabase);
    $resEnlace = $sec->obtenerEnlaceArchivoRecaudo(['params' => ['idRecaudo' => '5']]);
    verificarIgual(200, $resEnlace['status'], 'STORAGE: genera enlace firmado correctamente');

    // 22. Acceso no autorizado / no visible por RLS -> 404 sin generar enlace firmado
    $log = [];
    $supabase = crearClienteMock(static function (string $method, string $url): array {
        if ($method === 'GET' && str_contains($url, '/rest/v1/inscripcion_documentos')) {
            return ['data' => [], 'error' => null, 'status' => 200];
        }
        return ['data' => [], 'error' => null, 'status' => 200];
    }, $log);
    $sec = new SecretariaController($supabase);
    $resNoAuth = $sec->obtenerEnlaceArchivoRecaudo(['params' => ['idRecaudo' => '999']]);
    verificarIgual(404, $resNoAuth['status'], 'STORAGE: rechaza generar enlace si el usuario no puede ver el recaudo');
    $firmoUrl = array_filter($log, static fn (array $r): bool => $r['method'] === 'POST' && str_contains($r['url'], '/object/sign/'));
    verificarIgual(0, count($firmoUrl), 'STORAGE: no solicita firma en Storage si no hay autorización');
} finally {
    if (is_file($archivoColaTemp)) {
        @unlink($archivoColaTemp);
    }
}

echo "\n========================================\n";
echo "Comprobaciones totales: {$total}\n";
echo "Fallos: {$fallos}\n";
echo "========================================\n";

exit($fallos > 0 ? 1 : 0);
