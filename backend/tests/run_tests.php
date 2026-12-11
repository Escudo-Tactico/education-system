<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__) . '/src/Routes/api.php';

use App\Config\SupabaseClient;
use App\Core\Http;
use App\Core\Jwt;
use App\Core\Router;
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
putenv('JWT_SECRET=test_secret_siges_2026_muy_seguro');
$_ENV['JWT_SECRET'] = 'test_secret_siges_2026_muy_seguro';
putenv('ALLOW_PUBLIC_REGISTRATION=false');
$_ENV['ALLOW_PUBLIC_REGISTRATION'] = 'false';

Http::enableTestMode();

// 1. Pruebas JWT estrictas
$secret = 'test_secret_siges_2026_muy_seguro';
$token = Jwt::encode(['id_usuario' => 7, 'Nombre_rol' => 'Secretaría'], $secret, 3600);
$decoded = Jwt::decode($token, $secret);
assertSame(7, $decoded['id_usuario'] ?? null, 'JWT decode devuelve id_usuario');
assertSame('Secretaría', $decoded['Nombre_rol'] ?? null, 'JWT decode devuelve Nombre_rol');

$jwtEmptySecretFailed = false;
try {
    Jwt::encode(['id_usuario' => 1], '');
} catch (Throwable) {
    $jwtEmptySecretFailed = true;
}
assertTrue($jwtEmptySecretFailed, 'JWT rechaza secreto vacío');

$jwtTamperedFailed = false;
try {
    Jwt::decode($token . 'tamper', $secret);
} catch (Throwable) {
    $jwtTamperedFailed = true;
}
assertTrue($jwtTamperedFailed, 'JWT rechaza firma alterada');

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
        return ['data' => [['Id_Rol' => 3, 'Nombre_rol' => 'Secretaría']], 'error' => null, 'status' => 200];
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
assertTrue(!empty($resLoginOk['body']['token']), 'Login válido emite token JWT');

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

$tokenSuperadmin = Jwt::encode(['id_usuario' => 1, 'id_rol' => 1, 'Nombre_rol' => 'Superadmin'], $secret);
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

// 8. Director: bitácora y aprobación de solicitud de nota
$tokenDirector = Jwt::encode(['id_usuario' => 2, 'id_rol' => 2, 'Nombre_rol' => 'Dirección'], $secret);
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

// 9. Secretaría: checklist de recaudos y ruta de estudiantes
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

// 10. Representante: resumen
$tokenRep = Jwt::encode(['id_usuario' => 50, 'id_rol' => 5, 'Nombre_rol' => 'Representante'], $secret);
$resRep = $router->dispatch([
    'method' => 'GET',
    'path' => '/api/representante/resumen',
    'headers' => ['Authorization' => "Bearer {$tokenRep}"],
    'body' => [],
]);
assertSame(200, $resRep['status'], 'GET /api/representante/resumen devuelve 200');
assertSame(201, $resRep['body']['estudiantes'][0]['id_estudiante'] ?? null, 'Resumen representante incluye estudiante vinculado');

// 11. Ruta inexistente -> 404
$res404 = $router->dispatch(['method' => 'GET', 'path' => '/api/no-existe', 'headers' => [], 'body' => []]);
assertSame(404, $res404['status'], 'Ruta desconocida devuelve 404');

if ($failures > 0) {
    fwrite(STDERR, "\nPruebas completadas con {$failures} fallos de {$assertions} aserciones.\n");
    exit(1);
}

echo "OK: {$assertions} aserciones pasaron sin errores.\n";
