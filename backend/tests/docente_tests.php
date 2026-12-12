<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\SupabaseClient;
use App\Controllers\DocenteController;
use App\Core\Http;

$checks = 0;
$failures = 0;
$requests = [];
$guardianExists = false;

function verifyDocente(bool $condition, string $message): void
{
    global $checks, $failures;
    $checks++;
    if (!$condition) {
        $failures++;
        fwrite(STDERR, "[FAIL] {$message}\n");
    }
}

$transport = function (string $method, string $url, ?string $body, array $headers) use (&$requests, &$guardianExists): array {
    $requests[] = compact('method', 'url', 'body', 'headers');
    if (str_contains($url, '/rest/v1/estudiante_representante')) {
        return ['data' => $guardianExists ? [['id_estudiante_representante' => 3]] : [], 'error' => null, 'status' => 200];
    }
    if (str_contains($url, '/rest/v1/reportes') && $method === 'POST') {
        return ['data' => [['id_reporte' => 5]], 'error' => null, 'status' => 201];
    }
    return ['data' => [], 'error' => null, 'status' => 200];
};

$client = new SupabaseClient('https://project.supabase.co', 'sb_publishable_test_key', $transport, 'sb_secret_test_key');
$controller = new DocenteController($client);
Http::enableTestMode();

$missingStudent = $controller->crearReporteDocente(['body' => [
    'id_representante' => 22,
    'titulo' => 'Seguimiento',
    'comentario' => 'Observación académica',
]]);
verifyDocente(($missingStudent['status'] ?? 0) === 400, 'Exige identificar al estudiante en un reporte docente.');

$guardianExists = false;
$before = count($requests);
$invalidGuardian = $controller->crearReporteDocente(['body' => [
    'id_estudiante' => 11,
    'id_representante' => 22,
    'titulo' => 'Seguimiento',
    'comentario' => 'Observación académica',
]]);
verifyDocente(($invalidGuardian['status'] ?? 0) === 400, 'Rechaza un representante que no está vinculado al estudiante.');
verifyDocente(!array_filter(array_slice($requests, $before), static fn (array $request): bool => ($request['method'] ?? '') === 'POST' && str_contains($request['url'], '/rest/v1/reportes')), 'No inserta el reporte cuando el vínculo no existe.');

$guardianExists = true;
$validGuardian = $controller->crearReporteDocente(['body' => [
    'id_estudiante' => 11,
    'id_representante' => 22,
    'titulo' => 'Seguimiento',
    'comentario' => 'Observación académica',
]]);
verifyDocente(($validGuardian['status'] ?? 0) === 201, 'Permite reportar a un representante vinculado con el estudiante.');

Http::disableTestMode();
if ($failures > 0) {
    fwrite(STDERR, "\nResultado: {$failures} fallos de {$checks} comprobaciones.\n");
    exit(1);
}
echo "OK: {$checks} comprobaciones de docente completadas.\n";
