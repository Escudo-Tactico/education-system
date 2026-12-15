<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\SupabaseClient;
use App\Controllers\SecretariaController;
use App\Core\Http;

$checks = 0;
$failures = 0;
$requests = [];

function verifySecretaria(bool $condition, string $message): void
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
    if (str_contains($url, '/rest/v1/estudiantes') && $method === 'POST') {
        $row = json_decode((string) $body, true)[0] ?? [];
        return ['data' => [array_merge(['id_estudiante' => 101], $row)], 'error' => null, 'status' => 201];
    }
    if (str_contains($url, '/rest/v1/inscripciones') && $method === 'POST') {
        $row = json_decode((string) $body, true)[0] ?? [];
        return ['data' => [array_merge(['id_inscripcion' => 201], $row)], 'error' => null, 'status' => 201];
    }
    if (str_contains($url, '/rest/v1/inscripcion_documentos') && $method === 'POST') {
        return ['data' => json_decode((string) $body, true), 'error' => null, 'status' => 201];
    }
    return ['data' => [], 'error' => null, 'status' => 200];
};

$client = new SupabaseClient('https://project.supabase.co', 'sb_publishable_test_key', $transport, 'sb_secret_test_key');
$controller = new SecretariaController($client);
Http::enableTestMode();

$student = $controller->registrarEstudiante(['body' => [
    'cedula_escolar' => 'CE-101',
    'nombres' => 'Luis',
    'apellidos' => 'Pérez',
    'fecha_nacimiento' => '2018-05-10',
    'foto_url' => 'https://storage.example.test/estudiantes/luis.jpg',
    'estado' => 'activo',
]]);
verifySecretaria(($student['status'] ?? 0) === 201, 'Secretaría registra un estudiante con fotografía HTTPS válida.');
verifySecretaria(($student['body']['estudiante']['foto_url'] ?? '') === 'https://storage.example.test/estudiantes/luis.jpg', 'El perfil conserva foto_url.');
$studentInsert = array_values(array_filter($requests, static fn (array $r): bool => ($r['method'] ?? '') === 'POST' && str_contains($r['url'], '/rest/v1/estudiantes')))[0] ?? [];
verifySecretaria(in_array('apikey: sb_secret_test_key', $studentInsert['headers'] ?? [], true), 'El alta de estudiantes usa la clave administrativa solo desde el backend.');

$before = count($requests);
$badPhoto = $controller->registrarEstudiante(['body' => [
    'cedula_escolar' => 'CE-102',
    'nombres' => 'Ana',
    'apellidos' => 'Díaz',
    'fecha_nacimiento' => '2018-05-10',
    'foto_url' => 'http://no-seguro.example.test/foto.jpg',
]]);
verifySecretaria(($badPhoto['status'] ?? 0) === 400, 'Rechaza una URL de fotografía que no usa HTTPS.');
verifySecretaria(!array_filter(array_slice($requests, $before), static fn (array $r): bool => ($r['method'] ?? '') === 'POST' && str_contains($r['url'], '/rest/v1/estudiantes')), 'No guarda el estudiante con una URL de fotografía inválida.');

$enrollment = $controller->registrarInscripcion(['body' => [
    'id_estudiante' => 101,
    'id_periodo' => 1,
    'id_grado' => 1,
    'id_seccion' => 1,
    'estado' => 'ACTIVA',
]]);
verifySecretaria(($enrollment['status'] ?? 0) === 201, 'Registra inscripciones con estado ACTIVA.');

$invalidEnrollment = $controller->registrarInscripcion(['body' => [
    'id_estudiante' => 101,
    'id_periodo' => 1,
    'id_grado' => 1,
    'id_seccion' => 1,
    'estado' => 'PENDIENTE',
]]);
verifySecretaria(($invalidEnrollment['status'] ?? 0) === 400, 'Rechaza estados de inscripción fuera de ACTIVA e INACTIVA.');

$documents = $controller->guardarDocumento(['body' => [
    'id_inscripcion' => 201,
    'recaudos' => [[
        'id_documento' => 1,
        'entregado' => true,
        'fecha_entrega' => '2026-12-15',
        'ruta_archivo' => 'inscripciones/201/partida.pdf',
    ]],
]]);
verifySecretaria(($documents['status'] ?? 0) === 201, 'Guarda el checklist de documentos de una inscripción.');
$documentInsert = array_values(array_filter($requests, static fn (array $r): bool => ($r['method'] ?? '') === 'POST' && str_contains($r['url'], '/rest/v1/inscripcion_documentos')))[0] ?? [];
$documentRows = json_decode((string) ($documentInsert['body'] ?? ''), true);
verifySecretaria(($documentRows[0]['entregado'] ?? false) === true, 'El checklist usa el campo booleano entregado.');
verifySecretaria(($documentRows[0]['fecha_entrega'] ?? '') === '2026-12-15', 'El checklist conserva fecha_entrega.');

Http::disableTestMode();
if ($failures > 0) {
    fwrite(STDERR, "\nResultado: {$failures} fallos de {$checks} comprobaciones.\n");
    exit(1);
}
echo "OK: {$checks} comprobaciones de Secretaría completadas.\n";
