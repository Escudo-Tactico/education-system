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
 * Permite probar cargas, reemplazos y eliminaciones
 * sin ejecutar operaciones reales en la base de datos.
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

        $solicitudes[] = [
            'method' => $method,
            'url' => $url,
            'path' => $path,
            'body' => $body,
            'headers' => $headers,
        ];

        // Consulta del recaudo existente.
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

        // Carga de un archivo en Storage.
        if (
            $method === 'POST'
            && str_contains($path, '/storage/v1/object/documentos-escolares/')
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

        // Actualización de ruta_archivo.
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

        // Eliminación de objetos en Storage.
        if (
            $method === 'DELETE'
            && str_contains($path, '/storage/v1/object/documentos-escolares/')
        ) {
            $rutasConError = $escenario['delete_error_paths'] ?? [];

            $errorEspecifico = false;

            foreach ($rutasConError as $rutaConError) {
                if (str_contains($path, rawurlencode($rutaConError))) {
                    $errorEspecifico = true;
                    break;
                }

                if (str_contains($path, $rutaConError)) {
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

Http::enableTestMode();

$archivosTemporales = [];

try {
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
            && str_contains($solicitud['path'], '/storage/v1/object/documentos-escolares/')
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
            && str_contains($solicitud['path'], '/storage/v1/object/documentos-escolares/')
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
            && str_contains($solicitud['path'], '/storage/v1/object/documentos-escolares/')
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

} catch (Throwable $e) {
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

