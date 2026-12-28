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

function exigir(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        detener($mensaje);
    }
}

/**
 * Cuentas de prueba que se crearán.
 * Las contraseñas se reciben exclusivamente mediante variables de entorno.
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

$client = SupabaseClient::fromEnv();

exigir($client !== null, 'Supabase no está configurado.');
exigir($client->isConfigured(), 'Configuración de Supabase incompleta.');
exigir($client->hasAdminKey(), 'Falta SUPABASE_SECRET_KEY o SUPABASE_SERVICE_ROLE_KEY.');
exigir(function_exists('curl_init'), 'La extensión PHP cURL no está disponible.');

if (!class_exists(PasswordHasher::class)) {
    detener('No se encontró PasswordHasher.');
}

// 1. Validar contraseñas antes de modificar nada.
foreach ($cuentas as &$cuenta) {
    $password = getenv($cuenta['variable']);

    exigir(
        is_string($password) && strlen($password) >= 12,
        'La variable ' . $cuenta['variable'] .
        ' no existe o contiene una contraseña de menos de 12 caracteres.'
    );

    $cuenta['password_auth'] = PasswordHasher::toAuthPassword($password);
    unset($password);
}
unset($cuenta);

// 2. Comprobar todos los perfiles institucionales.
echo "\n========================================\n";
echo "VALIDACIÓN DE PERFILES INSTITUCIONALES\n";
echo "========================================\n";

foreach ($cuentas as &$cuenta) {
    $perfiles = comprobar(
        $client->selectPrivileged(
            'usuarios',
            'id_usuario,correo,auth_user_id,id_rol,estado',
            ['id_usuario' => 'eq.' . $cuenta['id_usuario']],
            ['limit' => 1]
        ),
        'Consultar perfil ' . $cuenta['id_usuario']
    );

    $perfil = $perfiles[0] ?? null;

    exigir(is_array($perfil), 'No existe el perfil ID ' . $cuenta['id_usuario'] . '.');

    exigir(
        strtolower(trim((string) $perfil['correo'])) === $cuenta['correo'],
        'El correo del perfil ID ' . $cuenta['id_usuario'] . ' no coincide.'
    );

    exigir(
        (string) $perfil['estado'] === '1',
        'El perfil ID ' . $cuenta['id_usuario'] . ' no está activo.'
    );

    exigir(
        empty($perfil['auth_user_id']),
        'El perfil ID ' . $cuenta['id_usuario'] . ' ya tiene una identidad Auth vinculada. No se modificará.'
    );

    $roles = comprobar(
        $client->selectPrivileged(
            'roles',
            'id_rol,nombre_rol',
            ['id_rol' => 'eq.' . $perfil['id_rol']],
            ['limit' => 1]
        ),
        'Consultar rol del perfil ' . $cuenta['id_usuario']
    );

    $rolReal = strtoupper(trim((string) ($roles[0]['nombre_rol'] ?? '')));

    exigir(
        $rolReal === $cuenta['rol'],
        'El perfil ID ' . $cuenta['id_usuario'] .
        ' no tiene el rol esperado. Encontrado: ' . $rolReal
    );

    $cuenta['id_rol'] = $perfil['id_rol'];

    echo "Perfil {$cuenta['id_usuario']}: CORRECTO ({$cuenta['rol']}).\n";
}
unset($cuenta);

// 3. Confirmación explícita.
echo "\n========================================\n";
echo "CREACIÓN DE IDENTIDADES SUPABASE AUTH\n";
echo "========================================\n";

foreach ($cuentas as $cuenta) {
    echo "- {$cuenta['correo']} ({$cuenta['rol']})\n";
}

echo "\nSe crearán tres identidades nuevas con correo confirmado.\n";
echo "Se vincularán a sus perfiles institucionales correspondientes.\n";
echo "No se modificarán otras cuentas.\n";

echo "\nEscribe CREAR Y VINCULAR CUENTAS para continuar: ";

$confirmacion = trim((string) fgets(STDIN));

if ($confirmacion !== 'CREAR Y VINCULAR CUENTAS') {
    detener('Operación cancelada. No se realizaron modificaciones.');
}

// 4. Crear identidades y vincular perfiles.
$creados = [];
$vinculados = [];

try {
    foreach ($cuentas as $cuenta) {
        echo "\nProcesando {$cuenta['correo']}...\n";

        // Crear identidad en Supabase Auth.
        $respuesta = $client->authAdminCreateUser(
            $cuenta['correo'],
            $cuenta['password_auth'],
            true
        );

        $usuarioAuth = comprobar(
            $respuesta,
            'Crear identidad Auth de ' . $cuenta['correo']
        );

        $uuid = trim((string) ($usuarioAuth['id'] ?? ''));

        exigir(
            $uuid !== '',
            'Supabase no devolvió el UUID de ' . $cuenta['correo']
        );

        exigir(
            strtolower(trim((string) ($usuarioAuth['email'] ?? ''))) === $cuenta['correo'],
            'El correo devuelto por Supabase no coincide con el solicitado.'
        );

        $creados[] = [
            'id_usuario' => $cuenta['id_usuario'],
            'correo' => $cuenta['correo'],
            'uuid' => $uuid,
        ];

        echo "Identidad Auth creada correctamente.\n";

        // Vincular únicamente si el perfil sigue sin UUID.
        $actualizados = comprobar(
            $client->updatePrivileged(
                'usuarios',
                ['auth_user_id' => $uuid],
                [
                    'id_usuario' => 'eq.' . $cuenta['id_usuario'],
                    'correo' => 'eq.' . $cuenta['correo'],
                    'auth_user_id' => 'is.null',
                ]
            ),
            'Vincular perfil institucional ' . $cuenta['id_usuario']
        );

        exigir(
            count($actualizados) === 1,
            'No se pudo confirmar el vínculo del perfil ' . $cuenta['id_usuario'] .
            '. Se iniciará la reversión.'
        );

        $vinculados[] = [
            'id_usuario' => $cuenta['id_usuario'],
            'uuid' => $uuid,
        ];

        echo "Perfil institucional vinculado correctamente.\n";
    }

    // 5. Verificar los tres vínculos.
    echo "\nVerificando vínculos finales...\n";

    foreach ($cuentas as $cuenta) {
        $perfilFinal = comprobar(
            $client->selectPrivileged(
                'usuarios',
                'id_usuario,correo,auth_user_id,estado',
                ['id_usuario' => 'eq.' . $cuenta['id_usuario']],
                ['limit' => 1]
            ),
            'Verificación final del perfil ' . $cuenta['id_usuario']
        );

        $fila = $perfilFinal[0] ?? null;

        exigir(
            is_array($fila) &&
            strtolower(trim((string) $fila['correo'])) === $cuenta['correo'] &&
            !empty($fila['auth_user_id']),
            'Falló la verificación del perfil ' . $cuenta['id_usuario']
        );

        $uuidEsperado = null;

        foreach ($creados as $creado) {
            if ($creado['id_usuario'] === $cuenta['id_usuario']) {
                $uuidEsperado = $creado['uuid'];
                break;
            }
        }

        exigir(
            $uuidEsperado !== null &&
            (string) $fila['auth_user_id'] === $uuidEsperado,
            'El UUID final no coincide para el perfil ' . $cuenta['id_usuario']
        );

        echo "Perfil {$cuenta['id_usuario']}: VERIFICADO.\n";
    }

} catch (Throwable $e) {
    fwrite(STDERR, "\nFALLO: {$e->getMessage()}\n");
    fwrite(STDERR, "Intentando revertir únicamente los cambios de esta ejecución...\n");

    // Revertir solamente los vínculos creados por este script.
    foreach (array_reverse($vinculados) as $vinculo) {
        $resultado = $client->updatePrivileged(
            'usuarios',
            ['auth_user_id' => null],
            [
                'id_usuario' => 'eq.' . $vinculo['id_usuario'],
                'auth_user_id' => 'eq.' . $vinculo['uuid'],
            ]
        );

        if (($resultado['error'] ?? null) !== null) {
            fwrite(STDERR, "ADVERTENCIA: no se pudo revertir un vínculo.\n");
        }
    }

    // Eliminar exclusivamente las identidades creadas en esta ejecución.
    foreach (array_reverse($creados) as $creado) {
        $resultado = $client->authAdminDeleteUser($creado['uuid']);

        if (($resultado['error'] ?? null) !== null) {
            fwrite(STDERR, "ADVERTENCIA: no se pudo eliminar una identidad Auth creada.\n");
        }
    }

    detener('La operación no terminó correctamente. Revisa las advertencias de reversión.');
}

// 6. Limpiar variables de entorno del proceso.
foreach ($cuentas as $cuenta) {
    putenv($cuenta['variable']);
}

echo "\n========================================\n";
echo "PROCESO FINALIZADO CORRECTAMENTE\n";
echo "========================================\n";
echo "Tres identidades Auth creadas.\n";
echo "Tres perfiles institucionales vinculados.\n";
echo "Los tres UUID fueron verificados.\n";
echo "No se modificaron las demás cuentas.\n";
echo "No se imprimieron contraseñas ni tokens.\n";
