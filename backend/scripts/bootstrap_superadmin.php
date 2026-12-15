<?php

declare(strict_types=1);

use App\Config\Env;
use App\Config\SupabaseClient;
use App\Security\PasswordHasher;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Not found\n");
}

require_once dirname(__DIR__) . '/src/bootstrap.php';

$enabled = filter_var(Env::get('SUPABASE_BOOTSTRAP_SUPERADMIN_ENABLED', 'false'), FILTER_VALIDATE_BOOLEAN);
if (!$enabled) {
    fwrite(STDERR, "Bloqueado: habilita SUPABASE_BOOTSTRAP_SUPERADMIN_ENABLED=true solo durante la configuración inicial.\n");
    exit(1);
}

$db = SupabaseClient::fromEnv();
if ($db === null || !$db->isConfigured() || !$db->hasAdminKey()) {
    fwrite(STDERR, "Faltan SUPABASE_URL, SUPABASE_PUBLISHABLE_KEY y SUPABASE_SECRET_KEY en backend/.env.\n");
    exit(1);
}

$email = strtolower(trim((string) Env::get('BOOTSTRAP_SUPERADMIN_EMAIL', '')));
$password = (string) Env::get('BOOTSTRAP_SUPERADMIN_PASSWORD', '');
$nombres = trim((string) Env::get('BOOTSTRAP_SUPERADMIN_NOMBRES', ''));
$apellidos = trim((string) Env::get('BOOTSTRAP_SUPERADMIN_APELLIDOS', ''));
$username = trim((string) Env::get('BOOTSTRAP_SUPERADMIN_NOMBRE_USUARIO', ''));

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12 ||
    strlen($nombres) < 2 || strlen($apellidos) < 2 || strlen($username) < 2) {
    fwrite(STDERR, "Completa email válido, contraseña de 12 caracteres o más, nombres, apellidos y nombre de usuario.\n");
    exit(1);
}

$role = $db->selectPrivileged('roles', 'id_rol,nombre_rol', ['nombre_rol' => 'eq.SUPERADMINISTRADOR'], ['maybeSingle' => true]);
if ($role['error'] !== null || !is_array($role['data'])) {
    fwrite(STDERR, "No se encontró el rol SUPERADMINISTRADOR en public.roles. No se modificó la base de datos.\n");
    exit(1);
}

$existing = $db->selectPrivileged('usuarios', 'id_usuario', ['id_rol' => 'eq.' . $role['data']['id_rol']], ['limit' => 1]);
if ($existing['error'] !== null) {
    fwrite(STDERR, "No se pudo comprobar si ya existe un Superadministrador: {$existing['error']}\n");
    exit(1);
}
if (!empty($existing['data'])) {
    fwrite(STDERR, "Bloqueado: ya existe un perfil con rol SUPERADMINISTRADOR. Este proceso solo se ejecuta una vez.\n");
    exit(1);
}

$passwordAuth = PasswordHasher::toAuthPassword($password);
$auth = $db->authAdminCreateUser($email, $passwordAuth, true);
if ($auth['error'] !== null || !is_array($auth['data'])) {
    fwrite(STDERR, "Supabase Auth no pudo crear la identidad: " . ($auth['error'] ?? 'respuesta inválida') . "\n");
    exit(1);
}
$authUserId = (string) ($auth['data']['id'] ?? $auth['data']['user']['id'] ?? '');
if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $authUserId)) {
    fwrite(STDERR, "Supabase Auth no devolvió un UUID válido. Revisa Auth antes de volver a ejecutar.\n");
    exit(1);
}

$profile = $db->insertPrivileged('usuarios', [
    'id_rol' => (int) $role['data']['id_rol'],
    'nombre_usuario' => $username,
    'correo' => $email,
    'nombres' => $nombres,
    'apellidos' => $apellidos,
    'estado' => 1,
    'auth_user_id' => $authUserId,
]);

if ($profile['error'] !== null || empty($profile['data'][0])) {
    $rollback = $db->authAdminDeleteUser($authUserId);
    if ($rollback['error'] !== null) {
        fwrite(STDERR, "Falló el perfil y también la compensación de Auth. Identidad: {$authUserId}. Error: {$rollback['error']}\n");
    } else {
        fwrite(STDERR, "Falló el perfil institucional; la identidad de Auth fue eliminada como compensación.\n");
    }
    exit(1);
}

echo "Superadministrador inicial creado correctamente. Perfil ID: " . $profile['data'][0]['id_usuario'] . "\n";
echo "IMPORTANTE: deshabilita SUPABASE_BOOTSTRAP_SUPERADMIN_ENABLED y elimina las variables BOOTSTRAP_SUPERADMIN_* del entorno.\n";
