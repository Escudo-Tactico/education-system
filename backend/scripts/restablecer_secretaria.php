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

// =====================================================
// CONFIGURACIÓN
// =====================================================

$correo = strtolower(trim(
    getenv('SECRETARIA_CORREO') ?: ''
));

$password = getenv('SECRETARIA_NUEVA_PASSWORD') ?: '';

if ($correo === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
    detener(
        'Define SECRETARIA_CORREO con el correo institucional real.'
    );
}

if (strlen($password) < 12) {
    detener(
        'SECRETARIA_NUEVA_PASSWORD debe tener al menos 12 caracteres.'
    );
}

// =====================================================
// CONEXIÓN SUPABASE
// =====================================================

$client = SupabaseClient::fromEnv();

if (!$client || !$client->isConfigured()) {
    detener('Supabase no está configurado correctamente.');
}

if (!$client->hasAdminKey()) {
    detener('Falta la clave administrativa en backend/.env.');
}

// =====================================================
// 1. BUSCAR PERFIL INSTITUCIONAL
// =====================================================

$perfiles = comprobar(
    $client->selectPrivileged(
        'usuarios',
        'id_usuario,correo,auth_user_id,id_rol,estado',
        ['correo' => 'eq.' . $correo],
        ['limit' => 2]
    ),
    'Consultar perfil de Secretaría'
);

if (count($perfiles) !== 1) {
    detener(
        'Se esperaba exactamente un perfil para ese correo. ' .
        'Perfiles encontrados: ' . count($perfiles)
    );
}

$perfil = $perfiles[0];

if (strtolower(trim((string) $perfil['correo'])) !== $correo) {
    detener('El correo del perfil no coincide.');
}

if ((string) $perfil['estado'] !== '1') {
    detener('El perfil institucional de Secretaría no está activo.');
}

if (empty($perfil['auth_user_id'])) {
    detener(
        'El perfil no tiene una identidad Auth vinculada. ' .
        'No se creará otra cuenta automáticamente.'
    );
}

// =====================================================
// 2. VERIFICAR ROL SECRETARIA
// =====================================================

$roles = comprobar(
    $client->selectPrivileged(
        'roles',
        'id_rol,nombre_rol',
        ['id_rol' => 'eq.' . $perfil['id_rol']],
        ['limit' => 1]
    ),
    'Consultar rol institucional'
);

$rol = strtoupper(trim(
    (string) ($roles[0]['nombre_rol'] ?? '')
));

if ($rol !== 'SECRETARIA') {
    detener(
        'El perfil encontrado no tiene el rol SECRETARIA. ' .
        'Rol encontrado: ' . ($rol ?: 'no identificado')
    );
}

$uuid = (string) $perfil['auth_user_id'];

echo "\n====================================\n";
echo "RESTABLECER CUENTA DE SECRETARIA\n";
echo "====================================\n";
echo "Correo: {$correo}\n";
echo "ID institucional: {$perfil['id_usuario']}\n";
echo "Rol: {$rol}\n";
echo "Identidad Auth vinculada: SI\n";

echo "\nSe actualizará únicamente la contraseña de esta identidad.\n";
echo "El perfil institucional y su UUID se conservarán.\n";

echo "\nEscribe RESTABLECER SECRETARIA para confirmar: ";

$confirmacion = trim((string) fgets(STDIN));

if ($confirmacion !== 'RESTABLECER SECRETARIA') {
    detener('Operación cancelada. No se modificó la contraseña.');
}

// =====================================================
// 3. TRANSFORMACIÓN DE CONTRASEÑA DEL PROYECTO
// =====================================================

$passwordAuth = PasswordHasher::toAuthPassword($password);

// =====================================================
// 4. ACTUALIZAR CONTRASEÑA EN SUPABASE AUTH
// =====================================================

comprobar(
    $client->authAdminUpdateUserPassword($uuid, $passwordAuth),
    'Actualizar contraseña de Secretaría'
);

echo "\nCONTRASEÑA ACTUALIZADA EN SUPABASE AUTH.\n";

// =====================================================
// 5. PROBAR AUTENTICACIÓN DIRECTA
// =====================================================

$login = comprobar(
    $client->authSignInWithPassword($correo, $passwordAuth),
    'Probar autenticación de Secretaría'
);

if (empty($login['access_token'])) {
    detener('Supabase no devolvió un token de autenticación.');
}

echo "SUPABASE AUTH: CORRECTO.\n";
echo "JWT generado: SI (no se imprimirá).\n";

// =====================================================
// 6. PROBAR LOGIN DEL BACKEND PHP
// =====================================================

probarBackend($correo, $password);

// =====================================================
// 7. VERIFICAR QUE EL PERFIL CONSERVA SU VÍNCULO
// =====================================================

$final = comprobar(
    $client->selectPrivileged(
        'usuarios',
        'id_usuario,correo,auth_user_id,id_rol,estado',
        ['id_usuario' => 'eq.' . $perfil['id_usuario']],
        ['limit' => 1]
    ),
    'Verificar perfil final'
);

if (
    empty($final[0]['auth_user_id']) ||
    (string) $final[0]['auth_user_id'] !== $uuid ||
    (string) $final[0]['id_rol'] !== (string) $perfil['id_rol'] ||
    (string) $final[0]['estado'] !== '1'
) {
    detener(
        'El perfil o su vinculación institucional cambió inesperadamente.'
    );
}

putenv('SECRETARIA_NUEVA_PASSWORD');

echo "\n====================================\n";
echo "PROCESO FINALIZADO\n";
echo "====================================\n";
echo "Cuenta de Secretaría verificada.\n";
echo "Perfil institucional conservado.\n";
echo "UUID de Auth conservado.\n";
echo "No se modificaron las otras cuentas.\n";
echo "No se imprimieron contraseñas ni tokens.\n";
