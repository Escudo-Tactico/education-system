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
$scenario = 'normal';
$token = 'jwt-superadmin-test';

function verify(bool $condition, string $message): void
{
    global $checks, $failures;

    $checks++;

    if (!$condition) {
        $failures++;
        fwrite(STDERR, "[FAIL] {$message}\n");
    } else {
        echo "[OK] {$message}\n";
    }
}

$transport = function (
    string $method,
    string $url,
    ?string $body,
    array $headers
) use (&$requests, &$scenario, $authId): array {
    $requests[] = compact('method', 'url', 'body', 'headers');

    /*
     * Roles
     */
    if (str_contains($url, '/rest/v1/roles')) {
        if (
            $scenario === 'error_rol_actual'
            && str_contains($url, 'id_rol=eq.4')
        ) {
            return [
                'data' => [],
                'error' => 'Error consultando rol actual',
                'status' => 500,
            ];
        }

        if (
            $scenario === 'error_rol_destino'
            && str_contains($url, 'id_rol=eq.6')
        ) {
            return [
                'data' => [],
                'error' => 'Error consultando rol destino',
                'status' => 500,
            ];
        }

        $roles = [
            4 => 'REPRESENTANTE',
            5 => 'SUPERADMINISTRADOR',
            6 => 'DOCENTE',
        ];

        foreach ($roles as $id => $nombre) {
            if (str_contains($url, 'id_rol=eq.' . $id)) {
                return [
                    'data' => [[
                        'id_rol' => $id,
                        'nombre_rol' => $nombre,
                    ]],
                    'error' => null,
                    'status' => 200,
                ];
            }
        }

        return ['data' => [], 'error' => null, 'status' => 200];
    }

    /*
     * Usuarios
     */
    if (str_contains($url, '/rest/v1/usuarios')) {
        if ($method === 'GET') {
            if (str_contains($url, 'id_usuario=eq.88')) {
                if ($scenario === 'error_usuario') {
                    return [
                        'data' => [],
                        'error' => 'Error consultando usuario',
                        'status' => 500,
                    ];
                }

                if ($scenario === 'usuario_inexistente') {
                    return [
                        'data' => [],
                        'error' => null,
                        'status' => 200,
                    ];
                }

                return [
                    'data' => [[
                        'id_usuario' => 88,
                        'id_rol' => 4,
                        'estado' => 1,
                    ]],
                    'error' => null,
                    'status' => 200,
                ];
            }

            return ['data' => [], 'error' => null, 'status' => 200];
        }

        if ($method === 'POST') {
            /*
             * Simula que Auth creó la identidad, pero falló
             * la inserción del perfil institucional.
             */
            if ($scenario === 'error_rollback_auth') {
                return [
                    'data' => [],
                    'error' => 'Error insertando perfil institucional',
                    'status' => 500,
                ];
            }

            $decoded = json_decode((string) $body, true);
            $row = $decoded[0] ?? [];

            return [
                'data' => [array_merge(['id_usuario' => 77], $row)],
                'error' => null,
                'status' => 201,
            ];
        }

        if ($method === 'PATCH') {
            return [
                'data' => [[
                    'id_usuario' => 88,
                    'id_rol' => 4,
                    'estado' => 1,
                ]],
                'error' => null,
                'status' => 200,
            ];
        }
    }

    /*
     * Auth Admin: creación de identidad.
     */
    if (
        str_contains($url, '/auth/v1/admin/users')
        && $method === 'POST'
    ) {
        return [
            'data' => [
                'id' => $authId,
                'email' => 'representante@escuela.test',
            ],
            'error' => null,
            'status' => 200,
        ];
    }

    /*
     * Auth Admin: compensación mediante eliminación.
     */
    if (
        str_contains($url, '/auth/v1/admin/users/')
        && $method === 'DELETE'
    ) {
        if ($scenario === 'error_rollback_auth') {
            return [
                'data' => [],
                'error' => 'No se pudo eliminar identidad',
                'status' => 500,
            ];
        }

        return [
            'data' => [],
            'error' => null,
            'status' => 200,
        ];
    }

    /*
     * Galería
     */
    if (str_contains($url, '/rest/v1/galeria')) {
        if ($method === 'GET') {
            return [
                'data' => [[
                    'id_foto' => 9,
                    'id_usuario' => 44,
                    'ruta_imagen' => '44/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.jpg',
                ]],
                'error' => null,
                'status' => 200,
            ];
        }

        if ($method === 'PATCH') {
            return [
                'data' => [[
                    'id_foto' => 9,
                    'id_usuario' => 44,
                    'titulo' => 'Fotografía actualizada',
                ]],
                'error' => null,
                'status' => 200,
            ];
        }

        if ($method === 'DELETE') {
            if ($scenario === 'error_eliminar_fila_galeria') {
                return [
                    'data' => [],
                    'error' => 'Error eliminando fila',
                    'status' => 500,
                ];
            }

            return [
                'data' => [],
                'error' => null,
                'status' => 204,
            ];
        }
    }

    /*
     * Información institucional
     */
    if (str_contains($url, '/rest/v1/informacion_institucional')) {
        if ($method === 'POST') {
            $decoded = json_decode((string) $body, true);
            $row = $decoded[0] ?? [];

            return [
                'data' => [array_merge(['id_informacion' => 3], $row)],
                'error' => null,
                'status' => 201,
            ];
        }

        if ($method === 'PATCH') {
            if ($scenario === 'informacion_inexistente') {
                return [
                    'data' => [],
                    'error' => null,
                    'status' => 200,
                ];
            }

            return [
                'data' => [[
                    'id_informacion' => 3,
                    'id_usuario' => 44,
                    'mision' => 'Misión actualizada',
                    'vision' => 'Visión actualizada',
                ]],
                'error' => null,
                'status' => 200,
            ];
        }
    }

    /*
     * Turnos
     */
    if (str_contains($url, '/rest/v1/turnos')) {
        if ($method === 'PATCH') {
            if ($scenario === 'turno_inexistente') {
                return [
                    'data' => [],
                    'error' => null,
                    'status' => 200,
                ];
            }

            return [
                'data' => [[
                    'id_turno' => 2,
                    'nombre_turno' => 'Mañana',
                    'hora_inicio' => '07:00:00',
                    'hora_fin' => '12:00:00',
                ]],
                'error' => null,
                'status' => 200,
            ];
        }
    }

    /*
     * Períodos
     */
    if (str_contains($url, '/rest/v1/periodos_academicos')) {
        if ($method === 'POST') {
            if ($scenario === 'periodo_duplicado') {
                return [
                    'data' => [],
                    'error' => '23505 duplicate key value violates unique constraint',
                    'status' => 409,
                ];
            }

            $decoded = json_decode((string) $body, true);
            $row = $decoded[0] ?? [];

            return [
                'data' => [array_merge(['id_periodo' => 12], $row)],
                'error' => null,
                'status' => 201,
            ];
        }
    }

    /*
     * Storage
     */
    if (
        str_contains($url, '/storage/v1/object/')
        && $method === 'DELETE'
    ) {
        if ($scenario === 'error_storage') {
            return [
                'data' => [],
                'error' => 'Storage unavailable',
                'status' => 500,
            ];
        }

        if ($scenario === 'storage_404') {
            return [
                'data' => [],
                'error' => 'Object not found',
                'status' => 404,
            ];
        }

        return [
            'data' => [],
            'error' => null,
            'status' => 200,
        ];
    }

    return ['data' => [], 'error' => null, 'status' => 200];
};

$client = new SupabaseClient(
    'https://project.supabase.co',
    'sb_publishable_test_key',
    $transport,
    'sb_secret_test_key'
);

verify(
    $client->hasAdminKey(),
    'El cliente reconoce una clave administrativa separada.'
);

$client->setAccessToken($token);

$controller = new SuperadminController($client);

Http::enableTestMode();

/*
|--------------------------------------------------------------------------
| 1. CREACIÓN DE USUARIO
|--------------------------------------------------------------------------
*/

$created = $controller->crearUsuario([
    'body' => [
        'nombres' => 'Ana María',
        'apellidos' => 'Pérez Díaz',
        'nombre_usuario' => 'ana.perez',
        'correo' => ' REPRESENTANTE@ESCUELA.TEST ',
        'password' => 'ClaveSegura2026!',
        'id_rol' => 4,
    ],
]);

verify(($created['status'] ?? 0) === 201, 'Crea identidad y perfil institucional de representante.');
verify(($created['body']['usuario']['id_usuario'] ?? 0) === 77, 'Devuelve el perfil creado.');
verify(($created['body']['usuario']['nombre_rol'] ?? '') === 'REPRESENTANTE', 'Devuelve el rol real asignado.');

$authRequest = null;
$profileRequest = null;

foreach ($requests as $request) {
    if (
        str_contains($request['url'], '/auth/v1/admin/users')
        && $request['method'] === 'POST'
    ) {
        $authRequest = $request;
    }

    if (
        str_contains($request['url'], '/rest/v1/usuarios')
        && $request['method'] === 'POST'
    ) {
        $profileRequest = $request;
    }
}

verify($authRequest !== null, 'Se invoca Auth Admin API para crear la identidad.');

$authPayload = json_decode((string) ($authRequest['body'] ?? ''), true) ?? [];

verify(
    ($authPayload['password'] ?? '') === PasswordHasher::toAuthPassword('ClaveSegura2026!'),
    'El alta administrativa conserva el mecanismo de contraseña configurado.'
);

verify(
    in_array('apikey: sb_secret_test_key', $authRequest['headers'] ?? [], true),
    'La clave secreta se envía en el encabezado apikey de Auth Admin.'
);

verify(
    !array_filter(
        $authRequest['headers'] ?? [],
        static fn (string $header): bool => str_starts_with($header, 'Authorization:')
    ),
    'La clave secreta no se trata como un JWT Bearer.'
);

$profile = json_decode((string) ($profileRequest['body'] ?? ''), true)[0] ?? [];

verify(($profile['auth_user_id'] ?? '') === $authId, 'El perfil queda enlazado con auth_user_id.');
verify(
    isset($profile['nombres'], $profile['apellidos'])
    && !isset($profile['contrasena'], $profile['password']),
    'El perfil no almacena contraseñas.'
);

$denied = $controller->crearUsuario([
    'body' => [
        'nombres' => 'Admin',
        'apellidos' => 'Sistema',
        'nombre_usuario' => 'nuevo.admin',
        'correo' => 'nuevo.admin@escuela.test',
        'password' => 'ClaveSegura2026!',
        'id_rol' => 5,
    ],
]);

verify(($denied['status'] ?? 0) === 403, 'Bloquea la creación de Superadministradores desde el alta ordinaria.');

/*
|--------------------------------------------------------------------------
| 2. COMPENSACIÓN DE AUTH
|--------------------------------------------------------------------------
|
| El escenario provoca dos errores:
| - Falla la inserción del perfil institucional.
| - Falla la eliminación compensatoria de la identidad Auth.
|
*/

$scenario = 'error_rollback_auth';
$requests = [];

$result = $controller->crearUsuario([
    'body' => [
        'nombres' => 'Carlos',
        'apellidos' => 'Prueba',
        'nombre_usuario' => 'carlos.prueba',
        'correo' => 'carlos.prueba@escuela.test',
        'password' => 'ClaveSegura2026!',
        'id_rol' => 4,
    ],
]);

verify(
    ($result['status'] ?? 0) === 500,
    'Devuelve error controlado si falla la creación del perfil.'
);

$authRollbackRequests = array_values(array_filter(
    $requests,
    static fn (array $request): bool =>
        str_contains($request['url'], '/auth/v1/admin/users/')
        && $request['method'] === 'DELETE'
));

verify(
    count($authRollbackRequests) === 1,
    'Intenta compensar la identidad Auth cuando falla el perfil.'
);

verify(
    count(array_filter(
        $requests,
        static fn (array $request): bool =>
            str_contains($request['url'], '/rest/v1/usuarios')
            && $request['method'] === 'POST'
    )) === 1,
    'Intenta insertar el perfil antes de ejecutar la compensación.'
);

$scenario = 'normal';

/*
|--------------------------------------------------------------------------
| 3. ACTUALIZACIÓN DE USUARIOS
|--------------------------------------------------------------------------
*/

$requests = [];
$scenario = 'error_rol_actual';

$result = $controller->actualizarUsuario([
    'params' => ['id' => 88],
    'usuario' => ['id_usuario' => 1],
    'body' => ['nombres' => 'Nombre actualizado'],
]);

verify(($result['status'] ?? 0) === 503, 'Bloquea la actualización si falla la consulta del rol actual.');

verify(
    !array_filter(
        $requests,
        static fn (array $request): bool =>
            $request['method'] === 'PATCH'
            && str_contains($request['url'], '/rest/v1/usuarios')
    ),
    'No modifica usuarios cuando no puede verificar el rol actual.'
);

$requests = [];
$scenario = 'error_usuario';

$result = $controller->actualizarUsuario([
    'params' => ['id' => 88],
    'usuario' => ['id_usuario' => 1],
    'body' => ['nombres' => 'Nombre actualizado'],
]);

verify(($result['status'] ?? 0) === 500, 'Distingue un error de base de datos de un usuario inexistente.');

$requests = [];
$scenario = 'usuario_inexistente';

$result = $controller->actualizarUsuario([
    'params' => ['id' => 88],
    'usuario' => ['id_usuario' => 1],
    'body' => ['nombres' => 'Nombre actualizado'],
]);

verify(($result['status'] ?? 0) === 404, 'Devuelve 404 cuando el usuario no existe.');

$requests = [];
$scenario = 'error_rol_destino';

$result = $controller->actualizarUsuario([
    'params' => ['id' => 88],
    'usuario' => ['id_usuario' => 1],
    'body' => ['id_rol' => 6],
]);

verify(($result['status'] ?? 0) === 503, 'Bloquea la asignación cuando falla la consulta del rol destino.');

verify(
    !array_filter(
        $requests,
        static fn (array $request): bool =>
            $request['method'] === 'PATCH'
            && str_contains($request['url'], '/rest/v1/usuarios')
    ),
    'No modifica el usuario si no puede verificar el rol destino.'
);

$scenario = 'normal';
$requests = [];

$result = $controller->actualizarUsuario([
    'params' => ['id' => 88],
    'usuario' => ['id_usuario' => 1],
    'body' => ['id_rol' => 5],
]);

verify(($result['status'] ?? 0) === 403, 'Impide asignar el rol Superadministrador a otro usuario.');

$requests = [];

$result = $controller->actualizarUsuario([
    'params' => ['id' => 88],
    'usuario' => ['id_usuario' => 88],
    'body' => ['id_rol' => 6],
]);

verify(($result['status'] ?? 0) === 403, 'Impide cambiar el rol de la propia cuenta.');

$requests = [];

$result = $controller->actualizarUsuario([
    'params' => ['id' => 88],
    'usuario' => ['id_usuario' => 88],
    'body' => ['estado' => 0],
]);

verify(($result['status'] ?? 0) === 403, 'Impide cambiar el estado de la propia cuenta.');

/*
|--------------------------------------------------------------------------
| 4. PROPIETARIO DE FOTOGRAFÍAS
|--------------------------------------------------------------------------
*/

$requests = [];
$scenario = 'normal';

$result = $controller->guardarFotoGaleria([
    'params' => [],
    'usuario' => ['id_usuario' => 1],
    'body' => [
        'id_foto' => 9,
        'titulo' => 'Fotografía actualizada',
        'descripcion' => 'Descripción de prueba',
        'estado' => true,
    ],
]);

verify(($result['status'] ?? 0) === 200, 'Permite actualizar una fotografía existente.');

$galleryUpdate = null;

foreach ($requests as $request) {
    if (
        str_contains($request['url'], '/rest/v1/galeria')
        && $request['method'] === 'PATCH'
    ) {
        $galleryUpdate = $request;
        break;
    }
}

$galleryPayload = json_decode((string) ($galleryUpdate['body'] ?? ''), true) ?? [];

verify($galleryUpdate !== null, 'La actualización de galería utiliza una operación PATCH.');
verify(
    !array_key_exists('id_usuario', $galleryPayload),
    'La edición de una fotografía no modifica su propietario original.'
);

/*
|--------------------------------------------------------------------------
| 5. ELIMINACIÓN DE FOTOGRAFÍAS Y STORAGE
|--------------------------------------------------------------------------
*/

$requests = [];
$scenario = 'error_storage';

$result = $controller->eliminarFotoGaleria([
    'params' => ['id' => 9],
    'usuario' => ['id_usuario' => 1],
]);

verify(($result['status'] ?? 0) === 502, 'No elimina el registro si falla Storage.');

verify(
    !array_filter(
        $requests,
        static fn (array $request): bool =>
            str_contains($request['url'], '/rest/v1/galeria')
            && $request['method'] === 'DELETE'
    ),
    'Conserva la fila de galería cuando no puede borrar el archivo.'
);

$requests = [];
$scenario = 'normal';

$result = $controller->eliminarFotoGaleria([
    'params' => ['id' => 9],
    'usuario' => ['id_usuario' => 1],
]);

verify(($result['status'] ?? 0) === 200, 'Permite eliminar una fotografía cuando Storage responde correctamente.');
verify(($result['body']['archivo_eliminado'] ?? false) === true, 'Confirma la eliminación del objeto de Storage.');

$storageDelete = null;
$databaseDelete = null;

foreach ($requests as $request) {
    if (
        str_contains($request['url'], '/rest/v1/galeria')
        && $request['method'] === 'DELETE'
    ) {
        $databaseDelete = $request;
    }

    if (
        str_contains($request['url'], '/storage/v1/object/')
        && $request['method'] === 'DELETE'
    ) {
        $storageDelete = $request;
    }
}

verify($databaseDelete !== null, 'Elimina el registro de la fotografía de la base de datos.');
verify($storageDelete !== null, 'Solicita la eliminación del archivo en Storage.');

verify(
    in_array('Authorization: Bearer ' . $token, $storageDelete['headers'] ?? [], true),
    'La eliminación de Storage utiliza el JWT del usuario autenticado.'
);

verify(
    in_array('apikey: sb_publishable_test_key', $storageDelete['headers'] ?? [], true),
    'La eliminación de Storage no utiliza la clave administrativa.'
);

/*
 * Archivo inexistente: el borrado se considera idempotente.
 */
$requests = [];
$scenario = 'storage_404';

$result = $controller->eliminarFotoGaleria([
    'params' => ['id' => 9],
    'usuario' => ['id_usuario' => 1],
]);

verify(
    ($result['status'] ?? 0) === 200,
    'Permite completar la eliminación cuando el archivo ya no existe en Storage.'
);

/*
 * Si se borra Storage pero falla la eliminación de la fila,
 * la operación informa que puede reintentarse.
 */
$requests = [];
$scenario = 'error_eliminar_fila_galeria';

$result = $controller->eliminarFotoGaleria([
    'params' => ['id' => 9],
    'usuario' => ['id_usuario' => 1],
]);

verify(
    ($result['status'] ?? 0) === 500,
    'Informa cuando Storage se eliminó pero falló la eliminación del registro.'
);

/*
|--------------------------------------------------------------------------
| 6. INFORMACIÓN INSTITUCIONAL
|--------------------------------------------------------------------------
*/

$requests = [];
$scenario = 'normal';

$result = $controller->guardarInformacionInstitucional([
    'usuario' => ['id_usuario' => 1],
    'body' => [
        'mision' => 'Misión institucional',
        'vision' => 'Visión institucional',
    ],
]);

verify(($result['status'] ?? 0) === 201, 'Crea información institucional.');

$infoInsert = null;

foreach ($requests as $request) {
    if (
        str_contains($request['url'], '/rest/v1/informacion_institucional')
        && $request['method'] === 'POST'
    ) {
        $infoInsert = $request;
    }
}

$infoPayload = json_decode((string) ($infoInsert['body'] ?? ''), true)[0] ?? [];

verify(
    ($infoPayload['id_usuario'] ?? null) === 1,
    'La creación institucional asigna como propietario al usuario autenticado.'
);

$requests = [];

$result = $controller->guardarInformacionInstitucional([
    'usuario' => ['id_usuario' => 1],
    'body' => [
        'id_informacion' => 3,
        'mision' => 'Misión actualizada',
        'vision' => 'Visión actualizada',
    ],
]);

verify(($result['status'] ?? 0) === 200, 'Actualiza información institucional existente.');

$infoUpdate = null;

foreach ($requests as $request) {
    if (
        str_contains($request['url'], '/rest/v1/informacion_institucional')
        && $request['method'] === 'PATCH'
    ) {
        $infoUpdate = $request;
    }
}

$infoUpdatePayload = json_decode((string) ($infoUpdate['body'] ?? ''), true) ?? [];

verify(
    !array_key_exists('id_usuario', $infoUpdatePayload),
    'La actualización institucional no sobrescribe el propietario original.'
);

$requests = [];

$result = $controller->guardarInformacionInstitucional([
    'usuario' => ['id_usuario' => 1],
    'body' => [
        'id_informacion' => -3,
        'mision' => 'Misión actualizada',
        'vision' => 'Visión actualizada',
    ],
]);

verify(($result['status'] ?? 0) === 400, 'Rechaza identificadores institucionales negativos.');

$scenario = 'informacion_inexistente';

$result = $controller->guardarInformacionInstitucional([
    'usuario' => ['id_usuario' => 1],
    'body' => [
        'id_informacion' => 999,
        'mision' => 'Misión actualizada',
        'vision' => 'Visión actualizada',
    ],
]);

verify(($result['status'] ?? 0) === 404, 'Devuelve 404 al actualizar información institucional inexistente.');

/*
|--------------------------------------------------------------------------
| 7. ACTUALIZACIÓN DE HORARIOS
|--------------------------------------------------------------------------
*/

$scenario = 'normal';

$result = $controller->actualizarHorario([
    'params' => ['id' => 2],
    'body' => [
        'nombre_turno' => 'Mañana',
        'hora_inicio' => '07:00:30',
        'hora_fin' => '12:00:00',
    ],
]);

verify(($result['status'] ?? 0) === 200, 'Acepta un horario válido con segundos.');

$result = $controller->actualizarHorario([
    'params' => ['id' => 2],
    'body' => [
        'nombre_turno' => 'Mañana',
        'hora_inicio' => '07:00:30',
        'hora_fin' => '07:00:20',
    ],
]);

verify(($result['status'] ?? 0) === 400, 'Rechaza un horario cuya hora final es anterior al inicio por segundos.');

$scenario = 'turno_inexistente';

$result = $controller->actualizarHorario([
    'params' => ['id' => 2],
    'body' => [
        'nombre_turno' => 'Mañana',
        'hora_inicio' => '07:00',
        'hora_fin' => '12:00',
    ],
]);

verify(($result['status'] ?? 0) === 404, 'Devuelve 404 al actualizar un turno inexistente.');

/*
|--------------------------------------------------------------------------
| 8. CREACIÓN DE PERÍODOS
|--------------------------------------------------------------------------
*/

$scenario = 'normal';

$result = $controller->crearPeriodo([
    'body' => [
        'nombre_periodo' => '2026-2027',
        'fecha_inicio' => '2026-09-01',
        'fecha_fin' => '2027-07-15',
        'estado' => true,
    ],
]);

verify(($result['status'] ?? 0) === 201, 'Crea un período académico válido.');

$periodoInsert = null;

foreach ($requests as $request) {
    if (
        str_contains($request['url'], '/rest/v1/periodos_academicos')
        && $request['method'] === 'POST'
    ) {
        $periodoInsert = $request;
    }
}

$periodoPayload = json_decode((string) ($periodoInsert['body'] ?? ''), true)[0] ?? [];

verify(
    ($periodoPayload['estado'] ?? null) === true,
    'Guarda el estado booleano validado del período.'
);

$result = $controller->crearPeriodo([
    'body' => [
        'nombre_periodo' => '2027-2028',
        'fecha_inicio' => '2027-09-01',
        'fecha_fin' => '2028-07-15',
        'estado' => 'cualquier-cosa',
    ],
]);

verify(($result['status'] ?? 0) === 400, 'Rechaza estados de período desconocidos.');

$scenario = 'periodo_duplicado';

$result = $controller->crearPeriodo([
    'body' => [
        'nombre_periodo' => '2026-2027',
        'fecha_inicio' => '2026-09-01',
        'fecha_fin' => '2027-07-15',
        'estado' => true,
    ],
]);

verify(($result['status'] ?? 0) === 409, 'Devuelve 409 cuando la base de datos detecta un período duplicado.');

/*
|--------------------------------------------------------------------------
| FINALIZACIÓN
|--------------------------------------------------------------------------
*/

Http::disableTestMode();

if ($failures > 0) {
    fwrite(
        STDERR,
        "\nResultado: {$failures} fallos de {$checks} comprobaciones.\n"
    );

    exit(1);
}

echo "\nOK: {$checks} comprobaciones de Superadministrador completadas.\n";
