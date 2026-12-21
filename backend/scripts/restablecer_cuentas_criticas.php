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

    $datos = $respuesta['data'] ?? [];

    return is_array($datos) ? $datos : [];
}

function solicitarPassword(string $correo): string
{
    echo "\nIntroduce la NUEVA contraseña para {$correo}: ";
    $password = trim((string) fgets(STDIN));

    if (strlen($password) < 12) {
        detener('La contraseña debe tener al menos 12 caracteres.');
    }

    return $password;
}

function probarApi(string $correo, string $password): bool
{
    if (!function_exists('curl_init')) {
        echo "API PHP: NO COMPROBADA (cURL no disponible).\n";
        return false;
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
        echo "API PHP: ERROR DE CONEXIÓN ({$error}).\n";
        return false;
    }

    $datos = json_decode($respuesta, true);

    if (
        $status >= 200 &&
        $status < 300 &&
        is_array($datos) &&
        !empty($datos['token'])
    ) {
        echo "API PHP: CORRECTO (HTTP {$status}).\n";
        return true;
    }

    echo "API PHP: ERROR (HTTP {$status}).\n";

    if (is_array($datos) && isset($datos['mensaje'])) {
        echo "Detalle: {$datos['mensaje']}\n";
    }

    return false;
}

$cuentas = [
    [
        'correo' => 'superadmin.prueba@example.test',
        'id_usuario' => '1',
        'rol' => 'SUPERADMINISTRADOR',
        'nombre' => 'Superadministrador',
    ],
    [
        'correo' => 'representante2.prueba@example.test',
        'id_usuario' => '7',
        'rol' => 'REPRESENTANTE',
        'nombre' => 'Representante 2',
    ],
    [
        'correo' => 'representante3.prueba@example.test',
        'id_usuario' => '8',
        'rol' => 'REPRESENTANTE',
        'nombre' => 'Representante 3',
    ],
];

echo "\n============================================\n";
echo "REPARACIÓN DE CUENTAS DE PRUEBA\n";
echo "============================================\n";

$client = SupabaseClient::fromEnv();

if (!$client || !$client->isConfigured()) {
    detener('Supabase no está configurado correctamente.');
}

if (!$client->hasAdminKey()) {
    detener('Falta SUPABASE_SECRET_KEY o SUPABASE_SERVICE_ROLE_KEY en backend/.env.');
}

if (!function_exists('curl_init')) {
    detener('La extensión PHP cURL no está disponible.');
}

// 1. Solicitar las tres contraseñas.
$passwords = [];

foreach ($cuentas as $cuenta) {
    $passwords[$cuenta['correo']] = solicitarPassword($cuenta['correo']);
}

// 2. Validar todas las cuentas antes de modificar alguna.
echo "\nVALIDANDO PERFILES INSTITUCIONALES...\n";

$perfilesValidados = [];

foreach ($cuentas as $cuenta) {
    $correo = $cuenta['correo'];

    $perfiles = comprobar(
        $client->selectPrivileged(
            'usuarios',
            'id_usuario,correo,auth_user_id,id_rol,estado',
            ['correo' => 'eq.' . $correo],
            ['limit' => 2]
        ),
        'Consultar perfil de ' . $correo
    );

    if (count($perfiles) !== 1) {
        detener("Se esperaba exactamente un perfil para {$correo}.");
    }

    $perfil = $perfiles[0];

    if ((string) $perfil['id_usuario'] !== $cuenta['id_usuario']) {
        detener("El ID institucional no coincide para {$correo}.");
    }

    if (strtolower((string) $perfil['correo']) !== $correo) {
        detener("El correo institucional no coincide para {$correo}.");
    }

    if ((string) $perfil['estado'] !== '1') {
        detener("El perfil de {$correo} no está activo.");
    }

    if (empty($perfil['auth_user_id'])) {
        detener("La cuenta {$correo} no tiene UUID de Supabase Auth.");
    }

    $roles = comprobar(
        $client->selectPrivileged(
            'roles',
            'id_rol,nombre_rol',
            ['id_rol' => 'eq.' . $perfil['id_rol']],
            ['limit' => 1]
        ),
        'Consultar rol de ' . $correo
    );

    $rolReal = strtoupper(trim((string) ($roles[0]['nombre_rol'] ?? '')));

    if ($rolReal !== $cuenta['rol']) {
        detener(
            "Rol incorrecto para {$correo}. " .
            "Esperado: {$cuenta['rol']}; encontrado: {$rolReal}."
        );
    }

    $uuid = (string) $perfil['auth_user_id'];

    if (!preg_match(
        '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
        $uuid
    )) {
        detener("UUID de Auth no válido para {$correo}.");
    }

    $perfilesValidados[$correo] = [
        'id_usuario' => $perfil['id_usuario'],
        'auth_user_id' => $uuid,
        'rol' => $rolReal,
    ];

    echo "CORRECTO: {$cuenta['nombre']} | Perfil {$perfil['id_usuario']} | {$rolReal}\n";
}

// 3. Confirmación global.
echo "\n============================================\n";
echo "SE ACTUALIZARÁN TRES CONTRASEÑAS.\n";
echo "Los perfiles, roles y UUID se conservarán.\n";
echo "============================================\n";
echo "Escribe RESTABLECER LAS TRES CUENTAS para continuar: ";

$confirmacion = trim((string) fgets(STDIN));

if ($confirmacion !== 'RESTABLECER LAS TRES CUENTAS') {
    detener('Operación cancelada. No se modificó ninguna contraseña.');
}

// 4. Restablecer y comprobar cada cuenta.
$resultados = [];

foreach ($cuentas as $cuenta) {
    $correo = $cuenta['correo'];
    $uuid = $perfilesValidados[$correo]['auth_user_id'];
    $password = $passwords[$correo];

    echo "\n--------------------------------------------\n";
    echo "PROCESANDO: {$correo}\n";
    echo "--------------------------------------------\n";

    // Mantener compatibilidad con el login actual del proyecto.
    $passwordAuth = PasswordHasher::toAuthPassword($password);

    // Actualizar únicamente la contraseña de la identidad Auth.
    comprobar(
        $client->authAdminUpdateUserPassword($uuid, $passwordAuth),
        'Actualizar contraseña de ' . $correo
    );

    echo "CONTRASEÑA EN SUPABASE AUTH: ACTUALIZADA.\n";

    // Probar autenticación directa contra Supabase.
    $login = comprobar(
        $client->authSignInWithPassword($correo, $passwordAuth),
        'Probar Supabase Auth de ' . $correo
    );

    if (empty($login['access_token'])) {
        detener("Supabase no devolvió token para {$correo}.");
    }

    echo "SUPABASE AUTH: CORRECTO.\n";

    // Probar el login real del backend PHP.
    $apiCorrecta = probarApi($correo, $password);

    // Verificar que el perfil conserva el mismo UUID.
    $final = comprobar(
        $client->selectPrivileged(
            'usuarios',
            'id_usuario,correo,auth_user_id,estado',
            ['id_usuario' => 'eq.' . $perfilesValidados[$correo]['id_usuario']],
            ['limit' => 1]
        ),
        'Verificar perfil final de ' . $correo
    );

    if (
        count($final) !== 1 ||
        (string) $final[0]['auth_user_id'] !== $uuid ||
        (string) $final[0]['estado'] !== '1'
    ) {
        detener("El perfil o UUID de {$correo} cambió inesperadamente.");
    }

    echo "PERFIL INSTITUCIONAL: CORRECTO.\n";
    echo "UUID ORIGINAL: CONSERVADO.\n";

    $resultados[$correo] = [
        'auth' => true,
        'api' => $apiCorrecta,
        'perfil' => true,
    ];

    // Liberar referencias a las credenciales de esta cuenta.
    unset($passwordAuth, $password, $login);
}

// 5. Resumen.
echo "\n============================================\n";
echo "RESUMEN DE LA OPERACIÓN\n";
echo "============================================\n";

foreach ($resultados as $correo => $resultado) {
    echo "\n{$correo}\n";
    echo "Supabase Auth: CORRECTO\n";
    echo "Perfil institucional: CORRECTO\n";
    echo "API PHP: " . ($resultado['api'] ? 'CORRECTO' : 'PENDIENTE') . "\n";
}

echo "\nLas tres contraseñas fueron actualizadas.\n";
echo "No se modificaron roles, perfiles ni UUID.\n";
echo "No se imprimieron contraseñas ni tokens.\n";
echo "============================================\n";

unset($passwords);
