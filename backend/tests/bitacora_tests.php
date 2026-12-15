<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\SupabaseClient;
use App\Middlewares\BitacoraMiddleware;

$checks = 0;
$failures = 0;
$requests = [];

function verifyBitacora(bool $condition, string $message): void
{
    global $checks, $failures;
    $checks++;
    if (!$condition) {
        $failures++;
        fwrite(STDERR, "[FAIL] {$message}\n");
    }
}

$transport = function (string $method, string $url, ?string $body, array $headers) use (&$requests): array {
    $requests[] = compact('method', 'url', 'body', 'headers');
    return ['data' => [['id_bitacora' => 1]], 'error' => null, 'status' => 201];
};

$client = new SupabaseClient(
    'https://project.supabase.co',
    'sb_publishable_test_key',
    $transport,
    'sb_secret_test_key'
);

BitacoraMiddleware::registrarBitacora($client, 7, 'PRUEBA', 'Registro de auditoría', 'Prueba automatizada');

verifyBitacora(count($requests) === 1, 'Registrar bitácora genera una única petición.');
$request = $requests[0] ?? [];
verifyBitacora(($request['method'] ?? '') === 'POST', 'La bitácora se registra mediante POST.');
verifyBitacora(str_contains((string) ($request['url'] ?? ''), '/rest/v1/bitacora'), 'La petición apunta a la tabla bitacora.');
verifyBitacora(in_array('apikey: sb_secret_test_key', $request['headers'] ?? [], true), 'La escritura utiliza la clave privilegiada del servidor.');
verifyBitacora(!array_filter($request['headers'] ?? [], static fn (string $header): bool => str_starts_with($header, 'Authorization:')), 'La clave secreta nueva no se envía como JWT Bearer.');
$payload = json_decode((string) ($request['body'] ?? ''), true);
verifyBitacora(($payload[0]['id_usuario'] ?? null) === 7, 'El registro conserva el usuario que realizó la acción.');
verifyBitacora(($payload[0]['accion'] ?? '') === 'PRUEBA', 'El registro conserva la acción auditada.');

if ($failures > 0) {
    fwrite(STDERR, "\nResultado: {$failures} fallos de {$checks} comprobaciones.\n");
    exit(1);
}

echo "OK: {$checks} comprobaciones de bitácora completadas.\n";
