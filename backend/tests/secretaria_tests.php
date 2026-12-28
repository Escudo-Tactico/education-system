<?php

declare(strict_types=1);

use App\Config\SupabaseClient;
use App\Controllers\SecretariaController;
use App\Core\Http;

require_once __DIR__ . '/../src/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Esta suite solo puede ejecutarse desde CLI.\n");
    exit(1);
}

$checks = 0;
$failures = 0;

function verificarSecretaria(
    bool $condicion,
    string $mensaje
): void {
    global $checks, $failures;

    $checks++;

    if ($condicion) {
        echo "[OK] {$mensaje}\n";
        return;
    }

    $failures++;
    echo "[ERROR] {$mensaje}\n";
}

function estadoRespuestaSecretaria(array $respuesta): int
{
    return (int) (
        $respuesta['status']
        ?? $respuesta['statusCode']
        ?? 0
    );
}

function crearPdfTemporalSecretaria(): string
{
    $ruta = tempnam(sys_get_temp_dir(), 'recaudo_test_');

    if ($ruta === false) {
        throw new RuntimeException('No se pudo crear archivo temporal.');
    }

    $contenido = "%PDF-1.4\n"
        . "1 0 obj\n"
        . "<< /Type /Catalog >>\n"
        . "endobj\n"
        . "trailer\n"
        . "<< /Root 1 0 R >>\n"
        . "%%EOF\n";

    file_put_contents($ruta, $contenido);

    return $ruta;
}

function crearArchivoTemporalSecretaria(int $bytes): string
{
    $ruta = tempnam(sys_get_temp_dir(), 'recaudo_size_');

    if ($ruta === false) {
        throw new RuntimeException('No se pudo crear archivo temporal.');
    }

    $handle = fopen($ruta, 'wb');

    if ($handle === false) {
        throw new RuntimeException('No se pudo abrir archivo temporal.');
    }

    ftruncate($handle, $bytes);
    fclose($handle);

    return $ruta;
}


/**
 * Entorno simulado de Supabase.
 *
 * Permite probar:
 * - Vinculación de representantes.
 * - Gestión de secciones e inscripciones.
 * - Cargas, reemplazos y eliminaciones de recaudos.
 * - Descargas y enlaces firmados.
 */
function crearEntornoSecretaria(array $escenario = []): array
{
    $solicitudes = [];

    $transport = function (
        string $method,
        string $url,
        ?string $body,
        array $headers
    ) use (&$solicitudes, $escenario): array {

        $path = (string) parse_url($url, PHP_URL_PATH);

        $query = [];
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $solicitudes[] = [
            'method' => $method,
            'url' => $url,
            'path' => $path,
            'query' => $query,
            'body' => $body,
            'headers' => $headers,
        ];

            /*
 * ---------------------------------------------------------
 * CREACIÓN Y COMPENSACIÓN DE REPRESENTANTES
 * ---------------------------------------------------------
 */

/*
 * Crear identidad en Supabase Auth.
 */
if (
    $method === 'POST'
    && str_ends_with($path, '/auth/v1/admin/users')
) {

if (!empty($escenario['crear_auth_error_con_uuid'])) {
    return [
        'data' => [
            'id' => '123e4567-e89b-42d3-a456-426614174000',
            'email' => 'representante@example.com',
        ],
        'error' => 'Error simulado después de crear la identidad Auth.',
        'status' => 500,
    ];
}

if (!empty($escenario['crear_auth_error'])) {
    return [
        'data' => null,
        'error' => 'Error simulado creando identidad Auth.',
        'status' => 500,
    ];
}


    $uuid = !empty($escenario['crear_auth_uuid_invalido'])
        ? 'uuid-invalido'
        : '123e4567-e89b-42d3-a456-426614174000';

    return [
        'data' => [
            'id' => $uuid,
            'email' => 'representante@example.com',
        ],
        'error' => null,
        'status' => 200,
    ];
}

/*
 * Eliminar identidad de Supabase Auth.
 */
if (
    $method === 'DELETE'
    && str_contains($path, '/auth/v1/admin/users/')
) {
    if (!empty($escenario['crear_auth_delete_error'])) {
        return [
            'data' => null,
            'error' => 'Error simulado eliminando identidad Auth.',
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
 * Insertar perfil institucional.
 */
if (
    $method === 'POST'
    && str_ends_with($path, '/usuarios')
) {
    if (!empty($escenario['crear_usuario_error'])) {
        return [
            'data' => null,
            'error' => 'Error simulado creando perfil institucional.',
            'status' => 500,
        ];
    }

    $datos = json_decode($body ?? '{}', true);

    return [
        'data' => [array_merge([
            'id_usuario' => !empty($escenario['crear_usuario_id_invalido'])
                ? 0
                : 30,
        ], is_array($datos) ? $datos : [])],
        'error' => null,
        'status' => 201,
    ];
}

/*
 * Eliminar perfil institucional.
 */
if (
    $method === 'DELETE'
    && str_ends_with($path, '/usuarios')
) {
    if (!empty($escenario['crear_perfil_delete_error'])) {
        return [
            'data' => null,
            'error' => 'Error simulado eliminando perfil institucional.',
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
 * Insertar registro de representante.
 */
if (
    $method === 'POST'
    && str_ends_with($path, '/representantes')
) {
    if (!empty($escenario['crear_representante_error'])) {
        return [
            'data' => null,
            'error' => 'Error simulado creando representante.',
            'status' => 500,
        ];
    }

    $datos = json_decode($body ?? '{}', true);

    return [
        'data' => [array_merge([
            'id_representante' => 40,
        ], is_array($datos) ? $datos : [])],
        'error' => null,
        'status' => 201,
    ];
}

        /*
         * ---------------------------------------------------------
         * VINCULACIÓN DE REPRESENTANTES
         * ---------------------------------------------------------
         */

        if (
            $method === 'GET'
            && str_ends_with($path, '/estudiantes')
        ) {
            if (!empty($escenario['estudiante_error'])) {
                return [
                    'data' => null,
                    'error' => 'Error simulado consultando estudiante.',
                    'status' => 500,
                ];
            }

            if (!empty($escenario['estudiante_inexistente'])) {
                return [
                    'data' => [],
                    'error' => null,
                    'status' => 200,
                ];
            }

            return [
                'data' => [[
                    'id_estudiante' => 7,
                    'estado' => $escenario['estudiante_estado'] ?? true,
                ]],
                'error' => null,
                'status' => 200,
            ];
        }

        if (
            $method === 'GET'
            && str_ends_with($path, '/periodos_academicos')
        ) {
            return [
                'data' => [[
                    'id_periodo' => 2026,
                    'estado' => $escenario['periodo_estado'] ?? true,
                ]],
                'error' => null,
                'status' => 200,
            ];
        }

        if (
            $method === 'GET'
            && str_ends_with($path, '/grados')
        ) {
            return [
                'data' => [[
                    'id_grado' => 2,
                    'estado' => $escenario['grado_estado'] ?? true,
                ]],
                'error' => null,
                'status' => 200,
            ];
        }

        if (
            $method === 'GET'
            && str_ends_with($path, '/representantes')
        ) {
            if (!empty($escenario['representante_error'])) {
                return [
                    'data' => null,
                    'error' => 'Error simulado consultando representante.',
                    'status' => 500,
                ];
            }

            if (!empty($escenario['representante_inexistente'])) {
                return [
                    'data' => [],
                    'error' => null,
                    'status' => 200,
                ];
            }

            return [
                'data' => [[
                    'id_representante' => 4,
                    'id_usuario' => !empty($escenario['representante_sin_usuario'])
                        ? null
                        : 20,
                ]],
                'error' => null,
                'status' => 200,
            ];
        }

if (
    $method === 'GET'
    && str_ends_with($path, '/usuarios')
) {
    /*
     * CREACIÓN DE REPRESENTANTES:
     * comprobar disponibilidad del correo.
     */
    if (isset($query['correo'])) {
        if (!empty($escenario['crear_usuario_consulta_error'])) {
            return [
                'data' => null,
                'error' => 'Error simulado consultando correo.',
                'status' => 500,
            ];
        }

        if (!empty($escenario['crear_usuario_duplicado'])) {
            return [
                'data' => [[
                    'id_usuario' => 20,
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
    }

    /*
     * VINCULACIÓN DE REPRESENTANTES:
     * conservar los escenarios existentes.
     */
    if (!empty($escenario['usuario_error'])) {
        return [
            'data' => null,
            'error' => 'Error simulado consultando usuario.',
            'status' => 500,
        ];
    }

    if (!empty($escenario['usuario_servicio'])) {
        return [
            'data' => null,
            'error' => 'Servicio administrativo no disponible.',
            'status' => 503,
        ];
    }

    if (!empty($escenario['usuario_inexistente'])) {
        return [
            'data' => [],
            'error' => null,
            'status' => 200,
        ];
    }

    return [
        'data' => [[
            'id_usuario' => 20,
            'id_rol' => !empty($escenario['usuario_sin_rol'])
                ? null
                : 4,
            'estado' => $escenario['usuario_estado'] ?? true,
        ]],
        'error' => null,
        'status' => 200,
    ];
}

        if (
            $method === 'GET'
            && str_ends_with($path, '/roles')
        ) {
            if (!empty($escenario['rol_error'])) {
                return [
                    'data' => null,
                    'error' => 'Error simulado consultando rol.',
                    'status' => 500,
                ];
            }

            if (!empty($escenario['rol_servicio'])) {
                return [
                    'data' => null,
                    'error' => 'Servicio administrativo no disponible.',
                    'status' => 503,
                ];
            }

            if (!empty($escenario['rol_inexistente'])) {
                return [
                    'data' => [],
                    'error' => null,
                    'status' => 200,
                ];
            }

            $nombreRol = !empty($escenario['rol_incorrecto'])
                ? 'DOCENTE'
                : 'REPRESENTANTE';

            return [
                'data' => [[
                    'id_rol' => 4,
                    'nombre_rol' => $nombreRol,
                    'nombre' => $nombreRol,
                ]],
                'error' => null,
                'status' => 200,
            ];
        }

        if (
            $method === 'POST'
            && str_ends_with($path, '/estudiante_representante')
        ) {
            if (!empty($escenario['vinculo_error'])) {
                return [
                    'data' => null,
                    'error' => 'Error simulado insertando vínculo.',
                    'status' => 400,
                ];
            }

            if (!empty($escenario['vinculo_duplicado'])) {
                return [
                    'data' => null,
                    'error' => '23505: vínculo duplicado.',
                    'status' => 409,
                ];
            }

            $datos = json_decode($body ?? '{}', true);

            return [
                'data' => [array_merge([
                    'id_representante_estudiante' => 100,
                ], is_array($datos) ? $datos : [])],
                'error' => null,
                'status' => 201,
            ];
        }

        /*
         * ---------------------------------------------------------
         * SECCIONES: validación de existencia y correspondencia
         * entre sección y grado.
         * ---------------------------------------------------------
         */

        if (
            $method === 'GET'
            && str_ends_with($path, '/secciones')
        ) {
            if (isset($query['order'])) {
                if (!empty($escenario['listar_secciones_error'])) {
                    return [
                        'data' => null,
                        'error' => 'Error simulado consultando el listado de secciones.',
                        'status' => 500,
                    ];
                }

                return [
                    'data' => $escenario['secciones_lista'] ?? [[
                        'id_seccion' => 5,
                        'id_grado' => 2,
                        'nombre_seccion' => 'A',
                        'capacidad' => 30,
                        'id_aula' => 1,
                        'estado' => true,
                    ]],
                    'error' => null,
                    'status' => 200,
                ];
            }

            if (!empty($escenario['seccion_error'])) {
                return [
                    'data' => null,
                    'error' => 'Error simulado consultando sección.',
                    'status' => 500,
                ];
            }

            if (!empty($escenario['seccion_inexistente'])) {
                return [
                    'data' => null,
                    'error' => null,
                    'status' => 200,
                ];
            }

            $seccion = [
                'id_seccion' => $escenario['seccion_id'] ?? 5,
                'id_grado' => $escenario['seccion_grado'] ?? 2,
                'estado' => $escenario['seccion_estado'] ?? true,
            ];

            if (empty($escenario['capacidad_omitida'])) {
                $seccion['capacidad'] = array_key_exists(
                    'capacidad',
                    $escenario
                )
                    ? $escenario['capacidad']
                    : 30;
            }

            return [
                'data' => [$seccion],
                'error' => null,
                'status' => 200,
            ];
        }

        /*
         * ---------------------------------------------------------
         * CRUD DE SECCIONES
         * ---------------------------------------------------------
         */

        if (
            $method === 'POST'
            && str_ends_with($path, '/secciones')
        ) {
            if (!empty($escenario['crear_seccion_error'])) {
                return [
                    'data' => null,
                    'error' => $escenario['crear_seccion_error'],
                    'status' => $escenario['crear_seccion_status'] ?? 409,
                ];
            }

            if (!empty($escenario['crear_seccion_empty'])) {
                return [
                    'data' => [],
                    'error' => null,
                    'status' => 201,
                ];
            }

            $datos = json_decode($body ?? '{}', true);

            return [
                'data' => [array_merge([
                    'id_seccion' => 15,
                ], is_array($datos) ? $datos : [])],
                'error' => null,
                'status' => 201,
            ];
        }

        if (
            $method === 'PATCH'
            && str_ends_with($path, '/secciones')
        ) {
            if (!empty($escenario['actualizar_seccion_error'])) {
                return [
                    'data' => null,
                    'error' => $escenario['actualizar_seccion_error'],
                    'status' => $escenario['actualizar_seccion_status'] ?? 409,
                ];
            }

            if (!empty($escenario['actualizar_seccion_empty'])) {
                return [
                    'data' => [],
                    'error' => null,
                    'status' => 200,
                ];
            }

            $datos = json_decode($body ?? '{}', true);

            return [
                'data' => [array_merge([
                    'id_seccion' => 5,
                    'id_grado' => 2,
                    'nombre_seccion' => 'A',
                    'capacidad' => 30,
                    'id_aula' => 1,
                    'estado' => true,
                ], is_array($datos) ? $datos : [])],
                'error' => null,
                'status' => 200,
            ];
        }

        /*
         * ---------------------------------------------------------
         * INSCRIPCIONES
         * ---------------------------------------------------------
         */

        if (
            $method === 'GET'
            && str_ends_with($path, '/inscripciones')
            && isset($query['id_inscripcion'])
        ) {
            if (!empty($escenario['actual_error'])) {
                return [
                    'data' => null,
                    'error' => 'Error simulado consultando inscripción.',
                    'status' => 500,
                ];
            }

            if (!empty($escenario['actual_inexistente'])) {
                return [
                    'data' => null,
                    'error' => null,
                    'status' => 200,
                ];
            }

            return [
                'data' => [$escenario['inscripcion_actual'] ?? [
                    'id_inscripcion' => 50,
                    'id_estudiante' => 7,
                    'id_periodo' => 2026,
                    'id_grado' => 2,
                    'id_seccion' => 5,
                    'fecha_inscripcion' => '2026-01-15',
                    'estado' => 'ACTIVA',
                ]],
                'error' => null,
                'status' => 200,
            ];
        }

        if (
            $method === 'GET'
            && str_ends_with($path, '/inscripciones')
            && isset($query['id_estudiante'])
            && isset($query['id_periodo'])
            && isset($query['estado'])
        ) {
            if (!empty($escenario['duplicidad_error'])) {
                return [
                    'data' => null,
                    'error' => 'Error simulado comprobando duplicidad.',
                    'status' => 500,
                ];
            }

            return [
                'data' => $escenario['duplicadas'] ?? (
                    !empty($escenario['duplicada'])
                        ? [['id_inscripcion' => 99]]
                        : []
                ),
                'error' => null,
                'status' => 200,
            ];
        }

        if (
            $method === 'GET'
            && str_ends_with($path, '/inscripciones')
            && isset($query['id_seccion'])
            && isset($query['id_periodo'])
            && isset($query['estado'])
        ) {
            if (!empty($escenario['capacidad_error'])) {
                return [
                    'data' => null,
                    'error' => 'Error simulado comprobando capacidad.',
                    'status' => 500,
                ];
            }

            return [
                'data' => $escenario['ocupadas'] ?? (
                    !empty($escenario['seccion_llena'])
                        ? [
                            ['id_inscripcion' => 61],
                            ['id_inscripcion' => 62],
                            ['id_inscripcion' => 63],
                        ]
                        : []
                ),
                'error' => null,
                'status' => 200,
            ];
        }

        if (
            $method === 'POST'
            && str_ends_with($path, '/inscripciones')
        ) {
            if (!empty($escenario['insert_error'])) {
                return [
                    'data' => null,
                    'error' => 'Error simulado insertando inscripción.',
                    'status' => 500,
                ];
            }

            if (!empty($escenario['insert_empty'])) {
                return [
                    'data' => [],
                    'error' => null,
                    'status' => 201,
                ];
            }

            $datos = json_decode($body ?? '{}', true);

            return [
                'data' => [array_merge([
                    'id_inscripcion' => 80,
                ], is_array($datos) ? $datos : [])],
                'error' => null,
                'status' => 201,
            ];
        }

        if (
            $method === 'PATCH'
            && str_ends_with($path, '/inscripciones')
        ) {
            if (!empty($escenario['update_inscripcion_error'])) {
                return [
                    'data' => null,
                    'error' => 'Error simulado actualizando inscripción.',
                    'status' => 500,
                ];
            }

            if (!empty($escenario['update_inscripcion_empty'])) {
                return [
                    'data' => [],
                    'error' => null,
                    'status' => 200,
                ];
            }

            $datos = json_decode($body ?? '{}', true);

            $actual = $escenario['inscripcion_actual'] ?? [
                'id_inscripcion' => 50,
                'id_estudiante' => 7,
                'id_periodo' => 2026,
                'id_grado' => 2,
                'id_seccion' => 5,
                'fecha_inscripcion' => '2026-01-15',
                'estado' => 'ACTIVA',
            ];

            return [
                'data' => [array_merge($actual, is_array($datos) ? $datos : [])],
                'error' => null,
                'status' => 200,
            ];
        }

        /*
         * ---------------------------------------------------------
         * RECAUDOS
         * ---------------------------------------------------------
         */

        if (
            $method === 'GET'
            && str_contains($path, '/inscripcion_documentos')
        ) {
            if (!empty($escenario['select_error'])) {
                return [
                    'data' => null,
                    'error' => 'Error simulado consultando recaudo.',
                    'status' => 500,
                ];
            }

            if (!empty($escenario['recaudo_inexistente'])) {
                return [
                    'data' => [],
                    'error' => null,
                    'status' => 200,
                ];
            }

            return [
                'data' => [[
                    'id_inscripcion_documento' => 10,
                    'id_inscripcion' => $escenario['id_inscripcion'] ?? 25,
                    'id_documento' => 3,
                    'ruta_archivo' => $escenario['ruta_archivo'] ?? null,
                ]],
                'error' => null,
                'status' => 200,
            ];
        }

        /*
         * ---------------------------------------------------------
         * STORAGE: ENLACES FIRMADOS
         * ---------------------------------------------------------
         */

        if (
            $method === 'POST'
            && str_contains(
                $path,
                '/storage/v1/object/sign/documentos-escolares/'
            )
        ) {
            if (!empty($escenario['signed_error'])) {
                return [
                    'data' => null,
                    'error' => 'Error simulado generando enlace firmado.',
                    'status' => $escenario['signed_status'] ?? 500,
                ];
            }

            if (!empty($escenario['signed_empty'])) {
                return [
                    'data' => [],
                    'error' => null,
                    'status' => 200,
                ];
            }

            return [
                'data' => [
                    'signedURL' => '/storage/v1/object/sign/documentos-escolares/'
                        . '25/'
                        . str_repeat('a', 32)
                        . '.pdf?token=test-signed-token',
                ],
                'error' => null,
                'status' => 200,
            ];
        }

        /*
         * ---------------------------------------------------------
         * STORAGE: CARGA DE ARCHIVOS
         * ---------------------------------------------------------
         */

        if (
            $method === 'POST'
            && str_contains(
                $path,
                '/storage/v1/object/documentos-escolares/'
            )
        ) {
            if (!empty($escenario['upload_error'])) {
                return [
                    'data' => null,
                    'error' => 'Error simulado de Storage.',
                    'status' => 500,
                ];
            }

            return [
                'data' => [
                    'Key' => 'documentos-escolares/25/test.pdf',
                ],
                'error' => null,
                'status' => 200,
            ];
        }

        /*
         * ---------------------------------------------------------
         * RECAUDOS: ACTUALIZACIÓN DE RUTA
         * ---------------------------------------------------------
         */

        if (
            $method === 'PATCH'
            && str_contains($path, '/inscripcion_documentos')
        ) {
            if (!empty($escenario['update_error'])) {
                return [
                    'data' => null,
                    'error' => 'Error simulado actualizando recaudo.',
                    'status' => 500,
                ];
            }

            if (!empty($escenario['update_empty'])) {
                return [
                    'data' => [],
                    'error' => null,
                    'status' => 200,
                ];
            }

            $datos = json_decode($body ?? '{}', true);

            return [
                'data' => [[
                    'id_inscripcion_documento' => 10,
                    'id_inscripcion' => 25,
                    'id_documento' => 3,
                    'ruta_archivo' => $datos['ruta_archivo'] ?? null,
                ]],
                'error' => null,
                'status' => 200,
            ];
        }

        /*
         * ---------------------------------------------------------
         * STORAGE: ELIMINACIÓN DE ARCHIVOS
         * ---------------------------------------------------------
         */

        if (
            $method === 'DELETE'
            && str_contains(
                $path,
                '/storage/v1/object/documentos-escolares/'
            )
        ) {
            $rutasConError = $escenario['delete_error_paths'] ?? [];

            $errorEspecifico = false;

            foreach ($rutasConError as $rutaConError) {
                if (
                    str_contains($path, rawurlencode($rutaConError))
                    || str_contains($path, $rutaConError)
                ) {
                    $errorEspecifico = true;
                    break;
                }
            }

            if (
                !empty($escenario['delete_error'])
                || $errorEspecifico
            ) {
                return [
                    'data' => null,
                    'error' => 'Error simulado eliminando archivo.',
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
         * ---------------------------------------------------------
         * REPRESENTANTES: ACTUALIZACIÓN
         * ---------------------------------------------------------
         */

        if (
            $method === 'PATCH'
            && str_ends_with($path, '/representantes')
        ) {
            if (!empty($escenario['actualizar_representante_error'])) {
                return [
                    'data' => null,
                    'error' => 'Error simulado actualizando representante.',
                    'status' => 500,
                ];
            }

            if (!empty($escenario['actualizar_representante_empty'])) {
                return [
                    'data' => [],
                    'error' => null,
                    'status' => 200,
                ];
            }

            $datos = json_decode($body ?? '{}', true);

            return [
                'data' => [array_merge([
                    'id_representante' => 4,
                    'id_usuario' => 20,
                    'cedula' => '12345678',
                    'nombres' => 'Ana',
                    'apellidos' => 'Perez',
                    'telefono' => '04141234567',
                    'direccion' => 'Direccion',
                ], is_array($datos) ? $datos : [])],
                'error' => null,
                'status' => 200,
            ];
        }

        /*
         * ---------------------------------------------------------
         * VÍNCULOS ESTUDIANTE-REPRESENTANTE: LISTADO Y DESVINCULACIÓN
         * ---------------------------------------------------------
         */

        if (
            $method === 'GET'
            && str_ends_with($path, '/estudiante_representante')
        ) {
            $esConsultaVinculo = isset($query['id_estudiante'])
                || isset($query['id_representante']);

            if ($esConsultaVinculo) {
                if (!empty($escenario['desvincular_select_error'])) {
                    return [
                        'data' => null,
                        'error' => 'Error simulado comprobando vínculo.',
                        'status' => 500,
                    ];
                }

                if (!empty($escenario['desvincular_inexistente'])) {
                    return [
                        'data' => [],
                        'error' => null,
                        'status' => 200,
                    ];
                }

                return [
                    'data' => [[
                        'id_representante_estudiante' => 100,
                    ]],
                    'error' => null,
                    'status' => 200,
                ];
            }

            if (!empty($escenario['vinculos_listar_error'])) {
                return [
                    'data' => null,
                    'error' => 'Error simulado consultando vínculos.',
                    'status' => 500,
                ];
            }

            return [
                'data' => $escenario['vinculos_lista'] ?? [[
                    'id_representante_estudiante' => 100,
                    'id_estudiante' => 7,
                    'id_representante' => 4,
                    'parentesco' => 'Madre',
                    'es_principal' => true,
                ]],
                'error' => null,
                'status' => 200,
            ];
        }

        if (
            $method === 'DELETE'
            && str_ends_with($path, '/estudiante_representante')
        ) {
            if (!empty($escenario['desvincular_delete_error'])) {
                return [
                    'data' => null,
                    'error' => 'Error simulado eliminando vínculo.',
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
         * ---------------------------------------------------------
         * HORARIOS: TABLAS AUXILIARES DEL LISTADO
         * ---------------------------------------------------------
         */

        $tablasHorario = [
            'horarios' => [[
                'id_horario' => 1,
                'id_asignacion' => 10,
                'id_aula' => 1,
                'id_turno' => 1,
                'dia_semana' => 'LUNES',
                'hora_inicio' => '07:00:00',
                'hora_fin' => '08:00:00',
                'estado' => true,
            ]],
            'asignaciones_docentes' => [[
                'id_asignacion' => 10,
                'id_docente' => 3,
                'id_asignatura' => 2,
                'id_seccion' => 5,
                'id_periodo' => 2026,
                'estado' => true,
            ]],
            'docentes' => [[
                'id_docente' => 3,
                'nombres' => 'Luis',
                'apellidos' => 'Gomez',
                'estado' => true,
            ]],
            'asignaturas' => [[
                'id_asignatura' => 2,
                'nombre_asignatura' => 'Matematica',
                'estado' => true,
            ]],
            'aulas' => [[
                'id_aula' => 1,
                'nombre_aula' => 'Aula 1',
                'estado' => true,
            ]],
            'turnos' => [[
                'id_turno' => 1,
                'nombre_turno' => 'Manana',
                'hora_inicio' => '07:00:00',
                'hora_fin' => '12:00:00',
                'estado' => true,
            ]],
        ];

        if ($method === 'GET') {
            foreach ($tablasHorario as $tabla => $filas) {
                if (!str_ends_with($path, '/' . $tabla)) {
                    continue;
                }

                if (
                    !empty($escenario['horarios_error'])
                    || ($escenario['horarios_error_tabla'] ?? null) === $tabla
                ) {
                    return [
                        'data' => null,
                        'error' => 'Error simulado consultando ' . $tabla . '.',
                        'status' => 500,
                    ];
                }

                return [
                    'data' => $filas,
                    'error' => null,
                    'status' => 200,
                ];
            }
        }

        return [
            'data' => [],
            'error' => null,
            'status' => 200,
        ];
    };

    $supabase = new SupabaseClient(
        'https://project.supabase.co',
        'sb_publishable_test_key',
        $transport,
        'test_secret_key'
    );

    $supabase->setAccessToken('test_user_access_token');

    $controller = new SecretariaController($supabase);

    return [
        'controller' => $controller,
        'supabase' => $supabase,
        'solicitudes' => &$solicitudes,
    ];
}


/**
 * Ejecuta la vinculación de un representante con un estudiante.
 */
function ejecutarVinculacionRepresentanteSecretaria(
    array $escenario = [],
    mixed $body = null
): array {
    $entorno = crearEntornoSecretaria($escenario);

    if ($body === null) {
        $body = [
            'id_estudiante' => 7,
            'id_representante' => 4,
            'parentesco' => 'Madre',
            'es_principal' => true,
        ];
    }

    $respuesta = $entorno['controller']->vincularRepresentante([
        'params' => [],
        'body' => $body,
        'files' => [],
    ]);

    return [
        'respuesta' => $respuesta,
        'solicitudes' => $entorno['solicitudes'],
    ];
}

/**
 * Ejecuta la creación de un representante.
 */
function ejecutarCrearRepresentanteSecretaria(
    array $escenario = [],
    ?array $body = null
): array {
    $entorno = crearEntornoSecretaria($escenario);

    if ($body === null) {
        $body = [
            'cedula' => '12345678',
            'nombres' => 'Ana',
            'apellidos' => 'Perez',
            'telefono' => '04141234567',
            'correo' => 'representante@example.com',
            'direccion' => 'Direccion de prueba',
            'nombre_usuario' => 'ana.perez',
            'password' => 'PruebaSegura123!',
        ];
    }

    $respuesta = $entorno['controller']->crearRepresentante([
        'params' => [],
        'body' => $body,
        'files' => [],
    ]);

    return [
        'respuesta' => $respuesta,
        'solicitudes' => $entorno['solicitudes'],
    ];
}

/**
 * Ejecuta el listado de secciones.
 */
function ejecutarListadoSeccionesSecretaria(array $escenario = []): array
{
    $entorno = crearEntornoSecretaria($escenario);

    $respuesta = $entorno['controller']->listarSecciones([
        'params' => [],
        'body' => [],
        'files' => [],
    ]);

    return [
        'respuesta' => $respuesta,
        'solicitudes' => $entorno['solicitudes'],
    ];
}

/**
 * Ejecuta la creación de una sección.
 */
function ejecutarCrearSeccionSecretaria(
    array $escenario = [],
    array $body = []
): array {
    $entorno = crearEntornoSecretaria($escenario);

    $respuesta = $entorno['controller']->crearSeccion([
        'params' => [],
        'body' => $body,
        'files' => [],
    ]);

    return [
        'respuesta' => $respuesta,
        'solicitudes' => $entorno['solicitudes'],
    ];
}

/**
 * Ejecuta la actualización de una sección.
 */
function ejecutarActualizarSeccionSecretaria(
    array $escenario = [],
    array $body = [],
    mixed $id = 5
): array {
    $entorno = crearEntornoSecretaria($escenario);

    $respuesta = $entorno['controller']->actualizarSeccion([
        'params' => ['id' => $id],
        'body' => $body,
        'files' => [],
    ]);

    return [
        'respuesta' => $respuesta,
        'solicitudes' => $entorno['solicitudes'],
    ];
}

/**
 * Obtiene el cuerpo JSON enviado en la primera solicitud
 * de un método y ruta determinados.
 */
function cuerpoSolicitudSecretaria(
    array $solicitudes,
    string $method,
    string $sufijoRuta
): ?array {
    foreach ($solicitudes as $solicitud) {
        if (
            $solicitud['method'] === $method
            && str_ends_with($solicitud['path'], $sufijoRuta)
        ) {
            $datos = json_decode($solicitud['body'] ?? '{}', true);

            if (!is_array($datos)) {
                return null;
            }

            /*
             * SupabaseClient::insert() envuelve cada fila en un arreglo,
             * incluso cuando se inserta un único registro:
             * [{"campo": "valor"}]. Para las aserciones del test
             * necesitamos inspeccionar el primer registro enviado.
             */
            if (array_is_list($datos) && isset($datos[0]) && is_array($datos[0])) {
                return $datos[0];
            }

            return $datos;
        }
    }

    return null;
}

/**
 * Ejecuta una carga o reemplazo.
 */
function ejecutarCargaSecretaria(
    array $escenario,
    ?array $archivo,
    mixed $idRecaudo = 10
): array {
    $entorno = crearEntornoSecretaria($escenario);

    $respuesta = $entorno['controller']->subirArchivoRecaudo([
        'params' => [
            'id' => $escenario['id_ruta'] ?? 25,
            'idRecaudo' => $idRecaudo,
        ],
        'body' => [],
        'files' => $archivo === null
            ? []
            : ['archivo' => $archivo],
    ]);

    return [
        'respuesta' => $respuesta,
        'solicitudes' => $entorno['solicitudes'],
    ];
}

/**
 * Ejecuta una eliminación.
 */
function ejecutarEliminacionSecretaria(
    array $escenario,
    mixed $idRecaudo = 10
): array {
    $entorno = crearEntornoSecretaria($escenario);

    $respuesta = $entorno['controller']->eliminarArchivoRecaudo([
        'params' => [
            'id' => $escenario['id_ruta'] ?? 25,
            'idRecaudo' => $idRecaudo,
        ],
        'body' => [],
        'files' => [],
    ]);

    return [
        'respuesta' => $respuesta,
        'solicitudes' => $entorno['solicitudes'],
    ];
}

/**
 * Ejecuta la generación de un enlace de descarga.
 */
function ejecutarDescargaSecretaria(
    array $escenario,
    mixed $idRecaudo = 10
): array {
    $entorno = crearEntornoSecretaria($escenario);

    $respuesta = $entorno['controller']->obtenerEnlaceArchivoRecaudo([
        'params' => [
            'idRecaudo' => $idRecaudo,
        ],
        'body' => [],
        'files' => [],
    ]);

    return [
        'respuesta' => $respuesta,
        'solicitudes' => $entorno['solicitudes'],
    ];
}

/**
 * Ejecuta el registro de una inscripción.
 */
function ejecutarRegistroInscripcionSecretaria(
    array $escenario = [],
    array $body = []
): array {
    $entorno = crearEntornoSecretaria($escenario);

    $respuesta = $entorno['controller']->registrarInscripcion([
        'params' => [],
        'body' => $body === [] ? [
            'id_estudiante' => 7,
            'id_periodo' => 2026,
            'id_grado' => 2,
            'id_seccion' => 5,
            'fecha_inscripcion' => '2026-01-15',
            'estado' => 'ACTIVA',
        ] : $body,
        'files' => [],
    ]);

    return [
        'respuesta' => $respuesta,
        'solicitudes' => $entorno['solicitudes'],
    ];
}

/**
 * Ejecuta la actualización de una inscripción.
 */
function ejecutarActualizacionInscripcionSecretaria(
    array $escenario = [],
    array $body = [],
    mixed $id = 50
): array {
    $entorno = crearEntornoSecretaria($escenario);

    $respuesta = $entorno['controller']->actualizarInscripcion([
        'params' => [
            'id' => $id,
        ],
        'body' => $body,
        'files' => [],
    ]);

    return [
        'respuesta' => $respuesta,
        'solicitudes' => $entorno['solicitudes'],
    ];
}

/**
 * Ejecuta la actualización de un representante.
 */
function ejecutarActualizarRepresentanteSecretaria(
    array $escenario = [],
    array $body = [],
    mixed $id = 4
): array {
    $entorno = crearEntornoSecretaria($escenario);

    if ($body === []) {
        $body = [
            'nombres' => 'Ana Maria',
            'telefono' => '04149999999',
        ];
    }

    $respuesta = $entorno['controller']->actualizarRepresentante([
        'params' => ['id' => $id],
        'body' => $body,
        'files' => [],
    ]);

    return [
        'respuesta' => $respuesta,
        'solicitudes' => $entorno['solicitudes'],
    ];
}

/**
 * Ejecuta el listado de vínculos estudiante-representante.
 */
function ejecutarListarVinculosSecretaria(array $escenario = []): array
{
    $entorno = crearEntornoSecretaria($escenario);

    $respuesta = $entorno['controller']->listarVinculosRepresentantes([
        'params' => [],
        'body' => [],
        'files' => [],
    ]);

    return [
        'respuesta' => $respuesta,
        'solicitudes' => $entorno['solicitudes'],
    ];
}

/**
 * Ejecuta la desvinculación de un representante.
 */
function ejecutarDesvincularRepresentanteSecretaria(
    array $escenario = [],
    mixed $idEstudiante = 7,
    mixed $idRepresentante = 4
): array {
    $entorno = crearEntornoSecretaria($escenario);

    $respuesta = $entorno['controller']->desvincularRepresentante([
        'params' => [
            'idEstudiante' => $idEstudiante,
            'idRepresentante' => $idRepresentante,
        ],
        'body' => [],
        'files' => [],
    ]);

    return [
        'respuesta' => $respuesta,
        'solicitudes' => $entorno['solicitudes'],
    ];
}

/**
 * Ejecuta el listado de horarios y sus catálogos.
 */
function ejecutarListarHorariosSecretaria(array $escenario = []): array
{
    $entorno = crearEntornoSecretaria($escenario);

    $respuesta = $entorno['controller']->listarHorarios([
        'params' => [],
        'body' => [],
        'files' => [],
    ]);

    return [
        'respuesta' => $respuesta,
        'solicitudes' => $entorno['solicitudes'],
    ];
}

/**
 * Extrae los métodos HTTP ejecutados.
 */
function metodosSolicitudesSecretaria(array $solicitudes): array
{
    return array_column($solicitudes, 'method');
}

/**
 * Comprueba si existe una solicitud a Storage DELETE
 * para una ruta determinada.
 */
function existeEliminacionStorageSecretaria(
    array $solicitudes,
    string $ruta
): bool {
    foreach ($solicitudes as $solicitud) {
        if (
            $solicitud['method'] === 'DELETE'
            && str_contains(
                $solicitud['path'],
                'documentos-escolares'
            )
            && (
                str_contains($solicitud['path'], rawurlencode($ruta))
                || str_contains($solicitud['path'], $ruta)
            )
        ) {
            return true;
        }
    }

    return false;
}

/**
 * Cuenta las consultas de inscripción por tipo.
 */
function contarConsultasInscripcionSecretaria(
    array $solicitudes,
    string $tipo
): int {
    $total = 0;

    foreach ($solicitudes as $solicitud) {
        if (
            $solicitud['method'] !== 'GET'
            || !str_ends_with($solicitud['path'], '/inscripciones')
        ) {
            continue;
        }

        $query = $solicitud['query'] ?? [];

        if (
            $tipo === 'actual'
            && isset($query['id_inscripcion'])
        ) {
            $total++;
        } elseif (
            $tipo === 'duplicidad'
            && isset($query['id_estudiante'])
            && isset($query['id_periodo'])
            && isset($query['estado'])
        ) {
            $total++;
        } elseif (
            $tipo === 'capacidad'
            && isset($query['id_seccion'])
            && isset($query['id_periodo'])
            && isset($query['estado'])
        ) {
            $total++;
        }
    }

    return $total;
}

Http::enableTestMode();

$archivosTemporales = [];

try {
    echo "\n--- Gestión de secciones y asignación obligatoria de aulas ---\n";

    // 1. Listado de secciones.
    $resultado = ejecutarListadoSeccionesSecretaria();

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 200,
        'Se pueden listar las secciones con su aula asignada.'
    );

    $solicitudListado = $resultado['solicitudes'][0] ?? null;

    verificarSecretaria(
        is_array($solicitudListado)
            && $solicitudListado['method'] === 'GET'
            && str_ends_with($solicitudListado['path'], '/secciones'),
        'El listado consulta la tabla secciones mediante GET.'
    );

    // 2. Error al consultar el listado.
    $resultado = ejecutarListadoSeccionesSecretaria([
        'listar_secciones_error' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500,
        'Se informa el error cuando no se pueden consultar las secciones.'
    );

    $seccionValida = [
        'id_grado' => 2,
        'id_aula' => 1,
        'nombre_seccion' => 'B',
        'capacidad' => 30,
    ];

    // 3. Creación válida con aula obligatoria.
    $resultado = ejecutarCrearSeccionSecretaria([], $seccionValida);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 201,
        'Se crea una sección cuando recibe grado, aula, nombre y capacidad válidos.'
    );

    $payloadSeccion = cuerpoSolicitudSecretaria(
        $resultado['solicitudes'],
        'POST',
        '/secciones'
    );

    verificarSecretaria(
        is_array($payloadSeccion)
            && ($payloadSeccion['id_aula'] ?? null) === 1,
        'La creación envía obligatoriamente el id_aula seleccionado.'
    );

    verificarSecretaria(
        is_array($payloadSeccion)
            && ($payloadSeccion['capacidad'] ?? null) === 30
            && ($payloadSeccion['estado'] ?? null) === true,
        'La creación normaliza capacidad y aplica estado activo por defecto.'
    );

    // 4. No se permite crear sin id_aula.
    $sinAula = $seccionValida;
    unset($sinAula['id_aula']);
    $resultado = ejecutarCrearSeccionSecretaria([], $sinAula);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400
            && $resultado['solicitudes'] === [],
        'Se rechaza crear una sección sin aula y no se consulta la base de datos.'
    );

    // 5. Capacidad obligatoria y dentro del rango 0–30.
    $sinCapacidad = $seccionValida;
    unset($sinCapacidad['capacidad']);
    $resultado = ejecutarCrearSeccionSecretaria([], $sinCapacidad);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400,
        'Se rechaza crear una sección sin capacidad explícita.'
    );

    foreach ([null, -1, 31, 1.5, '01', 'abc'] as $capacidadInvalida) {
        $datos = $seccionValida;
        $datos['capacidad'] = $capacidadInvalida;
        $resultado = ejecutarCrearSeccionSecretaria([], $datos);

        verificarSecretaria(
            estadoRespuestaSecretaria($resultado['respuesta']) === 400
                && $resultado['solicitudes'] === [],
            'Se rechaza una capacidad de sección inválida.'
        );
    }

    // 6. El valor cero representa capacidad ilimitada.
    $datosCapacidadIlimitada = $seccionValida;
    $datosCapacidadIlimitada['capacidad'] = 0;
    $resultado = ejecutarCrearSeccionSecretaria([], $datosCapacidadIlimitada);
    $payloadSeccion = cuerpoSolicitudSecretaria(
        $resultado['solicitudes'],
        'POST',
        '/secciones'
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 201
            && ($payloadSeccion['capacidad'] ?? null) === 0,
        'Se permite capacidad 0 como valor ilimitado.'
    );

    // 7. El motor de base de datos rechaza aula inexistente o inactiva.
        // 7. El motor de base de datos rechaza aula inexistente o inactiva.
    $erroresAula = [
        [
            'error' => '23503: aula inexistente',
            'status' => 400,
            'descripcion' => 'Se rechaza la creación cuando el aula indicada no existe.',
        ],
        [
            'error' => '23514: aula inactiva',
            'status' => 409,
            'descripcion' => 'Se rechaza la creación cuando el aula indicada está inactiva.',
        ],
    ];

    foreach ($erroresAula as $caso) {
        $resultado = ejecutarCrearSeccionSecretaria([
            'crear_seccion_error' => $caso['error'],
        ], $seccionValida);

        verificarSecretaria(
            estadoRespuestaSecretaria($resultado['respuesta']) === $caso['status'],
            $caso['descripcion']
        );
    }

    // 8. El índice único impide asignar un aula ya ocupada.
    $resultado = ejecutarCrearSeccionSecretaria([
        'crear_seccion_error' => '23505: aula asignada a otra sección',
    ], $seccionValida);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 409,
        'Se rechaza crear una sección con un aula que ya pertenece a otra sección.'
    );

    // 9. Actualización válida para cambiar a un aula libre.
    $resultado = ejecutarActualizarSeccionSecretaria(
        [],
        ['id_aula' => 2]
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 200,
        'Se permite cambiar la sección a otra aula libre.'
    );

    $payloadActualizacion = cuerpoSolicitudSecretaria(
        $resultado['solicitudes'],
        'PATCH',
        '/secciones'
    );

    verificarSecretaria(
        is_array($payloadActualizacion)
            && ($payloadActualizacion['id_aula'] ?? null) === 2,
        'El cambio de aula envía el nuevo id_aula a la actualización.'
    );

    // 10. No se puede dejar una sección sin aula.
    foreach ([null, ''] as $aulaVacia) {
        $resultado = ejecutarActualizarSeccionSecretaria(
            [],
            ['id_aula' => $aulaVacia]
        );

        verificarSecretaria(
            estadoRespuestaSecretaria($resultado['respuesta']) === 400
                && $resultado['solicitudes'] === [],
            'Se rechaza quitar el aula de una sección.'
        );
    }

    // 11. Rechazo de aula ocupada e inactiva al actualizar.
    foreach ([
        '23505: aula ocupada',
        '23514: aula inactiva',
    ] as $errorAula) {
        $resultado = ejecutarActualizarSeccionSecretaria(
            ['actualizar_seccion_error' => $errorAula],
            ['id_aula' => 3]
        );

        verificarSecretaria(
            estadoRespuestaSecretaria($resultado['respuesta']) === 409,
            'Se rechaza cambiar a un aula ocupada o inactiva.'
        );
    }

    // 12. Rechazo de capacidad fuera de rango al actualizar.
    foreach ([null, -1, 31, 1.5, '01', 'abc'] as $capacidadInvalida) {
        $resultado = ejecutarActualizarSeccionSecretaria(
            [],
            ['capacidad' => $capacidadInvalida]
        );

        verificarSecretaria(
            estadoRespuestaSecretaria($resultado['respuesta']) === 400
                && $resultado['solicitudes'] === [],
            'Se rechaza actualizar con una capacidad fuera del rango 0–30.'
        );
    }

    // 13. El ID de sección debe ser positivo.
    $resultado = ejecutarActualizarSeccionSecretaria(
        [],
        ['id_aula' => 2],
        0
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400
            && $resultado['solicitudes'] === [],
        'Se rechaza actualizar una sección con identificador inválido.'
    );

    // 14. Una actualización válida sin fila devuelta responde 404.
    $resultado = ejecutarActualizarSeccionSecretaria(
        ['actualizar_seccion_empty' => true],
        ['id_aula' => 2]
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 404,
        'Se informa cuando no existe la sección que se desea actualizar.'
    );

    echo "\n--- Validación de identificadores y archivos ---\n";

    // 1. Identificador inválido.
    $resultado = ejecutarCargaSecretaria([], null, 0);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400,
        'Se rechaza un identificador de recaudo inválido.'
    );

    // 2. Archivo ausente.
    $resultado = ejecutarCargaSecretaria([], null);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400,
        'Se rechaza una solicitud sin archivo.'
    );

    // 3. Error de recepción.
    $resultado = ejecutarCargaSecretaria([], [
        'error' => UPLOAD_ERR_INI_SIZE,
        'tmp_name' => '',
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 413,
        'Se rechaza un archivo que supera el límite de PHP.'
    );

    // 4. Archivo temporal inexistente.
    $resultado = ejecutarCargaSecretaria([], [
        'error' => UPLOAD_ERR_OK,
        'tmp_name' => sys_get_temp_dir() . '/archivo_que_no_existe.pdf',
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400,
        'Se rechaza un archivo temporal inexistente.'
    );

    // 5. Archivo vacío.
    $vacio = tempnam(sys_get_temp_dir(), 'recaudo_empty_');
    $archivosTemporales[] = $vacio;

    file_put_contents($vacio, '');

    $resultado = ejecutarCargaSecretaria([], [
        'error' => UPLOAD_ERR_OK,
        'tmp_name' => $vacio,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400,
        'Se rechaza un archivo vacío.'
    );

    // 6. Archivo superior a 15 MB.
    $grande = crearArchivoTemporalSecretaria(15 * 1024 * 1024 + 1);
    $archivosTemporales[] = $grande;

    $resultado = ejecutarCargaSecretaria([], [
        'error' => UPLOAD_ERR_OK,
        'tmp_name' => $grande,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 413,
        'Se rechaza un archivo superior a 15 MB.'
    );

    // 7. MIME no permitido.
    $texto = tempnam(sys_get_temp_dir(), 'recaudo_text_');
    $archivosTemporales[] = $texto;

    file_put_contents($texto, 'Este archivo no es un PDF.');

    $resultado = ejecutarCargaSecretaria([], [
        'error' => UPLOAD_ERR_OK,
        'tmp_name' => $texto,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 415,
        'Se rechaza un archivo cuyo contenido no es PDF, JPEG o PNG.'
    );

    echo "\n--- Validación del recaudo ---\n";

    $pdf = crearPdfTemporalSecretaria();
    $archivosTemporales[] = $pdf;

    $archivoValido = [
        'error' => UPLOAD_ERR_OK,
        'tmp_name' => $pdf,
        'name' => 'documento.pdf',
        'type' => 'application/pdf',
    ];

    // 8. Recaudo inexistente.
    $resultado = ejecutarCargaSecretaria(
        ['recaudo_inexistente' => true],
        $archivoValido
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 404,
        'Se rechaza un recaudo que no existe.'
    );

    // 9. Inscripción inválida.
    $resultado = ejecutarCargaSecretaria(
        ['id_inscripcion' => 0],
        $archivoValido
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 409,
        'Se rechaza un recaudo sin inscripción válida.'
    );

    echo "\n--- Integración simulada con Storage ---\n";

    // 10. Error de carga en Storage.
    $resultado = ejecutarCargaSecretaria(
        ['upload_error' => true],
        $archivoValido
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 502,
        'Se informa el fallo de carga en Storage.'
    );

    $huboActualizacion = false;

    foreach ($resultado['solicitudes'] as $solicitud) {
        if (
            $solicitud['method'] === 'PATCH'
            && str_contains($solicitud['path'], 'inscripcion_documentos')
        ) {
            $huboActualizacion = true;
        }
    }

    verificarSecretaria(
        !$huboActualizacion,
        'No se actualiza el recaudo cuando falla la carga en Storage.'
    );

    // 11. Carga correcta y actualización.
    $resultado = ejecutarCargaSecretaria([], $archivoValido);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 200,
        'Se completa correctamente la carga y asociación del archivo.'
    );

    $huboCarga = false;
    $huboActualizacion = false;
    $rutaGuardada = null;

    foreach ($resultado['solicitudes'] as $solicitud) {
        if (
            $solicitud['method'] === 'POST'
            && str_contains(
                $solicitud['path'],
                '/storage/v1/object/documentos-escolares/'
            )
        ) {
            $huboCarga = true;

            verificarSecretaria(
                str_contains($solicitud['path'], '/25/'),
                'El archivo se almacena dentro de la carpeta de su inscripción.'
            );
        }

        if (
            $solicitud['method'] === 'PATCH'
            && str_contains($solicitud['path'], 'inscripcion_documentos')
        ) {
            $huboActualizacion = true;

            $datos = json_decode($solicitud['body'] ?? '{}', true);
            $rutaGuardada = $datos['ruta_archivo'] ?? null;
        }
    }

    verificarSecretaria(
        $huboCarga,
        'Se envía el archivo al bucket documentos-escolares.'
    );

    verificarSecretaria(
        $huboActualizacion,
        'Se actualiza el registro de inscripcion_documentos.'
    );

    verificarSecretaria(
        is_string($rutaGuardada)
            && preg_match(
                '#^25/[a-f0-9]{32}\.pdf$#',
                $rutaGuardada
            ) === 1,
        'La ruta guardada usa un nombre aleatorio y extensión validada.'
    );

    echo "\n--- Compensación ante fallos ---\n";

    // 12. Error al actualizar la base de datos.
    $resultado = ejecutarCargaSecretaria(
        ['update_error' => true],
        $archivoValido
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500,
        'Se informa el fallo al asociar el archivo al recaudo.'
    );

    $huboEliminacion = false;

    foreach ($resultado['solicitudes'] as $solicitud) {
        if (
            $solicitud['method'] === 'DELETE'
            && str_contains(
                $solicitud['path'],
                '/storage/v1/object/documentos-escolares/'
            )
        ) {
            $huboEliminacion = true;
        }
    }

    verificarSecretaria(
        $huboEliminacion,
        'Se intenta eliminar el archivo si falla la actualización del recaudo.'
    );

    // 13. Actualización sin registros devueltos.
    $resultado = ejecutarCargaSecretaria(
        ['update_empty' => true],
        $archivoValido
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500,
        'Se rechaza una actualización que no devuelve registros.'
    );

    $huboEliminacion = false;
    foreach ($resultado['solicitudes'] as $solicitud) {
        if (
            $solicitud['method'] === 'DELETE'
            && str_contains(
                $solicitud['path'],
                '/storage/v1/object/documentos-escolares/'
            )
        ) {
            $huboEliminacion = true;
        }
    }

    verificarSecretaria(
        $huboEliminacion,
        'Se revierte la carga cuando la actualización devuelve datos vacíos.'
    );

    echo "\n--- Reemplazo de archivos existentes ---\n";

    $rutaAnterior = '25/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.pdf';

    // 14. Reemplazo correcto.
    $resultado = ejecutarCargaSecretaria(
        ['ruta_archivo' => $rutaAnterior],
        $archivoValido
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 200,
        'Se reemplaza correctamente un archivo existente.'
    );

    $metodos = metodosSolicitudesSecretaria($resultado['solicitudes']);

    $posicionCarga = array_search('POST', $metodos, true);
    $posicionActualizacion = array_search('PATCH', $metodos, true);
    $posicionEliminacion = array_search('DELETE', $metodos, true);

    verificarSecretaria(
        $posicionCarga !== false
            && $posicionActualizacion !== false
            && $posicionEliminacion !== false
            && $posicionCarga < $posicionActualizacion
            && $posicionActualizacion < $posicionEliminacion,
        'El reemplazo carga el nuevo archivo, actualiza la referencia y después elimina el anterior.'
    );

    verificarSecretaria(
        existeEliminacionStorageSecretaria(
            $resultado['solicitudes'],
            $rutaAnterior
        ),
        'El reemplazo intenta eliminar exactamente el archivo anterior.'
    );

    // 15. Si falla la eliminación anterior, el nuevo archivo sigue asociado.
    $resultado = ejecutarCargaSecretaria(
        [
            'ruta_archivo' => $rutaAnterior,
            'delete_error_paths' => [$rutaAnterior],
        ],
        $archivoValido
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 200,
        'El reemplazo se conserva aunque falle la limpieza del archivo anterior.'
    );

    verificarSecretaria(
        existeEliminacionStorageSecretaria(
            $resultado['solicitudes'],
            $rutaAnterior
        ),
        'Se intenta limpiar el archivo anterior aunque Storage informe un error.'
    );

    echo "\n--- Eliminación de archivos de recaudos ---\n";

    // 16. Eliminación correcta.
    $resultado = ejecutarEliminacionSecretaria([
        'ruta_archivo' => $rutaAnterior,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 200,
        'Se elimina correctamente un archivo de recaudo.'
    );

    $metodos = metodosSolicitudesSecretaria($resultado['solicitudes']);

    $posicionActualizacion = array_search('PATCH', $metodos, true);
    $posicionEliminacion = array_search('DELETE', $metodos, true);

    verificarSecretaria(
        $posicionActualizacion !== false
            && $posicionEliminacion !== false
            && $posicionActualizacion < $posicionEliminacion,
        'Primero se desvincula el archivo en la base de datos y después se elimina de Storage.'
    );

    verificarSecretaria(
        existeEliminacionStorageSecretaria(
            $resultado['solicitudes'],
            $rutaAnterior
        ),
        'Se elimina de Storage la ruta asociada al recaudo.'
    );

    // 17. Eliminación idempotente: no hay archivo asociado.
    $resultado = ejecutarEliminacionSecretaria([
        'ruta_archivo' => null,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 200,
        'Eliminar un recaudo sin archivo devuelve una respuesta satisfactoria.'
    );

    $huboPatch = false;
    $huboDelete = false;

    foreach ($resultado['solicitudes'] as $solicitud) {
        if ($solicitud['method'] === 'PATCH') {
            $huboPatch = true;
        }

        if ($solicitud['method'] === 'DELETE') {
            $huboDelete = true;
        }
    }

    verificarSecretaria(
        !$huboPatch && !$huboDelete,
        'La eliminación idempotente no modifica la base de datos ni Storage.'
    );

    // 18. Si falla la actualización, no debe borrarse el objeto.
    $resultado = ejecutarEliminacionSecretaria([
        'ruta_archivo' => $rutaAnterior,
        'update_error' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500,
        'Se informa el fallo al desvincular el archivo en la base de datos.'
    );

    verificarSecretaria(
        !existeEliminacionStorageSecretaria(
            $resultado['solicitudes'],
            $rutaAnterior
        ),
        'No se elimina el archivo de Storage cuando falla la desvinculación.'
    );

    // 19. Si Storage falla, la referencia ya está desvinculada.
    $resultado = ejecutarEliminacionSecretaria([
        'ruta_archivo' => $rutaAnterior,
        'delete_error' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500,
        'Se informa el fallo al eliminar el objeto de Storage.'
    );

    $datosDesvinculacion = null;

    foreach ($resultado['solicitudes'] as $solicitud) {
        if (
            $solicitud['method'] === 'PATCH'
            && str_contains($solicitud['path'], 'inscripcion_documentos')
        ) {
            $datosDesvinculacion = json_decode(
                $solicitud['body'] ?? '{}',
                true
            );
        }
    }

    verificarSecretaria(
        is_array($datosDesvinculacion)
            && array_key_exists('ruta_archivo', $datosDesvinculacion)
            && $datosDesvinculacion['ruta_archivo'] === null,
        'La referencia queda desvinculada aunque falle la eliminación física en Storage.'
    );

    // 20. Ruta insegura: no se debe modificar ni borrar.
    $rutaInsegura = '25/../otra-inscripcion/archivo.pdf';

    $resultado = ejecutarEliminacionSecretaria([
        'ruta_archivo' => $rutaInsegura,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 409,
        'Se rechaza una ruta de archivo insegura.'
    );

    $huboPatch = false;
    $huboDelete = false;

    foreach ($resultado['solicitudes'] as $solicitud) {
        if ($solicitud['method'] === 'PATCH') {
            $huboPatch = true;
        }

        if ($solicitud['method'] === 'DELETE') {
            $huboDelete = true;
        }
    }

    verificarSecretaria(
        !$huboPatch && !$huboDelete,
        'Una ruta insegura no provoca modificaciones en la base de datos ni en Storage.'
    );

    echo "\n--- Descarga segura de archivos de recaudos ---\n";

    $rutaDescarga = '25/' . str_repeat('a', 32) . '.pdf';

    // 21. Identificador inválido.
    $resultado = ejecutarDescargaSecretaria([], 0);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400,
        'Se rechaza un identificador inválido al solicitar una descarga.'
    );

    verificarSecretaria(
        count($resultado['solicitudes']) === 0,
        'Un identificador inválido no consulta la base de datos ni Storage.'
    );

    // 22. Recaudo inexistente o no autorizado por RLS.
    $resultado = ejecutarDescargaSecretaria([
        'recaudo_inexistente' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 404,
        'Se rechaza la descarga de un recaudo inexistente o no autorizado.'
    );

    verificarSecretaria(
        count($resultado['solicitudes']) === 1,
        'Un recaudo no autorizado no genera una solicitud de firma en Storage.'
    );

    // 23. Error al consultar el recaudo.
    $resultado = ejecutarDescargaSecretaria([
        'select_error' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500,
        'Se informa el error al consultar el recaudo para descargarlo.'
    );

    verificarSecretaria(
        count($resultado['solicitudes']) === 1,
        'Un error de consulta impide generar el enlace firmado.'
    );

    // 24. Recaudo sin archivo asociado.
    $resultado = ejecutarDescargaSecretaria([
        'ruta_archivo' => null,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 404,
        'Se rechaza la descarga cuando el recaudo no tiene archivo.'
    );

    verificarSecretaria(
        count($resultado['solicitudes']) === 1,
        'Un recaudo sin archivo no solicita una firma a Storage.'
    );

    // 25. Ruta insegura.
    $resultado = ejecutarDescargaSecretaria([
        'ruta_archivo' => '25/../otra-inscripcion/archivo.pdf',
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 409,
        'Se rechaza una ruta de descarga que no pertenece a la inscripción.'
    );

    verificarSecretaria(
        count($resultado['solicitudes']) === 1,
        'Una ruta insegura no llega al endpoint de firma de Storage.'
    );

    // 26. Descarga correcta.
    $resultado = ejecutarDescargaSecretaria([
        'ruta_archivo' => $rutaDescarga,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 200,
        'Se genera correctamente el enlace de descarga autorizado.'
    );

    $cuerpoRespuesta = $resultado['respuesta']['body'] ?? [];
    $archivoRespuesta = $cuerpoRespuesta['archivo'] ?? [];

    verificarSecretaria(
        is_string($archivoRespuesta['url'] ?? null)
            && str_contains(
                $archivoRespuesta['url'],
                'test-signed-token'
            ),
        'La respuesta contiene la URL firmada devuelta por Supabase.'
    );

    verificarSecretaria(
        ($archivoRespuesta['expira_en_segundos'] ?? null) === 300,
        'El enlace de descarga tiene una duración de cinco minutos.'
    );

    $consultaConJwt = false;
    $firmaConClaveAdministrativa = false;

    foreach ($resultado['solicitudes'] as $solicitud) {
        if (
            $solicitud['method'] === 'GET'
            && str_contains(
                $solicitud['path'],
                '/inscripcion_documentos'
            )
        ) {
            foreach ($solicitud['headers'] as $header) {
                if (
                    str_starts_with($header, 'Authorization: Bearer ')
                    && str_contains($header, 'test_user_access_token')
                ) {
                    $consultaConJwt = true;
                }
            }
        }

        if (
            $solicitud['method'] === 'POST'
            && str_contains(
                $solicitud['path'],
                '/storage/v1/object/sign/'
            )
        ) {
            foreach ($solicitud['headers'] as $header) {
                if ($header === 'apikey: test_secret_key') {
                    $firmaConClaveAdministrativa = true;
                }
            }
        }
    }

    verificarSecretaria(
        $consultaConJwt,
        'La consulta de autorización utiliza el JWT del usuario autenticado.'
    );

    verificarSecretaria(
        $firmaConClaveAdministrativa,
        'La firma del enlace utiliza la clave administrativa del servidor.'
    );

    // 27. Error de Storage.
    $resultado = ejecutarDescargaSecretaria([
        'ruta_archivo' => $rutaDescarga,
        'signed_error' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 502,
        'Se informa el error de Storage al generar el enlace firmado.'
    );

    verificarSecretaria(
        count($resultado['solicitudes']) === 2,
        'El error de firma ocurre después de comprobar el acceso al recaudo.'
    );

    // 28. Servicio de Storage no disponible.
    $resultado = ejecutarDescargaSecretaria([
        'ruta_archivo' => $rutaDescarga,
        'signed_error' => true,
        'signed_status' => 503,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 503,
        'Se conserva el estado 503 cuando Storage no está disponible.'
    );

    // 29. Storage no devuelve signedURL.
    $resultado = ejecutarDescargaSecretaria([
        'ruta_archivo' => $rutaDescarga,
        'signed_empty' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 502,
        'Se rechaza una respuesta de Storage sin URL firmada válida.'
    );

    echo "\n--- Registro de inscripciones ---\n";

    // 30. Registro de inscripción ACTIVA.
    $resultado = ejecutarRegistroInscripcionSecretaria();


    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 201,
        'Se registra una inscripción ACTIVA válida.'
    );

    verificarSecretaria(
        contarConsultasInscripcionSecretaria(
            $resultado['solicitudes'],
            'duplicidad'
        ) === 1,
        'El registro ACTIVO comprueba que el estudiante no tenga otra inscripción ACTIVA en el período.'
    );

    verificarSecretaria(
        contarConsultasInscripcionSecretaria(
            $resultado['solicitudes'],
            'capacidad'
        ) === 1,
        'El registro ACTIVO comprueba la capacidad de la sección.'
    );

    // 31. Registro de inscripción INACTIVA.
    $resultado = ejecutarRegistroInscripcionSecretaria(
        [],
        [
            'id_estudiante' => 7,
            'id_periodo' => 2026,
            'id_grado' => 2,
            'id_seccion' => 5,
            'fecha_inscripcion' => '2026-01-15',
            'estado' => 'INACTIVA',
        ]
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 201,
        'Se permite registrar una inscripción INACTIVA.'
    );

    verificarSecretaria(
        contarConsultasInscripcionSecretaria(
            $resultado['solicitudes'],
            'duplicidad'
        ) === 0
        && contarConsultasInscripcionSecretaria(
            $resultado['solicitudes'],
            'capacidad'
        ) === 0,
        'Una inscripción INACTIVA no comprueba duplicidad ni consume capacidad.'
    );

    // 32. Sección inexistente.
    $resultado = ejecutarRegistroInscripcionSecretaria(
        ['seccion_inexistente' => true]
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 404,
        'Se rechaza el registro cuando la sección no existe.'
    );

    // 33. Sección perteneciente a otro grado.
    $resultado = ejecutarRegistroInscripcionSecretaria(
        ['seccion_grado' => 3]
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400,
        'Se rechaza una sección que no pertenece al grado indicado.'
    );

    // 34. Estudiante con otra inscripción ACTIVA en el período.
    $resultado = ejecutarRegistroInscripcionSecretaria(
        ['duplicada' => true]
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 409,
        'Se impide registrar otra inscripción ACTIVA del mismo estudiante en el período.'
    );

    verificarSecretaria(
        contarConsultasInscripcionSecretaria(
            $resultado['solicitudes'],
            'capacidad'
        ) === 0,
        'Si existe duplicidad, no se continúa con la consulta de capacidad.'
    );

    // 35. Sección sin capacidad disponible.
    $resultado = ejecutarRegistroInscripcionSecretaria(
        [
            'capacidad' => 2,
            'ocupadas' => [
                ['id_inscripcion' => 61],
                ['id_inscripcion' => 62],
            ],
        ]
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 409,
        'Se rechaza el registro cuando la sección alcanzó su capacidad.'
    );

    // 35.1. Capacidad cero: ilimitada.
    $resultado = ejecutarRegistroInscripcionSecretaria(
        [
            'capacidad' => 0,
            'ocupadas' => array_fill(0, 50, ['id_inscripcion' => 70]),
        ]
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 201,
        'La capacidad 0 se interpreta como ilimitada.'
    );

    // 35.2. Capacidad mínima: una plaza disponible.
    $resultado = ejecutarRegistroInscripcionSecretaria(
        [
            'capacidad' => 1,
            'ocupadas' => [],
        ]
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 201,
        'Se permite registrar cuando la capacidad es 1 y no hay plazas ocupadas.'
    );

    // 35.3. Capacidad máxima: 29 de 30 plazas ocupadas.
    $resultado = ejecutarRegistroInscripcionSecretaria(
        [
            'capacidad' => 30,
            'ocupadas' => array_fill(0, 29, ['id_inscripcion' => 71]),
        ]
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 201,
        'Se permite registrar cuando hay 29 de 30 plazas ocupadas.'
    );

    // 35.4. Capacidad máxima alcanzada: 30 de 30.
    $resultado = ejecutarRegistroInscripcionSecretaria(
        [
            'capacidad' => 30,
            'ocupadas' => array_fill(0, 30, ['id_inscripcion' => 72]),
        ]
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 409,
        'Se rechaza el registro cuando las 30 plazas están ocupadas.'
    );

    // 35.5. Capacidad NULL: dato inválido en la sección.
    $resultado = ejecutarRegistroInscripcionSecretaria(
        ['capacidad' => null]
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500,
        'Se detecta como error de integridad una capacidad NULL.'
    );

    // 35.6. Capacidad superior al máximo permitido.
    $resultado = ejecutarRegistroInscripcionSecretaria(
        ['capacidad' => 31]
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500,
        'Se detecta como error de integridad una capacidad superior a 30.'
    );

    // 35.7. Campo capacidad ausente.
    $resultado = ejecutarRegistroInscripcionSecretaria(
        ['capacidad_omitida' => true]
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500,
        'Se detecta como error de integridad una sección sin capacidad definida.'
    );

    // 36. Error al consultar la sección.
    $resultado = ejecutarRegistroInscripcionSecretaria(
        ['seccion_error' => true]
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500,
        'Se informa el error al consultar la sección durante el registro.'
    );

    // 37. Error al comprobar duplicidad.
    $resultado = ejecutarRegistroInscripcionSecretaria(
        ['duplicidad_error' => true]
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500,
        'Se informa el error al comprobar duplicidad de inscripción.'
    );

    // 38. Error al comprobar capacidad.
    $resultado = ejecutarRegistroInscripcionSecretaria(
        [
            'capacidad' => 2,
            'capacidad_error' => true,
        ]
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500,
        'Se informa el error al comprobar la capacidad de la sección.'
    );

    // 39. La base de datos no devuelve el registro insertado.
    $resultado = ejecutarRegistroInscripcionSecretaria(
        ['insert_empty' => true]
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500,
        'Se rechaza un registro que no devuelve la inscripción creada.'
    );

    echo "\n--- Actualización de inscripciones ---\n";

    // 40. Desactivar una inscripción ACTIVA.
    $resultado = ejecutarActualizacionInscripcionSecretaria(
        [],
        ['estado' => 'INACTIVA']
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 200,
        'Se puede desactivar una inscripción ACTIVA.'
    );

    verificarSecretaria(
        contarConsultasInscripcionSecretaria(
            $resultado['solicitudes'],
            'duplicidad'
        ) === 0
        && contarConsultasInscripcionSecretaria(
            $resultado['solicitudes'],
            'capacidad'
        ) === 0,
        'Desactivar una inscripción no vuelve a comprobar duplicidad ni capacidad.'
    );

    // 41. Cambiar únicamente la fecha.
    $resultado = ejecutarActualizacionInscripcionSecretaria(
        [],
        ['fecha_inscripcion' => '2026-02-01']
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 200,
        'Se puede actualizar únicamente la fecha de inscripción.'
    );

    verificarSecretaria(
        contarConsultasInscripcionSecretaria(
            $resultado['solicitudes'],
            'duplicidad'
        ) === 0
        && contarConsultasInscripcionSecretaria(
            $resultado['solicitudes'],
            'capacidad'
        ) === 0,
        'Cambiar únicamente la fecha no comprueba disponibilidad.'
    );

    // 42. Reactivar una inscripción INACTIVA.
    $resultado = ejecutarActualizacionInscripcionSecretaria(
        [
            'inscripcion_actual' => [
                'id_inscripcion' => 50,
                'id_estudiante' => 7,
                'id_periodo' => 2026,
                'id_grado' => 2,
                'id_seccion' => 5,
                'fecha_inscripcion' => '2026-01-15',
                'estado' => 'INACTIVA',
            ],
        ],
        ['estado' => 'ACTIVA']
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 200,
        'Se puede reactivar una inscripción INACTIVA cuando hay disponibilidad.'
    );

    verificarSecretaria(
        contarConsultasInscripcionSecretaria(
            $resultado['solicitudes'],
            'duplicidad'
        ) === 1
        && contarConsultasInscripcionSecretaria(
            $resultado['solicitudes'],
            'capacidad'
        ) === 1,
        'Reactivar una inscripción comprueba duplicidad y capacidad.'
    );

    // 43. Reactivar cuando existe otra inscripción ACTIVA.
    $resultado = ejecutarActualizacionInscripcionSecretaria(
        [
            'inscripcion_actual' => [
                'id_inscripcion' => 50,
                'id_estudiante' => 7,
                'id_periodo' => 2026,
                'id_grado' => 2,
                'id_seccion' => 5,
                'fecha_inscripcion' => '2026-01-15',
                'estado' => 'INACTIVA',
            ],
            'duplicadas' => [
                ['id_inscripcion' => 99],
            ],
        ],
        ['estado' => 'ACTIVA']
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 409,
        'Se impide reactivar una inscripción si el estudiante ya tiene otra ACTIVA en el período.'
    );

    // 44. Cambiar ubicación de inscripción ACTIVA.
    $resultado = ejecutarActualizacionInscripcionSecretaria(
        [],
        ['id_seccion' => 6]
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 200,
        'Se permite cambiar la sección de una inscripción ACTIVA si cumple las reglas.'
    );

    verificarSecretaria(
        contarConsultasInscripcionSecretaria(
            $resultado['solicitudes'],
            'duplicidad'
        ) === 1
        && contarConsultasInscripcionSecretaria(
            $resultado['solicitudes'],
            'capacidad'
        ) === 1,
        'Cambiar la ubicación de una inscripción ACTIVA comprueba duplicidad y capacidad.'
    );

    // 45. Cambiar ubicación de inscripción INACTIVA.
    $resultado = ejecutarActualizacionInscripcionSecretaria(
        [
            'inscripcion_actual' => [
                'id_inscripcion' => 50,
                'id_estudiante' => 7,
                'id_periodo' => 2026,
                'id_grado' => 2,
                'id_seccion' => 5,
                'fecha_inscripcion' => '2026-01-15',
                'estado' => 'INACTIVA',
            ],
        ],
        ['id_seccion' => 6]
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 200,
        'Se puede cambiar la ubicación de una inscripción INACTIVA.'
    );

    verificarSecretaria(
        contarConsultasInscripcionSecretaria(
            $resultado['solicitudes'],
            'duplicidad'
        ) === 0
        && contarConsultasInscripcionSecretaria(
            $resultado['solicitudes'],
            'capacidad'
        ) === 0,
        'Cambiar la ubicación de una inscripción INACTIVA no comprueba disponibilidad.'
    );

    // 46. La nueva sección no existe.
    $resultado = ejecutarActualizacionInscripcionSecretaria(
        ['seccion_inexistente' => true],
        ['id_seccion' => 6]
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 404,
        'Se rechaza cambiar la ubicación hacia una sección inexistente.'
    );

    // 47. La nueva sección pertenece a otro grado.
    $resultado = ejecutarActualizacionInscripcionSecretaria(
        ['seccion_grado' => 3],
        ['id_seccion' => 6]
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400,
        'Se rechaza cambiar la ubicación hacia una sección de otro grado.'
    );

    // 48. Inscripción que se intenta actualizar no existe.
    $resultado = ejecutarActualizacionInscripcionSecretaria(
        ['actual_inexistente' => true],
        ['estado' => 'INACTIVA']
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 404,
        'Se rechaza actualizar una inscripción inexistente.'
    );

    // 49. Error al consultar inscripción actual.
    $resultado = ejecutarActualizacionInscripcionSecretaria(
        ['actual_error' => true],
        ['estado' => 'INACTIVA']
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500,
        'Se informa un error al consultar la inscripción que se desea actualizar.'
    );

    // 50. Error al actualizar la inscripción.
    $resultado = ejecutarActualizacionInscripcionSecretaria(
        ['update_inscripcion_error' => true],
        ['estado' => 'INACTIVA']
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400,
        'Se informa el error de base de datos al actualizar una inscripción.'
    );

    // 51. Actualización sin fila devuelta.
    $resultado = ejecutarActualizacionInscripcionSecretaria(
        ['update_inscripcion_empty' => true],
        ['estado' => 'INACTIVA']
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 404,
        'Se rechaza una actualización que no devuelve la inscripción modificada.'
    );


    // ============================================================
    // VINCULACIÓN DE REPRESENTANTES
    // ============================================================

    // 52. Rechaza un cuerpo que no sea un array.
    $resultado = ejecutarVinculacionRepresentanteSecretaria(
        [],
        'datos-invalidos'
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400,
        '52. Rechaza un cuerpo que no sea un array.'
    );

    // 53. Rechaza un identificador de estudiante inválido.
    $resultado = ejecutarVinculacionRepresentanteSecretaria([], [
        'id_estudiante' => 0,
        'id_representante' => 4,
        'parentesco' => 'Madre',
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400,
        '53. Rechaza un identificador de estudiante inválido.'
    );

    // 54. Rechaza un identificador de representante inválido.
    $resultado = ejecutarVinculacionRepresentanteSecretaria([], [
        'id_estudiante' => 7,
        'id_representante' => -4,
        'parentesco' => 'Madre',
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400,
        '54. Rechaza un identificador de representante inválido.'
    );

    // 55. Rechaza un parentesco vacío.
    $resultado = ejecutarVinculacionRepresentanteSecretaria([], [
        'id_estudiante' => 7,
        'id_representante' => 4,
        'parentesco' => '   ',
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400,
        '55. Rechaza un parentesco vacío.'
    );

    // 56. No permite vincular un estudiante inexistente.
    $resultado = ejecutarVinculacionRepresentanteSecretaria([
        'estudiante_inexistente' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 404,
        '56. Rechaza un estudiante inexistente.'
    );

    // 57. No permite vincular un estudiante inactivo.
    $resultado = ejecutarVinculacionRepresentanteSecretaria([
        'estudiante_estado' => false,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 409,
        '57. Rechaza un estudiante inactivo.'
    );

    // 58. Detiene el proceso si falla la consulta del estudiante.
    $resultado = ejecutarVinculacionRepresentanteSecretaria([
        'estudiante_error' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500,
        '58. Devuelve error si falla la consulta del estudiante.'
    );

    // 59. No permite vincular un representante inexistente.
    $resultado = ejecutarVinculacionRepresentanteSecretaria([
        'representante_inexistente' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 404,
        '59. Rechaza un representante inexistente.'
    );

    // 60. Rechaza un representante sin usuario institucional.
    $resultado = ejecutarVinculacionRepresentanteSecretaria([
        'representante_sin_usuario' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 409,
        '60. Rechaza un representante sin usuario institucional.'
    );

    // 61. Detiene el proceso si falla la consulta del representante.
    $resultado = ejecutarVinculacionRepresentanteSecretaria([
        'representante_error' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500,
        '61. Devuelve error si falla la consulta del representante.'
    );

    // 62. Rechaza un usuario institucional inexistente.
    $resultado = ejecutarVinculacionRepresentanteSecretaria([
        'usuario_inexistente' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 409,
        '62. Rechaza un usuario institucional inexistente.'
    );

    // 63. Rechaza una cuenta institucional inactiva.
    $resultado = ejecutarVinculacionRepresentanteSecretaria([
        'usuario_estado' => false,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 409,
        '63. Rechaza una cuenta institucional inactiva.'
    );

    // 64. Rechaza un usuario institucional sin rol.
    $resultado = ejecutarVinculacionRepresentanteSecretaria([
        'usuario_sin_rol' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 409,
        '64. Rechaza un usuario institucional sin rol válido.'
    );

    // 65. Devuelve error si falla la consulta administrativa del usuario.
    $resultado = ejecutarVinculacionRepresentanteSecretaria([
        'usuario_error' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500,
        '65. Devuelve error ante un fallo de consulta del usuario.'
    );

    // 66. Devuelve 503 si el servicio administrativo del usuario no está disponible.
    $resultado = ejecutarVinculacionRepresentanteSecretaria([
        'usuario_servicio' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 503,
        '66. Devuelve 503 si no está disponible el servicio de usuarios.'
    );

    // 67. Rechaza un rol institucional inexistente.
    $resultado = ejecutarVinculacionRepresentanteSecretaria([
        'rol_inexistente' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 409,
        '67. Rechaza un rol institucional inexistente.'
    );

    // 68. Rechaza un usuario cuyo rol vigente no sea Representante.
    $resultado = ejecutarVinculacionRepresentanteSecretaria([
        'rol_incorrecto' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 409,
        '68. Rechaza un usuario con rol institucional incorrecto.'
    );

    // 69. Devuelve error si falla la consulta del rol.
    $resultado = ejecutarVinculacionRepresentanteSecretaria([
        'rol_error' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500,
        '69. Devuelve error ante un fallo de consulta del rol.'
    );

    // 70. Devuelve 503 si el servicio de roles no está disponible.
    $resultado = ejecutarVinculacionRepresentanteSecretaria([
        'rol_servicio' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 503,
        '70. Devuelve 503 si no está disponible el servicio de roles.'
    );

    // 71. Devuelve error si falla la inserción del vínculo.
    $resultado = ejecutarVinculacionRepresentanteSecretaria([
        'vinculo_error' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400,
        '71. Devuelve error si falla la inserción del vínculo.'
    );

    // 72. Rechaza un vínculo duplicado.
    $resultado = ejecutarVinculacionRepresentanteSecretaria([
        'vinculo_duplicado' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400,
        '72. Rechaza un vínculo duplicado cuando la inserción falla.'
    );

    // 73. Comprueba que una vinculación válida se complete.
    $resultado = ejecutarVinculacionRepresentanteSecretaria();

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 201,
        '73. Crea correctamente un vínculo válido.'
    );

        // 74. Comprueba que la inserción use los identificadores validados
    //     y no acepte un id_usuario proporcionado por el cliente.
    $resultado = ejecutarVinculacionRepresentanteSecretaria([], [
        'id_estudiante' => 7,
        'id_representante' => 4,
        'parentesco' => 'Madre',
        'es_principal' => true,
        'id_usuario' => 99999,
        'id_rol' => 99999,
    ]);

    $insercionesVinculo = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $solicitud): bool =>
            ($solicitud['method'] ?? '') === 'POST'
            && str_contains(
                (string) ($solicitud['path'] ?? ''),
                'estudiante_representante'
            )
    ));

       $bodyInsercion = [];

    if (isset($insercionesVinculo[0]['body'])) {
        $bodyDecodificado = json_decode(
            (string) $insercionesVinculo[0]['body'],
            true
        );

        if (
            is_array($bodyDecodificado)
            && isset($bodyDecodificado[0])
            && is_array($bodyDecodificado[0])
        ) {
            $bodyInsercion = $bodyDecodificado[0];
        }
    }

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 201
        && count($insercionesVinculo) === 1
        && ($bodyInsercion['id_estudiante'] ?? null) === 7
        && ($bodyInsercion['id_representante'] ?? null) === 4
        && !array_key_exists('id_usuario', $bodyInsercion)
        && !array_key_exists('id_rol', $bodyInsercion),
        '74. La inserción utiliza los identificadores validados y no datos institucionales del cliente.'
    );

    // 75. Comprueba que una vinculación rechazada durante las validaciones
    //     no llegue a insertar registros.
    $resultado = ejecutarVinculacionRepresentanteSecretaria([
        'usuario_estado' => false,
    ]);

    $insercionesRechazadas = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $solicitud): bool =>
            ($solicitud['method'] ?? '') === 'POST'
            && str_contains(
                (string) ($solicitud['path'] ?? ''),
                'estudiante_representante'
            )
    ));

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 409
        && count($insercionesRechazadas) === 0,
        '75. No inserta el vínculo cuando el usuario institucional está inactivo.'
    );

        /*
     * ---------------------------------------------------------
     * CREACIÓN Y COMPENSACIÓN DE REPRESENTANTES
     * ---------------------------------------------------------
     */

    // 76. Creación completa de Auth, usuario y representante.
    $resultado = ejecutarCrearRepresentanteSecretaria();

    $creacionesAuth = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'POST'
            && str_ends_with(
                (string) ($s['path'] ?? ''),
                '/auth/v1/admin/users'
            )
    ));

    $creacionesUsuario = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'POST'
            && str_ends_with(
                (string) ($s['path'] ?? ''),
                '/usuarios'
            )
    ));

    $creacionesRepresentante = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'POST'
            && str_ends_with(
                (string) ($s['path'] ?? ''),
                '/representantes'
            )
    ));

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 201
        && count($creacionesAuth) === 1
        && count($creacionesUsuario) === 1
        && count($creacionesRepresentante) === 1,
        '76. Crea correctamente la identidad Auth, el usuario y el representante.'
    );

    // 77. Rechaza un correo duplicado antes de crear identidad Auth.
    $resultado = ejecutarCrearRepresentanteSecretaria([
        'crear_usuario_duplicado' => true,
    ]);

    $creacionesAuth = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'POST'
            && str_ends_with(
                (string) ($s['path'] ?? ''),
                '/auth/v1/admin/users'
            )
    ));

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 409
        && count($creacionesAuth) === 0,
        '77. Rechaza el correo duplicado antes de crear una identidad Auth.'
    );

    // 78. No intenta eliminar una identidad con UUID inválido.
    $resultado = ejecutarCrearRepresentanteSecretaria([
        'crear_auth_uuid_invalido' => true,
    ]);

    $eliminacionesAuth = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'DELETE'
            && str_contains(
                (string) ($s['path'] ?? ''),
                '/auth/v1/admin/users/'
            )
    ));

    $creacionesUsuario = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'POST'
            && str_ends_with(
                (string) ($s['path'] ?? ''),
                '/usuarios'
            )
    ));

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 502
        && count($eliminacionesAuth) === 0
        && count($creacionesUsuario) === 0,
        '78. Rechaza el UUID inválido sin intentar eliminarlo ni crear el perfil.'
    );


    // 79. Si falla la creación del perfil, elimina primero el perfil parcial por auth_user_id y después Auth.
    $resultado = ejecutarCrearRepresentanteSecretaria([
        'crear_usuario_error' => true,
    ]);

    $eliminacionesPerfil = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'DELETE'
            && str_ends_with(
                (string) ($s['path'] ?? ''),
                '/usuarios'
            )
    ));

    $eliminacionesAuth = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'DELETE'
            && str_contains(
                (string) ($s['path'] ?? ''),
                '/auth/v1/admin/users/'
            )
    ));

    $consultaPerfil = $eliminacionesPerfil[0]['query'] ?? [];

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400
        && count($eliminacionesPerfil) === 1
        && ($consultaPerfil['auth_user_id'] ?? null)
            === 'eq.123e4567-e89b-42d3-a456-426614174000'
        && count($eliminacionesAuth) === 1,
        '79. Elimina el perfil parcial por auth_user_id y después intenta eliminar Auth cuando falla la inserción.'
    );

    // 80. Si falla la eliminación de Auth, informa que la compensación quedó incompleta.
    $resultado = ejecutarCrearRepresentanteSecretaria([
        'crear_usuario_error' => true,
        'crear_auth_delete_error' => true,
    ]);

    $eliminacionesPerfil = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'DELETE'
            && str_ends_with(
                (string) ($s['path'] ?? ''),
                '/usuarios'
            )
    ));

    $eliminacionesAuth = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'DELETE'
            && str_contains(
                (string) ($s['path'] ?? ''),
                '/auth/v1/admin/users/'
            )
    ));

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500
        && count($eliminacionesPerfil) === 1
        && count($eliminacionesAuth) === 1,
        '80. Informa compensación incompleta cuando falla la eliminación de Auth.'
    );

    // 81. Si el id_usuario es inválido, elimina el perfil por auth_user_id y Auth.
    $resultado = ejecutarCrearRepresentanteSecretaria([
        'crear_usuario_id_invalido' => true,
    ]);

    $eliminacionesPerfil = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'DELETE'
            && str_ends_with(
                (string) ($s['path'] ?? ''),
                '/usuarios'
            )
    ));

    $eliminacionesAuth = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'DELETE'
            && str_contains(
                (string) ($s['path'] ?? ''),
                '/auth/v1/admin/users/'
            )
    ));

    $consultaPerfil = $eliminacionesPerfil[0]['query'] ?? [];

    $indiceDeletePerfil = null;
    $indiceDeleteAuth = null;

    foreach ($resultado['solicitudes'] as $indice => $solicitud) {
        if (
            ($solicitud['method'] ?? '') === 'DELETE'
            && str_ends_with(
                (string) ($solicitud['path'] ?? ''),
                '/usuarios'
            )
        ) {
            $indiceDeletePerfil = $indice;
        }

        if (
            ($solicitud['method'] ?? '') === 'DELETE'
            && str_contains(
                (string) ($solicitud['path'] ?? ''),
                '/auth/v1/admin/users/'
            )
        ) {
            $indiceDeleteAuth = $indice;
        }
    }

    $creacionesRepresentante = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'POST'
            && str_ends_with(
                (string) ($s['path'] ?? ''),
                '/representantes'
            )
    ));

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500
        && count($eliminacionesPerfil) === 1
        && ($consultaPerfil['auth_user_id'] ?? null)
            === 'eq.123e4567-e89b-42d3-a456-426614174000'
        && count($eliminacionesAuth) === 1
        && $indiceDeletePerfil !== null
        && $indiceDeleteAuth !== null
        && $indiceDeletePerfil < $indiceDeleteAuth
        && count($creacionesRepresentante) === 0,
        '81. Compensa perfil y Auth en orden cuando el id_usuario devuelto es inválido.'
    );


    // 85. Si falla la eliminación del perfil parcial, igualmente intenta eliminar Auth.
    $resultado = ejecutarCrearRepresentanteSecretaria([
        'crear_usuario_error' => true,
        'crear_perfil_delete_error' => true,
    ]);

    $eliminacionesPerfil = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'DELETE'
            && str_ends_with(
                (string) ($s['path'] ?? ''),
                '/usuarios'
            )
    ));

    $eliminacionesAuth = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'DELETE'
            && str_contains(
                (string) ($s['path'] ?? ''),
                '/auth/v1/admin/users/'
            )
    ));

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500
        && count($eliminacionesPerfil) === 1
        && count($eliminacionesAuth) === 1,
        '85. Informa compensación incompleta e intenta eliminar Auth aunque falle la eliminación del perfil parcial.'
    );


    // 82. Si falla el representante, intenta eliminar perfil y Auth.
    $resultado = ejecutarCrearRepresentanteSecretaria([
        'crear_representante_error' => true,
    ]);

    $eliminacionesPerfil = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'DELETE'
            && str_ends_with(
                (string) ($s['path'] ?? ''),
                '/usuarios'
            )
    ));

    $eliminacionesAuth = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'DELETE'
            && str_contains(
                (string) ($s['path'] ?? ''),
                '/auth/v1/admin/users/'
            )
    ));

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400
        && count($eliminacionesPerfil) === 1
        && count($eliminacionesAuth) === 1,
        '82. Intenta eliminar el perfil y Auth cuando falla la creación del representante.'
    );

    // 83. Intenta eliminar Auth aunque falle la eliminación del perfil.
    $resultado = ejecutarCrearRepresentanteSecretaria([
        'crear_representante_error' => true,
        'crear_perfil_delete_error' => true,
    ]);

    $eliminacionesPerfil = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'DELETE'
            && str_ends_with(
                (string) ($s['path'] ?? ''),
                '/usuarios'
            )
    ));

    $eliminacionesAuth = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'DELETE'
            && str_contains(
                (string) ($s['path'] ?? ''),
                '/auth/v1/admin/users/'
            )
    ));

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400
        && count($eliminacionesPerfil) === 1
        && count($eliminacionesAuth) === 1,
        '83. Intenta eliminar Auth incluso si falla la eliminación del perfil.'
    );

    // 84. Detecta el fallo de eliminación de Auth tras fallar el representante.
    $resultado = ejecutarCrearRepresentanteSecretaria([
        'crear_representante_error' => true,
        'crear_auth_delete_error' => true,
    ]);

    $eliminacionesPerfil = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'DELETE'
            && str_ends_with(
                (string) ($s['path'] ?? ''),
                '/usuarios'
            )
    ));

    $eliminacionesAuth = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'DELETE'
            && str_contains(
                (string) ($s['path'] ?? ''),
                '/auth/v1/admin/users/'
            )
    ));

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400
        && count($eliminacionesPerfil) === 1
        && count($eliminacionesAuth) === 1,
        '84. Ejecuta ambas compensaciones aunque falle la eliminación de Auth.'
    );

    // 86. Si Auth devuelve error junto con UUID válido, intenta eliminar la identidad.
    $resultado = ejecutarCrearRepresentanteSecretaria([
        'crear_auth_error_con_uuid' => true,
    ]);

    $eliminacionesAuth = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'DELETE'
            && str_contains(
                (string) ($s['path'] ?? ''),
                '/auth/v1/admin/users/'
            )
    ));

    $creacionesUsuario = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'POST'
            && str_ends_with(
                (string) ($s['path'] ?? ''),
                '/usuarios'
            )
    ));

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 502
        && count($eliminacionesAuth) === 1
        && count($creacionesUsuario) === 0,
        '86. Compensa la identidad Auth cuando devuelve un error junto con un UUID válido.'
    );

    // 87. Conserva el 502 si también falla la compensación de Auth.
    $resultado = ejecutarCrearRepresentanteSecretaria([
        'crear_auth_error_con_uuid' => true,
        'crear_auth_delete_error' => true,
    ]);

    $eliminacionesAuth = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'DELETE'
            && str_contains(
                (string) ($s['path'] ?? ''),
                '/auth/v1/admin/users/'
            )
    ));

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 502
        && count($eliminacionesAuth) === 1,
        '87. Conserva el error 502 y registra el fallo si no puede eliminar la identidad Auth.'
    );

    echo "\n--- Representantes: edición y desvinculación ---\n";

    // 88. Actualización válida de representante.
    $resultado = ejecutarActualizarRepresentanteSecretaria();

    $payloadRepresentante = cuerpoSolicitudSecretaria(
        $resultado['solicitudes'],
        'PATCH',
        '/representantes'
    );

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 200
        && is_array($payloadRepresentante)
        && ($payloadRepresentante['nombres'] ?? '') === 'Ana Maria'
        && ($payloadRepresentante['telefono'] ?? '') === '04149999999'
        && !array_key_exists('correo', $payloadRepresentante),
        '88. Actualiza nombres y teléfono del representante sin tocar el correo.'
    );

    // 89. ID inválido.
    $resultado = ejecutarActualizarRepresentanteSecretaria([], [
        'nombres' => 'Ana Maria',
    ], 0);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400
        && $resultado['solicitudes'] === [],
        '89. Rechaza actualizar un representante con ID inválido sin consultar la base.'
    );

    // 90. Cuerpo vacío rechazado.
    $entorno = crearEntornoSecretaria();
    $respuestaVacia = $entorno['controller']->actualizarRepresentante([
        'params' => ['id' => 4],
        'body' => [],
        'files' => [],
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($respuestaVacia) === 400
        && $entorno['solicitudes'] === [],
        '90. Rechaza una actualización de representante sin datos.'
    );

    // 91. No permite editar el correo.
    $resultado = ejecutarActualizarRepresentanteSecretaria([], [
        'correo' => 'otro@example.com',
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400
        && $resultado['solicitudes'] === [],
        '91. Bloquea la edición del correo del representante.'
    );

    // 92. Solo valores nulos.
    $resultado = ejecutarActualizarRepresentanteSecretaria([], [
        'nombres' => null,
        'telefono' => null,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400
        && $resultado['solicitudes'] === [],
        '92. Rechaza actualizaciones de representante con todos los campos nulos.'
    );

    // 93. Nombre obligatorio vacío.
    $resultado = ejecutarActualizarRepresentanteSecretaria([], [
        'nombres' => '   ',
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400
        && $resultado['solicitudes'] === [],
        '93. Rechaza nombres vacíos al actualizar un representante.'
    );

    // 94. Cédula negativa.
    $resultado = ejecutarActualizarRepresentanteSecretaria([], [
        'cedula' => '-12345678',
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400
        && $resultado['solicitudes'] === [],
        '94. Rechaza cédulas negativas al actualizar un representante.'
    );

    // 95. Error de base de datos al actualizar.
    $resultado = ejecutarActualizarRepresentanteSecretaria([
        'actualizar_representante_error' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400,
        '95. Informa el error cuando falla la actualización del representante.'
    );

    // 96. Representante inexistente.
    $resultado = ejecutarActualizarRepresentanteSecretaria([
        'actualizar_representante_empty' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 404,
        '96. Devuelve 404 al actualizar un representante inexistente.'
    );

    // 97. Listado de vínculos.
    $resultado = ejecutarListarVinculosSecretaria();

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 200
        && count($resultado['respuesta']['body']['vinculos'] ?? []) === 1
        && ($resultado['solicitudes'][0]['method'] ?? '') === 'GET'
        && str_ends_with(
            (string) ($resultado['solicitudes'][0]['path'] ?? ''),
            '/estudiante_representante'
        ),
        '97. Lista los vínculos estudiante-representante.'
    );

    // 98. Error al listar vínculos.
    $resultado = ejecutarListarVinculosSecretaria([
        'vinculos_listar_error' => true,
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500,
        '98. Informa el error cuando no se pueden listar los vínculos.'
    );

    // 99. Desvinculación válida.
    $resultado = ejecutarDesvincularRepresentanteSecretaria();

    $consultaVinculo = null;
    $eliminacionVinculo = null;

    foreach ($resultado['solicitudes'] as $solicitud) {
        if (
            ($solicitud['method'] ?? '') === 'GET'
            && str_ends_with((string) ($solicitud['path'] ?? ''), '/estudiante_representante')
        ) {
            $consultaVinculo = $solicitud;
        }

        if (
            ($solicitud['method'] ?? '') === 'DELETE'
            && str_ends_with((string) ($solicitud['path'] ?? ''), '/estudiante_representante')
        ) {
            $eliminacionVinculo = $solicitud;
        }
    }

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 200
        && is_array($consultaVinculo)
        && ($consultaVinculo['query']['id_estudiante'] ?? null) === 'eq.7'
        && ($consultaVinculo['query']['id_representante'] ?? null) === 'eq.4'
        && is_array($eliminacionVinculo)
        && ($eliminacionVinculo['query']['id_estudiante'] ?? null) === 'eq.7'
        && ($eliminacionVinculo['query']['id_representante'] ?? null) === 'eq.4',
        '99. Desvincula un representante tras comprobar el vínculo exacto.'
    );

    // 100. Parámetros inválidos.
    $resultado = ejecutarDesvincularRepresentanteSecretaria([], 0, 4);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400
        && $resultado['solicitudes'] === [],
        '100. Rechaza la desvinculación con identificadores inválidos.'
    );

    // 101. Error al comprobar el vínculo.
    $resultado = ejecutarDesvincularRepresentanteSecretaria([
        'desvincular_select_error' => true,
    ]);

    $eliminaciones = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'DELETE'
            && str_ends_with((string) ($s['path'] ?? ''), '/estudiante_representante')
    ));

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500
        && count($eliminaciones) === 0,
        '101. No desvincula si falla la comprobación previa del vínculo.'
    );

    // 102. Vínculo inexistente.
    $resultado = ejecutarDesvincularRepresentanteSecretaria([
        'desvincular_inexistente' => true,
    ]);

    $eliminaciones = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'DELETE'
            && str_ends_with((string) ($s['path'] ?? ''), '/estudiante_representante')
    ));

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 404
        && count($eliminaciones) === 0,
        '102. Devuelve 404 y no elimina cuando el vínculo no existe.'
    );

    // 103. Error al eliminar el vínculo.
    $resultado = ejecutarDesvincularRepresentanteSecretaria([
        'desvincular_delete_error' => true,
    ]);

    $eliminaciones = array_values(array_filter(
        $resultado['solicitudes'],
        static fn (array $s): bool =>
            ($s['method'] ?? '') === 'DELETE'
            && str_ends_with((string) ($s['path'] ?? ''), '/estudiante_representante')
    ));

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 400
        && count($eliminaciones) === 1,
        '103. Informa el error cuando falla la eliminación del vínculo.'
    );

    echo "\n--- Horarios de Secretaría ---\n";

    // 104. Listado ampliado de horarios.
    $resultado = ejecutarListarHorariosSecretaria();

    $respuestaHorarios = $resultado['respuesta']['body'] ?? [];
    $tablasConsultadas = array_map(
        static fn (array $s): string => (string) (
            $s['path'] ?? ''
        ),
        array_values(array_filter(
            $resultado['solicitudes'],
            static fn (array $s): bool => ($s['method'] ?? '') === 'GET'
        ))
    );

    $todasLasTablas = true;

    foreach (
        [
            '/secciones',
            '/grados',
            '/aulas',
            '/turnos',
            '/horarios',
            '/asignaciones_docentes',
            '/docentes',
            '/asignaturas',
        ] as $tabla
    ) {
        $encontrada = false;

        foreach ($tablasConsultadas as $ruta) {
            if (str_ends_with($ruta, $tabla)) {
                $encontrada = true;
                break;
            }
        }

        if (!$encontrada) {
            $todasLasTablas = false;
            break;
        }
    }

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 200
        && $todasLasTablas
        && count($respuestaHorarios['horarios'] ?? []) === 1
        && count($respuestaHorarios['asignaciones'] ?? []) === 1
        && count($respuestaHorarios['docentes'] ?? []) === 1
        && count($respuestaHorarios['asignaturas'] ?? []) === 1
        && count($respuestaHorarios['aulas'] ?? []) === 1
        && count($respuestaHorarios['turnos'] ?? []) === 1,
        '104. El listado de horarios incluye catálogos, asignaciones y horarios.'
    );

    // 105. Error al consultar horarios.
    $resultado = ejecutarListarHorariosSecretaria([
        'horarios_error_tabla' => 'horarios',
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500,
        '105. Informa el error cuando falla la consulta de horarios.'
    );

    // 106. Error al consultar docentes.
    $resultado = ejecutarListarHorariosSecretaria([
        'horarios_error_tabla' => 'docentes',
    ]);

    verificarSecretaria(
        estadoRespuestaSecretaria($resultado['respuesta']) === 500,
        '106. Informa el error cuando falla un catálogo del listado de horarios.'
    );

} catch (Throwable $e) {

    fwrite(STDERR, "\nARCHIVO DEL ERROR: " . $e->getFile() . "\n");
    fwrite(STDERR, "LINEA DEL ERROR: " . $e->getLine() . "\n");
    fwrite(STDERR, "TRAZA:\n" . $e->getTraceAsString() . "\n");

    $failures++;
    $checks++;

    fwrite(
        STDERR,
        "\n[ERROR] Excepción durante las pruebas: "
        . $e->getMessage()
        . "\n"
    );

} finally {
    foreach ($archivosTemporales as $archivoTemporal) {
        if (is_string($archivoTemporal) && is_file($archivoTemporal)) {
            @unlink($archivoTemporal);
        }
    }
}

echo "\n========================================\n";
echo "Comprobaciones de Secretaría: {$checks}\n";
echo "Fallos: {$failures}\n";
echo "========================================\n";

if ($failures > 0) {
    exit(1);
}

echo "OK: pruebas de Secretaría finalizadas correctamente.\n";