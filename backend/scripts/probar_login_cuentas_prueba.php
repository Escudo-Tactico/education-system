<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\SupabaseClient;
use App\Security\PasswordHasher;

/*
|--------------------------------------------------------------------------
| Cuentas institucionales de prueba
|--------------------------------------------------------------------------
|
| Las contraseñas se obtienen exclusivamente de variables de entorno.
| No colocar contraseñas directamente en este archivo.
|
*/

$cuentas = [
    [
        'id_usuario' => 1,
        'correo' => 'superadmin.prueba@example.test',
        'rol' => 'SUPERADMINISTRADOR',
        'variable' => 'SUPERADMIN_PRUEBA_PASSWORD',
    ],
    [
        'id_usuario' => 7,
        'correo' => 'representante2.prueba@example.test',
        'rol' => 'REPRESENTANTE',
        'variable' => 'REPRESENTANTE2_PRUEBA_PASSWORD',
    ],
    [
        'id_usuario' => 8,
        'correo' => 'representante3.prueba@example.test',
        'rol' => 'REPRESENTANTE',
        'variable' => 'REPRESENTANTE3_PRUEBA_PASSWORD',
    ],
];

/*
|--------------------------------------------------------------------------
| Funciones auxiliares
|--------------------------------------------------------------------------
*/

function comprobar(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

/**
 * Ejecuta una petición de autenticación contra la API PHP local.
 */
function respuestaApi(
    string $url,
    string $correo,
    string $password
): array {
    $ch = curl_init($url);

    if ($ch === false) {
        throw new RuntimeException(
            'No se pudo inicializar la conexión con la API local.'
        );
    }

    try {
        $payload = json_encode(
            [
                'correo' => $correo,
                'password' => $password,
            ],
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);

        $raw = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($raw === false) {
            throw new RuntimeException(
                'No se pudo conectar con la API local: ' . $error
            );
        }

        $data = json_decode($raw, true);

        if (!is_array($data)) {
            throw new RuntimeException(
                'La API no devolvió una respuesta JSON válida.'
            );
        }

        return [
            'status' => $status,
            'data' => $data,
        ];
    } finally {
        curl_close($ch);
    }
}

/**
 * Intenta cerrar una sesión de prueba sin interrumpir
 * la limpieza de las demás sesiones.
 */
function cerrarSesionPrueba(
    SupabaseClient $client,
    ?string &$token,
    string $tipo
): bool {
    if ($token === null || $token === '') {
        return true;
    }

    try {
        $client->clearAccessToken();

        $client->authSignOut($token, 'local');

        $token = null;

        return true;
    } catch (Throwable $e) {
        echo "ADVERTENCIA: no se pudo completar el cierre de sesión ";
        echo "({$tipo}): {$e->getMessage()}\n";

        return false;
    } finally {
        $client->clearAccessToken();
    }
}

/*
|--------------------------------------------------------------------------
| Configuración inicial
|--------------------------------------------------------------------------
*/

$client = SupabaseClient::fromEnv();

comprobar(
    $client !== null,
    'Supabase no está configurado.'
);

comprobar(
    $client->isConfigured(),
    'La configuración de Supabase está incompleta.'
);

comprobar(
    function_exists('curl_init'),
    'PHP cURL no está disponible.'
);

comprobar(
    class_exists(PasswordHasher::class),
    'PasswordHasher no está disponible.'
);

$apiUrl = 'http://127.0.0.1:3000/api/auth/login';

$total = 0;
$aprobadas = 0;
$fallidas = [];
$advertencias = [];

echo "\n========================================\n";
echo "PRUEBAS REALES DE AUTENTICACIÓN\n";
echo "========================================\n";

/*
|--------------------------------------------------------------------------
| Pruebas individuales por cuenta
|--------------------------------------------------------------------------
*/

foreach ($cuentas as $cuenta) {
    $total++;

    echo "\n----------------------------------------\n";
    echo "Cuenta: {$cuenta['correo']}\n";
    echo "Rol esperado: {$cuenta['rol']}\n";
    echo "----------------------------------------\n";

    $password = getenv($cuenta['variable']);

    if (!is_string($password) || $password === '') {
        $fallidas[] = $cuenta['correo']
            . ': falta la contraseña de entorno.';

        echo "ERROR: falta la variable de contraseña.\n";

        continue;
    }

    $tokenDirecto = null;
    $tokenApi = null;

    try {
        /*
        |--------------------------------------------------------------------------
        | PRUEBA 1: autenticación directa contra Supabase Auth
        |--------------------------------------------------------------------------
        */

        $auth = $client->authSignInWithPassword(
            $cuenta['correo'],
            PasswordHasher::toAuthPassword($password)
        );

        comprobar(
            is_array($auth) &&
            ($auth['error'] ?? null) === null &&
            is_array($auth['data'] ?? null),
            'Supabase Auth rechazó las credenciales.'
        );

        $tokenDirecto = (string) (
            $auth['data']['access_token'] ?? ''
        );

        $uuid = (string) (
            $auth['data']['user']['id'] ?? ''
        );

        comprobar(
            $tokenDirecto !== '',
            'Supabase no devolvió access token.'
        );

        comprobar(
            $uuid !== '',
            'Supabase no devolvió UUID.'
        );

        comprobar(
            SupabaseClient::isValidUuid($uuid),
            'Supabase devolvió un UUID inválido.'
        );

        echo "Supabase Auth: CORRECTO.\n";

        /*
        |--------------------------------------------------------------------------
        | PRUEBA 2: consultar perfil institucional usando el JWT
        |--------------------------------------------------------------------------
        */

        $client->setAccessToken($tokenDirecto);

        $perfilRespuesta = $client->select(
            'usuarios',
            'id_usuario,id_rol,correo,estado,auth_user_id',
            [
                'auth_user_id' => 'eq.' . $uuid,
            ],
            [
                'maybeSingle' => true,
            ]
        );

        comprobar(
            ($perfilRespuesta['error'] ?? null) === null,
            'No se pudo consultar el perfil institucional.'
        );

        $perfil = $perfilRespuesta['data'] ?? null;

        comprobar(
            is_array($perfil),
            'No existe perfil institucional asociado.'
        );

        comprobar(
            (int) ($perfil['id_usuario'] ?? 0)
                === $cuenta['id_usuario'],
            'El perfil corresponde a otro usuario.'
        );

        comprobar(
            strtolower(trim((string) ($perfil['correo'] ?? '')))
                === strtolower($cuenta['correo']),
            'El correo institucional no coincide.'
        );

        comprobar(
            (int) ($perfil['estado'] ?? 0) === 1,
            'El perfil institucional está inactivo.'
        );

        comprobar(
            (string) ($perfil['auth_user_id'] ?? '') === $uuid,
            'El UUID institucional no coincide con Supabase Auth.'
        );

        /*
        |--------------------------------------------------------------------------
        | PRUEBA 3: verificar el rol institucional
        |--------------------------------------------------------------------------
        */

        $rolRespuesta = $client->select(
            'roles',
            'id_rol,nombre_rol',
            [
                'id_rol' => 'eq.' . $perfil['id_rol'],
            ],
            [
                'maybeSingle' => true,
            ]
        );

        comprobar(
            ($rolRespuesta['error'] ?? null) === null &&
            is_array($rolRespuesta['data'] ?? null),
            'No se pudo consultar el rol institucional.'
        );

        $rolReal = strtoupper(trim(
            (string) (
                $rolRespuesta['data']['nombre_rol'] ?? ''
            )
        ));

        comprobar(
            $rolReal === $cuenta['rol'],
            'Rol incorrecto: ' . $rolReal
        );

        $client->clearAccessToken();

        echo "Perfil institucional: CORRECTO.\n";
        echo "UUID y rol: CORRECTOS.\n";

        /*
        |--------------------------------------------------------------------------
        | PRUEBA 4: login a través del backend PHP
        |--------------------------------------------------------------------------
        */

        $api = respuestaApi(
            $apiUrl,
            $cuenta['correo'],
            $password
        );

        comprobar(
            $api['status'] === 200,
            'La API respondió HTTP ' . $api['status'] . ': ' .
            (string) (
                $api['data']['mensaje'] ?? 'Error de login.'
            )
        );

        $usuario = $api['data']['usuario'] ?? null;

        comprobar(
            is_array($usuario),
            'La API no devolvió el perfil del usuario.'
        );

        comprobar(
            (int) ($usuario['id_usuario'] ?? 0)
                === $cuenta['id_usuario'],
            'La API devolvió un ID institucional incorrecto.'
        );

        comprobar(
            strtoupper(trim(
                (string) ($usuario['Nombre_rol'] ?? '')
            )) === $cuenta['rol'],
            'La API devolvió un rol incorrecto.'
        );

        comprobar(
            strtolower(trim(
                (string) ($usuario['correo'] ?? '')
            )) === strtolower($cuenta['correo']),
            'La API devolvió un correo incorrecto.'
        );

        comprobar(
            (string) ($usuario['auth_user_id'] ?? '') === $uuid,
            'La API devolvió un UUID diferente.'
        );

        $tokenApi = (string) (
            $api['data']['token'] ?? ''
        );

        comprobar(
            $tokenApi !== '',
            'La API no devolvió token de sesión.'
        );

        echo "API PHP: CORRECTO (HTTP 200).\n";
        echo "Perfil devuelto por la API: CORRECTO.\n";
        echo "RESULTADO: APROBADO.\n";

        $aprobadas++;

    } catch (Throwable $e) {
        $fallidas[] = $cuenta['correo']
            . ': ' . $e->getMessage();

        echo "RESULTADO: FALLIDO.\n";
        echo "Motivo: {$e->getMessage()}\n";

    } finally {
        /*
        |--------------------------------------------------------------------------
        | LIMPIEZA DE SESIONES DE PRUEBA
        |--------------------------------------------------------------------------
        */

        $client->clearAccessToken();

        if (!cerrarSesionPrueba(
            $client,
            $tokenDirecto,
            'Supabase Auth directo'
        )) {
            $advertencias[] = $cuenta['correo']
                . ': revisar cierre de sesión directa.';
        }

        if (!cerrarSesionPrueba(
            $client,
            $tokenApi,
            'API PHP'
        )) {
            $advertencias[] = $cuenta['correo']
                . ': revisar cierre de sesión de API.';
        }

        $client->clearAccessToken();

        unset(
            $password,
            $tokenDirecto,
            $tokenApi,
            $uuid,
            $auth,
            $perfil,
            $perfilRespuesta,
            $rolRespuesta,
            $api,
            $usuario
        );
    }
}

/*
|--------------------------------------------------------------------------
| Resumen final
|--------------------------------------------------------------------------
*/

echo "\n========================================\n";
echo "RESUMEN FINAL\n";
echo "========================================\n";

echo "Cuentas probadas: {$total}\n";
echo "Aprobadas: {$aprobadas}\n";
echo "Fallidas: " . count($fallidas) . "\n";

if ($advertencias !== []) {
    echo "\nADVERTENCIAS DE SESIÓN:\n";

    foreach ($advertencias as $advertencia) {
        echo "- {$advertencia}\n";
    }
}

if ($fallidas !== []) {
    echo "\nDETALLES DE ERRORES:\n";

    foreach ($fallidas as $error) {
        echo "- {$error}\n";
    }

    exit(1);
}

if ($advertencias !== []) {
    echo "\nLAS PRUEBAS PASARON, PERO HAY QUE REVISAR LAS SESIONES.\n";
    exit(1);
}

echo "\nTODAS LAS CUENTAS SUPERARON LAS PRUEBAS.\n";

exit(0);
