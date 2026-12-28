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

    if ($status >= 200 && $status < 300 &&
        is_array($datos) && !empty($datos['token'])) {
        echo "BACKEND PHP: CORRECTO (HTTP {$status}).\n";
        return;
    }

    echo "BACKEND PHP: ERROR (HTTP {$status}).\n";

    if (is_array($datos) && isset($datos['mensaje'])) {
        echo "Detalle: {$datos['mensaje']}\n";
    }
}

$correo = 'docente2.prueba@example.test';
$password = getenv('DOCENTE2_NUEVA_PASSWORD') ?: '';

if (strlen($password) < 12) {
    detener('La contraseña no está disponible o tiene menos de 12 caracteres.');
}

$client = SupabaseClient::fromEnv();

if (!$client || !$client->isConfigured()) {
    detener('Supabase no está configurado correctamente.');
}

if (!$client->hasAdminKey()) {
    detener('Falta la clave administrativa en backend/.env.');
}

// 1. Buscar el perfil por correo.
$perfiles = comprobar(
    $client->selectPrivileged(
        'usuarios',
        'id_usuario,correo,auth_user_id,id_rol,estado',
        ['correo' => 'eq.' . $correo],
        ['limit' => 1]
    ),
    'Consultar perfil de Docente 2'
);

$perfil = $perfiles[0] ?? null;

if (!is_array($perfil)) {
    detener('No existe el perfil institucional de Docente 2.');
}

if (strtolower((string) $perfil['correo']) !== $correo) {
    detener('El correo del perfil no coincide.');
}

if ((string) $perfil['estado'] !== '1') {
    detener('El perfil institucional no está activo.');
}

if (empty($perfil['auth_user_id'])) {
    detener('El perfil no tiene una identidad Auth vinculada.');
}

// 2. Verificar que realmente sea DOCENTE.
$roles = comprobar(
    $client->selectPrivileged(
        'roles',
        'id_rol,nombre_rol',
        ['id_rol' => 'eq.' . $perfil['id_rol']],
        ['limit' => 1]
    ),
    'Consultar rol'
);

$rol = strtoupper(trim((string) ($roles[0]['nombre_rol'] ?? '')));

if ($rol !== 'DOCENTE') {
    detener('El perfil encontrado no tiene el rol DOCENTE.');
}

$uuid = (string) $perfil['auth_user_id'];

echo "\n====================================\n";
echo "RESTABLECER DOCENTE 2\n";
echo "====================================\n";
echo "Correo: {$correo}\n";
echo "ID institucional: {$perfil['id_usuario']}\n";
echo "Rol: {$rol}\n";
echo "Identidad Auth vinculada: SI\n";

echo "\nSe actualizará únicamente la contraseña de esta identidad.\n";
echo "Escribe RESTABLECER DOCENTE 2 para confirmar: ";

$confirmacion = trim((string) fgets(STDIN));

if ($confirmacion !== 'RESTABLECER DOCENTE 2') {
    detener('Operación cancelada. No se modificó la contraseña.');
}

// 3. Aplicar la transformación académica doble MD5.
$passwordAuth = PasswordHasher::toAuthPassword($password);

// 4. Actualizar la contraseña en Supabase Auth.
comprobar(
    $client->authAdminUpdateUserPassword($uuid, $passwordAuth),
    'Actualizar contraseña de Docente 2'
);

echo "\nCONTRASEÑA ACTUALIZADA EN SUPABASE AUTH.\n";

// 5. Probar autenticación directa.
$login = comprobar(
    $client->authSignInWithPassword($correo, $passwordAuth),
    'Probar Supabase Auth'
);

if (empty($login['access_token'])) {
    detener('Supabase no devolvió un token de autenticación.');
}

echo "SUPABASE AUTH: CORRECTO.\n";

// 6. Probar el endpoint real del backend.
probarBackend($correo, $password);

// 7. Verificar que el perfil conserva su vínculo.
$final = comprobar(
    $client->selectPrivileged(
        'usuarios',
        'id_usuario,correo,auth_user_id,estado',
        ['id_usuario' => 'eq.' . $perfil['id_usuario']],
        ['limit' => 1]
    ),
    'Verificar perfil final'
);

if (
    empty($final[0]['auth_user_id']) ||
    (string) $final[0]['auth_user_id'] !== $uuid
) {
    detener('El vínculo institucional cambió inesperadamente.');
}

putenv('DOCENTE2_NUEVA_PASSWORD');

echo "\n====================================\n";
echo "PROCESO FINALIZADO\n";
echo "====================================\n";
echo "Docente 2 conserva su perfil y UUID.\n";
echo "No se modificaron las otras cuentas.\n";
echo "No se imprimieron contraseñas ni tokens.\n";