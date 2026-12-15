<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\SupabaseClient;
use App\Controllers\SuperadminController;
use App\Core\Http;
use App\Security\PasswordHasher;

$checks = 0;
$failures = 0;
$requests = [];
$authId = 'c0a80123-4567-489a-8bcd-123456789abc';

function verify(bool $condition, string $message): void
{
    global $checks, $failures;
    $checks++;
    if (!$condition) {
        $failures++;
        fwrite(STDERR, "[FAIL] {$message}\n");
    }
}

$transport = function (string $method, string $url, ?string $body, array $headers) use (&$requests, $authId): array {
    $requests[] = compact('method', 'url', 'body', 'headers');
    if (str_contains($url, '/rest/v1/roles') && str_contains($url, 'id_rol=eq.4')) {
        return ['data' => [['id_rol' => 4, 'nombre_rol' => 'REPRESENTANTE']], 'error' => null, 'status' => 200];
    }
    if (str_contains($url, '/rest/v1/roles') && str_contains($url, 'id_rol=eq.5')) {
        return ['data' => [['id_rol' => 5, 'nombre_rol' => 'SUPERADMINISTRADOR']], 'error' => null, 'status' => 200];
    }
    if (str_contains($url, '/rest/v1/usuarios') && $method === 'GET') {
        return ['data' => [], 'error' => null, 'status' => 200];
    }
    if (str_contains($url, '/auth/v1/admin/users') && $method === 'POST') {
        return ['data' => ['id' => $authId, 'email' => 'representante@escuela.test'], 'error' => null, 'status' => 200];
    }
    if (str_contains($url, '/rest/v1/usuarios') && $method === 'POST') {
        $row = json_decode((string) $body, true)[0] ?? [];
        return ['data' => [array_merge(['id_usuario' => 77], $row)], 'error' => null, 'status' => 201];
    }
    if (str_contains($url, '/auth/v1/admin/users/') && $method === 'DELETE') {
        return ['data' => [], 'error' => null, 'status' => 200];
    }
    return ['data' => [], 'error' => null, 'status' => 200];
};

$client = new SupabaseClient(
    'https://project.supabase.co',
    'sb_publishable_test_key',
    $transport,
    'sb_secret_test_key'
);
verify($client->hasAdminKey(), 'El cliente reconoce una clave administrativa separada.');
$controller = new SuperadminController($client);
Http::enableTestMode();

$created = $controller->crearUsuario(['body' => [
    'nombres' => 'Ana María',
    'apellidos' => 'Pérez Díaz',
    'nombre_usuario' => 'ana.perez',
    'correo' => ' REPRESENTANTE@ESCUELA.TEST ',
    'password' => 'ClaveSegura2026!',
    'id_rol' => 4,
]]);
verify(($created['status'] ?? 0) === 201, 'Crea identidad y perfil institucional de representante.');
verify(($created['body']['usuario']['id_usuario'] ?? 0) === 77, 'Devuelve el perfil creado.');
verify(($created['body']['usuario']['nombre_rol'] ?? '') === 'REPRESENTANTE', 'Devuelve el rol real asignado.');
$authRequest = null;
$profileRequest = null;
foreach ($requests as $request) {
    if (str_contains($request['url'], '/auth/v1/admin/users') && $request['method'] === 'POST') $authRequest = $request;
    if (str_contains($request['url'], '/rest/v1/usuarios') && $request['method'] === 'POST') $profileRequest = $request;
}
verify($authRequest !== null, 'Se invoca Auth Admin API para crear la identidad.');
$authPayload = json_decode((string) ($authRequest['body'] ?? ''), true) ?? [];
verify(($authPayload['password'] ?? '') === PasswordHasher::toAuthPassword('ClaveSegura2026!'), 'El alta administrativa envía MD5 doble a Supabase Auth.');
verify(in_array('apikey: sb_secret_test_key', $authRequest['headers'] ?? [], true), 'La clave secreta se envía en el encabezado apikey de Auth Admin.');
verify(!array_filter($authRequest['headers'] ?? [], static fn (string $header): bool => str_starts_with($header, 'Authorization:')), 'La clave secreta no se trata como un JWT Bearer.');
$profile = json_decode((string) ($profileRequest['body'] ?? ''), true)[0] ?? [];
verify(($profile['auth_user_id'] ?? '') === $authId, 'El perfil queda enlazado con auth_user_id.');
verify(isset($profile['nombres'], $profile['apellidos']) && !isset($profile['contrasena'], $profile['password']), 'El perfil usa nombres y apellidos y no almacena contraseñas.');

$denied = $controller->crearUsuario(['body' => [
    'nombres' => 'Admin', 'apellidos' => 'Sistema', 'nombre_usuario' => 'nuevo.admin',
    'correo' => 'nuevo.admin@escuela.test', 'password' => 'ClaveSegura2026!', 'id_rol' => 5,
]]);
verify(($denied['status'] ?? 0) === 403, 'Bloquea la creación de Superadministradores desde el alta ordinaria.');

$clientSinClaveAdmin = new SupabaseClient('https://project.supabase.co', 'sb_publishable_test_key', $transport);
$controllerSinClaveAdmin = new SuperadminController($clientSinClaveAdmin);
$sinClave = $controllerSinClaveAdmin->listarPeriodos([]);
verify(($sinClave['status'] ?? 0) === 503, 'Bloquea las consultas privilegiadas si falta la clave administrativa.');

Http::disableTestMode();
if ($failures > 0) {
    fwrite(STDERR, "\nResultado: {$failures} fallos de {$checks} comprobaciones.\n");
    exit(1);
}
echo "OK: {$checks} comprobaciones de Superadministrador completadas.\n";
