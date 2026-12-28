<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\SupabaseClient;

$assertions = 0;
$failures = 0;
$requests = [];

function supabaseCheck(bool $condition, string $message): void
{
    global $assertions, $failures;

    $assertions++;

    if (!$condition) {
        $failures++;
        fwrite(STDERR, "[FAIL] {$message}\n");
    }
}

/**
 * Crea un cliente con transporte simulado.
 *
 * $adminKey:
 * - null: utiliza la configuración del entorno.
 * - '': fuerza la ausencia de clave administrativa.
 * - Otro valor: utiliza esa clave.
 *
 * $responseFactory permite personalizar las respuestas simuladas.
 */
$makeClient = static function (
    ?string $adminKey,
    array &$requests,
    ?callable $responseFactory = null
): SupabaseClient {
    $transport = static function (
        string $method,
        string $url,
        ?string $body,
        array $headers
    ) use (&$requests, $responseFactory): array {
        $request = [
            'method' => $method,
            'url' => $url,
            'body' => $body,
            'headers' => $headers,
        ];

        $requests[] = $request;

        if ($responseFactory !== null) {
            return $responseFactory(
                $method,
                $url,
                $body,
                $headers
            );
        }

        return [
            'data' => [],
            'error' => null,
            'status' => 200,
        ];
    };

    return new SupabaseClient(
        'https://test-project.supabase.co',
        'test_publishable_key',
        $transport,
        $adminKey
    );
};

/*
|--------------------------------------------------------------------------
| 1. Actualizaciones privilegiadas
|--------------------------------------------------------------------------
*/

$requests = [];
$client = $makeClient('sb_secret_test_key', $requests);

$result = $client->updatePrivileged(
    'usuarios',
    ['estado' => 0],
    []
);

supabaseCheck(
    $result['status'] === 400,
    'updatePrivileged rechaza actualizaciones sin filtros.'
);

supabaseCheck(
    count($requests) === 0,
    'updatePrivileged sin filtros no ejecuta peticiones HTTP.'
);

$result = $client->updatePrivileged(
    'usuarios',
    [],
    ['id_usuario' => '1']
);

supabaseCheck(
    $result['status'] === 400,
    'updatePrivileged rechaza valores vacíos.'
);

supabaseCheck(
    count($requests) === 0,
    'updatePrivileged con valores vacíos no ejecuta peticiones HTTP.'
);

$result = $client->updatePrivileged(
    'usuarios',
    ['estado' => 1],
    ['id_usuario' => '1'],
    true
);

supabaseCheck(
    $result['status'] === 200,
    'updatePrivileged permite una actualización válida.'
);

supabaseCheck(
    count($requests) === 1,
    'updatePrivileged válido ejecuta una petición.'
);

supabaseCheck(
    $requests[0]['method'] === 'PATCH',
    'updatePrivileged utiliza PATCH.'
);

supabaseCheck(
    str_contains($requests[0]['url'], 'id_usuario=eq.1'),
    'updatePrivileged incorpora el filtro a la URL.'
);

supabaseCheck(
    json_decode($requests[0]['body'], true) === ['estado' => 1],
    'updatePrivileged envía correctamente los valores.'
);

supabaseCheck(
    in_array(
        'Accept: application/vnd.pgrst.object+json',
        $requests[0]['headers'],
        true
    ),
    'updatePrivileged conserva el modo de respuesta individual.'
);

/*
|--------------------------------------------------------------------------
| 2. Eliminaciones privilegiadas
|--------------------------------------------------------------------------
*/

$requests = [];
$client = $makeClient('sb_secret_test_key', $requests);

$result = $client->deletePrivileged('usuarios', []);

supabaseCheck(
    $result['status'] === 400,
    'deletePrivileged rechaza eliminaciones sin filtros.'
);

supabaseCheck(
    count($requests) === 0,
    'deletePrivileged sin filtros no ejecuta peticiones HTTP.'
);

$result = $client->deletePrivileged(
    'usuarios',
    ['id_usuario' => '1']
);

supabaseCheck(
    $result['status'] === 200,
    'deletePrivileged permite una eliminación válida.'
);

supabaseCheck(
    count($requests) === 1,
    'deletePrivileged válido ejecuta una petición.'
);

supabaseCheck(
    $requests[0]['method'] === 'DELETE',
    'deletePrivileged utiliza DELETE.'
);

supabaseCheck(
    str_contains($requests[0]['url'], 'id_usuario=eq.1'),
    'deletePrivileged incorpora el filtro a la URL.'
);

/*
|--------------------------------------------------------------------------
| 3. Validación de UUID en Auth Admin
|--------------------------------------------------------------------------
*/

$requests = [];
$client = $makeClient('sb_secret_test_key', $requests);

$userId = 'c0a80123-4567-489a-8bcd-123456789abc';

$result = $client->authAdminDeleteUser('usuario-invalido');

supabaseCheck(
    $result['status'] === 400,
    'authAdminDeleteUser rechaza UUID inválidos.'
);

supabaseCheck(
    count($requests) === 0,
    'authAdminDeleteUser no ejecuta peticiones con UUID inválidos.'
);

$result = $client->authAdminUpdateUserPassword(
    'usuario-invalido',
    'NuevaClaveDePrueba123'
);

supabaseCheck(
    $result['status'] === 400,
    'authAdminUpdateUserPassword rechaza UUID inválidos.'
);

supabaseCheck(
    count($requests) === 0,
    'authAdminUpdateUserPassword no ejecuta peticiones con UUID inválidos.'
);

$result = $client->authAdminUpdateUserPassword(
    $userId,
    ''
);

supabaseCheck(
    $result['status'] === 400,
    'authAdminUpdateUserPassword rechaza contraseñas vacías.'
);

supabaseCheck(
    count($requests) === 0,
    'No se ejecutan peticiones con contraseñas vacías.'
);

/*
|--------------------------------------------------------------------------
| 4. Operaciones válidas de Auth Admin
|--------------------------------------------------------------------------
*/

$result = $client->authAdminDeleteUser($userId);

supabaseCheck(
    $result['status'] === 200,
    'authAdminDeleteUser acepta un UUID válido.'
);

supabaseCheck(
    count($requests) === 1,
    'authAdminDeleteUser ejecuta una petición válida.'
);

supabaseCheck(
    $requests[0]['method'] === 'DELETE',
    'Auth Admin utiliza DELETE para eliminar usuarios.'
);

supabaseCheck(
    str_ends_with(
        $requests[0]['url'],
        '/auth/v1/admin/users/' . $userId
    ),
    'Auth Admin construye correctamente la URL de eliminación.'
);

$result = $client->authAdminUpdateUserPassword(
    $userId,
    'NuevaClaveDePrueba123'
);

supabaseCheck(
    $result['status'] === 200,
    'authAdminUpdateUserPassword acepta datos válidos.'
);

supabaseCheck(
    count($requests) === 2,
    'authAdminUpdateUserPassword ejecuta una petición válida.'
);

supabaseCheck(
    $requests[1]['method'] === 'PUT',
    'Auth Admin utiliza PUT para cambiar contraseñas.'
);

supabaseCheck(
    json_decode($requests[1]['body'], true) === [
        'password' => 'NuevaClaveDePrueba123',
    ],
    'Auth Admin envía correctamente la nueva contraseña.'
);

/*
|--------------------------------------------------------------------------
| 5. Protección de claves sb_secret_
|--------------------------------------------------------------------------
*/

$secretHeaders = $requests[0]['headers'];

supabaseCheck(
    in_array('apikey: sb_secret_test_key', $secretHeaders, true),
    'Las claves sb_secret_ se envían como apikey.'
);

supabaseCheck(
    !array_filter(
        $secretHeaders,
        static fn ($header) => str_starts_with(
            $header,
            'Authorization: Bearer '
        )
    ),
    'Las claves sb_secret_ no se envían como Bearer.'
);

/*
|--------------------------------------------------------------------------
| 6. Compatibilidad con service_role antiguo
|--------------------------------------------------------------------------
*/

$requests = [];
$client = $makeClient('legacy_service_role_test_key', $requests);

$result = $client->deletePrivileged(
    'usuarios',
    ['id_usuario' => '1']
);

supabaseCheck(
    $result['status'] === 200,
    'La clave service_role antigua sigue funcionando.'
);

supabaseCheck(
    in_array(
        'apikey: legacy_service_role_test_key',
        $requests[0]['headers'],
        true
    ),
    'La clave antigua se conserva en apikey.'
);

supabaseCheck(
    in_array(
        'Authorization: Bearer legacy_service_role_test_key',
        $requests[0]['headers'],
        true
    ),
    'La clave antigua conserva Authorization Bearer.'
);

/*
|--------------------------------------------------------------------------
| 7. Ausencia de clave administrativa
|--------------------------------------------------------------------------
*/

$requests = [];

$client = $makeClient('', $requests);

supabaseCheck(
    $client->hasAdminKey() === false,
    'El cliente de prueba no tiene clave administrativa.'
);

$result = $client->updatePrivileged(
    'usuarios',
    ['estado' => 1],
    ['id_usuario' => '1']
);

supabaseCheck(
    $result['status'] === 503,
    'Las operaciones privilegiadas requieren clave administrativa.'
);

supabaseCheck(
    count($requests) === 0,
    'Sin clave administrativa no se ejecutan peticiones.'
);

$result = $client->deletePrivileged(
    'usuarios',
    ['id_usuario' => '1']
);

supabaseCheck(
    $result['status'] === 503,
    'deletePrivileged exige clave administrativa.'
);

supabaseCheck(
    count($requests) === 0,
    'deletePrivileged sin clave no ejecuta peticiones.'
);

$result = $client->insertPrivileged(
    'usuarios',
    ['nombre_usuario' => 'prueba']
);

supabaseCheck(
    $result['status'] === 503,
    'insertPrivileged exige clave administrativa.'
);

supabaseCheck(
    count($requests) === 0,
    'insertPrivileged sin clave no ejecuta peticiones.'
);

/*
|--------------------------------------------------------------------------
| 8. Protección de actualización ordinaria
|--------------------------------------------------------------------------
*/

$requests = [];
$client = $makeClient('', $requests);

$result = $client->update(
    'usuarios',
    ['estado' => 0],
    []
);

supabaseCheck(
    $result['status'] === 400,
    'update ordinario rechaza actualizaciones sin filtros.'
);

supabaseCheck(
    count($requests) === 0,
    'update ordinario sin filtros no ejecuta peticiones.'
);

$result = $client->update(
    'usuarios',
    [],
    ['id_usuario' => '1']
);

supabaseCheck(
    $result['status'] === 400,
    'update ordinario rechaza valores vacíos.'
);

supabaseCheck(
    count($requests) === 0,
    'update ordinario con valores vacíos no ejecuta peticiones.'
);

$result = $client->update(
    'usuarios',
    ['estado' => 1],
    ['id_usuario' => '1']
);

supabaseCheck(
    $result['status'] === 200,
    'update ordinario permite una actualización válida.'
);

supabaseCheck(
    count($requests) === 1,
    'update ordinario válido ejecuta una petición.'
);

supabaseCheck(
    $requests[0]['method'] === 'PATCH',
    'update ordinario utiliza PATCH.'
);

/*
|--------------------------------------------------------------------------
| 9. Validación y carga de objetos en Storage
|--------------------------------------------------------------------------
*/

$requests = [];
$client = $makeClient('', $requests);
$client->setAccessToken('test_user_access_token');

$result = $client->uploadStorageObject(
    'bucket-inexistente',
    'usuarios/1/foto.png',
    'contenido-de-prueba',
    'image/png'
);

supabaseCheck(
    $result['status'] === 400,
    'Storage rechaza buckets que no están permitidos.'
);

supabaseCheck(
    count($requests) === 0,
    'Un bucket no permitido no ejecuta peticiones HTTP.'
);

$result = $client->uploadStorageObject(
    'fotos-estudiantes',
    '../archivo.png',
    'contenido-de-prueba',
    'image/png'
);

supabaseCheck(
    $result['status'] === 400,
    'Storage rechaza rutas que intentan salir del directorio.'
);

supabaseCheck(
    count($requests) === 0,
    'Una ruta inválida no ejecuta peticiones HTTP.'
);

$result = $client->uploadStorageObject(
    'fotos-estudiantes',
    'usuarios/1/foto.png',
    '',
    'image/png'
);

supabaseCheck(
    $result['status'] === 400,
    'Storage rechaza archivos vacíos.'
);

supabaseCheck(
    count($requests) === 0,
    'Un archivo vacío no ejecuta peticiones HTTP.'
);

$result = $client->uploadStorageObject(
    'fotos-estudiantes',
    'usuarios/1/documento.pdf',
    'contenido-de-prueba',
    'application/pdf'
);

supabaseCheck(
    $result['status'] === 415,
    'Storage rechaza MIME no permitido para el bucket.'
);

supabaseCheck(
    count($requests) === 0,
    'Un MIME no permitido no ejecuta peticiones HTTP.'
);

/*
|--------------------------------------------------------------------------
| 10. Carga válida en Storage
|--------------------------------------------------------------------------
*/

$requests = [];
$client = $makeClient('', $requests);
$client->setAccessToken('test_user_access_token');

$fileContents = 'contenido-binario-de-prueba';

$result = $client->uploadStorageObject(
    'fotos-estudiantes',
    'usuarios/1/foto.png',
    $fileContents,
    'image/png'
);

supabaseCheck(
    $result['status'] === 200,
    'Storage acepta una carga válida.'
);

supabaseCheck(
    count($requests) === 1,
    'Una carga válida ejecuta una petición HTTP.'
);

supabaseCheck(
    $requests[0]['method'] === 'POST',
    'Storage utiliza POST para cargar objetos.'
);

supabaseCheck(
    str_contains(
        $requests[0]['url'],
        '/storage/v1/object/fotos-estudiantes/usuarios/1/foto.png'
    ),
    'Storage construye correctamente la URL de carga.'
);

supabaseCheck(
    $requests[0]['body'] === $fileContents,
    'Storage transmite el contenido original del archivo.'
);

supabaseCheck(
    in_array(
        'Content-Type: image/png',
        $requests[0]['headers'],
        true
    ),
    'Storage envía el MIME del archivo.'
);

supabaseCheck(
    in_array(
        'Authorization: Bearer test_user_access_token',
        $requests[0]['headers'],
        true
    ),
    'La carga utiliza el JWT del usuario.'
);

supabaseCheck(
    in_array(
        'apikey: test_publishable_key',
        $requests[0]['headers'],
        true
    ),
    'La carga conserva la clave pública como apikey.'
);

/*
|--------------------------------------------------------------------------
| 11. Generación de enlaces firmados
|--------------------------------------------------------------------------
*/

$requests = [];

$signedUrl = '/storage/v1/object/sign/documentos-escolares/inscripciones/1/recaudo.pdf?token=test-token';

$responseFactory = static function (
    string $method,
    string $url,
    ?string $body,
    array $headers
) use ($signedUrl): array {
    if (
        $method === 'POST'
        && str_contains($url, '/storage/v1/object/sign/')
    ) {
        return [
            'data' => [
                'signedURL' => $signedUrl,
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

$client = $makeClient(
    'sb_secret_test_key',
    $requests,
    $responseFactory
);

$result = $client->createSignedStorageUrl(
    'documentos-escolares',
    'inscripciones/1/recaudo.pdf',
    300
);

supabaseCheck(
    $result['status'] === 200,
    'Storage genera un enlace firmado válido.'
);

supabaseCheck(
    count($requests) === 1,
    'La generación del enlace firmado ejecuta una petición.'
);

supabaseCheck(
    $requests[0]['method'] === 'POST',
    'Storage utiliza POST para generar enlaces firmados.'
);

supabaseCheck(
    str_contains(
        $requests[0]['url'],
        '/storage/v1/object/sign/documentos-escolares/'
    ),
    'Storage utiliza el endpoint de firma correcto.'
);

supabaseCheck(
    json_decode($requests[0]['body'], true) === [
        'expiresIn' => 300,
    ],
    'Storage envía correctamente el tiempo de expiración.'
);

supabaseCheck(
    isset($result['data']['signedUrl'])
        && str_contains(
            $result['data']['signedUrl'],
            'test-token'
        ),
    'Storage devuelve la URL firmada.'
);

supabaseCheck(
    ($result['data']['expiresIn'] ?? null) === 300,
    'Storage devuelve el tiempo de expiración solicitado.'
);

supabaseCheck(
    in_array(
        'apikey: sb_secret_test_key',
        $requests[0]['headers'],
        true
    ),
    'La firma utiliza la clave administrativa como apikey.'
);

supabaseCheck(
    !array_filter(
        $requests[0]['headers'],
        static fn ($header) => str_starts_with(
            $header,
            'Authorization: Bearer '
        )
    ),
    'La clave sb_secret_ no se envía como Bearer.'
);

/*
|--------------------------------------------------------------------------
| 12. Validación de enlaces firmados
|--------------------------------------------------------------------------
*/

$requests = [];
$client = $makeClient('sb_secret_test_key', $requests);

$result = $client->createSignedStorageUrl(
    'bucket-inexistente',
    'archivo.pdf',
    300
);

supabaseCheck(
    $result['status'] === 400,
    'Storage rechaza buckets no permitidos al firmar enlaces.'
);

supabaseCheck(
    count($requests) === 0,
    'Un bucket inválido no genera peticiones de firma.'
);

$result = $client->createSignedStorageUrl(
    'documentos-escolares',
    '../archivo.pdf',
    300
);

supabaseCheck(
    $result['status'] === 400,
    'Storage rechaza rutas inválidas al firmar enlaces.'
);

supabaseCheck(
    count($requests) === 0,
    'Una ruta inválida no genera peticiones de firma.'
);

$result = $client->createSignedStorageUrl(
    'documentos-escolares',
    'inscripciones/1/recaudo.pdf',
    0
);

supabaseCheck(
    $result['status'] === 400,
    'Storage rechaza tiempos de expiración inválidos.'
);

supabaseCheck(
    count($requests) === 0,
    'Un tiempo de expiración inválido no ejecuta peticiones.'
);

$requests = [];
$client = $makeClient('', $requests);

$result = $client->createSignedStorageUrl(
    'documentos-escolares',
    'inscripciones/1/recaudo.pdf',
    300
);

supabaseCheck(
    $result['status'] === 503,
    'La generación de enlaces firmados requiere clave administrativa.'
);

supabaseCheck(
    count($requests) === 0,
    'Sin clave administrativa no se generan enlaces firmados.'
);

/*
|--------------------------------------------------------------------------
| 13. Eliminación de objetos en Storage
|--------------------------------------------------------------------------
*/

$requests = [];
$client = $makeClient('', $requests);
$client->setAccessToken('test_user_access_token');

$result = $client->deleteStorageObject(
    'fotos-estudiantes',
    'usuarios/1/foto.png'
);

supabaseCheck(
    $result['status'] === 200,
    'Storage permite eliminar un objeto válido.'
);

supabaseCheck(
    count($requests) === 1,
    'La eliminación válida ejecuta una petición HTTP.'
);

supabaseCheck(
    $requests[0]['method'] === 'DELETE',
    'Storage utiliza DELETE para eliminar objetos.'
);

supabaseCheck(
    str_contains(
        $requests[0]['url'],
        '/storage/v1/object/fotos-estudiantes/usuarios/1/foto.png'
    ),
    'Storage utiliza la URL directa del objeto para eliminarlo.'
);

supabaseCheck(
    $requests[0]['body'] === null,
    'Storage no envía un cuerpo JSON para eliminar un objeto individual.'
);

supabaseCheck(
    in_array(
        'Authorization: Bearer test_user_access_token',
        $requests[0]['headers'],
        true
    ),
    'La eliminación utiliza el JWT del usuario.'
);

supabaseCheck(
    in_array(
        'apikey: test_publishable_key',
        $requests[0]['headers'],
        true
    ),
    'La eliminación conserva la clave pública como apikey.'
);

/*
|--------------------------------------------------------------------------
| 14. Validación de eliminación en Storage
|--------------------------------------------------------------------------
*/

$requests = [];
$client = $makeClient('', $requests);
$client->setAccessToken('test_user_access_token');

$result = $client->deleteStorageObject(
    'bucket-inexistente',
    'usuarios/1/foto.png'
);

supabaseCheck(
    $result['status'] === 400,
    'Storage rechaza buckets no permitidos al eliminar.'
);

supabaseCheck(
    count($requests) === 0,
    'Un bucket inválido no ejecuta peticiones de eliminación.'
);

$result = $client->deleteStorageObject(
    'fotos-estudiantes',
    '../foto.png'
);

supabaseCheck(
    $result['status'] === 400,
    'Storage rechaza rutas inválidas al eliminar.'
);

supabaseCheck(
    count($requests) === 0,
    'Una ruta inválida no ejecuta peticiones de eliminación.'
);

/*
|--------------------------------------------------------------------------
| Resultado final
|--------------------------------------------------------------------------
*/

fwrite(
    STDOUT,
    "\nOK: {$assertions} comprobaciones de SupabaseClient ejecutadas.\n"
);

if ($failures > 0) {
    fwrite(
        STDERR,
        "ERROR: {$failures} comprobaciones fallaron.\n"
    );

    exit(1);
}

fwrite(
    STDOUT,
    "OK: todas las pruebas de SupabaseClient finalizaron correctamente.\n"
);
