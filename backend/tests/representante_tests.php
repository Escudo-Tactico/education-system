<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\\Config\\SupabaseClient;
use App\\Controllers\\RepresentanteController;
use App\\Core\\Http;

$checks = 0;
$failures = 0;
$requests = [];

function verifyRepresentante(bool $condition, string $message): void
{
    global $checks, $failures;
    $checks++;
    if (!$condition) {
        $failures++;
        fwrite(STDERR, "[FAIL] {$message}\\n");
    }
}

$transport = function (string $method, string $url, ?string $body, array $headers) use (&$requests): array {
    $requests[] = compact('method', 'url', 'body', 'headers');
    if (str_contains($url, '/rest/v1/representantes')) {
        return ['data' => [[
            'id_representante' => 9,
            'cedula' => 'V-12345678',
            'nombres' => 'Ana',
            'apellidos' => 'Pérez',
            'telefono' => null,
            'correo' => 'ana@example.test',
        ]], 'error' => null, 'status' => 200];
    }
    if (str_contains($url, '/rest/v1/estudiante_representante')) {
        return ['data' => [], 'error' => null, 'status' => 200];
    }
    return ['data' => [], 'error' => null, 'status' => 200];
};

$client = new SupabaseClient('https://project.supabase.co', 'sb_publishable_test_key', $transport);
$controller = new RepresentanteController($client);
Http::enableTestMode();

$response = $controller->obtenerResumenRepresentante([
    'usuario' => ['id_usuario' => 25],
]);

verifyRepresentante(($response['status'] ?? 0) === 200, 'El resumen del representante responde correctamente.');
verifyRepresentante(($response['body']['representante']['nombres'] ?? '') === 'Ana', 'El perfil usa la columna nombres en minúsculas.');
verifyRepresentante(($response['body']['representante']['apellidos'] ?? '') === 'Pérez', 'El perfil usa la columna apellidos en minúsculas.');
$profileRequest = $requests[0] ?? [];
verifyRepresentante(str_contains((string) ($profileRequest['url'] ?? ''), 'select=id_representante%2Ccedula%2Cnombres%2Capellidos%2Ctelefono%2Ccorreo'), 'La consulta solicita nombres de columnas válidos en Supabase.');

Http::disableTestMode();
if ($failures > 0) {
    fwrite(STDERR, "\\nResultado: {$failures} fallos de {$checks} comprobaciones.\\n");
    exit(1);
}
echo "OK: {$checks} comprobaciones de representante completadas.\\n";
