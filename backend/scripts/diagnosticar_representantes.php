<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\SupabaseClient;

$correos = [
    'representante2.prueba@example.test',
    'representante3.prueba@example.test',
];

function consultar(array $respuesta, string $operacion): array
{
    if (($respuesta['error'] ?? null) !== null) {
        throw new RuntimeException(
            $operacion . ': ' . $respuesta['error'] .
            ' (HTTP ' . ($respuesta['status'] ?? '?') . ')'
        );
    }

    return $respuesta['data'] ?? [];
}

function llamarApi(string $metodo, string $ruta, ?string $token = null): array
{
    $curl = curl_init('http://127.0.0.1:3000' . $ruta);

    $headers = [
        'Accept: application/json',
        'Content-Type: application/json',
    ];

    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }

    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $metodo,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 30,
    ]);

    $respuesta = curl_exec($curl);
    $error = curl_error($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);

    curl_close($curl);

    if ($respuesta === false) {
        throw new RuntimeException('Error cURL: ' . $error);
    }

    $datos = json_decode($respuesta, true);

    return [
        'status' => $status,
        'data' => is_array($datos) ? $datos : [],
        'raw' => $respuesta,
    ];
}

function probarCuenta(
    SupabaseClient $client,
    string $correo
): void {
    echo "\n============================================\n";
    echo "CUENTA: {$correo}\n";
    echo "============================================\n";

    $password = readline('Introduce la contraseña: ');

    try {
        // 1. Comprobar perfil institucional.
        $perfiles = consultar(
            $client->selectPrivileged(
                'usuarios',
                'id_usuario,correo,id_rol,estado,auth_user_id',
                ['correo' => 'eq.' . $correo],
                ['limit' => 1]
            ),
            'Consultar usuario'
        );

        $perfil = $perfiles[0] ?? null;

        if (!$perfil) {
            throw new RuntimeException('No existe el usuario institucional.');
        }

        echo "\nPERFIL INSTITUCIONAL: CORRECTO\n";
        echo "ID usuario: {$perfil['id_usuario']}\n";
        echo "Estado: {$perfil['estado']}\n";
        echo "UUID Auth: " .
            (!empty($perfil['auth_user_id']) ? 'VINCULADO' : 'NO VINCULADO') .
            "\n";

        // 2. Comprobar registro de representante.
        $representantes = consultar(
            $client->selectPrivileged(
                'representantes',
                'id_representante,id_usuario',
                ['id_usuario' => 'eq.' . $perfil['id_usuario']],
                ['limit' => 1]
            ),
            'Consultar representante'
        );

        $representante = $representantes[0] ?? null;

        if (!$representante) {
            echo "REGISTRO REPRESENTANTES: AUSENTE\n";
        } else {
            echo "REGISTRO REPRESENTANTES: CORRECTO\n";
            echo "ID representante: {$representante['id_representante']}\n";

            // 3. Consultar vínculos.
            $vinculos = consultar(
                $client->selectPrivileged(
                    'estudiante_representante',
                    'id_estudiante_representante,id_estudiante,id_representante',
                    [
                        'id_representante' =>
                            'eq.' . $representante['id_representante']
                    ]
                ),
                'Consultar vínculos'
            );

            echo "VÍNCULOS CON ESTUDIANTES: " . count($vinculos) . "\n";

            foreach ($vinculos as $vinculo) {
                echo "- Estudiante ID: {$vinculo['id_estudiante']}\n";
            }
        }


        // La petición anterior es solo una comprobación de conectividad.
        // El inicio de sesión real se hace con la contraseña suministrada.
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
            CURLOPT_TIMEOUT => 30,
        ]);

        $respuesta = curl_exec($curl);
        $error = curl_error($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        if ($respuesta === false) {
            throw new RuntimeException('Error de conexión: ' . $error);
        }

        $datos = json_decode($respuesta, true);

        if ($status !== 200 || empty($datos['token'])) {
            throw new RuntimeException(
                "Login fallido HTTP {$status}: {$respuesta}"
            );
        }

        $token = $datos['token'];

        echo "\nLOGIN: CORRECTO\n";

        // 5. Consultar resumen.
        $resumen = llamarApi(
            'GET',
            '/api/representante/resumen',
            $token
        );

        echo "\nRESUMEN HTTP: {$resumen['status']}\n";

        if ($resumen['status'] !== 200) {
            echo "RESPUESTA DEL SERVIDOR:\n";
            echo $resumen['raw'] . "\n";
        } else {
            echo "ESTUDIANTES: " .
                count($resumen['data']['estudiantes'] ?? []) . "\n";

            echo "REPORTES: " .
                count($resumen['data']['reportes'] ?? []) . "\n";
        }

        echo "\nDIAGNÓSTICO FINALIZADO.\n";

    } catch (Throwable $e) {
        echo "\nERROR: " . $e->getMessage() . "\n";
    } finally {
        $password = null;
    }
}

if (!function_exists('curl_init')) {
    fwrite(STDERR, "ERROR: La extensión cURL no está habilitada.\n");
    exit(1);
}

$client = SupabaseClient::fromEnv();

if (!$client || !$client->isConfigured() || !$client->hasAdminKey()) {
    fwrite(STDERR, "ERROR: Supabase requiere configuración administrativa.\n");
    exit(1);
}

foreach ($correos as $correo) {
    probarCuenta($client, $correo);
}

echo "\n============================================\n";
echo "DIAGNÓSTICO TERMINADO\n";
echo "No se modificaron registros de Supabase.\n";
echo "============================================\n";
