<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__) . '/src/Routes/api.php';

use App\Config\SupabaseClient;
use App\Core\Http;
use App\Core\Router;
use App\Core\Session;
use App\Middlewares\AuthMiddleware;

$failures = 0;
$assertions = 0;

function assertTrue(bool $cond, string $label): void
{
    global $failures, $assertions;
    $assertions++;
    if (!$cond) {
        $failures++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
}

function assertSame(mixed $expected, mixed $actual, string $label): void
{
    global $failures, $assertions;
    $assertions++;
    if ($expected !== $actual) {
        $failures++;
        fwrite(STDERR, "[FAIL] {$label}\n  Expected: " . var_export($expected, true) . "\n  Actual:   " . var_export($actual, true) . "\n");
    }
}

// Configurar entorno de prueba aislado
putenv('ALLOW_PUBLIC_REGISTRATION=false');
$_ENV['ALLOW_PUBLIC_REGISTRATION'] = 'false';

Http::enableTestMode();
Session::enableTestMode();

// 1. Pruebas de sesiones nativas PHP (sin JWT)
$sessionId = Session::iniciar(['id_usuario' => 7, 'Nombre_rol' => 'Secretaría']);
$sessionUser = Session::obtenerUsuario($sessionId);
assertSame(7, $sessionUser['id_usuario'] ?? null, 'Session devuelve id_usuario');
assertSame('Secretaría', $sessionUser['Nombre_rol'] ?? null, 'Session devuelve Nombre_rol');
assertSame(null, Session::obtenerUsuario('token_inexistente_123456'), 'Session rechaza id inválido');

Session::cerrar($sessionId);
assertSame(null, Session::obtenerUsuario($sessionId), 'Session cerrada deja de ser válida');

// 2. Normalización de roles
assertSame('direccion', AuthMiddleware::normalizarRol('Dirección'), 'normalizarRol quita tildes');
assertSame('secretaria', AuthMiddleware::normalizarRol('  Secretaría '), 'normalizarRol recorta espacios');

// 3. Transporte simulado para SupabaseClient
$requestsLog = [];
$hashValido = password_hash('ClaveSegura123', PASSWORD_BCRYPT, ['cost' => 4]);

$mockTransport = function (string $method, string $url, ?string $jsonBody, array $headers) use (&$requestsLog, $hashValido): array {
    $url = rawurldecode($url);
    $requestsLog[] = ['method' => $method, 'url' => $url, 'body' => $jsonBody ? json_decode($jsonBody, true) : null];

    if (str_contains($url, '/rest/v1/Usuarios') && $method === 'GET') {
        if (str_contains($url, 'or=')) {
            if (str_contains($url, 'inactivo')) {
                return ['data' => [['id_usuario' => 99, 'id_rol' => 3, 'nombre_usuario' => 'inactivo', 'correo' => 'inactivo@escuela.edu', 'contraseña' => $hashValido, 'estado' => 'inactivo', 'Roles' => ['Id_Rol' => 3, 'Nombre_rol' => 'Secretaría']]], 'error' => null, 'status' => 200];
            }
            if (str_contains($url, 'plano')) {
                return ['data' => [['id_usuario' => 98, 'id_rol' => 3, 'nombre_usuario' => 'plano', 'correo' => 'plano@escuela.edu', 'contraseña' => '123456', 'estado' => 'activo', 'Roles' => ['Id_Rol' => 3, 'Nombre_rol' => 'Secretaría']]], 'error' => null, 'status' => 200];
            }
            if (str_contains($url, 'secre@escuela.edu')) {
                return ['data' => [['id_usuario' => 10, 'id_rol' => 3, 'nombre_usuario' => 'secre1', 'correo' => 'secre@escuela.edu', 'contraseña' => $hashValido, 'estado' => 'activo', 'Roles' => ['Id_Rol' => 3, 'Nombre_rol' => 'Secretaría']]], 'error' => null, 'status' => 200];
            }
            return ['data' => [], 'error' => null, 'status' => 200];
        }
        return ['data' => [['id_usuario' => 10, 'id_rol' => 3, 'nombre_usuario' => 'secre1']], 'error' => null, 'status' => 200];
    }

    if (str_contains($url, '/rest/v1/Roles') && $method === 'GET') {
        if (str_contains($url, 'Id_Rol=eq.1')) {
            return ['data' => [['Id_Rol' => 1, 'Nombre_rol' => 'Superadmin']], 'error' => null, 'status' => 200];
        }
        if (str_contains($url, 'Id_Rol=eq.5')) {
            return ['data' => [['Id_Rol' => 5, 'Nombre_rol' => 'Representante']], 'error' => null, 'status' => 200];
        }
        return ['data' => [['Id_Rol' => 3, 'Nombre_rol' => 'Secretaría']], 'error' => null, 'status' => 200];
    }

    if (str_contains($url, '/rest/v1/Turnos') && $method === 'GET') {
        if (str_contains($url, 'id_turno=eq.999')) {
            return ['data' => [], 'error' => null, 'status' => 200];
        }
        return ['data' => [['id_turno' => 1, 'nombre_turno' => 'Mañana', 'hora_inicio' => '07:30:00', 'hora_fin' => '12:35:00', 'estado' => 'activo']], 'error' => null, 'status' => 200];
    }

    if (str_contains($url, '/rest/v1/Docentes') && $method === 'GET') {
        return ['data' => [['id_docente' => 1, 'nombres' => 'Carmen', 'apellidos' => 'Mendoza', 'estado' => 'activo']], 'error' => null, 'status' => 200];
    }

    if (str_contains($url, '/rest/v1/Representantes') && $method === 'GET') {
        return ['data' => [['id_representante' => 55, 'cedula' => 'V-12345678', 'Nombres' => 'Ana', 'Apellidos' => 'Pérez']], 'error' => null, 'status' => 200];
    }

    if (str_contains($url, '/rest/v1/Estudiante-representante') && $method === 'GET') {
        return ['data' => [['id_representante_estudiante' => 1, 'id_estudiante' => 201, 'parentesco' => 'Madre', 'es_principal' => 1, 'Estudiantes' => ['id_estudiante' => 201, 'nombres' => 'Luis']]], 'error' => null, 'status' => 200];
    }

    if (str_contains($url, '/rest/v1/Solicitudes_modificacion') && $method === 'PATCH') {
        return ['data' => ['id_solicitud' => 5, 'id_calificacion' => 88, 'nota_nueva' => 19, 'estado' => 'aprobada'], 'error' => null, 'status' => 200];
    }

    if ($method === 'POST') {
        $decodedBody = $jsonBody ? json_decode($jsonBody, true) : [];
        $first = $decodedBody[0] ?? $decodedBody;
        if (str_contains($url, '/rest/v1/Usuarios')) {
            $first['id_usuario'] = 77;
        }
        return ['data' => str_contains($url, 'recaudos_inscripcion') ? $decodedBody : $first, 'error' => null, 'status' => 201];
    }

    if ($method === 'PATCH') {
        $decodedBody = $jsonBody ? json_decode($jsonBody, true) : [];
        return ['data' => $decodedBody, 'error' => null, 'status' => 200];
    }

    return ['data' => [], 'error' => null, 'status' => 200];
};

$supabase = new SupabaseClient('https://fake.supabase.co', 'fake_service_key', $mockTransport);
$router = new Router();
registrarRutasApi($router, $supabase);

// 4. Health & Portal
$resSalud = $router->dispatch(['method' => 'GET', 'path' => '/api/salud', 'headers' => [], 'body' => []]);
assertSame(200, $resSalud['status'], 'GET /api/salud devuelve 200');
assertSame(true, $resSalud['body']['ok'] ?? false, 'GET /api/salud devuelve ok=true');

$resDocentesAlias = $router->dispatch(['method' => 'GET', 'path' => '/api/docentes', 'headers' => [], 'body' => []]);
assertSame(200, $resDocentesAlias['status'], 'GET /api/docentes alias público devuelve 200');
assertSame('Carmen', $resDocentesAlias['body']['docentes'][0]['nombres'] ?? null, 'GET /api/docentes devuelve docentes');

// 5. Login: éxito, usuario inactivo, rechazo de contraseña en texto plano
$resLoginOk = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/auth/login',
    'headers' => [],
    'body' => ['correo' => 'secre@escuela.edu', 'password' => 'ClaveSegura123'],
]);
assertSame(200, $resLoginOk['status'], 'Login válido devuelve 200');
assertTrue(!empty($resLoginOk['body']['token']), 'Login válido emite identificador de sesión');

$resLoginInactivo = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/auth/login',
    'headers' => [],
    'body' => ['correo' => 'inactivo@escuela.edu', 'password' => 'ClaveSegura123'],
]);
assertSame(403, $resLoginInactivo['status'], 'Login de cuenta inactiva devuelve 403');

$resLoginPlano = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/auth/login',
    'headers' => [],
    'body' => ['correo' => 'plano@escuela.edu', 'password' => '123456'],
]);
assertSame(401, $resLoginPlano['status'], 'Login rechaza contraseñas sin hash bcrypt');

// 6. Registro público bloqueado por defecto
$resRegistroBloqueado = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/auth/registro',
    'headers' => [],
    'body' => ['correo' => 'rep@escuela.edu'],
]);
assertSame(403, $resRegistroBloqueado['status'], 'Registro público bloqueado por defecto con 403');

// 7. Control de acceso por rol
$tokenSecre = $resLoginOk['body']['token'];
$resForbiddenSuperadmin = $router->dispatch([
    'method' => 'GET',
    'path' => '/api/superadmin/usuarios',
    'headers' => ['Authorization' => "Bearer {$tokenSecre}"],
    'body' => [],
]);
assertSame(403, $resForbiddenSuperadmin['status'], 'Secretaría no puede acceder a rutas de Superadmin');

$tokenSuperadmin = Session::iniciar(['id_usuario' => 1, 'id_rol' => 1, 'Nombre_rol' => 'Superadmin']);
$resCrearSuperadminBloqueado = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/superadmin/usuarios',
    'headers' => ['Authorization' => "Bearer {$tokenSuperadmin}"],
    'body' => ['id_rol' => 1, 'nombre_usuario' => 'otro_sa', 'correo' => 'sa2@escuela.edu', 'contraseña' => 'abc12345'],
]);
assertSame(403, $resCrearSuperadminBloqueado['status'], 'No se permite crear otro usuario Superadmin');

$resCrearUsuarioValido = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/superadmin/usuarios',
    'headers' => ['Authorization' => "Bearer {$tokenSuperadmin}"],
    'body' => ['id_rol' => 3, 'nombre_usuario' => 'nueva_secre', 'correo' => 'ns@escuela.edu', 'contraseña' => 'Clave1234'],
]);
assertSame(201, $resCrearUsuarioValido['status'], 'Superadmin puede crear usuario Secretaría');
assertTrue(!isset($resCrearUsuarioValido['body']['usuario']['contraseña']), 'Respuesta de creación oculta hash de contraseña');

$resCrearRepresentanteBloqueado = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/superadmin/usuarios',
    'headers' => ['Authorization' => "Bearer {$tokenSuperadmin}"],
    'body' => ['id_rol' => 5, 'nombre_usuario' => 'nuevo_rep', 'correo' => 'rep@escuela.edu', 'contraseña' => 'Clave1234'],
]);
assertSame(403, $resCrearRepresentanteBloqueado['status'], 'Superadmin no puede crear usuarios Representante');

$resAsignarRepresentanteBloqueado = $router->dispatch([
    'method' => 'PUT',
    'path' => '/api/superadmin/usuarios/10',
    'headers' => ['Authorization' => "Bearer {$tokenSuperadmin}"],
    'body' => ['id_rol' => 5],
]);
assertSame(403, $resAsignarRepresentanteBloqueado['status'], 'Superadmin no puede asignar el rol Representante a otro usuario');

$resListarHorariosSA = $router->dispatch([
    'method' => 'GET',
    'path' => '/api/superadmin/horarios',
    'headers' => ['Authorization' => "Bearer {$tokenSuperadmin}"],
    'body' => [],
]);
assertSame(200, $resListarHorariosSA['status'], 'Superadmin puede consultar horarios');
assertSame('Mañana', $resListarHorariosSA['body']['horarios'][0]['nombre_turno'] ?? null, 'La consulta de horarios devuelve turnos existentes');

$resActualizarHorarioSA = $router->dispatch([
    'method' => 'PUT',
    'path' => '/api/superadmin/horarios/1',
    'headers' => ['Authorization' => "Bearer {$tokenSuperadmin}"],
    'body' => ['nombre_turno' => 'Mañana actualizada', 'hora_inicio' => '08:00', 'hora_fin' => '13:00', 'estado' => 'activo'],
]);
assertSame(200, $resActualizarHorarioSA['status'], 'Superadmin puede actualizar horario existente');

$resHorarioRangoInvalido = $router->dispatch([
    'method' => 'PUT',
    'path' => '/api/superadmin/horarios/1',
    'headers' => ['Authorization' => "Bearer {$tokenSuperadmin}"],
    'body' => ['hora_inicio' => '14:00', 'hora_fin' => '12:00'],
]);
assertSame(400, $resHorarioRangoInvalido['status'], 'Actualizar horario rechaza hora_inicio >= hora_fin');

$resHorarioInexistente = $router->dispatch([
    'method' => 'PUT',
    'path' => '/api/superadmin/horarios/999',
    'headers' => ['Authorization' => "Bearer {$tokenSuperadmin}"],
    'body' => ['nombre_turno' => 'Fantasma'],
]);
assertSame(404, $resHorarioInexistente['status'], 'Actualizar horario inexistente devuelve 404');

$resHorarioSecreProhibido = $router->dispatch([
    'method' => 'PUT',
    'path' => '/api/superadmin/horarios/1',
    'headers' => ['Authorization' => "Bearer {$tokenSecre}"],
    'body' => ['nombre_turno' => 'Intento'],
]);
assertSame(403, $resHorarioSecreProhibido['status'], 'Secretaría no puede modificar horarios vía endpoint de Superadmin');

// 8. Director: bitácora y aprobación de solicitud de nota
$tokenDirector = Session::iniciar(['id_usuario' => 2, 'id_rol' => 2, 'Nombre_rol' => 'Dirección']);
$resDirBitacora = $router->dispatch([
    'method' => 'GET',
    'path' => '/api/director/bitacora',
    'headers' => ['Authorization' => "Bearer {$tokenDirector}"],
    'body' => [],
]);
assertSame(200, $resDirBitacora['status'], 'GET /api/director/bitacora devuelve 200');

$resAprobarSol = $router->dispatch([
    'method' => 'PUT',
    'path' => '/api/director/solicitudes/5',
    'headers' => ['Authorization' => "Bearer {$tokenDirector}"],
    'body' => ['estado' => 'aprobada'],
]);
assertSame(200, $resAprobarSol['status'], 'PUT /api/director/solicitudes/5 devuelve 200');

// 9. Secretaría: inscripción sin estado explícito y checklist de recaudos
$resInscripcionSinEstado = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/secretaria/inscripciones',
    'headers' => ['Authorization' => "Bearer {$tokenSecre}"],
    'body' => [
        'id_estudiante' => 201,
        'id_periodo' => 1,
        'id_grado' => 1,
        'id_seccion' => 1,
        'fecha_inscripcion' => '2026-12-12',
    ],
]);
assertSame(201, $resInscripcionSinEstado['status'], 'POST /api/secretaria/inscripciones funciona sin enviar estado');

$resChecklist = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/secretaria/documentos',
    'headers' => ['Authorization' => "Bearer {$tokenSecre}"],
    'body' => [
        'id_inscripcion' => 12,
        'observacion' => 'Carpeta completa',
        'recaudos' => [
            ['id_documento' => 1, 'estado' => 'entregado', 'fecha_entrega' => '2026-12-10'],
            ['id_documento' => 5, 'estado' => 'entregado', 'fecha_entrega' => '2026-12-12'],
        ],
    ],
]);
assertSame(201, $resChecklist['status'], 'POST /api/secretaria/documentos soporta checklist recaudos');

// 10. Representante: resumen
$tokenRep = Session::iniciar(['id_usuario' => 50, 'id_rol' => 5, 'Nombre_rol' => 'Representante']);
$resRep = $router->dispatch([
    'method' => 'GET',
    'path' => '/api/representante/resumen',
    'headers' => ['Authorization' => "Bearer {$tokenRep}"],
    'body' => [],
]);
assertSame(200, $resRep['status'], 'GET /api/representante/resumen devuelve 200');
assertSame(201, $resRep['body']['estudiantes'][0]['id_estudiante'] ?? null, 'Resumen representante incluye estudiante vinculado');

// 11. Logout invalida sesión
$resLogout = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/auth/logout',
    'headers' => ['Authorization' => "Bearer {$tokenRep}"],
    'body' => [],
]);
assertSame(200, $resLogout['status'], 'POST /api/auth/logout devuelve 200');
$resRepTrasLogout = $router->dispatch([
    'method' => 'GET',
    'path' => '/api/representante/resumen',
    'headers' => ['Authorization' => "Bearer {$tokenRep}"],
    'body' => [],
]);
assertSame(401, $resRepTrasLogout['status'], 'Sesión cerrada es rechazada con 401');

// 12. Ruta inexistente -> 404
$res404 = $router->dispatch(['method' => 'GET', 'path' => '/api/no-existe', 'headers' => [], 'body' => []]);
assertSame(404, $res404['status'], 'Ruta desconocida devuelve 404');

if ($failures > 0) {
    fwrite(STDERR, "\nPruebas completadas con {$failures} fallos de {$assertions} aserciones.\n");
    exit(1);
}

echo "OK: {$assertions} aserciones pasaron sin errores.\n";
