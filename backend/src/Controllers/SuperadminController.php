<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Http;
use App\Middlewares\AuthMiddleware;
use App\Security\PasswordHasher;

/**
 * Controlador de Superadministrador: usuarios, roles, horarios, períodos, portal y bitácora.
 */
final class SuperadminController extends BaseController
{
    private const PATRON_HORA = '/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/';

    private function obtenerRolId(string $nombre): ?int
    {
        $res = $this->supabase->selectPrivileged('roles', 'id_rol,nombre_rol', ['nombre_rol' => 'eq.' . strtoupper($nombre)], ['maybeSingle' => true]);
        return ($res['error'] === null && is_array($res['data'])) ? (int) $res['data']['id_rol'] : null;
    }

    private function esRolSuperadmin(int|string $idRol): bool
    {
        $res = $this->supabase->selectPrivileged('roles', 'id_rol,nombre_rol', ['id_rol' => 'eq.' . (string) $idRol], ['maybeSingle' => true]);
        return $res['error'] === null
            && is_array($res['data'])
            && AuthMiddleware::normalizarRol((string) $res['data']['nombre_rol']) === 'superadmin';
    }

    private function validarTexto(string $valor, int $minimo = 2): bool
    {
        preg_match_all('/./u', trim($valor), $matches);
        return isset($matches[0]) && count($matches[0]) >= $minimo;
    }

    private function asegurarClaveAdministrativa(): ?array
    {
        if (!$this->supabase->hasAdminKey()) {
            return Http::json(['mensaje' => 'La administración de usuarios requiere configurar SUPABASE_SECRET_KEY en el servidor.'], 503);
        }
        return null;
    }

    public function listarUsuarios(array $req): array
    {
        if ($err = $this->asegurarDb()) return $err;
        if ($err = $this->asegurarClaveAdministrativa()) return $err;
        $usuarios = $this->supabase->selectPrivileged('usuarios', 'id_usuario,id_rol,nombre_usuario,correo,nombres,apellidos,foto_url,estado,fecha_creacion,auth_user_id', [], ['order' => 'id_usuario.desc']);
        if ($usuarios['error'] !== null) return $this->logAndRespondError('SuperadminController::listarUsuarios', $usuarios['error'], 'No se pudieron consultar los usuarios.', 500);
        $roles = $this->supabase->selectPrivileged('roles', 'id_rol,nombre_rol,descripcion', [], ['order' => 'id_rol.asc']);
        if ($roles['error'] !== null) return $this->logAndRespondError('SuperadminController::listarUsuarios', $roles['error'], 'No se pudieron consultar los roles.', 500);
        $mapaRoles = [];
        foreach (($roles['data'] ?? []) as $rol) $mapaRoles[(string) $rol['id_rol']] = $rol['nombre_rol'];
        $resultado = array_map(static function (array $usuario) use ($mapaRoles): array {
            $usuario['nombre_rol'] = $mapaRoles[(string) $usuario['id_rol']] ?? null;
            unset($usuario['auth_user_id']);
            return $usuario;
        }, $usuarios['data'] ?? []);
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

        if (!$this->validarTexto($nombres) || !$this->validarTexto($apellidos) || !$this->validarTexto($nombreUsuario)) {
            return Http::json(['mensaje' => 'Nombres, apellidos y nombre de usuario son obligatorios (mínimo 2 caracteres).'], 400);
        }
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) return Http::json(['mensaje' => 'Ingresa un correo electrónico válido.'], 400);
        $longitudPassword = function_exists('mb_strlen') ? mb_strlen($password, 'UTF-8') : strlen($password);
        if ($longitudPassword < 12) return Http::json(['mensaje' => 'La contraseña inicial debe tener al menos 12 caracteres.'], 400);
        if ($idRol === false || $idRol < 1) return Http::json(['mensaje' => 'Selecciona un rol institucional válido.'], 400);

        $rol = $this->supabase->selectPrivileged('roles', 'id_rol,nombre_rol', ['id_rol' => 'eq.' . $idRol], ['maybeSingle' => true]);
        if ($rol['error'] !== null || !is_array($rol['data'])) return Http::json(['mensaje' => 'El rol seleccionado no existe.'], 400);
        if (AuthMiddleware::normalizarRol((string) $rol['data']['nombre_rol']) === 'superadmin') {
            return Http::json(['mensaje' => 'No se puede crear ni asignar otro Superadministrador desde el alta ordinaria.'], 403);
        }

        $duplicado = $this->supabase->selectPrivileged('usuarios', 'id_usuario', ['correo' => 'eq.' . $correo], ['limit' => 1]);
        if ($duplicado['error'] !== null) return $this->logAndRespondError('SuperadminController::crearUsuario', $duplicado['error'], 'No se pudo validar la disponibilidad del correo.', 500);
        if (!empty($duplicado['data'])) return Http::json(['mensaje' => 'Ya existe un perfil institucional con ese correo.'], 409);

        $passwordAuth = PasswordHasher::toAuthPassword($password);
        $auth = $this->supabase->authAdminCreateUser($correo, $passwordAuth, true);
        if ($auth['error'] !== null || !is_array($auth['data'])) {
            $status = in_array($auth['status'], [400, 409, 422], true) ? 409 : 502;
            return Http::json(['mensaje' => $status === 409 ? 'Supabase no pudo crear la identidad. Verifica si el correo ya está registrado o si la contraseña cumple la política.' : 'No fue posible crear la cuenta de autenticación.'], $status);
        }
        $authUserId = (string) ($auth['data']['id'] ?? $auth['data']['user']['id'] ?? '');
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $authUserId)) {
            error_log('[SuperadminController::crearUsuario] Supabase Auth no devolvió un UUID válido.');
            return Http::json(['mensaje' => 'Supabase creó una identidad, pero no devolvió un identificador válido. Requiere revisión administrativa.'], 502);
        }

        $perfil = [
            'id_rol' => $idRol, 'nombre_usuario' => $nombreUsuario, 'correo' => $correo,
            'nombres' => $nombres, 'apellidos' => $apellidos, 'estado' => 1, 'auth_user_id' => $authUserId,
        ];
        if ($fotoUrl !== '') {
            if (filter_var($fotoUrl, FILTER_VALIDATE_URL) === false || strtolower((string) parse_url($fotoUrl, PHP_URL_SCHEME)) !== 'https') {
                $this->supabase->authAdminDeleteUser($authUserId);
                return Http::json(['mensaje' => 'La URL de la fotografía debe ser una dirección HTTPS válida.'], 400);
            }
            $perfil['foto_url'] = $fotoUrl;
        }

        $insert = $this->supabase->insertPrivileged('usuarios', $perfil);
        if ($insert['error'] !== null || !is_array($insert['data']) || empty($insert['data'][0])) {
            $rollback = $this->supabase->authAdminDeleteUser($authUserId);
            if ($rollback['error'] !== null) error_log('[SuperadminController::crearUsuario] Falló compensación al borrar identidad ' . $authUserId . ': ' . $rollback['error']);
            return $this->logAndRespondError('SuperadminController::crearUsuario', (string) ($insert['error'] ?? 'Respuesta vacía al insertar perfil'), 'No se pudo guardar el perfil institucional. La operación fue revertida cuando fue posible.', 400);
        }

        $usuario = $insert['data'][0];
        unset($usuario['auth_user_id']);
        $usuario['nombre_rol'] = $rol['data']['nombre_rol'];
        return Http::json(['mensaje' => 'Cuenta institucional creada correctamente.', 'usuario' => $usuario], 201);
    }

    public function actualizarUsuario(array $req): array
    {
        if ($err = $this->asegurarDb()) return $err;
        if ($err = $this->asegurarClaveAdministrativa()) return $err;
        $id = $this->enteroPositivo($req['params']['id'] ?? null);
        if ($id === null) return Http::json(['mensaje' => 'Identificador de usuario inválido.'], 400);
        $body = $req['body'] ?? [];
        $actual = $this->supabase->selectPrivileged('usuarios', 'id_usuario,id_rol,estado', ['id_usuario' => 'eq.' . $id], ['maybeSingle' => true]);
        if ($actual['error'] !== null || !is_array($actual['data'])) return Http::json(['mensaje' => 'No se encontró el usuario solicitado.'], 404);

        $solicitanteId = (int) ($req['usuario']['id_usuario'] ?? 0);
        $esPropiaCuenta = $solicitanteId === $id;
        $esSuperadminActual = $this->esRolSuperadmin((int) $actual['data']['id_rol']);
        $campos = [];
        foreach (['nombres', 'apellidos', 'nombre_usuario'] as $campo) {
            if (array_key_exists($campo, $body)) {
                $valor = trim((string) $body[$campo]);
                if (!$this->validarTexto($valor)) return Http::json(['mensaje' => "El campo {$campo} debe tener al menos 2 caracteres."], 400);
                $campos[$campo] = $valor;
            }
        }
        if (array_key_exists('foto_url', $body)) {
            $url = trim((string) $body['foto_url']);
            if ($url !== '' && (filter_var($url, FILTER_VALIDATE_URL) === false || strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https')) {
                return Http::json(['mensaje' => 'La URL de la fotografía debe ser una dirección HTTPS válida.'], 400);
            }
            $campos['foto_url'] = $url !== '' ? $url : null;
        }
        if (array_key_exists('id_rol', $body)) {
            if ($esPropiaCuenta || $esSuperadminActual) return Http::json(['mensaje' => 'No puedes cambiar el rol de tu propia cuenta ni modificar el rol de la cuenta Superadministrador.'], 403);
            $idRol = filter_var($body['id_rol'], FILTER_VALIDATE_INT);
            if ($idRol === false || $idRol < 1 || $this->esRolSuperadmin($idRol)) return Http::json(['mensaje' => 'El rol seleccionado no es válido o está reservado al proceso de configuración inicial.'], 403);
            $rol = $this->supabase->selectPrivileged('roles', 'id_rol', ['id_rol' => 'eq.' . $idRol], ['maybeSingle' => true]);
            if ($rol['error'] !== null || !is_array($rol['data'])) return Http::json(['mensaje' => 'El rol seleccionado no existe.'], 400);
            $campos['id_rol'] = $idRol;
        }
        if (array_key_exists('estado', $body)) {
            if ($esPropiaCuenta) return Http::json(['mensaje' => 'No puedes cambiar el estado de tu propia cuenta.'], 403);
            $estado = filter_var($body['estado'], FILTER_VALIDATE_INT);
            if ($estado === false || !in_array($estado, [0, 1, 2], true)) return Http::json(['mensaje' => 'El estado debe ser 0 (inactivo), 1 (activo) o 2 (suspendido).'], 400);
            if ($esSuperadminActual && $estado !== 1) {
                $rolId = $this->obtenerRolId('SUPERADMINISTRADOR');
                $activos = $rolId === null ? ['error' => 'No se encontró el rol', 'data' => []] : $this->supabase->selectPrivileged('usuarios', 'id_usuario', ['id_rol' => 'eq.' . $rolId, 'estado' => 'eq.1']);
                if ($activos['error'] !== null || count($activos['data'] ?? []) <= 1) return Http::json(['mensaje' => 'No se puede desactivar al último Superadministrador activo.'], 409);
                return Http::json(['mensaje' => 'La cuenta Superadministrador se administra mediante un procedimiento de recuperación controlado.'], 403);
            }
            $campos['estado'] = $estado;
        }
        if ($campos === []) return Http::json(['mensaje' => 'No se enviaron campos válidos para actualizar.'], 400);

        $res = $this->supabase->updatePrivileged('usuarios', $campos, ['id_usuario' => 'eq.' . $id], true);
        if ($res['error'] !== null) return $this->logAndRespondError('SuperadminController::actualizarUsuario', $res['error'], 'No se pudo actualizar el usuario.', 400);
        $usuario = is_array($res['data']) ? $res['data'] : [];
        unset($usuario['auth_user_id']);
        return Http::json(['mensaje' => 'Usuario actualizado correctamente.', 'usuario' => $usuario], 200);
    }

    public function listarRoles(array $req): array
    {
        if ($err = $this->asegurarDb()) return $err;
        if ($err = $this->asegurarClaveAdministrativa()) return $err;
        $res = $this->supabase->selectPrivileged('roles', 'id_rol,nombre_rol,descripcion', [], ['order' => 'id_rol.asc']);
        if ($res['error'] !== null) return $this->logAndRespondError('SuperadminController::listarRoles', $res['error'], 'No se pudieron consultar los roles.', 500);
        return Http::json(['roles' => $res['data'] ?? []], 200);
    }

    public function crearRol(array $req): array
    {
        return Http::json(['mensaje' => 'Los roles y sus permisos son parte de la configuración central del sistema. No se permite crear roles personalizados desde este módulo.'], 403);
    }

    public function listarHorarios(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }
        if ($err = $this->asegurarClaveAdministrativa()) {
            return $err;
        }

        $res = $this->supabase->selectPrivileged(
            'turnos',
            'id_turno,nombre_turno,hora_inicio,hora_fin,estado',
            [],
            ['order' => 'id_turno.asc']
        );
        if ($res['error'] !== null) {
            return $this->logAndRespondError('SuperadminController::listarHorarios', $res['error'], 'No se pudieron consultar los horarios.', 500);
        }

        return Http::json(['horarios' => $res['data'] ?? []], 200);
    }

    public function actualizarHorario(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }
        if ($err = $this->asegurarClaveAdministrativa()) {
            return $err;
        }

        $id = $this->enteroPositivo($req['params']['id'] ?? null);
        $body = $req['body'] ?? [];
        $nombre = trim((string) ($body['nombre_turno'] ?? ''));
        $horaInicio = trim((string) ($body['hora_inicio'] ?? ''));
        $horaFin = trim((string) ($body['hora_fin'] ?? ''));

        if ($id === null || $nombre === ''
            || preg_match(self::PATRON_HORA, $horaInicio) !== 1
            || preg_match(self::PATRON_HORA, $horaFin) !== 1) {
            return Http::json(['mensaje' => 'Selecciona un turno e indica nombre, hora de inicio y hora de fin válidos.'], 400);
        }

        $inicioMinutos = (int) substr($horaInicio, 0, 2) * 60 + (int) substr($horaInicio, 3, 2);
        $finMinutos = (int) substr($horaFin, 0, 2) * 60 + (int) substr($horaFin, 3, 2);
        if ($inicioMinutos >= $finMinutos) {
            return Http::json(['mensaje' => 'La hora de fin debe ser posterior a la hora de inicio.'], 400);
        }

        $res = $this->supabase->updatePrivileged(
            'turnos',
            ['nombre_turno' => $nombre, 'hora_inicio' => $horaInicio, 'hora_fin' => $horaFin],
            ['id_turno' => "eq.{$id}"],
            true
        );
        if ($res['error'] !== null) {
            return $this->logAndRespondError('SuperadminController::actualizarHorario', $res['error'], 'No se pudo actualizar el horario.', 400);
        }

        return Http::json(['mensaje' => 'Horario actualizado correctamente.', 'horario' => $res['data']], 200);
    }

    public function listarPeriodos(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }
        if ($err = $this->asegurarClaveAdministrativa()) {
            return $err;
        }

        $res = $this->supabase->selectPrivileged(
            'periodos_academicos',
            'id_periodo,nombre_periodo,fecha_inicio,fecha_fin,estado',
            [],
            ['order' => 'id_periodo.desc']
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SuperadminController::listarPeriodos', $res['error'], 'No se pudieron consultar los períodos académicos.', 500);
        }

        return Http::json(['periodos' => $res['data'] ?? []], 200);
    }

    public function crearPeriodo(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }
        if ($err = $this->asegurarClaveAdministrativa()) {
            return $err;
        }

        $body = $req['body'] ?? [];
        $nombre = trim((string) ($body['nombre_periodo'] ?? ''));
        $inicio = (string) ($body['fecha_inicio'] ?? '');
        $fin = (string) ($body['fecha_fin'] ?? '');
        $estado = in_array(strtolower((string) ($body['estado'] ?? 'true')), ['1', 'true', 'activo', 'si', 'yes'], true);

        if ($nombre === '' || !$this->fechaValida($inicio) || !$this->fechaValida($fin) || $fin <= $inicio) {
            return Http::json(['mensaje' => 'Completa un nombre y un rango válido de fechas; la fecha final debe ser posterior a la inicial.'], 400);
        }

        $res = $this->supabase->insertPrivileged('periodos_academicos', [
            'nombre_periodo' => $nombre,
            'fecha_inicio' => $inicio,
            'fecha_fin' => $fin,
            'estado' => $estado,
        ]);

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SuperadminController::crearPeriodo', $res['error'], 'No se pudo guardar el período académico.', 400);
        }

        return Http::json(['mensaje' => 'Período académico guardado.', 'periodo' => $res['data']], 201);
    }

    public function guardarFotoGaleria(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }
        if ($err = $this->asegurarClaveAdministrativa()) {
            return $err;
        }

        $body = $req['body'] ?? [];
        $idFoto = $body['id_foto'] ?? null;
        $titulo = trim((string) ($body['titulo'] ?? ''));
        $rutaImagen = trim((string) ($body['ruta_imagen'] ?? ''));

        if ($titulo === '' || $rutaImagen === '') {
            return Http::json(['mensaje' => 'El título y la URL de imagen son obligatorios.'], 400);
        }

        $registro = [
            'id_usuario' => $req['usuario']['id_usuario'] ?? null,
            'titulo' => $titulo,
            'descripcion' => (string) ($body['descripcion'] ?? ''),
            'ruta_imagen' => $rutaImagen,
            'fecha_publicacion' => gmdate('Y-m-d'),
            'estado' => filter_var($body['estado'] ?? true, FILTER_VALIDATE_BOOLEAN),
        ];

        $res = $idFoto
            ? $this->supabase->updatePrivileged('galeria', $registro, ['id_foto' => "eq.{$idFoto}"], true)
            : $this->supabase->insertPrivileged('galeria', $registro);

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SuperadminController::guardarFotoGaleria', $res['error'], 'No se pudo guardar la imagen en galería.', 400);
        }

        return Http::json(['mensaje' => 'Imagen de galería guardada.', 'foto' => $res['data']], $idFoto ? 200 : 201);
    }

    public function guardarInformacionInstitucional(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }
        if ($err = $this->asegurarClaveAdministrativa()) {
            return $err;
        }

        $body = $req['body'] ?? [];
        $idInfo = $body['id_informacion'] ?? null;
        $mision = trim((string) ($body['mision'] ?? ''));
        $vision = trim((string) ($body['vision'] ?? ''));

        if ($mision === '' || $vision === '') {
            return Http::json(['mensaje' => 'La misión y visión son obligatorias.'], 400);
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
            ? $this->supabase->updatePrivileged('informacion_institucional', $registro, ['id_informacion' => "eq.{$idInfo}"], true)
            : $this->supabase->insertPrivileged('informacion_institucional', $registro);

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SuperadminController::guardarInformacionInstitucional', $res['error'], 'No se pudo actualizar la información institucional.', 400);
        }

        return Http::json(['mensaje' => 'Información institucional actualizada.', 'informacion' => $res['data']], 200);
    }

    public function consultarBitacora(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }
        if ($err = $this->asegurarClaveAdministrativa()) {
            return $err;
        }

        $res = $this->supabase->selectPrivileged(
            'bitacora',
            'id_bitacora,id_usuario,accion,descripcion,motivo,fecha_hora',
            [],
            ['order' => 'fecha_hora.desc', 'limit' => 200]
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SuperadminController::consultarBitacora', $res['error'], 'No se pudo consultar la bitácora.', 500);
        }

        return Http::json(['bitacora' => $res['data'] ?? []], 200);
    }
}
