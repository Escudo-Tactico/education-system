<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\SupabaseClient;
use App\Middlewares\BitacoraMiddleware;

$checks = 0;
$failures = 0;
$requests = [];
$scenario = 'success';

function verifyBitacora(bool $condition, string $message): void
{
    global $checks, $failures;

    $checks++;

    if (!$condition) {
        $failures++;
        fwrite(STDERR, "[FAIL] {$message}\n");
    }
}

$transport = function (
    string $method,
    string $url,
    ?string $body,
    array $headers
) use (&$requests, &$scenario): array {
    $requests[] = compact('method', 'url', 'body', 'headers');

    if ($scenario === 'exception') {
        throw new RuntimeException('Fallo simulado del transporte.');
    }

    if ($scenario === 'error') {
        return [
            'data' => null,
            'error' => 'Error simulado de RLS.',
            'status' => 403,
        ];
    }

    return [
        'data' => [['id_bitacora' => 1]],
        'error' => null,
        'status' => 201,
    ];
};

$client = new SupabaseClient(
    'https://project.supabase.co',
    'sb_publishable_test_key',
    $transport
);

/*
 * 1. Insercion correcta.
 */
BitacoraMiddleware::registrarBitacora(
    $client,
    5,
    'CREAR_ESTUDIANTE',
    'Registro de estudiante de prueba.',
    'Prueba automatizada.'
);

verifyBitacora(
    count($requests) === 1,
    'Debe realizar una solicitud para registrar la auditoria.'
);

$firstRequest = $requests[0] ?? [];

verifyBitacora(
    ($firstRequest['method'] ?? '') === 'POST',
    'La auditoria debe utilizar POST.'
);

verifyBitacora(
    parse_url(
        (string) ($firstRequest['url'] ?? ''),
        PHP_URL_PATH
    ) === '/rest/v1/bitacora',
    'La insercion debe dirigirse a la tabla bitacora.'
);

$payload = json_decode(
    (string) ($firstRequest['body'] ?? ''),
    true
);

$registro = $payload[0] ?? [];

verifyBitacora(
    ($registro['id_usuario'] ?? null) === 5,
    'Debe enviar el identificador del usuario.'
);

verifyBitacora(
    ($registro['accion'] ?? null) === 'CREAR_ESTUDIANTE',
    'Debe enviar el nombre de la accion.'
);

verifyBitacora(
    ($registro['descripcion'] ?? null) === 'Registro de estudiante de prueba.',
    'Debe enviar la descripcion.'
);

verifyBitacora(
    ($registro['motivo'] ?? null) === 'Prueba automatizada.',
    'Debe enviar el motivo cuando se registra directamente.'
);

verifyBitacora(
    isset($registro['fecha_hora']),
    'Debe incluir la fecha y hora del registro.'
);

/*
 * 2. No insertar si falta el cliente o el usuario.
 */
$before = count($requests);

BitacoraMiddleware::registrarBitacora(
    null,
    5,
    'PRUEBA',
    'Descripcion'
);

BitacoraMiddleware::registrarBitacora(
    $client,
    null,
    'PRUEBA',
    'Descripcion'
);

BitacoraMiddleware::registrarBitacora(
    $client,
    '',
    'PRUEBA',
    'Descripcion'
);

BitacoraMiddleware::registrarBitacora(
    $client,
    0,
    'PRUEBA',
    'Descripcion'
);

verifyBitacora(
    count($requests) === $before,
    'No debe insertar cuando falta un usuario valido o el cliente.'
);

/*
 * 3. Validacion de campos.
 */
BitacoraMiddleware::registrarBitacora(
    $client,
    5,
    '',
    'Descripcion'
);

BitacoraMiddleware::registrarBitacora(
    $client,
    5,
    'PRUEBA',
    ''
);

BitacoraMiddleware::registrarBitacora(
    $client,
    5,
    str_repeat('A', 101),
    'Descripcion'
);

BitacoraMiddleware::registrarBitacora(
    $client,
    5,
    'PRUEBA',
    str_repeat('A', 1001)
);

verifyBitacora(
    count($requests) === $before,
    'No debe insertar campos vacios o que superen los limites.'
);

/*
 * 4. Rechazar identificadores invalidos.
 */
foreach ([-1, '-5', '5.5', 'abc'] as $idInvalido) {
    BitacoraMiddleware::registrarBitacora(
        $client,
        $idInvalido,
        'PRUEBA_ID',
        'Prueba de identificador.'
    );
}

verifyBitacora(
    count($requests) === $before,
    'No debe insertar registros con identificadores negativos, decimales o no numericos.'
);

/*
 * 5. Rechazar motivos demasiado extensos.
 */
BitacoraMiddleware::registrarBitacora(
    $client,
    5,
    'PRUEBA_MOTIVO',
    'Descripcion valida.',
    str_repeat('M', 1001)
);

verifyBitacora(
    count($requests) === $before,
    'No debe insertar un motivo que supere los 1000 caracteres.'
);

/*
 * 6. Error devuelto por Supabase.
 */
$scenario = 'error';
$before = count($requests);

BitacoraMiddleware::registrarBitacora(
    $client,
    5,
    'PRUEBA_ERROR',
    'Error simulado.'
);

verifyBitacora(
    count($requests) === $before + 1,
    'Debe intentar insertar aunque Supabase responda con error.'
);

/*
 * 7. Excepcion del transporte.
 */
$scenario = 'exception';
$before = count($requests);

BitacoraMiddleware::registrarBitacora(
    $client,
    5,
    'PRUEBA_EXCEPCION',
    'Excepcion simulada.'
);

verifyBitacora(
    count($requests) === $before + 1,
    'Debe intentar insertar antes de capturar la excepcion.'
);

/*
 * 8. Auditoria de una respuesta exitosa.
 */
$scenario = 'success';

$middleware = BitacoraMiddleware::auditarAccion(
    $client,
    'ACTUALIZAR_ESTUDIANTE',
    'Actualizacion de estudiante de prueba.'
);

$responseEsperada = [
    'status' => 200,
    'data' => ['ok' => true],
];

$before = count($requests);

$response = $middleware(
    [
        'usuario' => ['id_usuario' => 7],
        'method' => 'PUT',
        'path' => '/api/estudiantes/1',
        'body' => ['motivo' => 'Correccion de datos'],
    ],
    static fn (array $req): array => $responseEsperada
);

verifyBitacora(
    $response === $responseEsperada,
    'Debe devolver sin cambios la respuesta original.'
);

verifyBitacora(
    count($requests) === $before + 1,
    'Debe auditar una respuesta HTTP 200.'
);

$registroNormal = json_decode(
    (string) ($requests[count($requests) - 1]['body'] ?? ''),
    true
);

$registroNormal = $registroNormal[0] ?? [];

verifyBitacora(
    ($registroNormal['motivo'] ?? '') === '',
    'Una accion ordinaria no debe almacenar el motivo recibido en la solicitud.'
);

/*
 * 9. SOLICITAR_MODIFICACION_NOTA debe conservar el motivo.
 */
$middlewareMotivo = BitacoraMiddleware::auditarAccion(
    $client,
    'SOLICITAR_MODIFICACION_NOTA',
    'Solicitud de modificacion de nota.'
);

$before = count($requests);

$responseMotivo = $middlewareMotivo(
    [
        'usuario' => ['id_usuario' => 8],
        'method' => 'POST',
        'path' => '/api/docente/solicitudes',
        'body' => ['motivo' => 'Correccion justificada de la calificacion.'],
    ],
    static fn (array $req): array => [
        'status' => 201,
        'data' => ['ok' => true],
    ]
);

verifyBitacora(
    ($responseMotivo['status'] ?? null) === 201,
    'Debe conservar la respuesta exitosa de la solicitud.'
);

verifyBitacora(
    count($requests) === $before + 1,
    'Debe registrar la solicitud de modificacion de nota.'
);

$registroMotivo = json_decode(
    (string) ($requests[count($requests) - 1]['body'] ?? ''),
    true
);

$registroMotivo = $registroMotivo[0] ?? [];

verifyBitacora(
    ($registroMotivo['motivo'] ?? '') === 'Correccion justificada de la calificacion.',
    'Debe guardar el motivo de SOLICITAR_MODIFICACION_NOTA.'
);

/*
 * 10. Las respuestas no exitosas no deben auditarse.
 */
$before = count($requests);

foreach ([400, 401, 403, 404, 500] as $status) {
    $middleware(
        [
            'usuario' => ['id_usuario' => 7],
            'method' => 'PUT',
            'path' => '/api/estudiantes/1',
        ],
        static fn (array $req): array => ['status' => $status]
    );
}

verifyBitacora(
    count($requests) === $before,
    'No debe auditar respuestas HTTP que no sean 2xx.'
);

/*
 * 11. No auditar respuestas sin codigo HTTP.
 */
$middleware(
    [
        'usuario' => ['id_usuario' => 7],
        'method' => 'PUT',
        'path' => '/api/estudiantes/1',
    ],
    static fn (array $req): array => [
        'data' => ['ok' => true],
    ]
);

verifyBitacora(
    count($requests) === $before,
    'No debe auditar una respuesta que no contiene codigo HTTP.'
);

/*
 * 12. No auditar solicitudes sin usuario.
 */
$middleware(
    [
        'method' => 'PUT',
        'path' => '/api/estudiantes/1',
    ],
    static fn (array $req): array => ['status' => 200]
);

verifyBitacora(
    count($requests) === $before,
    'No debe auditar una solicitud sin usuario autenticado.'
);

/*
 * 13. Error al construir la descripcion.
 */
$middlewareConError = BitacoraMiddleware::auditarAccion(
    $client,
    'PRUEBA_DESCRIPCION',
    static function (array $req): string {
        throw new RuntimeException('Error simulado al construir descripcion.');
    }
);

$responseConError = $middlewareConError(
    [
        'usuario' => ['id_usuario' => 7],
        'method' => 'POST',
        'path' => '/api/prueba',
    ],
    static fn (array $req): array => [
        'status' => 201,
        'data' => ['creado' => true],
    ]
);

verifyBitacora(
    ($responseConError['status'] ?? null) === 201,
    'Un fallo al construir la descripcion no debe alterar la respuesta exitosa.'
);

verifyBitacora(
    count($requests) === $before,
    'No debe insertar cuando falla la construccion de la descripcion.'
);

/*
 * 14. Una excepcion del controlador no debe generar auditoria.
 */
$before = count($requests);
$excepcionControladorCapturada = false;

try {
    $middleware(
        [
            'usuario' => ['id_usuario' => 7],
            'method' => 'POST',
            'path' => '/api/estudiantes',
        ],
        static function (array $req): array {
            throw new RuntimeException('Fallo simulado del controlador.');
        }
    );
} catch (RuntimeException $e) {
    $excepcionControladorCapturada = true;
}

verifyBitacora(
    $excepcionControladorCapturada,
    'Debe propagarse la excepcion del controlador.'
);

verifyBitacora(
    count($requests) === $before,
    'No debe insertar una auditoria cuando el controlador lanza una excepcion.'
);

if ($failures > 0) {
    fwrite(
        STDERR,
        "\nFAIL: {$failures} de {$checks} comprobaciones fallaron.\n"
    );

    exit(1);
}

fwrite(
    STDOUT,
    "\nOK: {$checks} comprobaciones de Bitacora superadas.\n"
);
