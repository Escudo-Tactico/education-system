<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Http;
use Throwable;

final class GaleriaController extends BaseController
{
    private const BUCKET = 'galeria-institucional';
    private const MAX_BYTES = 10485760;
    private const MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    private function asegurarClaveAdministrativa(): ?array
    {
        if (!$this->supabase->hasAdminKey()) {
            return Http::json([
                'mensaje' => 'La gestión de galería requiere SUPABASE_SECRET_KEY en el servidor.',
            ], 503);
        }

        return null;
    }

    private function esRutaPropia(string $ruta, int $idUsuario): bool
    {
        if (
            $ruta === ''
            || str_contains($ruta, '://')
            || str_contains($ruta, '\\')
            || str_contains($ruta, '?')
            || str_contains($ruta, '#')
        ) {
            return false;
        }

        return preg_match(
            '/^' . preg_quote((string) $idUsuario, '/') . '\/[a-f0-9]{32}\.(jpg|png|webp)$/i',
            $ruta
        ) === 1;
    }

    /**
     * Valida una imagen recibida mediante multipart/form-data.
     *
     * @return array{contents:string,mime:string,extension:string}|array{error:array}
     */
    private function validarImagen(mixed $archivo): array
    {
        if (!is_array($archivo)) {
            return [
                'error' => Http::json([
                    'mensaje' => 'Debes seleccionar una imagen.',
                ], 400),
            ];
        }

        $error = (int) ($archivo['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($error !== UPLOAD_ERR_OK) {
            $status = match ($error) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 413,
                UPLOAD_ERR_NO_FILE => 400,
                default => 400,
            };

            return [
                'error' => Http::json([
                    'mensaje' => $status === 413
                        ? 'La imagen supera el tamaño permitido por el servidor.'
                        : 'No se pudo recibir la imagen. Intenta seleccionarla nuevamente.',
                ], $status),
            ];
        }

        $tmp = (string) ($archivo['tmp_name'] ?? '');

        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return [
                'error' => Http::json([
                    'mensaje' => 'El archivo recibido no es una carga válida.',
                ], 400),
            ];
        }

        $size = filesize($tmp);

        if ($size === false || $size < 1) {
            return [
                'error' => Http::json([
                    'mensaje' => 'La imagen está vacía o no se pudo leer.',
                ], 400),
            ];
        }

        if ($size > self::MAX_BYTES) {
            return [
                'error' => Http::json([
                    'mensaje' => 'La imagen no puede superar los 10 MB.',
                ], 413),
            ];
        }

        if (!class_exists(\finfo::class)) {
            return [
                'error' => Http::json([
                    'mensaje' => 'El servidor no tiene habilitada la extensión Fileinfo.',
                ], 503),
            ];
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmp);
        $imageInfo = @getimagesize($tmp);

        if (
            !is_string($mime)
            || !isset(self::MIME_EXTENSIONS[$mime])
            || !is_array($imageInfo)
            || ($imageInfo['mime'] ?? '') !== $mime
        ) {
            return [
                'error' => Http::json([
                    'mensaje' => 'El archivo no es una imagen JPEG, PNG o WebP válida.',
                ], 415),
            ];
        }

        $contents = file_get_contents($tmp);

        if (!is_string($contents) || $contents === '') {
            return [
                'error' => Http::json([
                    'mensaje' => 'No se pudo leer el contenido de la imagen.',
                ], 400),
            ];
        }

        return [
            'contents' => $contents,
            'mime' => $mime,
            'extension' => self::MIME_EXTENSIONS[$mime],
        ];
    }

    /**
     * Crea una fotografía o actualiza una existente.
     *
     * POST /api/superadmin/galeria
     * multipart/form-data:
     * - id_foto: opcional, para actualizar.
     * - titulo: obligatorio.
     * - descripcion: opcional.
     * - estado: opcional.
     * - imagen: archivo opcional al actualizar, obligatorio al crear.
     */
    public function guardar(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        if ($err = $this->asegurarClaveAdministrativa()) {
            return $err;
        }

        $idUsuario = $this->enteroPositivo(
            $req['usuario']['id_usuario'] ?? null
        );

        if ($idUsuario === null) {
            return Http::json([
                'mensaje' => 'No se pudo identificar al Superadministrador autenticado.',
            ], 401);
        }

        $body = $req['body'] ?? [];
        $idFoto = null;

        if (isset($body['id_foto']) && trim((string) $body['id_foto']) !== '') {
            $idFoto = $this->enteroPositivo($body['id_foto']);

            if ($idFoto === null) {
                return Http::json([
                    'mensaje' => 'El identificador de la fotografía no es válido.',
                ], 400);
            }
        }

        $titulo = trim((string) ($body['titulo'] ?? ''));

        if ($titulo === '') {
            return Http::json([
                'mensaje' => 'El título de la fotografía es obligatorio.',
            ], 400);
        }

        if (strlen($titulo) > 180) {
            return Http::json([
                'mensaje' => 'El título no puede superar los 180 caracteres.',
            ], 400);
        }

        $existente = null;

        if ($idFoto !== null) {
            $consulta = $this->supabase->selectPrivileged(
                'galeria',
                'id_foto,id_usuario,ruta_imagen,estado',
                ['id_foto' => 'eq.' . $idFoto],
                ['maybeSingle' => true]
            );

            if ($consulta['error'] !== null) {
                return $this->logAndRespondError(
                    'GaleriaController::guardar',
                    $consulta['error'],
                    'No se pudo consultar la fotografía solicitada.',
                    500
                );
            }

            if (!is_array($consulta['data'])) {
                return Http::json([
                    'mensaje' => 'La fotografía que intentas actualizar no existe.',
                ], 404);
            }

            $existente = $consulta['data'];
        }

        $archivo = $req['files']['imagen'] ?? null;
        $hayArchivo = is_array($archivo)
            && (int) ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

        if ($idFoto === null && !$hayArchivo) {
            return Http::json([
                'mensaje' => 'Debes adjuntar una imagen para crear una fotografía de galería.',
            ], 400);
        }

        $rutaAnterior = trim((string) ($existente['ruta_imagen'] ?? ''));
        $rutaNueva = null;

        if ($hayArchivo && $rutaAnterior !== '') {
            if (!$this->esRutaPropia($rutaAnterior, $idUsuario)) {
                return Http::json([
                    'mensaje' => 'No puedes reemplazar una imagen almacenada en la carpeta de otro usuario.',
                ], 403);
            }
        }

        if ($hayArchivo) {
            $validacion = $this->validarImagen($archivo);

            if (isset($validacion['error'])) {
                return $validacion['error'];
            }

            try {
                $nombreArchivo = bin2hex(random_bytes(16))
                    . '.'
                    . $validacion['extension'];
            } catch (Throwable $e) {
                error_log('[GaleriaController::guardar] No se pudo generar un nombre aleatorio.');
                return Http::json([
                    'mensaje' => 'No se pudo preparar el archivo para su almacenamiento.',
                ], 500);
            }

            $rutaNueva = $idUsuario . '/' . $nombreArchivo;

            $subida = $this->supabase->uploadStorageObject(
                self::BUCKET,
                $rutaNueva,
                $validacion['contents'],
                $validacion['mime'],
                false
            );

            if ($subida['error'] !== null) {
                return $this->logAndRespondError(
                    'GaleriaController::guardar',
                    (string) $subida['error'],
                    'No se pudo cargar la imagen en el almacenamiento institucional.',
                    (int) ($subida['status'] ?? 502)
                );
            }
        }

        $registro = [
            'titulo' => $titulo,
        ];

        if (array_key_exists('descripcion', $body)) {
            $registro['descripcion'] = trim((string) $body['descripcion']);
        } elseif ($idFoto === null) {
            $registro['descripcion'] = '';
        }

        if ($rutaNueva !== null) {
            $registro['ruta_imagen'] = $rutaNueva;
        }

        if (array_key_exists('estado', $body)) {
            $estado = filter_var(
                $body['estado'],
                FILTER_VALIDATE_BOOLEAN,
                FILTER_NULL_ON_FAILURE
            );

            if ($estado === null) {
                if ($rutaNueva !== null) {
                    $this->supabase->deleteStorageObject(self::BUCKET, $rutaNueva);
                }

                return Http::json([
                    'mensaje' => 'El estado debe ser verdadero o falso.',
                ], 400);
            }

            $registro['estado'] = $estado;
        } elseif ($idFoto === null) {
            $registro['estado'] = true;
        }

        if ($idFoto === null) {
            $registro['id_usuario'] = $idUsuario;
            $registro['fecha_publicacion'] = gmdate('Y-m-d');

            $resultado = $this->supabase->insertPrivileged(
                'galeria',
                $registro
            );
        } else {
            $resultado = $this->supabase->updatePrivileged(
                'galeria',
                $registro,
                ['id_foto' => 'eq.' . $idFoto],
                true
            );
        }

        if ($resultado['error'] !== null) {
            if ($rutaNueva !== null) {
                $rollback = $this->supabase->deleteStorageObject(
                    self::BUCKET,
                    $rutaNueva
                );

                if ($rollback['error'] !== null) {
                    error_log(
                        '[GaleriaController::guardar] No se pudo limpiar el archivo nuevo tras fallar el registro.'
                    );
                }
            }

            return $this->logAndRespondError(
                'GaleriaController::guardar',
                (string) $resultado['error'],
                'No se pudo guardar la información de la fotografía.',
                400
            );
        }

        if (
            $rutaNueva !== null
            && $rutaAnterior !== ''
            && $rutaAnterior !== $rutaNueva
        ) {
            $eliminacionAnterior = $this->supabase->deleteStorageObject(
                self::BUCKET,
                $rutaAnterior
            );

            if ($eliminacionAnterior['error'] !== null) {
                error_log(
                    '[GaleriaController::guardar] La fotografía fue actualizada, pero no se pudo retirar el archivo anterior.'
                );
            }
        }

        return Http::json([
            'mensaje' => $idFoto === null
                ? 'Fotografía cargada correctamente.'
                : 'Fotografía actualizada correctamente.',
            'foto' => $resultado['data'],
        ], $idFoto === null ? 201 : 200);
    }

    /**
     * Elimina el registro y, después, intenta eliminar el objeto de Storage.
     *
     * DELETE /api/superadmin/galeria/:id
     */
    public function eliminar(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        if ($err = $this->asegurarClaveAdministrativa()) {
            return $err;
        }

        $idUsuario = $this->enteroPositivo(
            $req['usuario']['id_usuario'] ?? null
        );

        $idFoto = $this->enteroPositivo(
            $req['params']['id'] ?? null
        );

        if ($idUsuario === null || $idFoto === null) {
            return Http::json([
                'mensaje' => 'El usuario o el identificador de la fotografía no son válidos.',
            ], 400);
        }

        $consulta = $this->supabase->selectPrivileged(
            'galeria',
            'id_foto,ruta_imagen',
            ['id_foto' => 'eq.' . $idFoto],
            ['maybeSingle' => true]
        );

        if ($consulta['error'] !== null) {
            return $this->logAndRespondError(
                'GaleriaController::eliminar',
                $consulta['error'],
                'No se pudo consultar la fotografía.',
                500
            );
        }

        if (!is_array($consulta['data'])) {
            return Http::json([
                'mensaje' => 'La fotografía no existe.',
            ], 404);
        }

        $ruta = trim((string) ($consulta['data']['ruta_imagen'] ?? ''));

        if ($ruta !== '' && !$this->esRutaPropia($ruta, $idUsuario)) {
            return Http::json([
                'mensaje' => 'No puedes eliminar una fotografía almacenada en la carpeta de otro usuario.',
            ], 403);
        }

        $eliminacionRegistro = $this->supabase->deletePrivileged(
            'galeria',
            ['id_foto' => 'eq.' . $idFoto]
        );

        if ($eliminacionRegistro['error'] !== null) {
            return $this->logAndRespondError(
                'GaleriaController::eliminar',
                (string) $eliminacionRegistro['error'],
                'No se pudo eliminar el registro de la galería.',
                400
            );
        }

        $advertencia = null;

        if ($ruta !== '') {
            $eliminacionArchivo = $this->supabase->deleteStorageObject(
                self::BUCKET,
                $ruta
            );

            if ($eliminacionArchivo['error'] !== null) {
                error_log(
                    '[GaleriaController::eliminar] El registro fue eliminado, pero Storage no pudo eliminar el objeto.'
                );

                $advertencia = 'El registro fue eliminado, pero el archivo físico no pudo retirarse del almacenamiento.';
            }
        }

        return Http::json([
            'mensaje' => 'Fotografía eliminada de la galería.',
            'advertencia' => $advertencia,
        ], 200);
    }
}
