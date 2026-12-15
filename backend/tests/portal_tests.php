<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\SupabaseClient;
use App\Controllers\PortalController;
use App\Core\Http;

$checks = 0;
$failures = 0;
$requests = [];

function verifyPortal(bool $condition, string $message): void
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

    if (str_contains($url, '/rest/v1/galeria')) {
        return ['data' => [[
            'id_foto' => 1,
            'titulo' => 'Actividad escolar',
            'descripcion' => 'Actividad institucional',
            'ruta_imagen' => 'galeria/actividad.jpg',
            'fecha_publicacion' => '2026-12-15',
            'estado' => true,
        ]], 'error' => null, 'status' => 200];
    }
    if (str_contains($url, '/rest/v1/informacion_institucional')) {
        return ['data' => [[
            'id_informacion' => 1,
            'mision' => 'Misión institucional',
            'vision' => 'Visión institucional',
            'objetivos' => 'Objetivos',
            'descripcion' => 'Información pública',
            'fecha_actualizacion' => '2026-12-15',
        ]], 'error' => null, 'status' => 200];
    }
    if (str_contains($url, '/rest/v1/docentes')) {
        return ['data' => [[
            'id_docente' => 1,
            'nombres' => 'Carmen',
            'apellidos' => 'Mendoza',
            'estado' => true,
        ]], 'error' => null, 'status' => 200];
    }
    return ['data' => [], 'error' => null, 'status' => 200];
};

$client = new SupabaseClient('https://project.supabase.co', 'sb_publishable_test_key', $transport, 'sb_secret_test_key');
$controller = new PortalController($client);
Http::enableTestMode();

$gallery = $controller->obtenerGaleriaPublica([]);
$info = $controller->obtenerInformacionPublica([]);
$teachers = $controller->obtenerDocentesPublicos([]);

verifyPortal(($gallery['status'] ?? 0) === 200 && count($gallery['body']['fotos'] ?? []) === 1, 'El portal puede consultar la galería pública.');
verifyPortal(($info['status'] ?? 0) === 200 && ($info['body']['informacion']['mision'] ?? '') === 'Misión institucional', 'El portal puede consultar la información institucional pública.');
verifyPortal(($teachers['status'] ?? 0) === 200 && ($teachers['body']['docentes'][0]['nombres'] ?? '') === 'Carmen', 'El portal puede consultar docentes activos.');

foreach ($requests as $request) {
    verifyPortal(in_array('apikey: sb_secret_test_key', $request['headers'] ?? [], true), 'La lectura pública controlada utiliza la clave administrativa solo desde el backend.');
    verifyPortal(!array_filter($request['headers'] ?? [], static fn (string $header): bool => str_starts_with($header, 'Authorization:')), 'La clave secreta no se envía como JWT Bearer.');
}
$teacherRequest = array_values(array_filter($requests, static fn (array $r): bool => str_contains($r['url'], '/rest/v1/docentes')))[0] ?? [];
verifyPortal(str_contains((string) ($teacherRequest['url'] ?? ''), 'select=id_docente%2Cnombres%2Capellidos%2Cestado') || str_contains((string) ($teacherRequest['url'] ?? ''), 'select=id_docente,nombres,apellidos,estado'), 'La consulta pública de docentes solo selecciona campos no sensibles.');

$clientSinClave = new SupabaseClient('https://project.supabase.co', 'sb_publishable_test_key', $transport);
$controllerSinClave = new PortalController($clientSinClave);
$sinClave = $controllerSinClave->obtenerDocentesPublicos([]);
verifyPortal(($sinClave['status'] ?? 0) === 503, 'El portal no intenta lecturas privilegiadas si falta la clave administrativa.');

Http::disableTestMode();
if ($failures > 0) {
    fwrite(STDERR, "\nResultado: {$failures} fallos de {$checks} comprobaciones.\n");
    exit(1);
}
echo "OK: {$checks} comprobaciones de Portal completadas.\n";
