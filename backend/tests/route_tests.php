<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__) . '/src/Routes/api.php';

use App\Config\SupabaseClient;
use App\Core\Http;
use App\Core\Router;

$checks = 0;
$failures = 0;
$loggedOutTokens = [];

function verifyRoutes(bool $condition, string $message): void
{
    global $checks, $failures;
    $checks++;
    if (!$condition) {
        $failures++;
        fwrite(STDERR, "[FAIL] {$message}\n");
    }
}

$transport = function (string $method, string $url, ?string $body, array $headers) use (&$loggedOutTokens): array {
    $token = '';
    foreach ($headers as $header) {
        if (str_starts_with($header, 'Authorization: Bearer ')) {
            $token = substr($header, strlen('Authorization: Bearer '));
            break;
        }
    }

    if (str_contains($url, '/auth/v1/logout?scope=local')) {
        $loggedOutTokens[$token] = true;
        return ['data' => [], 'error' => null, 'status' => 204];
    }

    if ($url === 'https://project.supabase.co/auth/v1/user' && $method === 'GET') {
        if ($token === '' || isset($loggedOutTokens[$token])) {
            return ['data' => null, 'error' => 'Invalid JWT', 'status' => 401];
        }
        $authId = $token === 'token-secretaria'
            ? 'c0a80123-4567-489a-8bcd-123456789abc'
            : 'd0a80123-4567-489a-8bcd-123456789abd';
        return ['data' => ['id' => $authId, 'email' => $token . '@escuela.test'], 'error' => null, 'status' => 200];
    }

    if (str_contains($url, '/rest/v1/usuarios') && $method === 'GET' && str_contains($url, 'auth_user_id=eq.')) {
        $isSecretaria = str_contains($url, 'auth_user_id=eq.c0a80123-4567-489a-8bcd-123456789abc');
        return ['data' => [[
            'id_usuario' => $isSecretaria ? 2 : 5,
            'id_rol' => $isSecretaria ? 2 : 5,
            'nombre_usuario' => $isSecretaria ? 'secretaria' : 'superadmin',
            'correo' => $isSecretaria ? 'secretaria@escuela.test' : 'superadmin@escuela.test',
            'nombres' => $isSecretaria ? 'Ana' : 'Admin',
            'apellidos' => $isSecretaria ? 'Secretaría' : 'Sistema',
            'foto_url' => null,
            'estado' => 1,
            'auth_user_id' => $isSecretaria
                ? 'c0a80123-4567-489a-8bcd-123456789abc'
                : 'd0a80123-4567-489a-8bcd-123456789abd',
        ]], 'error' => null, 'status' => 200];
    }

    if (str_contains($url, '/rest/v1/roles') && $method === 'GET') {
        if (str_contains($url, 'id_rol=eq.2')) {
            return ['data' => [['id_rol' => 2, 'nombre_rol' => 'SECRETARIA']], 'error' => null, 'status' => 200];
        }
        if (str_contains($url, 'id_rol=eq.5')) {
            return ['data' => [['id_rol' => 5, 'nombre_rol' => 'SUPERADMINISTRADOR']], 'error' => null, 'status' => 200];
        }
        return ['data' => [
            ['id_rol' => 1, 'nombre_rol' => 'DIRECTOR'],
            ['id_rol' => 2, 'nombre_rol' => 'SECRETARIA'],
            ['id_rol' => 3, 'nombre_rol' => 'DOCENTE'],
            ['id_rol' => 4, 'nombre_rol' => 'REPRESENTANTE'],
            ['id_rol' => 5, 'nombre_rol' => 'SUPERADMINISTRADOR'],
        ], 'error' => null, 'status' => 200];
    }

    if (str_contains($url, '/rest/v1/usuarios') && $method === 'GET') {
        return ['data' => [], 'error' => null, 'status' => 200];
    }

    return ['data' => [], 'error' => null, 'status' => 200];
};

$client = new SupabaseClient('https://project.supabase.co', 'sb_publishable_test_key', $transport, 'sb_secret_test_key');
$router = new Router();
registrarRutasApi($router, $client);
Http::enableTestMode();

$health = $router->dispatch(['method' => 'GET', 'path' => '/api/salud', 'headers' => [], 'body' => []]);
verifyRoutes(($health['status'] ?? 0) === 200 && ($health['body']['ok'] ?? false) === true, 'La ruta pública de salud responde correctamente.');

$registration = $router->dispatch(['method' => 'POST', 'path' => '/api/auth/registro', 'headers' => [], 'body' => []]);
verifyRoutes(($registration['status'] ?? 0) === 403, 'La ruta de registro público permanece bloqueada.');

$forbidden = $router->dispatch([
    'method' => 'GET',
    'path' => '/api/superadmin/usuarios',
    'headers' => ['Authorization' => 'Bearer token-secretaria'],
    'body' => [],
]);
verifyRoutes(($forbidden['status'] ?? 0) === 403, 'Secretaría no puede acceder a rutas exclusivas de Superadmin.');

$allowed = $router->dispatch([
    'method' => 'GET',
    'path' => '/api/superadmin/usuarios',
    'headers' => ['Authorization' => 'Bearer token-superadmin'],
    'body' => [],
]);
verifyRoutes(($allowed['status'] ?? 0) === 200, 'Superadmin puede acceder a su módulo con token y rol válidos.');

$logout = $router->dispatch([
    'method' => 'POST',
    'path' => '/api/auth/logout',
    'headers' => ['Authorization' => 'Bearer token-superadmin'],
    'body' => [],
]);
verifyRoutes(($logout['status'] ?? 0) === 200, 'El endpoint de logout cierra la sesión en Supabase Auth.');

$afterLogout = $router->dispatch([
    'method' => 'GET',
    'path' => '/api/superadmin/usuarios',
    'headers' => ['Authorization' => 'Bearer token-superadmin'],
    'body' => [],
]);
verifyRoutes(($afterLogout['status'] ?? 0) === 401, 'El token rechazado por Supabase ya no permite acceder a rutas protegidas.');

$notFound = $router->dispatch(['method' => 'GET', 'path' => '/api/no-existe', 'headers' => [], 'body' => []]);
verifyRoutes(($notFound['status'] ?? 0) === 404, 'Las rutas inexistentes devuelven 404.');

Http::disableTestMode();
if ($failures > 0) {
    fwrite(STDERR, "\nResultado: {$failures} fallos de {$checks} comprobaciones.\n");
    exit(1);
}
echo "OK: {$checks} comprobaciones de rutas completadas.\n";
