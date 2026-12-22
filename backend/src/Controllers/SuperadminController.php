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

    /**
     * Obtiene el ID de un rol a partir de su nombre.
     */
    private function obtenerRolId(string $nombre): ?int
    {
        $res = $this->supabase->selectPrivileged(
            'roles',
            'id_rol,nombre_rol',
            ['nombre_rol' => 'eq.' . strtoupper($nombre)],
            ['maybeSingle' => true]
        );

        return ($res['error'] === null && is_array($res['data']))
            ? (int) $res['data']['id_rol']
            : null;
    }

    /**
     * Comprueba si un ID corresponde al rol Superadministrador.
     */
    private function esRolSuperadmin(int|string $idRol): bool
    {
        $res = $this->supabase->selectPrivileged(
            'roles',
            'id_rol,nombre_rol',
            ['id_rol' => 'eq.' . (string) $idRol],
            ['maybeSingle' => true]
        );

        return $res['error'] === null
            && is_array($res['data'])
            && AuthMiddleware::normalizarRol(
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

    /**
     * Determina la extensión a partir del MIME real del archivo.
     * No confía en la extensión enviada por el navegador.
     */
    private function extensionImagen(string $mime): ?string
    {
        return match (strtolower($mime)) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null,
        };
    }

    /**
     * Valida la imagen recibida en multipart/form-data.
     *
     * Devuelve:
     * - contents: contenido binario.
     * - mime: MIME detectado.
     * - extension: extensión segura.
     *
     * Si hay un error, devuelve una respuesta HTTP.
     */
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

    /**
     * Comprueba que una ruta tenga el formato de los objetos de galería
     * generados por este controlador: id_usuario/nombre_aleatorio.ext.
     */
    private function rutaGaleriaValida(string $ruta): bool
    {
        return preg_match(
            '/^[1-9][0-9]*\/[a-f0-9]{32}\.(?:jpg|png|webp)$/',
            $ruta
        ) === 1;
    }

    /**
     * Sube una imagen al bucket privado y devuelve su ruta interna.
     */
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

        if ($upload['error'] !== null) {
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
     * Elimina un objeto de Storage utilizando la sesión del usuario.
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
        true
    );

    if (
        !is_array($res)
        || ($res['error'] ?? null) !== null
        || !isset($res['status'])
        || $res['status'] < 200
        || $res['status'] >= 300
    ) {
        error_log(
            '[SuperadminController::eliminarObjetoGaleria] '
            . (string) (
                $res['error']
                ?? 'Error eliminando el objeto de Storage.'
            )
        );

        return false;
    }

    return true;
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

        $rol = $this->supabase->selectPrivileged(
            'roles',
            'id_rol,nombre_rol',
            ['id_rol' => 'eq.' . $idRol],
            ['maybeSingle' => true]
        );

        if ($rol['error'] !== null || !is_array($rol['data'])) {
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

        if (!preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $authUserId
        )) {
            error_log(
                '[SuperadminController::crearUsuario] '
                . 'Supabase Auth no devolvió un UUID válido.'
            );

            return Http::json([
                'mensaje' => 'Supabase creó una identidad, pero no devolvió un identificador válido. Requiere revisión administrativa.',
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
            if (
                filter_var($fotoUrl, FILTER_VALIDATE_URL) === false
                || strtolower((string) parse_url($fotoUrl, PHP_URL_SCHEME)) !== 'https'
            ) {
                $this->supabase->authAdminDeleteUser($authUserId);

                return Http::json([
                    'mensaje' => 'La URL de la fotografía debe ser una dirección HTTPS válida.',
                ], 400);
            }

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
            $rollback = $this->supabase->authAdminDeleteUser($authUserId);

            if ($rollback['error'] !== null) {
                error_log(
                    '[SuperadminController::crearUsuario] '
                    . 'Falló compensación al borrar identidad '
                    . $authUserId
                    . ': '
                    . $rollback['error']
                );
            }

            return $this->logAndRespondError(
                'SuperadminController::crearUsuario',
                (string) ($insert['error'] ?? 'Respuesta vacía al insertar perfil'),
                'No se pudo guardar el perfil institucional. La operación fue revertida cuando fue posible.',
                400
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

        if ($actual['error'] !== null || !is_array($actual['data'])) {
            return Http::json([
                'mensaje' => 'No se encontró el usuario solicitado.',
            ], 404);
        }

        $solicitanteId = (int) ($req['usuario']['id_usuario'] ?? 0);
        $esPropiaCuenta = $solicitanteId === $id;
        $esSuperadminActual = $this->esRolSuperadmin(
            (int) $actual['data']['id_rol']
        );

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
            if ($esPropiaCuenta || $esSuperadminActual) {
                return Http::json([
                    'mensaje' => 'No puedes cambiar el rol de tu propia cuenta ni modificar el rol de la cuenta Superadministrador.',
                ], 403);
            }

            $idRol = filter_var($body['id_rol'], FILTER_VALIDATE_INT);

            if (
                $idRol === false
                || $idRol < 1
                || $this->esRolSuperadmin($idRol)
            ) {
                return Http::json([
                    'mensaje' => 'El rol seleccionado no es válido o está reservado al proceso de configuración inicial.',
                ], 403);
            }

            $rol = $this->supabase->selectPrivileged(
                'roles',
                'id_rol',
                ['id_rol' => 'eq.' . $idRol],
                ['maybeSingle' => true]
            );

            if ($rol['error'] !== null || !is_array($rol['data'])) {
                return Http::json([
                    'mensaje' => 'El rol seleccionado no existe.',
                ], 400);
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

            if ($esSuperadminActual && $estado !== 1) {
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

        $usuario = is_array($res['data']) ? $res['data'] : [];

        unset($usuario['auth_user_id']);

        return Http::json([
            'mensaje' => 'Usuario actualizado correctamente.',
            'usuario' => $usuario,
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
            || $nombre === ''
            || preg_match(self::PATRON_HORA, $horaInicio) !== 1
            || preg_match(self::PATRON_HORA, $horaFin) !== 1
        ) {
            return Http::json([
                'mensaje' => 'Selecciona un turno e indica nombre, hora de inicio y hora de fin válidos.',
            ], 400);
        }

        $inicioMinutos = (int) substr($horaInicio, 0, 2) * 60
            + (int) substr($horaInicio, 3, 2);

        $finMinutos = (int) substr($horaFin, 0, 2) * 60
            + (int) substr($horaFin, 3, 2);

        if ($inicioMinutos >= $finMinutos) {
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
        $inicio = (string) ($body['fecha_inicio'] ?? '');
        $fin = (string) ($body['fecha_fin'] ?? '');

        $estado = in_array(
            strtolower((string) ($body['estado'] ?? 'true')),
            ['1', 'true', 'activo', 'si', 'yes'],
            true
        );

        if (
            $nombre === ''
            || !$this->fechaValida($inicio)
            || !$this->fechaValida($fin)
            || $fin <= $inicio
        ) {
            return Http::json([
                'mensaje' => 'Completa un nombre y un rango válido de fechas; la fecha final debe ser posterior a la inicial.',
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
            return $this->logAndRespondError(
                'SuperadminController::crearPeriodo',
                $res['error'],
                'No se pudo guardar el período académico.',
                400
            );
        }

        return Http::json([
            'mensaje' => 'Período académico guardado.',
            'periodo' => $res['data'],
        ], 201);
    }

    /**
     * Crea o actualiza una fotografía de la galería institucional.
     *
     * Formato:
     * multipart/form-data
     * - imagen: archivo JPEG, PNG o WebP.
     * - titulo: texto obligatorio.
     * - descripcion: texto opcional.
     * - estado: true/false.
     * - id_foto: obligatorio solamente al actualizar.
     *
     * El bucket permanece privado. La base de datos almacena la ruta
     * del objeto y PortalController genera los enlaces temporales.
     */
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

            $upload = $this->subirImagenGaleria(
                $idUsuario,
                $validacion
            );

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
            'id_usuario' => $idUsuario,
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
            $res = $this->supabase->insertPrivileged(
                'galeria',
                $registro
            );
        }

        if ($res['error'] !== null) {
            if ($nuevaRuta !== null) {
                $this->eliminarObjetoGaleria($nuevaRuta);
            }

            return $this->logAndRespondError(
                'SuperadminController::guardarFotoGaleria',
                $res['error'],
                'No se pudo guardar la fotografía en la galería.',
                400
            );
        }

        /*
         * La imagen anterior se elimina únicamente después de que
         * la actualización de la fila haya sido confirmada.
         */
        if (
            $nuevaRuta !== null
            && $rutaAnterior !== ''
            && $rutaAnterior !== $nuevaRuta
            && $this->rutaGaleriaValida($rutaAnterior)
        ) {
            $this->eliminarObjetoGaleria($rutaAnterior);
        }

        $foto = $res['data'];

        if (is_array($foto) && isset($foto['ruta_imagen'])) {
            $foto['ruta_imagen'] = $foto['ruta_imagen'];
        }

        return Http::json([
            'mensaje' => $idFoto !== null
                ? 'Fotografía de galería actualizada correctamente.'
                : 'Fotografía agregada a la galería correctamente.',
            'foto' => $foto,
        ], $idFoto !== null ? 200 : 201);
    }

    /**
     * Elimina una fotografía de la galería y su objeto de Storage.
     */
    public function eliminarFotoGaleria(array $req): array
    {
        if ($err = $this->asegurarDb()) return $err;
        if ($err = $this->asegurarClaveAdministrativa()) return $err;

        $idFoto = $this->enteroPositivo(
            $req['params']['id'] ?? null
        );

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

        $eliminacion = $this->supabase->deletePrivileged(
            'galeria',
            ['id_foto' => 'eq.' . $idFoto]
        );

        if ($eliminacion['error'] !== null) {
            return $this->logAndRespondError(
                'SuperadminController::eliminarFotoGaleria',
                $eliminacion['error'],
                'No se pudo eliminar el registro de la galería.',
                400
            );
        }

        $archivoEliminado = true;

        if ($ruta !== '' && $this->rutaGaleriaValida($ruta)) {
            $archivoEliminado = $this->eliminarObjetoGaleria($ruta);
        }

        return Http::json([
            'mensaje' => $archivoEliminado
                ? 'Fotografía eliminada correctamente.'
                : 'El registro fue eliminado, pero el archivo de almacenamiento requiere limpieza administrativa.',
            'archivo_eliminado' => $archivoEliminado,
        ], 200);
    }

    public function guardarInformacionInstitucional(array $req): array
    {
        if ($err = $this->asegurarDb()) return $err;
        if ($err = $this->asegurarClaveAdministrativa()) return $err;

        $body = $req['body'] ?? [];

        $idInfo = $body['id_informacion'] ?? null;
        $mision = trim((string) ($body['mision'] ?? ''));
        $vision = trim((string) ($body['vision'] ?? ''));

        if ($mision === '' || $vision === '') {
            return Http::json([
                'mensaje' => 'La misión y visión son obligatorias.',
            ], 400);
        }

        $registro = [
            'id_usuario' => $req['usuario']['id_usuario'] ?? null,
            'mision' => $mision,
            'vision' => $vision,
            'objetivos' => (string) ($body['objetivos'] ?? ''),
            'descripcion' => (string) ($body['descripcion'] ?? ''),
            'fecha_actualizacion' => gmdate('Y-m-d'),
        ];

        $res = $idInfo
            ? $this->supabase->updatePrivileged(
                'informacion_institucional',
                $registro,
                ['id_informacion' => "eq.{$idInfo}"],
                true
            )
            : $this->supabase->insertPrivileged(
                'informacion_institucional',
                $registro
            );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'SuperadminController::guardarInformacionInstitucional',
                $res['error'],
                'No se pudo actualizar la información institucional.',
                400
            );
        }

        return Http::json([
            'mensaje' => 'Información institucional actualizada.',
            'informacion' => $res['data'],
        ], 200);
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
