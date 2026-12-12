<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\SupabaseClient;
use App\Controllers\AuthController;
use App\Core\Http;
use App\Middlewares\AuthMiddleware;
use App\Security\PasswordHasher;

$assertions = 0;
$failures = 0;
$requests = [];

function check(bool $condition, string $message): void
{
    global $assertions, $failures;
    $assertions++;
    if (!$condition) {
        $failures++;
        fwrite(STDERR, "[FAIL] {$message}\n");
    }
}

$userId = 'c0a80123-4567-489a-8bcd-123456789abc';
$transport = function (string $method, string $url, ?string $body, array $headers) use (&$requests, $userId): array {
    $requests[] = compact('method', 'url', 'body', 'headers');
    if (str_contains($url, '/auth/v1/token?grant_type=password')) {
        return ['data' => ['access_token' => 'signed-user-access-token', 'expires_in' => 3600, 'token_type' => 'bearer', 'user' => ['id' => $userId]], 'error' => null, 'status' => 200];
    }
    if (str_contains($url, '/auth/v1/user')) {
        return ['data' => ['id' => $userId, 'email' => 'usuario@escuela.test'], 'error' => null, 'status' => 200];
    }
    if (str_contains($url, '/rest/v1/usuarios')) {
        return ['data' => [[
            'id_usuario' => 8, 'id_rol' => 5, 'nombre_usuario' => 'admin', 'correo' => 'usuario@escuela.test',
            'nombres' => 'Usuario', 'apellidos' => 'Prueba', 'foto_url' => null, 'estado' => 1, 'auth_user_id' => $userId,
        ]], 'error' => null, 'status' => 200];
    }
    if (str_contains($url, '/rest/v1/roles')) {
        return ['data' => [['id_rol' => 5, 'nombre_rol' => 'SUPERADMINISTRADOR']], 'error' => null, 'status' => 200];
    }
    return ['data' => [], 'error' => null, 'status' => 200];
};

$client = new SupabaseClient('https://project.supabase.co', 'sb_publishable_test_key', $transport);
check($client->isConfigured(), 'Cliente configurado con URL y publishable key.');
$login = $client->authSignInWithPassword('usuario@escuela.test', 'ClaveDePrueba');
check($login['error'] === null, 'Login delegado a Supabase Auth.');
check(($requests[0]['url'] ?? '') === 'https://project.supabase.co/auth/v1/token?grant_type=password', 'Login usa el endpoint oficial de Auth.');
check(in_array('apikey: sb_publishable_test_key', $requests[0]['headers'] ?? [], true), 'La petición usa publishable key como apikey.');

$client->setAccessToken('signed-user-access-token');
$profile = $client->select('usuarios', 'id_usuario,auth_user_id', ['auth_user_id' => 'eq.' . $userId], ['maybeSingle' => true]);
$lastRequest = $requests[array_key_last($requests)];
check($profile['error'] === null && ($profile['data']['id_usuario'] ?? null) === 8, 'La consulta de perfil institucional se procesa.');
check(in_array('Authorization: Bearer signed-user-access-token', $lastRequest['headers'], true), 'PostgREST recibe el JWT del usuario para aplicar RLS.');

Http::enableTestMode();
$authController = new AuthController($client);
$loginResponse = $authController->login(['body' => ['correo' => 'usuario@escuela.test', 'password' => 'ClaveDePrueba']]);
check(($loginResponse['status'] ?? 0) === 200, 'El controlador permite iniciar sesión con un perfil institucional activo.');
check(($loginResponse['body']['usuario']['Nombre_rol'] ?? '') === 'SUPERADMINISTRADOR', 'El login devuelve el rol consultado en la base de datos.');
check(($loginResponse['body']['token'] ?? '') === 'signed-user-access-token', 'El login devuelve el JWT emitido por Supabase Auth.');
$loginAuthRequest = null;
foreach ($requests as $request) {
    if (str_contains($request['url'], '/auth/v1/token?grant_type=password')) {
        $loginAuthRequest = json_decode((string) $request['body'], true);
    }
}
check(($loginAuthRequest['password'] ?? '') === PasswordHasher::toAuthPassword('ClaveDePrueba'), 'El login envía MD5 doble a Supabase Auth.');
check(PasswordHasher::toAuthPassword('ClaveDePrueba') === md5(md5('ClaveDePrueba')), 'El helper calcula MD5 dos veces.');
$resetResponse = $authController->restablecerPassword([
    'headers' => ['Authorization' => 'Bearer recovery-access-token'],
    'body' => ['password' => 'NuevaClaveSegura2026!'],
]);
check(($resetResponse['status'] ?? 0) === 200, 'El endpoint completa la recuperación de contraseña con un token válido.');
$resetRequest = null;
foreach ($requests as $request) {
    if (($request['method'] ?? '') === 'PUT' && str_contains($request['url'], '/auth/v1/user')) {
        $resetRequest = json_decode((string) $request['body'], true);
    }
}
check(($resetRequest['password'] ?? '') === PasswordHasher::toAuthPassword('NuevaClaveSegura2026!'), 'El restablecimiento también envía MD5 doble a Supabase Auth.');

$middleware = AuthMiddleware::verificarToken($client);
$next = static fn (array $request): array => ['status' => 200, 'body' => ['usuario' => $request['usuario'] ?? null]];
$response = $middleware(['headers' => ['Authorization' => 'Bearer signed-user-access-token']], $next);
check(($response['status'] ?? 0) === 200, 'Middleware acepta token validado por Supabase Auth.');
check(($response['body']['usuario']['rol'] ?? '') === 'superadmin', 'Middleware resuelve el rol real SUPERADMINISTRADOR.');
check(AuthMiddleware::normalizarRol('SUPERADMINISTRADOR') === 'superadmin', 'Normaliza el nombre SUPERADMINISTRADOR.');
check(AuthMiddleware::normalizarRol('Dirección') === 'direccion', 'Normaliza el rol Dirección.');
$denied = $middleware(['headers' => []], $next);
check(($denied['status'] ?? 0) === 401, 'Rechaza solicitudes sin Bearer token.');

Http::disableTestMode();
if ($failures > 0) {
    fwrite(STDERR, "\nResultado: {$failures} fallos de {$assertions} comprobaciones.\n");
    exit(1);
}
echo "OK: {$assertions} comprobaciones completadas.\n";
