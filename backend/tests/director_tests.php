<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\SupabaseClient;
use App\Controllers\DirectorController;
use App\Core\Http;

$checks = 0;
$failures = 0;
$requests = [];
$scenario = 'success';

function verifyDirector(bool $condition, string $message): void
{
    global $checks, $failures;
    $checks++;
    if (!$condition) {
        $failures++;
        fwrite(STDERR, "[FAIL] {$message}\n");
    }
}

$transport = function (string $method, string $url, ?string $body, array $headers) use (&$requests, &$scenario): array {
    $requests[] = compact('method', 'url', 'body', 'headers');

    if (str_contains($url, '/rest/v1/usuarios') && $method === 'GET') {
        return ['data' => [['id_usuario' => 31, 'id_rol' => 3]], 'error' => null, 'status' => 200];
    }
    if (str_contains($url, '/rest/v1/roles') && $method === 'GET') {
        $nombre = $scenario === 'wrong_role' ? 'SECRETARIA' : 'DOCENTE';
        return ['data' => [['nombre_rol' => $nombre]], 'error' => null, 'status' => 200];
    }
    if (str_contains($url, '/rest/v1/docentes') && $method === 'GET') {
        return ['data' => $scenario === 'duplicate' ? [['id_docente' => 9]] : [], 'error' => null, 'status' => 200];
    }
    if (str_contains($url, '/rest/v1/docentes') && $method === 'POST') {
        $row = json_decode((string) $body, true)[0] ?? [];
        return ['data' => [array_merge(['id_docente' => 12], $row)], 'error' => null, 'status' => 201];
    }
    return ['data' => [], 'error' => null, 'status' => 200];
};

$client = new SupabaseClient('https://project.supabase.co', 'sb_publishable_test_key', $transport, 'sb_secret_test_key');
$controller = new DirectorController($client);
Http::enableTestMode();

$validBody = [
    'id_usuario' => 31,
    'cedula' => 'V-12345678',
    'nombres' => 'Carmen',
    'apellidos' => 'Mendoza',
    'telefono' => '04140000000',
    'correo' => 'carmen@example.test',
];

$created = $controller->crearDocente(['body' => $validBody]);
verifyDirector(($created['status'] ?? 0) === 201, 'Dirección puede crear el perfil de un usuario con rol DOCENTE.');
verifyDirector(($created['body']['docente']['id_usuario'] ?? null) === 31, 'El perfil docente queda vinculado al usuario institucional.');
$insertRequests = array_filter($requests, static fn (array $r): bool => ($r['method'] ?? '') === 'POST' && str_contains($r['url'], '/rest/v1/docentes'));
verifyDirector(count($insertRequests) === 1, 'El alta válida realiza una única inserción de perfil docente.');

$scenario = 'wrong_role';
$before = count($requests);
$wrongRole = $controller->crearDocente(['body' => $validBody]);
verifyDirector(($wrongRole['status'] ?? 0) === 400, 'Rechaza asociar un perfil docente a un usuario de Secretaría.');
verifyDirector(!array_filter(array_slice($requests, $before), static fn (array $r): bool => ($r['method'] ?? '') === 'POST' && str_contains($r['url'], '/rest/v1/docentes')), 'No inserta el perfil cuando el rol del usuario no es DOCENTE.');

$scenario = 'duplicate';
$duplicate = $controller->crearDocente(['body' => $validBody]);
verifyDirector(($duplicate['status'] ?? 0) === 409, 'Evita duplicar el perfil docente de un mismo usuario.');

Http::disableTestMode();
if ($failures > 0) {
    fwrite(STDERR, "\nResultado: {$failures} fallos de {$checks} comprobaciones.\n");
    exit(1);
}
echo "OK: {$checks} comprobaciones de Dirección completadas.\n";
