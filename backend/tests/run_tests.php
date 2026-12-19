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
        return ['data' => [['id_usuario' => 10, 'nombre_usuario' => 'secre1']], 'error' => null, 'status' => 200];
    }

    if (str_contains($url, '/rest/v1/Roles') && $method === 'GET') {
        if (str_contains($url, 'Id_Rol=eq.1')) {
            return ['data' => [['Id_Rol' => 1, 'Nombre_rol' => 'Superadmin']], 'error' => null, 'status' => 200];
        }
        if (str_contains($url, 'Id_Rol=eq.5')) {
            return ['data' => [['Id_Rol' => 5, 'Nombre_rol' => 'Representante']], 'error' => null, 'status' => 200];
        }
        if (str_contains($url, 'ilike.*representante*')) {
            return ['data' => [['Id_Rol' => 5, 'Nombre_rol' => 'Representante']], 'error' => null, 'status' => 200];
        }
        return ['data' => [['Id_Rol' => 3, 'Nombre_rol' => 'Secretaría']], 'error' => null, 'status' => 200];
    }

    if (str_contains($url, '/rest/v1/Secciones') && $method === 'GET') {
        if (str_contains($url, 'id_seccion=eq.1')) {
            return ['data' => [['id_seccion' => 1, 'id_grado' => 1, 'capacidad' => 2]], 'error' => null, 'status' => 200];
        }
        if (str_contains($url, 'id_seccion=eq.2')) {
            return ['data' => [['id_seccion' => 2, 'id_grado' => 3, 'capacidad' => 30]], 'error' => null, 'status' => 200];
        }
        return ['data' => [['id_seccion' => 1, 'id_grado' => 1, 'nombre_seccion' => 'A', 'capacidad' => 30, 'id_aula' => 1, 'estado' => 'activo']], 'error' => null, 'status' => 200];
    }

    if (str_contains($url, '/rest/v1/Inscripciones') && $method === 'GET') {
        if (str_contains($url, 'id_estudiante=eq.99')) {
            return ['data' => [['id_inscripcion' => 44]], 'error' => null, 'status' => 200];
        }
        if (str_contains($url, 'id_seccion=eq.1') && str_contains($url, 'id_periodo=eq.2')) {
            return ['data' => [['id_inscripcion' => 1], ['id_inscripcion' => 2]], 'error' => null, 'status' => 200];
        }
        if (str_contains($url, 'id_inscripcion=eq.10')) {
            return ['data' => [['id_inscripcion' => 10, 'id_estudiante' => 5, 'id_periodo' => 1, 'id_grado' => 1, 'id_seccion' => 1, 'fecha_inscripcion' => '2026-10-01', 'estado' => 'pendiente']], 'error' => null, 'status' => 200];
        }
        return ['data' => [], 'error' => null, 'status' => 200];
    }

    if (str_contains($url, '/rest/v1/Turnos') && $method === 'GET') {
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

    if (str_contains($url, '/rest/v1/Reportes') && $method === 'GET') {
        if (str_contains($url, 'id_reporte=eq.15')) {
            return ['data' => [['id_reporte' => 15, 'id_estudiante' => 201, 'leido' => false]], 'error' => null, 'status' => 200];
        }
        if (str_contains($url, 'id_reporte=eq.16')) {
            return ['data' => [['id_reporte' => 16, 'id_estudiante' => 999, 'leido' => false]], 'error' => null, 'status' => 200];
        }
        return ['data' => [], 'error' => null, 'status' => 200];
    }

    if (str_contains($url, '/rest/v1/Solicitudes_modificacion') && $method === 'GET') {
        if (str_contains($url, 'id_solicitud=eq.5')) {
            return ['data' => [['id_solicitud' => 5, 'id_calificacion' => 88, 'nota_anterior' => 14, 'nota_nueva' => 19, 'estado' => 'pendiente']], 'error' => null, 'status' => 200];
        }
        if (str_contains($url, 'id_solicitud=eq.6')) {
            return ['data' => [['id_solicitud' => 6, 'id_calificacion' => 88, 'nota_anterior' => 14, 'nota_nueva' => 18, 'estado' => 'aprobada']], 'error' => null, 'status' => 200];
        }
        return ['data' => [], 'error' => null, 'status' => 200];
    }

    if (str_contains($url, '/rest/v1/Solicitudes_modificacion') && $method === 'PATCH') {
        return ['data' => ['id_solicitud' => 5, 'id_calificacion' => 88, 'nota_nueva' => 19, 'estado' => 'aprobada'], 'error' => null, 'status' => 200];
    }

    if (str_contains($url, '/rest/v1/Estudiantes') && $method === 'GET') {
        return ['data' => [['id_estudiante' => 5, 'cedula_escolar' => 'CE-100', 'nombres' => 'Pedro', 'apellidos' => 'Gómez', 'estado' => 'activo']], 'error' => null, 'status' => 200];
    }

    if (str_contains($url, '/rest/v1/Calificaciones') && $method === 'GET') {
        if (str_contains($url, 'id_calificacion=eq.88')) {
            return ['data' => [['id_calificacion' => 88, 'calificacion' => 14, 'id_usuario_registro' => 30]], 'error' => null, 'status' => 200];
        }
        if (str_contains($url, 'id_calificacion=eq.89')) {
            return ['data' => [['id_calificacion' => 89, 'calificacion' => 12, 'id_usuario_registro' => 99]], 'error' => null, 'status' => 200];
        }
        return ['data' => [['id_calificacion' => 88, 'id_estudiante' => 5, 'id_asignatura' => 1, 'calificacion' => 14, 'actividad' => 'Examen', 'id_usuario_registro' => 30]], 'error' => null, 'status' => 200];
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
assertSame(403, $resCrearRepresentanteBloqueado['status'], 'Superadmin no puede registrar usuarios Representante');

$resListarHorariosSA = $router->dispatch([
    'method' => 'GET',
    'path' => '/api/superadmin/horarios',
    'headers' => ['Authorization' => "Bearer {$tokenSuperadmin}"],
    'body' => [],
]);
assertSame(200, $resListarHorariosSA['status'], 'Superadmin puede consultar horarios');

$resActualizarHorarioSA = $router->dispatch([
    'method' => 'PUT',
    'path' => '/api/superadmin/horarios/1',
    'headers' => ['Authorization' => "Bearer {$tokenSuperadmin}"],
    'body' => ['nombre_turno' => 'Mañana', 'hora_inicio' => '08:00', 'hora_fin' => '13:00'],
]);
assertSame(200, $resActualizarHorarioSA['status'], 'Superadmin puede modificar horarios');

$resEstadoPersonalSA = $router->dispatch([
    'method' => 'PUT',
    'path' => '/api/superadmin/usuarios/10',
    'headers' => ['Authorization' => "Bearer {$tokenSuperadmin}"],
    'body' => ['estado' => 'inactivo'],
]);
assertSame(200, $resEstadoPersonalSA['status'], 'Superadmin puede desactivar un usuario del personal');

$resEstadoInvalidoSA = $router->dispatch([
    'method' => 'PUT',
    'path' => '/api/superadmin/usuarios/10',
    'headers' => ['Authorization' => "Bearer {$tokenSuperadmin}"],
    'body' => ['estado' => 'suspendido'],
]);
assertSame(400, $resEstadoInvalidoSA['status'], 'El estado del personal solo admite activo o inactivo');

$resHoraInvalidaSA = $router->dispatch([
    'method' => 'PUT',
    'path' => '/api/superadmin/horarios/1',
    'headers' => ['Authorization' => "Bearer {$tokenSuperadmin}"],
    'body' => ['nombre_turno' => 'Mañana', 'hora_inicio' => '25:30', 'hora_fin' => '13:00'],
]);
assertSame(400, $resHoraInvalidaSA['status'], 'El horario rechaza horas fuera de rango');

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

$resSolYaProcesada = $router->dispatch([
    'method' => 'PUT',
    'path' => '/api/director/solicitudes/6',
    'headers' => ['Authorization' => "Bearer {$tokenDirector}"],
    'body' => ['estado' => 'rechazada'],
]);
assertSame(409, $resSolYaProcesada['status'], 'No se puede volver a resolver una solicitud ya procesada');

$resGradoWhitelist = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/director/grados',
    'headers' => ['Authorization' => "Bearer {$tokenDirector}"],
    'body' => ['nombre_grado' => '1er Grado', 'campo_malicioso' => 'ignorado'],
]);
assertSame(201, $resGradoWhitelist['status'], 'Director puede crear grado');
assertTrue(!isset($resGradoWhitelist['body']['registro']['campo_malicioso']), 'Catalogo filtra campos no permitidos');

$resTurnoInvalidoDir = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/director/turnos',
    'headers' => ['Authorization' => "Bearer {$tokenDirector}"],
    'body' => ['nombre_turno' => 'Tarde', 'hora_inicio' => '17:00', 'hora_fin' => '13:00'],
]);
assertSame(400, $resTurnoInvalidoDir['status'], 'Turno rechaza hora_fin menor o igual a hora_inicio');

$resDocenteCedulaNeg = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/director/docentes',
    'headers' => ['Authorization' => "Bearer {$tokenDirector}"],
    'body' => ['cedula' => '-12345', 'nombres' => 'Luis', 'apellidos' => 'Díaz'],
]);
assertSame(400, $resDocenteCedulaNeg['status'], 'Director rechaza cédula negativa en docente');

// 9. Secretaría: checklist de recaudos
$resChecklist = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/secretaria/documentos',
    'headers' => ['Authorization' => "Bearer {$tokenSecre}"],
    'body' => [
        'id_inscripcion' => 12,
        'observacion' => 'Carpeta completa',
        'recaudos' => [
            ['id_documento' => 1, 'estado' => 'entregado', 'fecha_entrega' => '2026-12-10'],
        ],
    ],
]);
assertSame(201, $resChecklist['status'], 'POST /api/secretaria/documentos soporta checklist recaudos');

$resCrearSeccionAula = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/secretaria/secciones',
    'headers' => ['Authorization' => "Bearer {$tokenSecre}"],
    'body' => ['id_grado' => 1, 'nombre_seccion' => 'A', 'capacidad' => 30, 'id_aula' => 2],
]);
assertSame(201, $resCrearSeccionAula['status'], 'Secretaría puede crear sección con aula asignada');
assertSame(2, $resCrearSeccionAula['body']['seccion']['id_aula'] ?? null, 'La sección conserva el aula asignada');

$resCrearSeccionSinAula = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/secretaria/secciones',
    'headers' => ['Authorization' => "Bearer {$tokenSecre}"],
    'body' => ['id_grado' => 1, 'nombre_seccion' => 'B', 'capacidad' => 30],
]);
assertSame(400, $resCrearSeccionSinAula['status'], 'No se crea sección sin aula asignada');

$resEstCedulaNegativa = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/secretaria/estudiantes',
    'headers' => ['Authorization' => "Bearer {$tokenSecre}"],
    'body' => ['cedula_escolar' => '-1234', 'nombres' => 'Ana', 'apellidos' => 'Ruiz', 'fecha_nacimiento' => '2018-05-10'],
]);
assertSame(400, $resEstCedulaNegativa['status'], 'Secretaría rechaza cédula escolar negativa');

$resInscGradoIncorrecto = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/secretaria/inscripciones',
    'headers' => ['Authorization' => "Bearer {$tokenSecre}"],
    'body' => ['id_estudiante' => 5, 'id_periodo' => 1, 'id_grado' => 1, 'id_seccion' => 2],
]);
assertSame(400, $resInscGradoIncorrecto['status'], 'Inscripción rechaza sección que no pertenece al grado');

$resInscDuplicada = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/secretaria/inscripciones',
    'headers' => ['Authorization' => "Bearer {$tokenSecre}"],
    'body' => ['id_estudiante' => 99, 'id_periodo' => 1, 'id_grado' => 1, 'id_seccion' => 1],
]);
assertSame(409, $resInscDuplicada['status'], 'Inscripción rechaza estudiante duplicado en mismo período');

$resInscLlena = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/secretaria/inscripciones',
    'headers' => ['Authorization' => "Bearer {$tokenSecre}"],
    'body' => ['id_estudiante' => 5, 'id_periodo' => 2, 'id_grado' => 1, 'id_seccion' => 1],
]);
assertSame(409, $resInscLlena['status'], 'Inscripción respeta capacidad máxima de la sección');

$resCrearRepSecre = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/secretaria/representantes',
    'headers' => ['Authorization' => "Bearer {$tokenSecre}"],
    'body' => ['cedula' => 'V-12345678', 'Nombres' => 'Maria', 'Apellidos' => 'Lopez', 'nombre_usuario' => 'mlopez', 'correo' => 'maria@escuela.edu', 'password' => 'Clave123'],
]);
assertSame(201, $resCrearRepSecre['status'], 'Secretaría puede registrar representante con usuario');
assertTrue(!isset($resCrearRepSecre['body']['usuario']['contraseña']), 'Alta de representante oculta hash de contraseña');

$resVincularRep = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/secretaria/estudiante-representante',
    'headers' => ['Authorization' => "Bearer {$tokenSecre}"],
    'body' => ['id_estudiante' => 5, 'id_representante' => 55, 'parentesco' => 'Madre', 'es_principal' => true],
]);
assertSame(201, $resVincularRep['status'], 'Secretaría puede vincular estudiante y representante');

$resActualizarInsc = $router->dispatch([
    'method' => 'PUT',
    'path' => '/api/secretaria/inscripciones/10',
    'headers' => ['Authorization' => "Bearer {$tokenSecre}"],
    'body' => ['estado' => 'aprobada'],
]);
assertSame(200, $resActualizarInsc['status'], 'Secretaría puede actualizar una inscripción');

// 10. Docente: validaciones de notas, nota_anterior desde BD y listado de alumnos
$tokenDocente = Session::iniciar(['id_usuario' => 30, 'id_rol' => 4, 'Nombre_rol' => 'Docente']);
$resDocAlumnos = $router->dispatch([
    'method' => 'GET',
    'path' => '/api/docente/alumnos',
    'headers' => ['Authorization' => "Bearer {$tokenDocente}"],
    'body' => [],
]);
assertSame(200, $resDocAlumnos['status'], 'GET /api/docente/alumnos devuelve 200');
assertSame('Pedro', $resDocAlumnos['body']['alumnos'][0]['nombres'] ?? null, 'Docente puede consultar sus alumnos');

$resNotaFueraRango = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/docente/calificaciones',
    'headers' => ['Authorization' => "Bearer {$tokenDocente}"],
    'body' => ['id_estudiante' => 5, 'id_asignatura' => 1, 'calificacion' => 25, 'actividad' => 'Taller'],
]);
assertSame(400, $resNotaFueraRango['status'], 'Docente rechaza calificación fuera de rango 0-20');

$resNotaValida = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/docente/calificaciones',
    'headers' => ['Authorization' => "Bearer {$tokenDocente}"],
    'body' => ['id_estudiante' => 5, 'id_asignatura' => 1, 'calificacion' => 18.5, 'actividad' => 'Taller'],
]);
assertSame(201, $resNotaValida['status'], 'Docente registra calificación válida');

$resSolNotaReal = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/docente/solicitudes',
    'headers' => ['Authorization' => "Bearer {$tokenDocente}"],
    'body' => ['id_calificacion' => 88, 'nota_anterior' => 1, 'nota_nueva' => 17, 'motivo' => 'Error de suma'],
]);
assertSame(201, $resSolNotaReal['status'], 'Docente puede solicitar cambio de su propia nota');
assertSame(14, $resSolNotaReal['body']['solicitud']['nota_anterior'] ?? null, 'Solicitud usa nota_anterior real de BD');

$resSolNotaAjena = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/docente/solicitudes',
    'headers' => ['Authorization' => "Bearer {$tokenDocente}"],
    'body' => ['id_calificacion' => 89, 'nota_nueva' => 17, 'motivo' => 'No es mía'],
]);
assertSame(403, $resSolNotaAjena['status'], 'Docente no puede solicitar cambio sobre nota ajena');

// 11. Representante: resumen
$tokenRep = Session::iniciar(['id_usuario' => 50, 'id_rol' => 5, 'Nombre_rol' => 'Representante']);
$resRep = $router->dispatch([
    'method' => 'GET',
    'path' => '/api/representante/resumen',
    'headers' => ['Authorization' => "Bearer {$tokenRep}"],
    'body' => [],
]);
assertSame(200, $resRep['status'], 'GET /api/representante/resumen devuelve 200');
assertSame(201, $resRep['body']['estudiantes'][0]['id_estudiante'] ?? null, 'Resumen representante incluye estudiante vinculado');

$resRepHorarios = $router->dispatch([
    'method' => 'GET',
    'path' => '/api/representante/horarios',
    'headers' => ['Authorization' => "Bearer {$tokenRep}"],
    'body' => [],
]);
assertSame(200, $resRepHorarios['status'], 'GET /api/representante/horarios devuelve 200');

$resRepRecaudos = $router->dispatch([
    'method' => 'GET',
    'path' => '/api/representante/recaudos',
    'headers' => ['Authorization' => "Bearer {$tokenRep}"],
    'body' => [],
]);
assertSame(200, $resRepRecaudos['status'], 'GET /api/representante/recaudos devuelve 200');

$resMarcarLeidoOk = $router->dispatch([
    'method' => 'PUT',
    'path' => '/api/representante/reportes/15/leido',
    'headers' => ['Authorization' => "Bearer {$tokenRep}"],
    'body' => [],
]);
assertSame(200, $resMarcarLeidoOk['status'], 'Representante puede marcar reporte de su representado como leído');

$resMarcarLeidoAjeno = $router->dispatch([
    'method' => 'PUT',
    'path' => '/api/representante/reportes/16/leido',
    'headers' => ['Authorization' => "Bearer {$tokenRep}"],
    'body' => [],
]);
assertSame(403, $resMarcarLeidoAjeno['status'], 'Representante no puede marcar reporte de otro estudiante');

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
