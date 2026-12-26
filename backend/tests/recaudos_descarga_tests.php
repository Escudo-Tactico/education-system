<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__) . '/src/Routes/api.php';

use App\Config\SupabaseClient;
use App\Core\Http;
use App\Core\Router;

Http::enableTestMode();

$comprobaciones = 0;
$fallos = 0;

function verificarDescargaRecaudo(bool $condicion, string $mensaje): void
{
    global $comprobaciones, $fallos;

    $comprobaciones++;

    if (!$condicion) {
        $fallos++;
        fwrite(STDERR, "[FALLO] {$mensaje}\n");
        return;
    }

    echo "[OK] {$mensaje}\n";
}

/**
 * Simula Supabase Auth, PostgREST y Storage.
 *
 * La respuesta de inscripcion_documentos representa el resultado
 * esperado de las políticas RLS para el rol y la vinculación indicados.
 * No sustituye una prueba contra las políticas reales de PostgreSQL.
 */
function crearEntornoDescargaRecaudo(
    string $rol,
    bool $representanteVinculado = true,
    bool $tokenValido = true
): array {
    $solicitudes = [];
    $token = 'token_' . strtolower($rol);
    $uuid = 'c0a80123-4567-489a-8bcd-123456789abc';

    $rutaArchivo = '25/' . str_repeat('a', 32) . '.pdf';

    $transport = function (
        string $method,
        string $url,
        ?string $body,
        array $headers
    ) use (
        &$solicitudes,
        $rol,
        $representanteVinculado,
        $tokenValido,
        $token,
        $uuid,
        $rutaArchivo
    ): array {
        $path = (string) parse_url($url, PHP_URL_PATH);

        $authorization = null;

        foreach ($headers as $header) {
            if (stripos($header, 'Authorization:') === 0) {
                $authorization = trim(
                    substr($header, strlen('Authorization:'))
                );
            }
        }

        $solicitudes[] = [
            'method' => $method,
            'path' => $path,
            'headers' => $headers,
            'authorization' => $authorization,
            'body' => $body,
        ];

        // Supabase Auth: validar JWT.
        if (
            $method === 'GET'
            && str_ends_with($path, '/auth/v1/user')
        ) {
            if (
                !$tokenValido
                || $authorization !== 'Bearer ' . $token
            ) {
                return [
                    'data' => null,
                    'error' => 'Invalid JWT',
                    'status' => 401,
                ];
            }

            return [
                'data' => [
                    'id' => $uuid,
                    'email' => 'usuario@escuela.test',
                ],
                'error' => null,
                'status' => 200,
            ];
        }

        // Perfil institucional del usuario autenticado.
        if (
            $method === 'GET'
            && str_ends_with($path, '/rest/v1/usuarios')
        ) {
            return [
                'data' => [[
                    'id_usuario' => 8,
                    'id_rol' => 4,
                    'nombre_usuario' => 'usuario_prueba',
                    'correo' => 'usuario@escuela.test',
                    'nombres' => 'Usuario',
                    'apellidos' => 'Prueba',
                    'foto_url' => null,
                    'estado' => 1,
                    'auth_user_id' => $uuid,
                ]],
                'error' => null,
                'status' => 200,
            ];
        }

        // Rol institucional.
        if (
            $method === 'GET'
            && str_ends_with($path, '/rest/v1/roles')
        ) {
            return [
                'data' => [[
                    'id_rol' => 4,
                    'nombre_rol' => $rol,
                ]],
                'error' => null,
                'status' => 200,
            ];
        }

        // Consulta del recaudo bajo el JWT del usuario.
        if (
            $method === 'GET'
            && str_ends_with($path, '/rest/v1/inscripcion_documentos')
        ) {
            $rolesPermitidos = [
                'SECRETARIA',
                'DIRECTOR',
                'SUPERADMINISTRADOR',
                'REPRESENTANTE',
            ];

            $autorizadoPorRls =
                in_array($rol, $rolesPermitidos, true)
                && (
                    $rol !== 'REPRESENTANTE'
                    || $representanteVinculado
                );

            if (!$autorizadoPorRls) {
                return [
                    'data' => [],
                    'error' => null,
                    'status' => 200,
                ];
            }

            return [
                'data' => [[
                    'id_inscripcion_documento' => 10,
                    'id_inscripcion' => 25,
                    'ruta_archivo' => $rutaArchivo,
                ]],
                'error' => null,
                'status' => 200,
            ];
        }

        // Storage: firma administrativa posterior a la autorización.
        if (
            $method === 'POST'
            && str_contains(
                $path,
                '/storage/v1/object/sign/documentos-escolares/'
            )
        ) {
            return [
                'data' => [
                    'signedURL' =>
                        '/storage/v1/object/sign/documentos-escolares/'
                        . $rutaArchivo
                        . '?token=test-signed-token',
                ],
                'error' => null,
                'status' => 200,
            ];
        }

        return [
            'data' => [],
            'error' => null,
            'status' => 200,
        ];
    };

    $supabase = new SupabaseClient(
        'https://project.supabase.co',
        'sb_publishable_test_key',
        $transport,
        'test_secret_key'
    );

    $router = new Router();

    registrarRutasApi($router, $supabase);

    return [
        'router' => $router,
        'solicitudes' => &$solicitudes,
        'token' => $token,
    ];
}

/**
 * Ejecuta la ruta HTTP real registrada en api.php.
 */
function ejecutarRutaDescargaRecaudo(
    string $rol = 'SECRETARIA',
    bool $representanteVinculado = true,
    bool $enviarToken = true,
    bool $tokenValido = true
): array {
    $entorno = crearEntornoDescargaRecaudo(
        $rol,
        $representanteVinculado,
        $tokenValido
    );

    $headers = [];

    if ($enviarToken) {
        $headers['Authorization'] =
            'Bearer ' . $entorno['token'];
    }

    $respuesta = $entorno['router']->dispatch([
        'method' => 'GET',
        'path' => '/api/archivos/recaudos/10/descarga',
        'headers' => $headers,
        'query' => [],
        'body' => [],
        'files' => [],
        'params' => [],
    ]);

    return [
        'respuesta' => $respuesta,
        'solicitudes' => $entorno['solicitudes'],
    ];
}

/**
 * Busca una solicitud en el transporte simulado.
 */
function buscarSolicitudDescargaRecaudo(
    array $solicitudes,
    string $fragmentoRuta,
    string $metodo = 'GET'
): ?array {
    foreach ($solicitudes as $solicitud) {
        if (
            $solicitud['method'] === $metodo
            && str_contains($solicitud['path'], $fragmentoRuta)
        ) {
            return $solicitud;
        }
    }

    return null;
}

echo "\n--- Autenticación de la ruta de descarga ---\n";

// 1. Rechazar solicitudes sin token.
$resultado = ejecutarRutaDescargaRecaudo(
    enviarToken: false
);

verificarDescargaRecaudo(
    ($resultado['respuesta']['status'] ?? 0) === 401,
    'La ruta rechaza solicitudes sin token de acceso.'
);

verificarDescargaRecaudo(
    count($resultado['solicitudes']) === 0,
    'Una solicitud sin token no consulta Auth, la base de datos ni Storage.'
);

// 2. Rechazar JWT inválido.
$resultado = ejecutarRutaDescargaRecaudo(
    tokenValido: false
);

verificarDescargaRecaudo(
    ($resultado['respuesta']['status'] ?? 0) === 401,
    'La ruta rechaza un JWT inválido o expirado.'
);

verificarDescargaRecaudo(
    buscarSolicitudDescargaRecaudo(
        $resultado['solicitudes'],
        '/rest/v1/inscripcion_documentos'
    ) === null,
    'Un JWT inválido no alcanza la consulta del recaudo.'
);

echo "\n--- Acceso según las políticas RLS ---\n";

$rolesAutorizados = [
    'SECRETARIA',
    'DIRECTOR',
    'SUPERADMINISTRADOR',
    'REPRESENTANTE',
];

foreach ($rolesAutorizados as $rol) {
    $resultado = ejecutarRutaDescargaRecaudo($rol);

    verificarDescargaRecaudo(
        ($resultado['respuesta']['status'] ?? 0) === 200,
        "{$rol} puede obtener el enlace cuando RLS permite consultar el recaudo."
    );

    $consulta = buscarSolicitudDescargaRecaudo(
        $resultado['solicitudes'],
        '/rest/v1/inscripcion_documentos'
    );

    verificarDescargaRecaudo(
        is_array($consulta)
            && $consulta['authorization'] === 'Bearer token_' . strtolower($rol),
        "{$rol}: la consulta del recaudo utiliza su propio JWT."
    );

    $firma = buscarSolicitudDescargaRecaudo(
        $resultado['solicitudes'],
        '/storage/v1/object/sign/documentos-escolares/',
        'POST'
    );

    verificarDescargaRecaudo(
        is_array($firma)
            && in_array(
                'apikey: test_secret_key',
                $firma['headers'],
                true
            ),
        "{$rol}: la firma utiliza la clave administrativa del servidor."
    );
}

echo "\n--- Restricción de representantes ---\n";

// 3. Representante no vinculado al estudiante.
$resultado = ejecutarRutaDescargaRecaudo(
    'REPRESENTANTE',
    representanteVinculado: false
);

verificarDescargaRecaudo(
    ($resultado['respuesta']['status'] ?? 0) === 404,
    'Un representante no vinculado no puede consultar el recaudo.'
);

verificarDescargaRecaudo(
    buscarSolicitudDescargaRecaudo(
        $resultado['solicitudes'],
        '/storage/v1/object/sign/documentos-escolares/',
        'POST'
    ) === null,
    'Un representante no autorizado nunca obtiene un enlace firmado.'
);

// 4. Docente: no está incluido en la política de lectura de recaudos.
$resultado = ejecutarRutaDescargaRecaudo('DOCENTE');

verificarDescargaRecaudo(
    ($resultado['respuesta']['status'] ?? 0) === 404,
    'Un docente no puede consultar recaudos fuera de los roles permitidos.'
);

verificarDescargaRecaudo(
    buscarSolicitudDescargaRecaudo(
        $resultado['solicitudes'],
        '/storage/v1/object/sign/documentos-escolares/',
        'POST'
    ) === null,
    'Un docente no autorizado nunca obtiene un enlace firmado.'
);

echo "\n========================================\n";
echo "RESULTADO DE DESCARGA DE RECAUDOS\n";
echo "========================================\n";
echo "Comprobaciones: {$comprobaciones}\n";
echo "Fallos: {$fallos}\n";

if ($fallos === 0) {
    echo "\nOK: todas las comprobaciones finalizaron correctamente.\n";
    exit(0);
}

echo "\nERROR: hay comprobaciones fallidas.\n";
Http::disableTestMode();
exit(1);
