<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\SupabaseClient;
use App\Controllers\AuthController;
use App\Core\Http;
use App\Middlewares\AuthMiddleware;
use App\Security\PasswordHasher;

$assertions = 0;
$failures = 0;
$requests = [];
$scenario = 'success';
$userId = 'c0a80123-4567-489a-8bcd-123456789abc';

function check(bool $condition, string $message): void
{
    global $assertions, $failures;

    $assertions++;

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
) use (&$requests, &$scenario, $userId): array {
    $requests[] = compact('method', 'url', 'body', 'headers');

    if (str_contains($url, '/auth/v1/token?grant_type=password')) {
        if ($scenario === 'bad_credentials') {
            return [
                'data' => ['message' => 'Invalid login credentials'],
                'error' => 'Invalid login credentials',
                'status' => 400,
            ];
        }

        return [
            'data' => [
                'access_token' => 'signed-user-access-token',
                'refresh_token' => 'refresh-token-test',
                'expires_in' => 3600,
                'token_type' => 'bearer',
                'user' => ['id' => $userId],
            ],
            'error' => null,
            'status' => 200,
        ];
    }

    if (
        $url === 'https://project.supabase.co/auth/v1/user'
        && $method === 'GET'
    ) {
        if ($scenario === 'invalid_token') {
            return [
                'data' => null,
                'error' => 'Invalid JWT',
                'status' => 401,
            ];
        }

        if ($scenario === 'auth_unavailable') {
            return [
                'data' => null,
                'error' => 'Auth service unavailable',
                'status' => 503,
            ];
        }

        return [
            'data' => [
                'id' => $userId,
                'email' => 'usuario@escuela.test',
            ],
            'error' => null,
            'status' => 200,
        ];
    }

    if (
        str_contains($url, '/auth/v1/user')
        && $method === 'PUT'
    ) {
        if ($scenario === 'password_update_error') {
            return [
                'data' => null,
                'error' => 'Password update failed',
                'status' => 422,
            ];
        }

        return [
            'data' => ['id' => $userId],
            'error' => null,
            'status' => 200,
        ];
    }

    if (str_contains($url, '/auth/v1/logout')) {
        if ($scenario === 'logout_error') {
            return [
                'data' => null,
                'error' => 'Logout failed',
                'status' => 500,
            ];
        }

        return [
            'data' => [],
            'error' => null,
            'status' => 204,
        ];
    }

    if (str_contains($url, '/rest/v1/usuarios')) {
        if ($scenario === 'profile_error') {
            return [
                'data' => null,
                'error' => 'Database unavailable',
                'status' => 500,
            ];
        }

        if (
            in_array(
                $scenario,
                ['profile_missing', 'reset_profile_missing'],
                true
            )
        ) {
            return [
                'data' => [],
                'error' => null,
                'status' => 200,
            ];
        }

        $estado = $scenario === 'inactive' ? 0 : 1;

        return [
            'data' => [[
                'id_usuario' => 8,
                'id_rol' => 5,
                'nombre_usuario' => 'admin',
                'correo' => 'usuario@escuela.test',
                'nombres' => 'Usuario',
                'apellidos' => 'Prueba',
                'foto_url' => null,
                'estado' => $estado,
                'auth_user_id' => $userId,
            ]],
            'error' => null,
            'status' => 200,
        ];
    }

    if (str_contains($url, '/rest/v1/roles')) {
        if ($scenario === 'role_error') {
            return [
                'data' => null,
                'error' => 'Database unavailable',
                'status' => 500,
            ];
        }

        $nombre = $scenario === 'unknown_role'
            ? 'ROL_DESCONOCIDO'
            : 'SUPERADMINISTRADOR';

        if ($scenario === 'role_missing') {
            return [
                'data' => [],
                'error' => null,
                'status' => 200,
            ];
        }

        return [
            'data' => [[
                'id_rol' => 5,
                'nombre_rol' => $nombre,
            ]],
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

$client = new SupabaseClient(
    'https://project.supabase.co',
    'sb_publishable_test_key',
    $transport
);

check(
    $client->isConfigured(),
    'Cliente configurado con URL y publishable key.'
);

$login = $client->authSignInWithPassword(
    'usuario@escuela.test',
    'ClaveDePrueba'
);

check(
    $login['error'] === null,
    'Login delegado a Supabase Auth.'
);

check(
    ($requests[0]['url'] ?? '') ===
        'https://project.supabase.co/auth/v1/token?grant_type=password',
    'Login usa el endpoint oficial de Auth.'
);

check(
    in_array(
        'apikey: sb_publishable_test_key',
        $requests[0]['headers'] ?? [],
        true
    ),
    'La petición usa publishable key como apikey.'
);

$client->setAccessToken('signed-user-access-token');

$profile = $client->select(
    'usuarios',
    'id_usuario,auth_user_id',
    ['auth_user_id' => 'eq.' . $userId],
    ['maybeSingle' => true]
);

$lastRequest = $requests[array_key_last($requests)];

check(
    $profile['error'] === null
        && ($profile['data']['id_usuario'] ?? null) === 8,
    'La consulta de perfil institucional se procesa.'
);

check(
    in_array(
        'Authorization: Bearer signed-user-access-token',
        $lastRequest['headers'],
        true
    ),
    'PostgREST recibe el JWT del usuario para aplicar RLS.'
);

Http::enableTestMode();

$controller = new AuthController($client);

$loginResponse = $controller->login([
    'body' => [
        'correo' => 'usuario@escuela.test',
        'password' => 'ClaveDePrueba',
    ],
]);

check(
    ($loginResponse['status'] ?? 0) === 200,
    'Permite iniciar sesión con perfil institucional activo.'
);

check(
    ($loginResponse['body']['usuario']['Nombre_rol'] ?? '') ===
        'SUPERADMINISTRADOR',
    'Devuelve el rol consultado en la base de datos.'
);

check(
    ($loginResponse['body']['token'] ?? '') ===
        'signed-user-access-token',
    'Devuelve el JWT emitido por Supabase Auth.'
);

check(
    !isset($loginResponse['body']['refresh_token']),
    'No expone el refresh token en la respuesta del login.'
);

$loginAuthRequest = null;

foreach ($requests as $request) {
    if (
        str_contains(
            $request['url'],
            '/auth/v1/token?grant_type=password'
        )
    ) {
        $loginAuthRequest = json_decode(
            (string) $request['body'],
            true
        );
    }
}

check(
    ($loginAuthRequest['password'] ?? '') ===
        PasswordHasher::toAuthPassword('ClaveDePrueba'),
    'El login envía MD5 doble a Supabase Auth.'
);

check(
    PasswordHasher::toAuthPassword('ClaveDePrueba') ===
        md5(md5('ClaveDePrueba')),
    'El helper calcula MD5 dos veces.'
);

// ---------------------------------------------------------
// Perfil institucional inexistente.
// ---------------------------------------------------------

$scenario = 'profile_missing';
$before = count($requests);

$missingProfile = $controller->login([
    'body' => [
        'correo' => 'usuario@escuela.test',
        'password' => 'ClaveDePrueba',
    ],
]);

check(
    ($missingProfile['status'] ?? 0) === 403,
    'Rechaza una identidad Auth sin perfil institucional.'
);

$cleanupRequests = array_slice($requests, $before);

check(
    (bool) array_filter(
        $cleanupRequests,
        static fn (array $r): bool =>
            str_contains(
                $r['url'],
                '/auth/v1/logout?scope=local'
            )
    ),
    'Revoca la sesión creada cuando no existe perfil institucional.'
);

// ---------------------------------------------------------
// Cuenta institucional inactiva.
// ---------------------------------------------------------

$scenario = 'inactive';
$before = count($requests);

$inactive = $controller->login([
    'body' => [
        'correo' => 'usuario@escuela.test',
        'password' => 'ClaveDePrueba',
    ],
]);

check(
    ($inactive['status'] ?? 0) === 403,
    'Rechaza cuentas institucionales inactivas.'
);

check(
    (bool) array_filter(
        array_slice($requests, $before),
        static fn (array $r): bool =>
            str_contains(
                $r['url'],
                '/auth/v1/logout?scope=local'
            )
    ),
    'Revoca la sesión creada para una cuenta inactiva.'
);

// ---------------------------------------------------------
// Rol institucional inexistente.
// ---------------------------------------------------------

$scenario = 'role_missing';
$before = count($requests);

$missingRole = $controller->login([
    'body' => [
        'correo' => 'usuario@escuela.test',
        'password' => 'ClaveDePrueba',
    ],
]);

check(
    ($missingRole['status'] ?? 0) === 403,
    'Rechaza cuentas sin rol configurado.'
);

check(
    (bool) array_filter(
        array_slice($requests, $before),
        static fn (array $r): bool =>
            str_contains(
                $r['url'],
                '/auth/v1/logout?scope=local'
            )
    ),
    'Revoca la sesión si el rol no está configurado.'
);

// ---------------------------------------------------------
// Rol desconocido.
// ---------------------------------------------------------

$scenario = 'unknown_role';

$unknownRole = $controller->login([
    'body' => [
        'correo' => 'usuario@escuela.test',
        'password' => 'ClaveDePrueba',
    ],
]);

check(
    ($unknownRole['status'] ?? 0) === 403,
    'Rechaza roles que no pertenecen al catálogo institucional.'
);

// ---------------------------------------------------------
// Error al consultar perfil institucional.
// ---------------------------------------------------------

$scenario = 'profile_error';
$before = count($requests);

$profileError = $controller->login([
    'body' => [
        'correo' => 'usuario@escuela.test',
        'password' => 'ClaveDePrueba',
    ],
]);

check(
    ($profileError['status'] ?? 0) === 500,
    'No autoriza el acceso si falla la consulta del perfil.'
);

check(
    (bool) array_filter(
        array_slice($requests, $before),
        static fn (array $r): bool =>
            str_contains(
                $r['url'],
                '/auth/v1/logout?scope=local'
            )
    ),
    'Revoca la sesión si no se puede verificar el perfil.'
);

// ---------------------------------------------------------
// Credenciales incorrectas.
// ---------------------------------------------------------

$scenario = 'bad_credentials';

$badLogin = $controller->login([
    'body' => [
        'correo' => 'usuario@escuela.test',
        'password' => 'incorrecta',
    ],
]);

check(
    ($badLogin['status'] ?? 0) === 401,
    'Devuelve 401 para credenciales incorrectas.'
);

// ---------------------------------------------------------
// Restablecimiento de contraseña.
// ---------------------------------------------------------

$scenario = 'success';

$resetResponse = $controller->restablecerPassword([
    'headers' => [
        'Authorization' => 'Bearer recovery-access-token',
    ],
    'body' => [
        'password' => 'NuevaClaveSegura2026!',
    ],
]);

check(
    ($resetResponse['status'] ?? 0) === 200,
    'Restablece la contraseña con token válido y perfil activo.'
);

check(
    ($resetResponse['body']['sesiones_revocadas'] ?? false) === true,
    'Revoca los refresh tokens de las sesiones anteriores tras cambiar la contraseña.'
);

$resetRequest = null;
$globalLogoutFound = false;

foreach ($requests as $request) {
    if (
        ($request['method'] ?? '') === 'PUT'
        && str_contains($request['url'], '/auth/v1/user')
    ) {
        $resetRequest = json_decode(
            (string) $request['body'],
            true
        );
    }

    if (
        str_contains(
            $request['url'],
            '/auth/v1/logout?scope=global'
        )
    ) {
        $globalLogoutFound = true;
    }
}

check(
    ($resetRequest['password'] ?? '') ===
        PasswordHasher::toAuthPassword('NuevaClaveSegura2026!'),
    'El restablecimiento envía MD5 doble a Supabase Auth.'
);

check(
    $globalLogoutFound,
    'El restablecimiento solicita cierre global de sesiones.'
);

// ---------------------------------------------------------
// Restablecimiento sin perfil institucional.
// ---------------------------------------------------------

$scenario = 'reset_profile_missing';
$before = count($requests);

$resetWithoutProfile = $controller->restablecerPassword([
    'headers' => [
        'Authorization' => 'Bearer recovery-access-token',
    ],
    'body' => [
        'password' => 'OtraClaveSegura2026!',
    ],
]);

check(
    ($resetWithoutProfile['status'] ?? 0) === 403,
    'Impide restablecer contraseñas de identidades sin perfil institucional.'
);

check(
    !array_filter(
        array_slice($requests, $before),
        static fn (array $r): bool =>
            ($r['method'] ?? '') === 'PUT'
            && str_contains($r['url'], '/auth/v1/user')
    ),
    'No actualiza la contraseña cuando falta el perfil.'
);

// ---------------------------------------------------------
// Restablecimiento de cuenta inactiva.
// ---------------------------------------------------------

$scenario = 'inactive';

$resetInactive = $controller->restablecerPassword([
    'headers' => [
        'Authorization' => 'Bearer recovery-access-token',
    ],
    'body' => [
        'password' => 'OtraClaveSegura2026!',
    ],
]);

check(
    ($resetInactive['status'] ?? 0) === 403,
    'Impide restablecer contraseñas de usuarios inactivos.'
);

// ---------------------------------------------------------
// Restablecimiento con JWT inválido.
// ---------------------------------------------------------

$scenario = 'invalid_token';

$resetInvalid = $controller->restablecerPassword([
    'headers' => [
        'Authorization' => 'Bearer token-invalido',
    ],
    'body' => [
        'password' => 'OtraClaveSegura2026!',
    ],
]);

check(
    ($resetInvalid['status'] ?? 0) === 401,
    'Rechaza tokens de recuperación inválidos.'
);

// ---------------------------------------------------------
// Validación de longitud de contraseña.
// ---------------------------------------------------------

$shortPassword = $controller->restablecerPassword([
    'headers' => [
        'Authorization' => 'Bearer recovery-access-token',
    ],
    'body' => [
        'password' => 'corta',
    ],
]);

check(
    ($shortPassword['status'] ?? 0) === 400,
    'Exige al menos 12 caracteres al restablecer contraseña.'
);

// ---------------------------------------------------------
// Middleware de autenticación.
// ---------------------------------------------------------

$middleware = AuthMiddleware::verificarToken($client);

/*
 * El controlador simulado realiza una consulta PostgREST.
 * Esto permite verificar que el JWT sigue disponible durante
 * la ejecución de la ruta protegida.
 */
$next = static function (array $request) use ($client): array {
    $client->select('usuarios', 'id_usuario');

    return [
        'status' => 200,
        'body' => [
            'usuario' => $request['usuario'] ?? null,
        ],
    ];
};

$scenario = 'success';

$response = $middleware([
    'headers' => [
        'Authorization' => 'Bearer signed-user-access-token',
    ],
], $next);

check(
    ($response['status'] ?? 0) === 200,
    'Middleware acepta token validado por Supabase Auth.'
);

check(
    ($response['body']['usuario']['rol'] ?? '') === 'superadmin',
    'Middleware resuelve el rol real SUPERADMINISTRADOR.'
);

// ---------------------------------------------------------
// El JWT debe mantenerse durante las consultas del controlador.
// ---------------------------------------------------------

$lastRequest = $requests[array_key_last($requests)];

check(
    in_array(
        'Authorization: Bearer signed-user-access-token',
        $lastRequest['headers'] ?? [],
        true
    ),
    'Las consultas del controlador utilizan el JWT de la solicitud actual.'
);

// ---------------------------------------------------------
// El JWT debe eliminarse después de una respuesta correcta.
// ---------------------------------------------------------

$client->select('usuarios', 'id_usuario');

$lastRequest = $requests[array_key_last($requests)];

check(
    !array_filter(
        $lastRequest['headers'] ?? [],
        static fn (string $header): bool =>
            str_starts_with($header, 'Authorization:')
    ),
    'El JWT se elimina del cliente después de una respuesta correcta.'
);

// ---------------------------------------------------------
// Normalización y validación de roles.
// ---------------------------------------------------------

check(
    AuthMiddleware::normalizarRol('SUPERADMINISTRADOR') ===
        'superadmin',
    'Normaliza SUPERADMINISTRADOR.'
);

check(
    AuthMiddleware::normalizarRol('Dirección') ===
        'direccion',
    'Normaliza el rol Dirección.'
);

check(
    AuthMiddleware::esRolValido('REPRESENTANTE'),
    'Reconoce roles institucionales permitidos.'
);

check(
    !AuthMiddleware::esRolValido('ADMIN_DESCONOCIDO'),
    'No reconoce roles ajenos al catálogo.'
);

// ---------------------------------------------------------
// Rol desconocido rechazado por el middleware.
// ---------------------------------------------------------

$scenario = 'unknown_role';

$invalidRoleResponse = $middleware([
    'headers' => [
        'Authorization' => 'Bearer signed-user-access-token',
    ],
], $next);

check(
    ($invalidRoleResponse['status'] ?? 0) === 403,
    'Middleware bloquea roles no reconocidos.'
);

// El token no debe permanecer después del rechazo.
$client->select('usuarios', 'id_usuario');

$lastRequest = $requests[array_key_last($requests)];

check(
    !array_filter(
        $lastRequest['headers'] ?? [],
        static fn (string $header): bool =>
            str_starts_with($header, 'Authorization:')
    ),
    'El JWT se elimina después de rechazar un rol no autorizado.'
);

// ---------------------------------------------------------
// JWT inválido.
// ---------------------------------------------------------

$scenario = 'invalid_token';

$invalidTokenResponse = $middleware([
    'headers' => [
        'Authorization' => 'Bearer invalid-token',
    ],
], $next);

check(
    ($invalidTokenResponse['status'] ?? 0) === 401,
    'Middleware rechaza tokens inválidos.'
);

// ---------------------------------------------------------
// Supabase Auth no disponible.
// ---------------------------------------------------------

$scenario = 'auth_unavailable';

$authUnavailableResponse = $middleware([
    'headers' => [
        'Authorization' => 'Bearer signed-user-access-token',
    ],
], $next);

check(
    ($authUnavailableResponse['status'] ?? 0) === 503,
    'Devuelve 503 cuando Supabase Auth no está disponible.'
);

// ---------------------------------------------------------
// Error al consultar perfil desde el middleware.
// ---------------------------------------------------------

$scenario = 'profile_error';

$middlewareProfileError = $middleware([
    'headers' => [
        'Authorization' => 'Bearer signed-user-access-token',
    ],
], $next);

check(
    ($middlewareProfileError['status'] ?? 0) === 502,
    'Devuelve 502 cuando falla la consulta del perfil institucional.'
);

// ---------------------------------------------------------
// Error al consultar el rol desde el middleware.
// ---------------------------------------------------------

$scenario = 'role_error';

$roleErrorResponse = $middleware([
    'headers' => [
        'Authorization' => 'Bearer signed-user-access-token',
    ],
], $next);

check(
    ($roleErrorResponse['status'] ?? 0) === 502,
    'Devuelve 502 cuando falla el servicio de base de datos al consultar el rol.'
);

// ---------------------------------------------------------
// Perfil inactivo rechazado por el middleware.
// ---------------------------------------------------------

$scenario = 'inactive';

$inactiveProfileResponse = $middleware([
    'headers' => [
        'Authorization' => 'Bearer signed-user-access-token',
    ],
], $next);

check(
    ($inactiveProfileResponse['status'] ?? 0) === 403,
    'Middleware rechaza perfiles institucionales inactivos.'
);

// ---------------------------------------------------------
// Rol inexistente rechazado por el middleware.
// ---------------------------------------------------------

$scenario = 'role_missing';

$missingRoleResponse = $middleware([
    'headers' => [
        'Authorization' => 'Bearer signed-user-access-token',
    ],
], $next);

check(
    ($missingRoleResponse['status'] ?? 0) === 403,
    'Middleware rechaza perfiles sin rol institucional configurado.'
);

// ---------------------------------------------------------
// Token residual eliminado antes de una nueva solicitud.
// ---------------------------------------------------------

$scenario = 'success';

$client->setAccessToken('token-residual-anterior');

$denied = $middleware([
    'headers' => [],
], $next);

check(
    ($denied['status'] ?? 0) === 401,
    'Rechaza solicitudes sin Bearer token.'
);

$client->select('usuarios', 'id_usuario');

$lastRequest = $requests[array_key_last($requests)];

check(
    !array_filter(
        $lastRequest['headers'] ?? [],
        static fn (string $header): bool =>
            str_starts_with($header, 'Authorization:')
    ),
    'Elimina el token residual antes de validar una nueva solicitud.'
);

// ---------------------------------------------------------
// El JWT debe limpiarse cuando el controlador lanza excepción.
// ---------------------------------------------------------

$throwingNext = static function (array $request): array {
    throw new RuntimeException(
        'Excepción simulada del controlador.'
    );
};

$exceptionCaught = false;

try {
    $middleware([
        'headers' => [
            'Authorization' => 'Bearer signed-user-access-token',
        ],
    ], $throwingNext);
} catch (RuntimeException $e) {
    $exceptionCaught = $e->getMessage() ===
        'Excepción simulada del controlador.';
}

check(
    $exceptionCaught,
    'La excepción del controlador se propaga sin ser ocultada por el middleware.'
);

$client->select('usuarios', 'id_usuario');

$lastRequest = $requests[array_key_last($requests)];

check(
    !array_filter(
        $lastRequest['headers'] ?? [],
        static fn (string $header): bool =>
            str_starts_with($header, 'Authorization:')
    ),
    'El JWT se elimina incluso cuando el controlador lanza una excepción.'
);

// ---------------------------------------------------------
// Auditoría de permisos por rol.
// Superadministrador no hereda permisos de otros módulos.
// ---------------------------------------------------------

$permitirSuperadmin = AuthMiddleware::permitirRoles('superadmin');
$permitirDirector = AuthMiddleware::permitirRoles('direccion', 'director');
$permitirSecretaria = AuthMiddleware::permitirRoles('secretaria');
$permitirDocente = AuthMiddleware::permitirRoles('docente');
$permitirRepresentante = AuthMiddleware::permitirRoles('representante');

$usuarioSuperadmin = [
    'usuario' => [
        'Nombre_rol' => 'SUPERADMINISTRADOR',
        'rol' => 'superadmin',
    ],
];

$usuarioDirector = [
    'usuario' => [
        'Nombre_rol' => 'DIRECCION',
        'rol' => 'direccion',
    ],
];

$nextPermisos = static fn (array $request): array => [
    'status' => 200,
    'body' => [
        'acceso' => true,
    ],
];

check(
    ($permitirSuperadmin(
        $usuarioSuperadmin,
        $nextPermisos
    )['status'] ?? 0) === 200,
    'Superadministrador accede a su propio módulo.'
);

check(
    ($permitirDirector(
        $usuarioSuperadmin,
        $nextPermisos
    )['status'] ?? 0) === 403,
    'Superadministrador no accede al módulo de Dirección.'
);

check(
    ($permitirSecretaria(
        $usuarioSuperadmin,
        $nextPermisos
    )['status'] ?? 0) === 403,
    'Superadministrador no accede al módulo de Secretaría.'
);

check(
    ($permitirDocente(
        $usuarioSuperadmin,
        $nextPermisos
    )['status'] ?? 0) === 403,
    'Superadministrador no accede al módulo Docente.'
);

check(
    ($permitirRepresentante(
        $usuarioSuperadmin,
        $nextPermisos
    )['status'] ?? 0) === 403,
    'Superadministrador no accede al módulo Representante.'
);

check(
    ($permitirDirector(
        $usuarioDirector,
        $nextPermisos
    )['status'] ?? 0) === 200,
    'Director conserva el acceso a su propio módulo.'
);

// ---------------------------------------------------------
// Logout.
// ---------------------------------------------------------

$scenario = 'success';

$noLogoutToken = $controller->logout([
    'headers' => [],
]);

check(
    ($noLogoutToken['status'] ?? 0) === 401,
    'Logout exige un token Bearer.'
);

$logout = $controller->logout([
    'headers' => [
        'Authorization' => 'Bearer signed-user-access-token',
    ],
]);

check(
    ($logout['status'] ?? 0) === 200,
    'Logout cierra la sesión local en Supabase Auth.'
);

check(
    (bool) array_filter(
        $requests,
        static fn (array $r): bool =>
            str_contains(
                $r['url'],
                '/auth/v1/logout?scope=local'
            )
    ),
    'Logout utiliza el alcance local.'
);

// ---------------------------------------------------------
// Validación del alcance de logout.
// ---------------------------------------------------------

$invalidScope = $client->authSignOut(
    'signed-user-access-token',
    'invalid'
);

check(
    ($invalidScope['status'] ?? 0) === 400,
    'El cliente rechaza alcances de cierre de sesión no permitidos.'
);

// ---------------------------------------------------------
// Resultado de las pruebas.
// ---------------------------------------------------------

Http::disableTestMode();

if ($failures > 0) {
    fwrite(
        STDERR,
        "\nResultado: {$failures} fallos de {$assertions} comprobaciones.\n"
    );

    exit(1);
}

echo "OK: {$assertions} comprobaciones completadas.\n";
