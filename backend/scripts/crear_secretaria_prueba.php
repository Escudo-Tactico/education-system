<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\SupabaseClient;
use App\Security\PasswordHasher;

function detener(string $mensaje): never
{
    fwrite(STDERR, "\nERROR: {$mensaje}\n");
    exit(1);
}

function comprobar(array $respuesta, string $operacion): array
{
    if (($respuesta['error'] ?? null) !== null) {
        detener(
            $operacion . ': ' .
            (string) $respuesta['error'] .
            ' (HTTP ' . ($respuesta['status'] ?? '?') . ')'
        );
    }

    return $respuesta['data'] ?? [];
}

function probarBackend(string $correo, string $password): void
{
    if (!function_exists('curl_init')) {
        echo "BACKEND PHP: NO COMPROBADO (cURL no disponible).\n";
        return;
    }

    $curl = curl_init('http://127.0.0.1:3000/api/auth/login');

    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
        ],
        CURLOPT_POSTFIELDS => json_encode([
            'correo' => $correo,
            'password' => $password,
        ], JSON_THROW_ON_ERROR),
        CURLOPT_TIMEOUT => 20,
    ]);

    $respuesta = curl_exec($curl);
    $error = curl_error($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);

    curl_close($curl);

    if ($respuesta === false) {
        echo "BACKEND PHP: NO COMPROBADO ({$error}).\n";
        return;
    }

    $datos = json_decode($respuesta, true);

    if (
        $status >= 200 &&
        $status < 300 &&
        is_array($datos) &&
        !empty($datos['token'])
    ) {
        echo "BACKEND PHP: CORRECTO (HTTP {$status}).\n";
        return;
    }

    echo "BACKEND PHP: ERROR (HTTP {$status}).\n";

    if (is_array($datos) && isset($datos['mensaje'])) {
        echo "Detalle: {$datos['mensaje']}\n";
    }
}

$correo = 'secretaria.prueba@example.test';
$password = getenv('SECRETARIA_NUEVA_PASSWORD') ?: '';

if (strlen($password) < 12) {
    detener(
        'La contraseña no está disponible o tiene menos de 12 caracteres.'
    );
}

$client = SupabaseClient::fromEnv();

if (!$client || !$client->isConfigured()) {
    detener('Supabase no está configurado correctamente.');
}

if (!$client->hasAdminKey()) {
    detener('Falta la clave administrativa en backend/.env.');
}

echo "\n====================================\n";
echo "CREAR CUENTA DE SECRETARIA\n";
echo "====================================\n";

// 1. Buscar el perfil institucional.

$perfiles = comprobar(
    $client->selectPrivileged(
        'usuarios',
        'id_usuario,correo,auth_user_id,id_rol,estado',
        ['correo' => 'eq.' . $correo],
        ['limit' => 1]
    ),
    'Consultar perfil de Secretaria'
);

$perfil = $perfiles[0] ?? null;

if (!is_array($perfil)) {
    detener('No existe el perfil institucional de Secretaria.');
}

if ((int) $perfil['id_usuario'] !== 3) {
    detener('El perfil encontrado no corresponde al usuario institucional ID 3.');
}

if (strtolower((string) $perfil['correo']) !== $correo) {
    detener('El correo del perfil no coincide.');
}

if ((string) $perfil['estado'] !== '1') {
    detener('El perfil institucional no está activo.');
}

// 2. Verificar el rol.

$roles = comprobar(
    $client->selectPrivileged(
        'roles',
        'id_rol,nombre_rol',
        ['id_rol' => 'eq.' . $perfil['id_rol']],
        ['limit' => 1]
    ),
    'Consultar rol de Secretaria'
);

$rol = strtoupper(trim((string) ($roles[0]['nombre_rol'] ?? '')));

if ($rol !== 'SECRETARIA') {
    detener('El perfil encontrado no tiene el rol SECRETARIA.');
}

if (!empty($perfil['auth_user_id'])) {
    detener(
        'El perfil ya tiene una identidad Auth vinculada. ' .
        'No se creará otra cuenta ni se cambiará su contraseña.'
    );
}

echo "Correo: {$correo}\n";
echo "ID institucional: {$perfil['id_usuario']}\n";
echo "Rol: {$rol}\n";
echo "Estado: ACTIVO\n";
echo "Identidad Auth vinculada: NO\n";

echo "\nSe creará una identidad Auth y se vinculará al perfil ID 3.\n";
echo "Escribe CREAR SECRETARIA para confirmar: ";

$confirmacion = trim((string) fgets(STDIN));

if ($confirmacion !== 'CREAR SECRETARIA') {
    detener('Operación cancelada. No se modificó Supabase.');
}

// 3. Aplicar la transformación académica doble MD5.

$passwordAuth = PasswordHasher::toAuthPassword($password);

// 4. Crear la identidad en Supabase Auth.

$creacion = comprobar(
    $client->authAdminCreateUser(
        $correo,
        $passwordAuth,
        true
    ),
    'Crear identidad Auth de Secretaria'
);

$uuid = (string) (
    $creacion['id']
    ?? $creacion['user']['id']
    ?? ''
);

if ($uuid === '') {
    detener(
        'Supabase creó o respondió sin devolver el UUID esperado. ' .
        'Verifica Authentication > Users antes de volver a ejecutar.'
    );
}

echo "\nIDENTIDAD AUTH CREADA.\n";
echo "UUID generado correctamente.\n";

// 5. Vincular la identidad con el perfil institucional.

try {
    comprobar(
        $client->updatePrivileged(
            'usuarios',
            ['auth_user_id' => $uuid],
            [
                'id_usuario' => 'eq.' . $perfil['id_usuario'],
                'auth_user_id' => 'is.null',
            ]
        ),
        'Vincular identidad Auth al perfil institucional'
    );
} catch (Throwable $e) {
    // Si la vinculación no se completó, intentar eliminar
    // la identidad recién creada para evitar una cuenta huérfana.

    $actual = $client->selectPrivileged(
        'usuarios',
        'id_usuario,auth_user_id',
        ['id_usuario' => 'eq.' . $perfil['id_usuario']],
        ['limit' => 1]
    );

    $uuidVinculado = (string) (
        $actual['data'][0]['auth_user_id'] ?? ''
    );

    if ($uuidVinculado !== $uuid) {
        $client->authAdminDeleteUser($uuid);
    }

    detener('No se pudo completar la vinculación: ' . $e->getMessage());
}

// 6. Verificar el vínculo.

$final = comprobar(
    $client->selectPrivileged(
        'usuarios',
        'id_usuario,correo,auth_user_id,id_rol,estado',
        ['id_usuario' => 'eq.' . $perfil['id_usuario']],
        ['limit' => 1]
    ),
    'Verificar vínculo institucional'
);

if (
    empty($final[0]['auth_user_id']) ||
    (string) $final[0]['auth_user_id'] !== $uuid
) {
    detener(
        'La identidad Auth fue creada, pero no se pudo verificar el vínculo. ' .
        'No vuelvas a ejecutar el script hasta revisar el perfil.'
    );
}

echo "VÍNCULO INSTITUCIONAL: CORRECTO.\n";

// 7. Probar autenticación directa.

$login = comprobar(
    $client->authSignInWithPassword($correo, $passwordAuth),
    'Probar Supabase Auth'
);

if (empty($login['access_token'])) {
    detener(
        'La identidad fue creada y vinculada, pero Supabase Auth no devolvió token.'
    );
}

echo "SUPABASE AUTH: CORRECTO.\n";

// 8. Probar el endpoint real del backend.

probarBackend($correo, $password);

// 9. Finalizar.

putenv('SECRETARIA_NUEVA_PASSWORD');

echo "\n====================================\n";
echo "PROCESO FINALIZADO\n";
echo "====================================\n";
echo "Secretaria conserva su perfil institucional ID 3.\n";
echo "La identidad Auth quedó vinculada.\n";
echo "No se modificaron las otras cuentas.\n";
echo "No se imprimieron contraseñas ni tokens.\n";
