<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Http;
use App\Middlewares\AuthMiddleware;
use App\Security\PasswordHasher;

/**
 * Controlador de Superadministrador: usuarios, roles, horarios,
 * períodos, portal institucional y bitácora.
 */
final class SuperadminController extends BaseController
{
    private const PATRON_HORA = '/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/';

    private const BUCKET_GALERIA = 'galeria-institucional';
    private const MAX_IMAGEN_GALERIA = 10485760;

    private function obtenerRolId(string $nombre): ?int
    {
        $res = $this->supabase->selectPrivileged(
            'roles',
            'id_rol,nombre_rol',
            ['nombre_rol' => 'eq.' . strtoupper($nombre)],
            ['maybeSingle' => true]
        );

        if (
            ($res['error'] ?? null) !== null
            || !is_array($res['data'])
            || !isset($res['data']['id_rol'])
        ) {
            return null;
        }

        return (int) $res['data']['id_rol'];
    }

    /**
     * true: es Superadministrador.
     * false: consulta correcta y no es Superadministrador.
     * null: no se pudo comprobar.
     */
    private function esRolSuperadmin(int|string $idRol): ?bool
    {
        $res = $this->supabase->selectPrivileged(
            'roles',
            'id_rol,nombre_rol',
            ['id_rol' => 'eq.' . (string) $idRol],
            ['maybeSingle' => true]
        );

        if (($res['error'] ?? null) !== null) {
            return null;
        }

        if ($res['data'] === null) {
            return false;
        }

        if (
            !is_array($res['data'])
            || !isset($res['data']['nombre_rol'])
        ) {
            return null;
        }

        return AuthMiddleware::normalizarRol(
            (string) $res['data']['nombre_rol']
        ) === 'superadmin';
    }

    private function validarTexto(string $valor, int $minimo = 2): bool
    {
        preg_match_all('/./u', trim($valor), $matches);

        return isset($matches[0])
            && count($matches[0]) >= $minimo;
    }

    private function asegurarClaveAdministrativa(): ?array
    {
        if (!$this->supabase->hasAdminKey()) {
            return Http::json([
                'mensaje' => 'La administración de usuarios requiere configurar SUPABASE_SECRET_KEY en el servidor.',
            ], 503);
        }

        return null;
    }

    private function extensionImagen(string $mime): ?string
    {
        return match (strtolower($mime)) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null,
        };
    }

    private function validarArchivoGaleria(array $archivo): array
    {
        if (!isset($archivo['error']) || is_array($archivo['error'])) {
            return [
                'error' => Http::json([
                    'mensaje' => 'No se recibió un archivo de imagen válido.',
                ], 400),
            ];
        }

        if ((int) $archivo['error'] !== UPLOAD_ERR_OK) {
            $mensaje = match ((int) $archivo['error']) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE =>
                    'La imagen supera el tamaño permitido por el servidor.',
                UPLOAD_ERR_PARTIAL =>
                    'La imagen se recibió parcialmente. Intenta nuevamente.',
                UPLOAD_ERR_NO_FILE =>
                    'Debes seleccionar una imagen.',
                UPLOAD_ERR_NO_TMP_DIR =>
                    'El servidor no tiene disponible el directorio temporal.',
                UPLOAD_ERR_CANT_WRITE =>
                    'El servidor no pudo guardar temporalmente la imagen.',
                UPLOAD_ERR_EXTENSION =>
                    'Una extensión de PHP impidió recibir la imagen.',
                default =>
                    'No se pudo recibir la imagen.',
            };

            return [
                'error' => Http::json(['mensaje' => $mensaje], 400),
            ];
        }

        $tmpName = (string) ($archivo['tmp_name'] ?? '');

        if ($tmpName === '' || !is_file($tmpName) || !is_readable($tmpName)) {
            return [
                'error' => Http::json([
                    'mensaje' => 'El archivo temporal de la imagen no está disponible.',
                ], 400),
            ];
        }

        $size = filesize($tmpName);

        if ($size === false || $size < 1) {
            return [
                'error' => Http::json([
                    'mensaje' => 'La imagen está vacía o no se pudo leer.',
                ], 400),
            ];
        }

        if ($size > self::MAX_IMAGEN_GALERIA) {
            return [
                'error' => Http::json([
                    'mensaje' => 'La imagen no puede superar los 10 MB.',
                ], 413),
            ];
        }

        if (!class_exists(\finfo::class)) {
            return [
                'error' => Http::json([
                    'mensaje' => 'El servidor no tiene habilitada la validación MIME de archivos.',
                ], 503),
            ];
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmpName);
        $extension = $this->extensionImagen($mime);

        if ($extension === null) {
            return [
                'error' => Http::json([
                    'mensaje' => 'Formato no permitido. Utiliza una imagen JPEG, PNG o WebP.',
                ], 415),
            ];
        }

        if (!function_exists('getimagesize')) {
            return [
                'error' => Http::json([
                    'mensaje' => 'El servidor no tiene habilitada la validación de imágenes.',
                ], 503),
            ];
        }

        $imageInfo = @getimagesize($tmpName);

        if (
            !is_array($imageInfo)
            || !isset($imageInfo['mime'])
            || strtolower((string) $imageInfo['mime']) !== $mime
        ) {
            return [
                'error' => Http::json([
                    'mensaje' => 'El archivo recibido no es una imagen válida.',
                ], 415),
            ];
        }

        $contents = file_get_contents($tmpName);

        if (!is_string($contents) || $contents === '') {
            return [
                'error' => Http::json([
                    'mensaje' => 'No se pudo leer el contenido de la imagen.',
                ], 400),
            ];
        }

        return [
            'error' => null,
            'contents' => $contents,
            'mime' => $mime,
            'extension' => $extension,
        ];
    }

    private function rutaGaleriaValida(string $ruta): bool
    {
        return preg_match(
            '/^[1-9][0-9]*\/[a-f0-9]{32}\.(?:jpg|png|webp)$/',
            $ruta
        ) === 1;
    }

    private function subirImagenGaleria(
        int $idUsuario,
        array $archivoValidado
    ): array {
        $nombreArchivo = bin2hex(random_bytes(16))
            . '.'
            . $archivoValidado['extension'];

        $ruta = $idUsuario . '/' . $nombreArchivo;

        $upload = $this->supabase->uploadStorageObject(
            self::BUCKET_GALERIA,
            $ruta,
            $archivoValidado['contents'],
            $archivoValidado['mime'],
            false
        );

        if (($upload['error'] ?? null) !== null) {
            error_log(
                '[SuperadminController::subirImagenGaleria] '
                . (string) $upload['error']
            );

            return [
                'error' => true,
                'ruta' => null,
                'status' => (int) ($upload['status'] ?? 502),
            ];
        }

        return [
            'error' => false,
            'ruta' => $ruta,
            'status' => 200,
        ];
    }

    /**
     * Elimina el archivo usando el JWT del usuario autenticado.
     *
     * Un 404 se considera éxito idempotente: el objeto ya no existe.
     */
    private function eliminarObjetoGaleria(string $ruta): bool
    {
        if (!$this->rutaGaleriaValida($ruta)) {
            error_log(
                '[SuperadminController::eliminarObjetoGaleria] '
                . 'Se rechazó una ruta de galería con formato no válido.'
            );

            return false;
        }

        $res = $this->supabase->deleteStorageObject(
            self::BUCKET_GALERIA,
            $ruta,
            false
        );

        if (!is_array($res)) {
            error_log(
                '[SuperadminController::eliminarObjetoGaleria] '
                . 'Storage devolvió una respuesta inesperada.'
            );

            return false;
        }

        $status = (int) ($res['status'] ?? 0);

        if (
            ($res['error'] ?? null) === null
            && $status >= 200
            && $status < 300
        ) {
            return true;
        }

        // Permite reintentar operaciones cuyo archivo ya fue eliminado.
        if ($status === 404) {
            return true;
        }

        error_log(
            '[SuperadminController::eliminarObjetoGaleria] '
            . (string) (
                $res['error']
                ?? 'Error eliminando el objeto de Storage mediante RLS.'
            )
        );

        return false;
    }

    private function esUuidValido(string $uuid): bool
    {
        return preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $uuid
        ) === 1;
    }

    /**
     * Intenta eliminar el perfil en usuarios por auth_user_id durante una compensación.
     */
    private function eliminarPerfilPorAuthUserId(string $authUserId): bool
    {
        if (!$this->esUuidValido($authUserId)) {
            error_log(
                '[SuperadminController::eliminarPerfilPorAuthUserId] '
                . 'UUID inválido; no se ejecutará eliminación de perfil.'
            );
            return false;
        }

        $res = $this->supabase->deletePrivileged(
            'usuarios',
            ['auth_user_id' => 'eq.' . $authUserId]
        );

        if (!is_array($res)) {
            error_log(
                '[SuperadminController::eliminarPerfilPorAuthUserId] '
                . 'Respuesta inesperada al eliminar perfil por auth_user_id: '
                . $authUserId
            );
            return false;
        }

        $status = (int) ($res['status'] ?? 0);
        if (($res['error'] ?? null) === null && $status >= 200 && $status < 300) {
            return true;
        }

        if ($status === 404) {
            return true;
        }

        error_log(
            '[SuperadminController::eliminarPerfilPorAuthUserId] '
            . 'No se pudo eliminar perfil para auth_user_id '
            . $authUserId
            . '. HTTP '
            . $status
        );
        return false;
    }

    /**
     * Impide cambiar el rol cuando el usuario ya tiene un perfil docente o representante asociado.
     */
    private function validarCompatibilidadPerfilRol(int $idUsuario, string $nombreRolDestino): ?array
    {
        $rolNorm = AuthMiddleware::normalizarRol($nombreRolDestino);

        $docRes = $this->supabase->selectPrivileged(
            'docentes',
            'id_docente',
            ['id_usuario' => 'eq.' . $idUsuario],
            ['limit' => 1]
        );
        if (($docRes['error'] ?? null) !== null) {
            return $this->logAndRespondError(
                'SuperadminController::validarCompatibilidadPerfilRol',
                (string) $docRes['error'],
                'No se pudo verificar si el usuario tiene perfil docente asociado.',
                500
            );
        }
        if (!empty($docRes['data']) && !in_array($rolNorm, ['docente', 'docentes'], true)) {
            return Http::json([
                'mensaje' => 'No se puede cambiar el rol porque el usuario tiene un perfil docente asociado.',
            ], 409);
        }

        $repRes = $this->supabase->selectPrivileged(
            'representantes',
            'id_representante',
            ['id_usuario' => 'eq.' . $idUsuario],
            ['limit' => 1]
        );
        if (($repRes['error'] ?? null) !== null) {
            return $this->logAndRespondError(
                'SuperadminController::validarCompatibilidadPerfilRol',
                (string) $repRes['error'],
                'No se pudo verificar si el usuario tiene perfil representante asociado.',
                500
            );
        }
        if (!empty($repRes['data']) && !in_array($rolNorm, ['representante', 'representantes'], true)) {
            return Http::json([
                'mensaje' => 'No se puede cambiar el rol porque el usuario tiene un perfil de representante asociado.',
            ], 409);
        }

        return null;
    }

    /**
     * Compensación de Auth.
     * Un 404 también significa que la identidad ya no existe.
     */
    private function eliminarIdentidadAuth(string $authUserId): bool
    {
        if (!$this->esUuidValido($authUserId)) {
            error_log(
                '[SuperadminController::eliminarIdentidadAuth] '
                . 'UUID inválido; no se ejecutará eliminación en Auth.'
            );
            return false;
        }

        $res = $this->supabase->authAdminDeleteUser($authUserId);

        if (!is_array($res)) {
            error_log(
                '[SuperadminController::eliminarIdentidadAuth] '
                . 'Respuesta inesperada al eliminar identidad Auth: '
                . $authUserId
            );

            return false;
        }

        $status = (int) ($res['status'] ?? 0);

        if (
            ($res['error'] ?? null) === null
            && $status >= 200
            && $status < 300
        ) {
            return true;
        }

        if ($status === 404) {
            return true;
        }

        error_log(
            '[SuperadminController::eliminarIdentidadAuth] '
            . 'No se pudo eliminar la identidad '
            . $authUserId
            . '. HTTP '
            . $status
            . '. Error: '
            . (string) ($res['error'] ?? 'sin detalle')
        );

        return false;
    }

    private function estadoBooleano(mixed $valor): ?bool
    {
        if (is_bool($valor)) {
            return $valor;
        }

        if (is_int($valor) && in_array($valor, [0, 1], true)) {
            return $valor === 1;
        }

        if (!is_string($valor)) {
            return null;
        }

        return match (strtolower(trim($valor))) {
            '1', 'true', 'activo', 'si', 'sí', 'yes' => true,
            '0', 'false', 'inactivo', 'no' => false,
            default => null,
        };
    }

    private function codigoDuplicado(mixed $error): bool
    {
        if (is_array($error)) {
            if ((string) ($error['code'] ?? '') === '23505') {
                return true;
            }

            $texto = json_encode($error);
        } else {
            $texto = (string) $error;
        }

        return is_string($texto)
            && (
                str_contains($texto, '23505')
                || stripos($texto, 'duplicate key') !== false
                || stripos($texto, 'unique constraint') !== false
            );
    }

    private function segundosDesdeMedianoche(string $hora): int
    {
        $partes = array_map('intval', explode(':', $hora));

        return ($partes[0] * 3600)
            + ($partes[1] * 60)
            + ($partes[2] ?? 0);
    }

    public function listarUsuarios(array $req): array
    {
        if ($err = $this->asegurarDb()) return $err;
        if ($err = $this->asegurarClaveAdministrativa()) return $err;

        $usuarios = $this->supabase->selectPrivileged(
            'usuarios',
            'id_usuario,id_rol,nombre_usuario,correo,nombres,apellidos,foto_url,estado,fecha_creacion,auth_user_id',
            [],
            ['order' => 'id_usuario.desc']
        );

        if ($usuarios['error'] !== null) {
            return $this->logAndRespondError(
                'SuperadminController::listarUsuarios',
                $usuarios['error'],
                'No se pudieron consultar los usuarios.',
                500
            );
        }

        $roles = $this->supabase->selectPrivileged(
            'roles',
            'id_rol,nombre_rol,descripcion',
            [],
            ['order' => 'id_rol.asc']
        );

        if ($roles['error'] !== null) {
            return $this->logAndRespondError(
                'SuperadminController::listarUsuarios',
                $roles['error'],
                'No se pudieron consultar los roles.',
                500
            );
        }

        $mapaRoles = [];

        foreach (($roles['data'] ?? []) as $rol) {
            $mapaRoles[(string) $rol['id_rol']] = $rol['nombre_rol'];
        }

        $resultado = array_map(
            static function (array $usuario) use ($mapaRoles): array {
                $usuario['nombre_rol'] =
                    $mapaRoles[(string) $usuario['id_rol']] ?? null;

                unset($usuario['auth_user_id']);

                return $usuario;
            },
            $usuarios['data'] ?? []
        );

        return Http::json(['usuarios' => $resultado], 200);
    }

    public function crearUsuario(array $req): array
    {
        if ($err = $this->asegurarDb()) return $err;
        if ($err = $this->asegurarClaveAdministrativa()) return $err;

        $body = $req['body'] ?? [];

        $nombres = trim((string) ($body['nombres'] ?? ''));
        $apellidos = trim((string) ($body['apellidos'] ?? ''));
        $nombreUsuario = trim((string) ($body['nombre_usuario'] ?? ''));
        $correo = strtolower(trim((string) ($body['correo'] ?? '')));
        $password = (string) ($body['password'] ?? '');
        $idRol = filter_var($body['id_rol'] ?? null, FILTER_VALIDATE_INT);
        $fotoUrl = trim((string) ($body['foto_url'] ?? ''));

        if (
            !$this->validarTexto($nombres)
            || !$this->validarTexto($apellidos)
            || !$this->validarTexto($nombreUsuario)
        ) {
            return Http::json([
                'mensaje' => 'Nombres, apellidos y nombre de usuario son obligatorios (mínimo 2 caracteres).',
            ], 400);
        }

        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            return Http::json([
                'mensaje' => 'Ingresa un correo electrónico válido.',
            ], 400);
        }

        $longitudPassword = function_exists('mb_strlen')
            ? mb_strlen($password, 'UTF-8')
            : strlen($password);

        if ($longitudPassword < 12) {
            return Http::json([
                'mensaje' => 'La contraseña inicial debe tener al menos 12 caracteres.',
            ], 400);
        }

        if ($idRol === false || $idRol < 1) {
            return Http::json([
                'mensaje' => 'Selecciona un rol institucional válido.',
            ], 400);
        }

        // Validar URL antes de crear la identidad Auth.
        if (
            $fotoUrl !== ''
            && (
                filter_var($fotoUrl, FILTER_VALIDATE_URL) === false
                || strtolower((string) parse_url($fotoUrl, PHP_URL_SCHEME)) !== 'https'
            )
        ) {
            return Http::json([
                'mensaje' => 'La URL de la fotografía debe ser una dirección HTTPS válida.',
            ], 400);
        }

        $rol = $this->supabase->selectPrivileged(
            'roles',
            'id_rol,nombre_rol',
            ['id_rol' => 'eq.' . $idRol],
            ['maybeSingle' => true]
        );

        if ($rol['error'] !== null) {
            return $this->logAndRespondError(
                'SuperadminController::crearUsuario',
                (string) $rol['error'],
                'No se pudo validar el rol seleccionado.',
                500
            );
        }

        if (!is_array($rol['data'])) {
            return Http::json([
                'mensaje' => 'El rol seleccionado no existe.',
            ], 400);
        }

        if (
            AuthMiddleware::normalizarRol(
                (string) $rol['data']['nombre_rol']
            ) === 'superadmin'
        ) {
            return Http::json([
                'mensaje' => 'No se puede crear ni asignar otro Superadministrador desde el alta ordinaria.',
            ], 403);
        }

        $duplicado = $this->supabase->selectPrivileged(
            'usuarios',
            'id_usuario',
            ['correo' => 'eq.' . $correo],
            ['limit' => 1]
        );

        if ($duplicado['error'] !== null) {
            return $this->logAndRespondError(
                'SuperadminController::crearUsuario',
                $duplicado['error'],
                'No se pudo validar la disponibilidad del correo.',
                500
            );
        }

        if (!empty($duplicado['data'])) {
            return Http::json([
                'mensaje' => 'Ya existe un perfil institucional con ese correo.',
            ], 409);
        }

        $passwordAuth = PasswordHasher::toAuthPassword($password);

        $auth = $this->supabase->authAdminCreateUser(
            $correo,
            $passwordAuth,
            true
        );

        if ($auth['error'] !== null || !is_array($auth['data'])) {
            $authUserIdError = is_array($auth['data'] ?? null)
                ? (string) ($auth['data']['id'] ?? $auth['data']['user']['id'] ?? '')
                : '';

            if ($authUserIdError !== '') {
                if ($this->esUuidValido($authUserIdError)) {
                    $compensado = $this->eliminarIdentidadAuth($authUserIdError);
                    if (!$compensado) {
                        error_log(
                            '[SuperadminController::crearUsuario] '
                            . 'Auth devolvió error con UUID válido y falló la limpieza: '
                            . $authUserIdError
                        );
                    }
                } else {
                    error_log(
                        '[SuperadminController::crearUsuario] '
                        . 'Auth devolvió error con UUID inválido; requiere conciliación manual.'
                    );
                }
            }

            $status = in_array($auth['status'], [400, 409, 422], true)
                ? 409
                : 502;

            return Http::json([
                'mensaje' => $status === 409
                    ? 'Supabase no pudo crear la identidad. Verifica si el correo ya está registrado o si la contraseña cumple la política.'
                    : 'No fue posible crear la cuenta de autenticación.',
            ], $status);
        }

        $authUserId = (string) (
            $auth['data']['id']
            ?? $auth['data']['user']['id']
            ?? ''
        );

        if (!$this->esUuidValido($authUserId)) {
            error_log(
                '[SuperadminController::crearUsuario] '
                . 'Supabase Auth respondió con una identidad sin UUID válido. '
                . 'No se creó el perfil institucional. Correo para revisión: '
                . $correo
            );

            return Http::json([
                'mensaje' => 'Supabase respondió con una identidad sin identificador válido. No se creó el perfil institucional; se requiere revisión administrativa de Auth.',
            ], 502);
        }

        $perfil = [
            'id_rol' => $idRol,
            'nombre_usuario' => $nombreUsuario,
            'correo' => $correo,
            'nombres' => $nombres,
            'apellidos' => $apellidos,
            'estado' => 1,
            'auth_user_id' => $authUserId,
        ];

        if ($fotoUrl !== '') {
            $perfil['foto_url'] = $fotoUrl;
        }

        $insert = $this->supabase->insertPrivileged(
            'usuarios',
            $perfil
        );

        if (
            $insert['error'] !== null
            || !is_array($insert['data'])
            || empty($insert['data'][0])
        ) {
            // Intentar eliminar primero el perfil institucional por auth_user_id
            // y luego eliminar siempre la identidad Auth.
            $perfilEliminado = $this->eliminarPerfilPorAuthUserId($authUserId);
            if (!$perfilEliminado) {
                error_log(
                    '[SuperadminController::crearUsuario] '
                    . 'No se pudo confirmar la eliminación del perfil para auth_user_id: '
                    . $authUserId
                );
            }

            $rollbackCorrecto = $this->eliminarIdentidadAuth($authUserId);
            if (!$rollbackCorrecto) {
                error_log(
                    '[SuperadminController::crearUsuario] '
                    . 'La identidad Auth requiere limpieza manual: '
                    . $authUserId
                    . ' / '
                    . $correo
                );
            }

            return $this->logAndRespondError(
                'SuperadminController::crearUsuario',
                (string) ($insert['error'] ?? 'Respuesta vacía al insertar perfil'),
                'No se pudo guardar el perfil institucional. La operación fue revertida cuando fue posible.',
                500
            );
        }

        $usuario = $insert['data'][0];

        unset($usuario['auth_user_id']);

        $usuario['nombre_rol'] = $rol['data']['nombre_rol'];

        return Http::json([
            'mensaje' => 'Cuenta institucional creada correctamente.',
            'usuario' => $usuario,
        ], 201);
    }

    public function actualizarUsuario(array $req): array
    {
        if ($err = $this->asegurarDb()) return $err;
        if ($err = $this->asegurarClaveAdministrativa()) return $err;

        $id = $this->enteroPositivo($req['params']['id'] ?? null);

        if ($id === null) {
            return Http::json([
                'mensaje' => 'Identificador de usuario inválido.',
            ], 400);
        }

        $body = $req['body'] ?? [];

        $actual = $this->supabase->selectPrivileged(
            'usuarios',
            'id_usuario,id_rol,estado',
            ['id_usuario' => 'eq.' . $id],
            ['maybeSingle' => true]
        );

        if (($actual['error'] ?? null) !== null) {
            return $this->logAndRespondError(
                'SuperadminController::actualizarUsuario',
                (string) $actual['error'],
                'No se pudo consultar el usuario antes de actualizarlo.',
                500
            );
        }

        if (!is_array($actual['data'])) {
            return Http::json([
                'mensaje' => 'No se encontró el usuario solicitado.',
            ], 404);
        }

        if (!isset($actual['data']['id_rol'])) {
            return $this->logAndRespondError(
                'SuperadminController::actualizarUsuario',
                'La consulta del usuario no devolvió un id_rol válido.',
                'No se pudo verificar el rol del usuario.',
                500
            );
        }

        $solicitanteId = $this->enteroPositivo(
            $req['usuario']['id_usuario'] ?? null
        ) ?? 0;

        $esPropiaCuenta = $solicitanteId === $id;

        $esSuperadminActual = $this->esRolSuperadmin(
            (int) $actual['data']['id_rol']
        );

        if ($esSuperadminActual === null) {
            return $this->logAndRespondError(
                'SuperadminController::actualizarUsuario',
                'No se pudo comprobar si el usuario actual tiene el rol Superadministrador.',
                'No se pudo verificar el rol del usuario. La operación fue bloqueada.',
                503
            );
        }

        $campos = [];

        foreach (['nombres', 'apellidos', 'nombre_usuario'] as $campo) {
            if (array_key_exists($campo, $body)) {
                $valor = trim((string) $body[$campo]);

                if (!$this->validarTexto($valor)) {
                    return Http::json([
                        'mensaje' => "El campo {$campo} debe tener al menos 2 caracteres.",
                    ], 400);
                }

                $campos[$campo] = $valor;
            }
        }

        if (array_key_exists('foto_url', $body)) {
            $url = trim((string) $body['foto_url']);

            if (
                $url !== ''
                && (
                    filter_var($url, FILTER_VALIDATE_URL) === false
                    || strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https'
                )
            ) {
                return Http::json([
                    'mensaje' => 'La URL de la fotografía debe ser una dirección HTTPS válida.',
                ], 400);
            }

            $campos['foto_url'] = $url !== '' ? $url : null;
        }

        if (array_key_exists('id_rol', $body)) {
            if ($esPropiaCuenta || $esSuperadminActual === true) {
                return Http::json([
                    'mensaje' => 'No puedes cambiar el rol de tu propia cuenta ni modificar el rol de la cuenta Superadministrador.',
                ], 403);
            }

            $idRol = $this->enteroPositivo($body['id_rol']);

            if ($idRol === null) {
                return Http::json([
                    'mensaje' => 'El identificador del rol no es válido.',
                ], 400);
            }

            $esSuperadminDestino = $this->esRolSuperadmin($idRol);

            if ($esSuperadminDestino === null) {
                return $this->logAndRespondError(
                    'SuperadminController::actualizarUsuario',
                    'No se pudo comprobar si el rol de destino es Superadministrador.',
                    'No se pudo verificar el rol seleccionado. La operación fue bloqueada.',
                    503
                );
            }

            if ($esSuperadminDestino === true) {
                return Http::json([
                    'mensaje' => 'El rol Superadministrador está reservado al proceso de configuración inicial.',
                ], 403);
            }

            $rol = $this->supabase->selectPrivileged(
                'roles',
                'id_rol,nombre_rol',
                ['id_rol' => 'eq.' . $idRol],
                ['maybeSingle' => true]
            );

            if (($rol['error'] ?? null) !== null) {
                return $this->logAndRespondError(
                    'SuperadminController::actualizarUsuario',
                    (string) $rol['error'],
                    'No se pudo validar el rol seleccionado.',
                    500
                );
            }

            if (!is_array($rol['data'])) {
                return Http::json([
                    'mensaje' => 'El rol seleccionado no existe.',
                ], 400);
            }

            if ($errCompat = $this->validarCompatibilidadPerfilRol($id, (string) $rol['data']['nombre_rol'])) {
                return $errCompat;
            }

            $campos['id_rol'] = $idRol;
        }

        if (array_key_exists('estado', $body)) {
            if ($esPropiaCuenta) {
                return Http::json([
                    'mensaje' => 'No puedes cambiar el estado de tu propia cuenta.',
                ], 403);
            }

            $estado = filter_var($body['estado'], FILTER_VALIDATE_INT);

            if ($estado === false || !in_array($estado, [0, 1, 2], true)) {
                return Http::json([
                    'mensaje' => 'El estado debe ser 0 (inactivo), 1 (activo) o 2 (suspendido).',
                ], 400);
            }

            if ($esSuperadminActual === true && $estado !== 1) {
                $rolId = $this->obtenerRolId('SUPERADMINISTRADOR');

                $activos = $rolId === null
                    ? ['error' => 'No se encontró el rol', 'data' => []]
                    : $this->supabase->selectPrivileged(
                        'usuarios',
                        'id_usuario',
                        [
                            'id_rol' => 'eq.' . $rolId,
                            'estado' => 'eq.1',
                        ]
                    );

                if (
                    $activos['error'] !== null
                    || count($activos['data'] ?? []) <= 1
                ) {
                    return Http::json([
                        'mensaje' => 'No se puede desactivar al último Superadministrador activo.',
                    ], 409);
                }

                return Http::json([
                    'mensaje' => 'La cuenta Superadministrador se administra mediante un procedimiento de recuperación controlado.',
                ], 403);
            }

            $campos['estado'] = $estado;
        }

        if ($campos === []) {
            return Http::json([
                'mensaje' => 'No se enviaron campos válidos para actualizar.',
            ], 400);
        }

        $res = $this->supabase->updatePrivileged(
            'usuarios',
            $campos,
            ['id_usuario' => 'eq.' . $id],
            true
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'SuperadminController::actualizarUsuario',
                $res['error'],
                'No se pudo actualizar el usuario.',
                400
            );
        }

        if (!is_array($res['data']) || $res['data'] === []) {
            return Http::json([
                'mensaje' => 'No se encontró el usuario para actualizar.',
            ], 404);
        }

        $usuario = $res['data'];

        unset($usuario['auth_user_id']);

        return Http::json([
            'mensaje' => 'Usuario actualizado correctamente.',
            'usuario' => $usuario,
        ], 200);
    }

    public function restablecerPasswordUsuario(array $req): array
    {
        if ($err = $this->asegurarDb()) return $err;
        if ($err = $this->asegurarClaveAdministrativa()) return $err;

        $id = $this->enteroPositivo($req['params']['id'] ?? null);

        if ($id === null) {
            return Http::json([
                'mensaje' => 'Identificador de usuario inválido.',
            ], 400);
        }

        $body = $req['body'] ?? [];
        $password = (string) ($body['password'] ?? '');

        $longitudPassword = function_exists('mb_strlen')
            ? mb_strlen($password, 'UTF-8')
            : strlen($password);

        if ($longitudPassword < 12) {
            return Http::json([
                'mensaje' => 'La nueva contraseña debe tener al menos 12 caracteres.',
            ], 400);
        }

        $actual = $this->supabase->selectPrivileged(
            'usuarios',
            'id_usuario,id_rol,auth_user_id',
            ['id_usuario' => 'eq.' . $id],
            ['maybeSingle' => true]
        );

        if (($actual['error'] ?? null) !== null) {
            return $this->logAndRespondError(
                'SuperadminController::restablecerPasswordUsuario',
                (string) $actual['error'],
                'No se pudo consultar el usuario antes de restablecer la contraseña.',
                500
            );
        }

        if (!is_array($actual['data'])) {
            return Http::json([
                'mensaje' => 'No se encontró el usuario solicitado.',
            ], 404);
        }

        if (!isset($actual['data']['id_rol'])) {
            return Http::json([
                'mensaje' => 'No se pudo verificar el rol del usuario. La operación fue bloqueada.',
            ], 409);
        }

        $esSuperadmin = $this->esRolSuperadmin(
            (int) $actual['data']['id_rol']
        );

        if ($esSuperadmin === null) {
            return Http::json([
                'mensaje' => 'No se pudo verificar el rol del usuario. La operación fue bloqueada.',
            ], 503);
        }

        if ($esSuperadmin === true) {
            return Http::json([
                'mensaje' => 'La contraseña de la cuenta Superadministrador se administra mediante un procedimiento de recuperación controlado.',
            ], 403);
        }

        $authUserId = trim((string) ($actual['data']['auth_user_id'] ?? ''));

        if ($authUserId === '' || !$this->esUuidValido($authUserId)) {
            return Http::json([
                'mensaje' => 'El usuario no tiene una identidad de autenticación válida.',
            ], 409);
        }

        $res = $this->supabase->authAdminUpdateUserPassword(
            $authUserId,
            PasswordHasher::toAuthPassword($password)
        );

        if (($res['error'] ?? null) !== null) {
            $status = (int) ($res['status'] ?? 0);

            if (in_array($status, [400, 409, 422], true)) {
                return Http::json([
                    'mensaje' => 'Supabase Auth rechazó la nueva contraseña.',
                ], 400);
            }

            if ($status === 503) {
                return Http::json([
                    'mensaje' => 'El servicio de autenticación no está disponible.',
                ], 503);
            }

            return $this->logAndRespondError(
                'SuperadminController::restablecerPasswordUsuario',
                (string) $res['error'],
                'No se pudo restablecer la contraseña en Supabase Auth.',
                502
            );
        }

        return Http::json([
            'mensaje' => 'Contraseña actualizada correctamente.',
        ], 200);
    }

    public function eliminarUsuario(array $req): array
    {
        if ($err = $this->asegurarDb()) return $err;
        if ($err = $this->asegurarClaveAdministrativa()) return $err;

        $id = $this->enteroPositivo($req['params']['id'] ?? null);

        if ($id === null) {
            return Http::json([
                'mensaje' => 'Identificador de usuario inválido.',
            ], 400);
        }

        $solicitanteId = $this->enteroPositivo(
            $req['usuario']['id_usuario'] ?? null
        );

        if ($solicitanteId !== null && $solicitanteId === $id) {
            return Http::json([
                'mensaje' => 'No puedes eliminar tu propia cuenta.',
            ], 403);
        }

        $actual = $this->supabase->selectPrivileged(
            'usuarios',
            'id_usuario,id_rol,auth_user_id',
            ['id_usuario' => 'eq.' . $id],
            ['maybeSingle' => true]
        );

        if (($actual['error'] ?? null) !== null) {
            return $this->logAndRespondError(
                'SuperadminController::eliminarUsuario',
                (string) $actual['error'],
                'No se pudo consultar el usuario antes de eliminarlo.',
                500
            );
        }

        if (!is_array($actual['data'])) {
            return Http::json([
                'mensaje' => 'No se encontró el usuario solicitado.',
            ], 404);
        }

        if (!isset($actual['data']['id_rol'])) {
            return Http::json([
                'mensaje' => 'No se pudo verificar el rol del usuario. La operación fue bloqueada.',
            ], 409);
        }

        $esSuperadmin = $this->esRolSuperadmin(
            (int) $actual['data']['id_rol']
        );

        if ($esSuperadmin === null) {
            return Http::json([
                'mensaje' => 'No se pudo verificar el rol del usuario. La operación fue bloqueada.',
            ], 503);
        }

        if ($esSuperadmin === true) {
            return Http::json([
                'mensaje' => 'La cuenta Superadministrador no puede eliminarse desde este módulo.',
            ], 403);
        }

        $res = $this->supabase->deletePrivileged(
            'usuarios',
            ['id_usuario' => 'eq.' . $id]
        );

        if (($res['error'] ?? null) !== null) {
            return $this->logAndRespondError(
                'SuperadminController::eliminarUsuario',
                (string) $res['error'],
                'No se pudo eliminar el perfil institucional; puede tener registros asociados.',
                409
            );
        }

        $authUserId = trim((string) ($actual['data']['auth_user_id'] ?? ''));

        if ($authUserId !== '' && $this->esUuidValido($authUserId)) {
            if (!$this->eliminarIdentidadAuth($authUserId)) {
                error_log(
                    '[SuperadminController::eliminarUsuario] '
                    . 'Perfil eliminado, pero falló la limpieza de Auth: '
                    . $authUserId
                );

                return Http::json([
                    'mensaje' => 'El perfil institucional fue eliminado, pero no se pudo eliminar la identidad de autenticación. Se requiere revisión administrativa.',
                ], 502);
            }
        }

        return Http::json([
            'mensaje' => 'Usuario eliminado correctamente.',
        ], 200);
    }

    public function listarRoles(array $req): array
    {
        if ($err = $this->asegurarDb()) return $err;
        if ($err = $this->asegurarClaveAdministrativa()) return $err;

        $res = $this->supabase->selectPrivileged(
            'roles',
            'id_rol,nombre_rol,descripcion',
            [],
            ['order' => 'id_rol.asc']
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'SuperadminController::listarRoles',
                $res['error'],
                'No se pudieron consultar los roles.',
                500
            );
        }

        return Http::json(['roles' => $res['data'] ?? []], 200);
    }

    public function crearRol(array $req): array
    {
        return Http::json([
            'mensaje' => 'Los roles y sus permisos son parte de la configuración central del sistema. No se permite crear roles personalizados desde este módulo.',
        ], 403);
    }

    public function listarHorarios(array $req): array
    {
        if ($err = $this->asegurarDb()) return $err;
        if ($err = $this->asegurarClaveAdministrativa()) return $err;

        $res = $this->supabase->selectPrivileged(
            'turnos',
            'id_turno,nombre_turno,hora_inicio,hora_fin,estado',
            [],
            ['order' => 'id_turno.asc']
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'SuperadminController::listarHorarios',
                $res['error'],
                'No se pudieron consultar los horarios.',
                500
            );
        }

        return Http::json(['horarios' => $res['data'] ?? []], 200);
    }

    public function actualizarHorario(array $req): array
    {
        if ($err = $this->asegurarDb()) return $err;
        if ($err = $this->asegurarClaveAdministrativa()) return $err;

        $id = $this->enteroPositivo($req['params']['id'] ?? null);
        $body = $req['body'] ?? [];

        $nombre = trim((string) ($body['nombre_turno'] ?? ''));
        $horaInicio = trim((string) ($body['hora_inicio'] ?? ''));
        $horaFin = trim((string) ($body['hora_fin'] ?? ''));

        if (
            $id === null
            || !$this->validarTexto($nombre)
            || preg_match(self::PATRON_HORA, $horaInicio) !== 1
            || preg_match(self::PATRON_HORA, $horaFin) !== 1
        ) {
            return Http::json([
                'mensaje' => 'Selecciona un turno e indica nombre, hora de inicio y hora de fin válidos.',
            ], 400);
        }

        $inicioSegundos = $this->segundosDesdeMedianoche($horaInicio);
        $finSegundos = $this->segundosDesdeMedianoche($horaFin);

        if ($inicioSegundos >= $finSegundos) {
            return Http::json([
                'mensaje' => 'La hora de fin debe ser posterior a la hora de inicio.',
            ], 400);
        }

        $res = $this->supabase->updatePrivileged(
            'turnos',
            [
                'nombre_turno' => $nombre,
                'hora_inicio' => $horaInicio,
                'hora_fin' => $horaFin,
            ],
            ['id_turno' => "eq.{$id}"],
            true
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'SuperadminController::actualizarHorario',
                $res['error'],
                'No se pudo actualizar el horario.',
                400
            );
        }

        if (!is_array($res['data']) || $res['data'] === []) {
            return Http::json([
                'mensaje' => 'No se encontró el turno solicitado.',
            ], 404);
        }

        return Http::json([
            'mensaje' => 'Horario actualizado correctamente.',
            'horario' => $res['data'],
        ], 200);
    }

    public function listarPeriodos(array $req): array
    {
        if ($err = $this->asegurarDb()) return $err;
        if ($err = $this->asegurarClaveAdministrativa()) return $err;

        $res = $this->supabase->selectPrivileged(
            'periodos_academicos',
            'id_periodo,nombre_periodo,fecha_inicio,fecha_fin,estado',
            [],
            ['order' => 'id_periodo.desc']
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'SuperadminController::listarPeriodos',
                $res['error'],
                'No se pudieron consultar los períodos académicos.',
                500
            );
        }

        return Http::json(['periodos' => $res['data'] ?? []], 200);
    }

    public function crearPeriodo(array $req): array
    {
        if ($err = $this->asegurarDb()) return $err;
        if ($err = $this->asegurarClaveAdministrativa()) return $err;

        $body = $req['body'] ?? [];

        $nombre = trim((string) ($body['nombre_periodo'] ?? ''));
        $inicio = trim((string) ($body['fecha_inicio'] ?? ''));
        $fin = trim((string) ($body['fecha_fin'] ?? ''));

        $estado = $this->estadoBooleano($body['estado'] ?? true);

        if (
            !$this->validarTexto($nombre)
            || !$this->fechaValida($inicio)
            || !$this->fechaValida($fin)
            || $fin <= $inicio
            || $estado === null
        ) {
            return Http::json([
                'mensaje' => 'Completa un nombre, un estado válido y un rango correcto de fechas; la fecha final debe ser posterior a la inicial.',
            ], 400);
        }

        $res = $this->supabase->insertPrivileged(
            'periodos_academicos',
            [
                'nombre_periodo' => $nombre,
                'fecha_inicio' => $inicio,
                'fecha_fin' => $fin,
                'estado' => $estado,
            ]
        );

        if ($res['error'] !== null) {
            if ($this->codigoDuplicado($res['error'])) {
                return Http::json([
                    'mensaje' => 'Ya existe un período académico con ese nombre.',
                ], 409);
            }

            return $this->logAndRespondError(
                'SuperadminController::crearPeriodo',
                (string) $res['error'],
                'No se pudo guardar el período académico.',
                400
            );
        }

        return Http::json([
            'mensaje' => 'Período académico guardado.',
            'periodo' => $res['data'],
        ], 201);
    }

    public function actualizarPeriodo(array $req): array
    {
        if ($err = $this->asegurarDb()) return $err;
        if ($err = $this->asegurarClaveAdministrativa()) return $err;

        $id = $this->enteroPositivo($req['params']['id'] ?? null);
        $body = $req['body'] ?? [];

        if (
            $id === null
            || !is_array($body)
            || $body === []
        ) {
            return Http::json([
                'mensaje' => 'El identificador y los datos del período son obligatorios.',
            ], 400);
        }

        $permitidos = [
            'nombre_periodo',
            'fecha_inicio',
            'fecha_fin',
            'estado',
        ];

        if (array_diff(array_keys($body), $permitidos) !== []) {
            return Http::json([
                'mensaje' => 'La petición contiene campos no permitidos.',
            ], 400);
        }

        $actual = $this->supabase->selectPrivileged(
            'periodos_academicos',
            'id_periodo,nombre_periodo,fecha_inicio,fecha_fin,estado',
            ['id_periodo' => 'eq.' . $id],
            ['maybeSingle' => true]
        );

        if (($actual['error'] ?? null) !== null) {
            return $this->logAndRespondError(
                'SuperadminController::actualizarPeriodo',
                (string) $actual['error'],
                'No se pudo consultar el período académico.',
                500
            );
        }

        if (!is_array($actual['data'])) {
            return Http::json([
                'mensaje' => 'No se encontró el período académico solicitado.',
            ], 404);
        }

        $registro = $actual['data'];

        $nombre = array_key_exists('nombre_periodo', $body)
            ? trim((string) $body['nombre_periodo'])
            : trim((string) ($registro['nombre_periodo'] ?? ''));

        $inicio = array_key_exists('fecha_inicio', $body)
            ? trim((string) $body['fecha_inicio'])
            : trim((string) ($registro['fecha_inicio'] ?? ''));

        $fin = array_key_exists('fecha_fin', $body)
            ? trim((string) $body['fecha_fin'])
            : trim((string) ($registro['fecha_fin'] ?? ''));

        if (array_key_exists('estado', $body)) {
            $estado = $this->estadoBooleano($body['estado']);

            if ($estado === null) {
                return Http::json([
                    'mensaje' => 'El estado del período no es válido.',
                ], 400);
            }
        } else {
            $estado = $this->estadoBooleano($registro['estado'] ?? null);

            if ($estado === null) {
                return Http::json([
                    'mensaje' => 'El estado almacenado del período no es válido.',
                ], 409);
            }
        }

        if (
            !$this->validarTexto($nombre)
            || !$this->fechaValida($inicio)
            || !$this->fechaValida($fin)
            || $fin <= $inicio
        ) {
            return Http::json([
                'mensaje' => 'Completa un nombre y un rango correcto de fechas; la fecha final debe ser posterior a la inicial.',
            ], 400);
        }

        $campos = [];

        if (array_key_exists('nombre_periodo', $body)) {
            $campos['nombre_periodo'] = $nombre;
        }

        if (array_key_exists('fecha_inicio', $body)) {
            $campos['fecha_inicio'] = $inicio;
        }

        if (array_key_exists('fecha_fin', $body)) {
            $campos['fecha_fin'] = $fin;
        }

        if (array_key_exists('estado', $body)) {
            $campos['estado'] = $estado;
        }

        $res = $this->supabase->updatePrivileged(
            'periodos_academicos',
            $campos,
            ['id_periodo' => 'eq.' . $id],
            true
        );

        if ($res['error'] !== null) {
            if ($this->codigoDuplicado($res['error'])) {
                return Http::json([
                    'mensaje' => 'Ya existe un período académico con ese nombre.',
                ], 409);
            }

            return $this->logAndRespondError(
                'SuperadminController::actualizarPeriodo',
                (string) $res['error'],
                'No se pudo actualizar el período académico.',
                400
            );
        }

        if (!is_array($res['data']) || $res['data'] === []) {
            return Http::json([
                'mensaje' => 'No se encontró el período académico solicitado.',
            ], 404);
        }

        return Http::json([
            'mensaje' => 'Período académico actualizado correctamente.',
            'periodo' => $res['data'],
        ], 200);
    }

    public function listarGaleria(array $req): array
    {
        if ($err = $this->asegurarDb()) return $err;
        if ($err = $this->asegurarClaveAdministrativa()) return $err;

        $res = $this->supabase->selectPrivileged(
            'galeria',
            'id_foto,titulo,descripcion,fecha_publicacion,estado',
            [],
            ['order' => 'id_foto.desc', 'limit' => 200]
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'SuperadminController::listarGaleria',
                $res['error'],
                'No se pudo consultar la galería.',
                500
            );
        }

        return Http::json([
            'fotos' => $res['data'] ?? [],
        ], 200);
    }

    public function guardarFotoGaleria(array $req): array
    {
        if ($err = $this->asegurarDb()) return $err;
        if ($err = $this->asegurarClaveAdministrativa()) return $err;

        $body = $req['body'] ?? [];

        $idFoto = null;

        if (isset($body['id_foto']) && $body['id_foto'] !== '') {
            $idFoto = $this->enteroPositivo($body['id_foto']);

            if ($idFoto === null) {
                return Http::json([
                    'mensaje' => 'El identificador de la fotografía no es válido.',
                ], 400);
            }
        }

        $titulo = trim((string) ($body['titulo'] ?? ''));
        $descripcion = trim((string) ($body['descripcion'] ?? ''));

        if ($titulo === '') {
            return Http::json([
                'mensaje' => 'El título de la fotografía es obligatorio.',
            ], 400);
        }

        $idUsuario = $this->enteroPositivo(
            $req['usuario']['id_usuario'] ?? null
        );

        if ($idUsuario === null) {
            return Http::json([
                'mensaje' => 'No se pudo identificar al Superadministrador autenticado.',
            ], 401);
        }

        $actual = null;

        if ($idFoto !== null) {
            $consulta = $this->supabase->selectPrivileged(
                'galeria',
                'id_foto,id_usuario,ruta_imagen',
                ['id_foto' => 'eq.' . $idFoto],
                ['maybeSingle' => true]
            );

            if ($consulta['error'] !== null) {
                return $this->logAndRespondError(
                    'SuperadminController::guardarFotoGaleria',
                    $consulta['error'],
                    'No se pudo consultar la fotografía que deseas actualizar.',
                    500
                );
            }

            if (!is_array($consulta['data'])) {
                return Http::json([
                    'mensaje' => 'No se encontró la fotografía que deseas actualizar.',
                ], 404);
            }

            $actual = $consulta['data'];
        }

        $archivo = $_FILES['imagen'] ?? null;
        $nuevaRuta = null;

        if (is_array($archivo)) {
            $validacion = $this->validarArchivoGaleria($archivo);

            if ($validacion['error'] !== null) {
                return $validacion['error'];
            }

            $upload = $this->subirImagenGaleria($idUsuario, $validacion);

            if ($upload['error']) {
                return Http::json([
                    'mensaje' => 'No se pudo cargar la imagen en el almacenamiento institucional.',
                ], $upload['status'] >= 400 && $upload['status'] <= 599
                    ? $upload['status']
                    : 502);
            }

            $nuevaRuta = (string) $upload['ruta'];
        } elseif ($idFoto === null) {
            return Http::json([
                'mensaje' => 'Debes adjuntar una imagen para crear una fotografía de galería.',
            ], 400);
        }

        $rutaAnterior = is_array($actual)
            ? (string) ($actual['ruta_imagen'] ?? '')
            : '';

        $registro = [
            'titulo' => $titulo,
            'descripcion' => $descripcion,
            'fecha_publicacion' => gmdate('Y-m-d'),
            'estado' => filter_var(
                $body['estado'] ?? true,
                FILTER_VALIDATE_BOOLEAN
            ),
        ];

        if ($nuevaRuta !== null) {
            $registro['ruta_imagen'] = $nuevaRuta;
        }

        if ($idFoto !== null) {
            $res = $this->supabase->updatePrivileged(
                'galeria',
                $registro,
                ['id_foto' => 'eq.' . $idFoto],
                true
            );
        } else {
            $registro['id_usuario'] = $idUsuario;

            $res = $this->supabase->insertPrivileged(
                'galeria',
                $registro
            );
        }

        if ($res['error'] !== null) {
            $archivoNuevoEliminado = true;

            if ($nuevaRuta !== null) {
                $archivoNuevoEliminado = $this->eliminarObjetoGaleria($nuevaRuta);
            }

            return $this->logAndRespondError(
                'SuperadminController::guardarFotoGaleria',
                (string) $res['error']
                    . (!$archivoNuevoEliminado
                        ? ' Además, no se pudo eliminar el archivo nuevo de Storage: ' . $nuevaRuta
                        : ''),
                $archivoNuevoEliminado
                    ? 'No se pudo guardar la fotografía en la galería.'
                    : 'No se pudo guardar la fotografía y el archivo nuevo requiere limpieza administrativa.',
                500
            );
        }

        if (!is_array($res['data']) || $res['data'] === []) {
            $archivoNuevoEliminado = true;

            if ($nuevaRuta !== null) {
                $archivoNuevoEliminado = $this->eliminarObjetoGaleria($nuevaRuta);
            }

            return Http::json([
                'mensaje' => $archivoNuevoEliminado
                    ? 'La base de datos no confirmó el registro de la fotografía.'
                    : 'La base de datos no confirmó el registro y el archivo nuevo requiere limpieza administrativa.',
            ], 500);
        }

        $archivoAnteriorEliminado = true;

        if (
            $nuevaRuta !== null
            && $rutaAnterior !== ''
            && $rutaAnterior !== $nuevaRuta
        ) {
            $archivoAnteriorEliminado = $this->eliminarObjetoGaleria($rutaAnterior);
        }

        return Http::json([
            'mensaje' => $idFoto !== null
                ? (
                    $archivoAnteriorEliminado
                        ? 'Fotografía de galería actualizada correctamente.'
                        : 'Fotografía actualizada, pero el archivo anterior requiere limpieza administrativa.'
                )
                : 'Fotografía agregada a la galería correctamente.',
            'foto' => $res['data'],
            'archivo_anterior_eliminado' => $archivoAnteriorEliminado,
        ], $idFoto !== null ? 200 : 201);
    }

    public function eliminarFotoGaleria(array $req): array
    {
        if ($err = $this->asegurarDb()) return $err;
        if ($err = $this->asegurarClaveAdministrativa()) return $err;

        $idFoto = $this->enteroPositivo($req['params']['id'] ?? null);

        if ($idFoto === null) {
            return Http::json([
                'mensaje' => 'El identificador de la fotografía no es válido.',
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
                'SuperadminController::eliminarFotoGaleria',
                $consulta['error'],
                'No se pudo consultar la fotografía.',
                500
            );
        }

        if (!is_array($consulta['data'])) {
            return Http::json([
                'mensaje' => 'La fotografía solicitada no existe.',
            ], 404);
        }

        $ruta = trim((string) ($consulta['data']['ruta_imagen'] ?? ''));

        if ($ruta !== '' && !$this->rutaGaleriaValida($ruta)) {
            return $this->logAndRespondError(
                'SuperadminController::eliminarFotoGaleria',
                'La fotografía contiene una ruta de Storage con formato inválido.',
                'La ruta del archivo no es válida. El registro se conservó para revisión administrativa.',
                409
            );
        }

        /*
         * Primero se elimina el archivo.
         * Si Storage falla, la fila se conserva y puede reintentarse.
         */
        if ($ruta !== '' && !$this->eliminarObjetoGaleria($ruta)) {
            return Http::json([
                'mensaje' => 'No se pudo eliminar el archivo de almacenamiento. El registro se conservó para que puedas reintentar la operación.',
                'archivo_eliminado' => false,
            ], 502);
        }

        $eliminacion = $this->supabase->deletePrivileged(
            'galeria',
            ['id_foto' => 'eq.' . $idFoto]
        );

        if ($eliminacion['error'] !== null) {
            return $this->logAndRespondError(
                'SuperadminController::eliminarFotoGaleria',
                (string) $eliminacion['error']
                    . ' El objeto de Storage ya fue eliminado o no existía; el registro permanece para reintentar.',
                'El archivo fue eliminado, pero no se pudo eliminar el registro. Puedes reintentar la operación.',
                500
            );
        }

        return Http::json([
            'mensaje' => 'Fotografía eliminada correctamente.',
            'archivo_eliminado' => true,
        ], 200);
    }

    public function guardarInformacionInstitucional(array $req): array
    {
        if ($err = $this->asegurarDb()) return $err;
        if ($err = $this->asegurarClaveAdministrativa()) return $err;

        $body = $req['body'] ?? [];

        $idInfo = null;

        if (array_key_exists('id_informacion', $body)) {
            $idInfo = $this->enteroPositivo($body['id_informacion']);

            if ($idInfo === null) {
                return Http::json([
                    'mensaje' => 'El identificador de la información institucional no es válido.',
                ], 400);
            }
        }

        $mision = trim((string) ($body['mision'] ?? ''));
        $vision = trim((string) ($body['vision'] ?? ''));

        if ($mision === '' || $vision === '') {
            return Http::json([
                'mensaje' => 'La misión y visión son obligatorias.',
            ], 400);
        }

        $campos = [
            'mision' => $mision,
            'vision' => $vision,
            'objetivos' => (string) ($body['objetivos'] ?? ''),
            'descripcion' => (string) ($body['descripcion'] ?? ''),
            'fecha_actualizacion' => gmdate('Y-m-d'),
        ];

        if ($idInfo !== null) {
            /*
             * No se envía id_usuario en una actualización.
             * El propietario original se conserva.
             */
            $res = $this->supabase->updatePrivileged(
                'informacion_institucional',
                $campos,
                ['id_informacion' => 'eq.' . $idInfo],
                true
            );

            if ($res['error'] !== null) {
                return $this->logAndRespondError(
                    'SuperadminController::guardarInformacionInstitucional',
                    (string) $res['error'],
                    'No se pudo actualizar la información institucional.',
                    500
                );
            }

            if (!is_array($res['data']) || $res['data'] === []) {
                return Http::json([
                    'mensaje' => 'No se encontró el registro de información institucional.',
                ], 404);
            }

            return Http::json([
                'mensaje' => 'Información institucional actualizada.',
                'informacion' => $res['data'],
            ], 200);
        }

        $idUsuario = $this->enteroPositivo(
            $req['usuario']['id_usuario'] ?? null
        );

        if ($idUsuario === null) {
            return Http::json([
                'mensaje' => 'No se pudo identificar al Superadministrador autenticado.',
            ], 401);
        }

        // El propietario solo se establece al crear un registro.
        $campos['id_usuario'] = $idUsuario;

        $res = $this->supabase->insertPrivileged(
            'informacion_institucional',
            $campos
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'SuperadminController::guardarInformacionInstitucional',
                (string) $res['error'],
                'No se pudo crear la información institucional.',
                500
            );
        }

        return Http::json([
            'mensaje' => 'Información institucional creada.',
            'informacion' => $res['data'],
        ], 201);
    }

    public function consultarBitacora(array $req): array
    {
        if ($err = $this->asegurarDb()) return $err;
        if ($err = $this->asegurarClaveAdministrativa()) return $err;

        $res = $this->supabase->selectPrivileged(
            'bitacora',
            'id_bitacora,id_usuario,accion,descripcion,motivo,fecha_hora',
            [],
            ['order' => 'fecha_hora.desc', 'limit' => 200]
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'SuperadminController::consultarBitacora',
                $res['error'],
                'No se pudo consultar la bitácora.',
                500
            );
        }

        return Http::json([
            'bitacora' => $res['data'] ?? [],
        ], 200);
    }
}
