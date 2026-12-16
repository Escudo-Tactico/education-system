<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Http;
use App\Middlewares\AuthMiddleware;

/**
 * Controlador de Superadministrador: usuarios, roles, períodos, portal y bitácora.
 */
final class SuperadminController extends BaseController
{
    private function esRolSuperadmin(int|string $idRol): bool
    {
        if ((int) $idRol === 1) {
            return true;
        }
        $rolRes = $this->supabase->select('Roles', 'Id_Rol,Nombre_rol', ['Id_Rol' => "eq.{$idRol}"], ['maybeSingle' => true]);
        if (is_array($rolRes['data'] ?? null)) {
            return AuthMiddleware::normalizarRol((string) ($rolRes['data']['Nombre_rol'] ?? '')) === 'superadmin';
        }
        return false;
    }

    private function esRolRepresentante(int|string $idRol): bool
    {
        if ((int) $idRol === 5) {
            return true;
        }

        $rolRes = $this->supabase->select('Roles', 'Id_Rol,Nombre_rol', ['Id_Rol' => "eq.{$idRol}"], ['maybeSingle' => true]);
        if (is_array($rolRes['data'] ?? null)) {
            return in_array(
                AuthMiddleware::normalizarRol((string) ($rolRes['data']['Nombre_rol'] ?? '')),
                ['representante', 'representantes'],
                true
            );
        }
        return false;
    }

    public function listarUsuarios(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'Usuarios',
            'id_usuario,id_rol,nombre_usuario,correo,estado,fecha_creacion,Roles(Id_Rol,Nombre_rol)',
            [],
            ['order' => 'id_usuario.desc']
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SuperadminController::listarUsuarios', $res['error'], 'No se pudieron consultar los usuarios.', 500);
        }

        return Http::json(['usuarios' => $res['data'] ?? []], 200);
    }

    public function crearUsuario(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];
        $idRol = $body['id_rol'] ?? null;
        $nombreUsuario = trim((string) ($body['nombre_usuario'] ?? ''));
        $correo = trim((string) ($body['correo'] ?? ''));
        $clave = (string) ($body['contraseña'] ?? $body['password'] ?? '');
        $estado = (string) ($body['estado'] ?? 'activo');

        if (!$idRol || $nombreUsuario === '' || $correo === '' || $clave === '') {
            return Http::json(['mensaje' => 'Completa rol, nombre de usuario, correo y contraseña.'], 400);
        }

        if ($this->esRolSuperadmin($idRol)) {
            return Http::json(['mensaje' => 'No se permite crear ni asignar cuentas con el rol de Superadmin.'], 403);
        }

        if ($this->esRolRepresentante($idRol)) {
            return Http::json(['mensaje' => 'El Superadministrador no puede registrar usuarios con el rol de Representante.'], 403);
        }

        $hash = password_hash($clave, PASSWORD_BCRYPT, ['cost' => 10]);
        $res = $this->supabase->insert('Usuarios', [
            'id_rol' => $idRol,
            'nombre_usuario' => $nombreUsuario,
            'correo' => $correo,
            'contraseña' => $hash,
            'estado' => $estado,
            'fecha_creacion' => gmdate('c'),
        ], true);

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SuperadminController::crearUsuario', $res['error'], 'No se pudo registrar el usuario.', 400);
        }

        $usuario = $res['data'];
        if (is_array($usuario)) {
            unset($usuario['contraseña']);
        }

        return Http::json(['mensaje' => 'Usuario registrado correctamente.', 'usuario' => $usuario], 201);
    }

    public function actualizarUsuario(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $id = $req['params']['id'] ?? '';
        $body = $req['body'] ?? [];
        $campos = [];

        foreach (['id_rol', 'nombre_usuario', 'correo', 'estado'] as $campo) {
            if (array_key_exists($campo, $body) && $body[$campo] !== null) {
                $campos[$campo] = $body[$campo];
            }
        }

        if ($campos === []) {
            return Http::json(['mensaje' => 'No se enviaron campos válidos para actualizar.'], 400);
        }

        if (isset($campos['id_rol']) && $this->esRolSuperadmin($campos['id_rol'])) {
            return Http::json(['mensaje' => 'No se permite asignar el rol de Superadmin.'], 403);
        }

        if (isset($campos['id_rol']) && $this->esRolRepresentante($campos['id_rol'])) {
            return Http::json(['mensaje' => 'El Superadministrador no puede asignar el rol de Representante.'], 403);
        }

        if (isset($campos['estado']) && !in_array(strtolower(trim((string) $campos['estado'])), ['activo', 'inactivo'], true)) {
            return Http::json(['mensaje' => 'El estado debe ser activo o inactivo.'], 400);
        }

        $res = $this->supabase->update('Usuarios', $campos, ['id_usuario' => "eq.{$id}"], true);
        if ($res['error'] !== null) {
            return $this->logAndRespondError('SuperadminController::actualizarUsuario', $res['error'], 'No se pudo actualizar el usuario.', 400);
        }

        $usuario = $res['data'];
        if (is_array($usuario)) {
            unset($usuario['contraseña']);
        }

        return Http::json(['mensaje' => 'Usuario actualizado correctamente.', 'usuario' => $usuario], 200);
    }

    public function listarRoles(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select('Roles', 'Id_Rol,Nombre_rol,Descripcion', [], ['order' => 'Id_Rol.asc']);
        if ($res['error'] !== null) {
            return $this->logAndRespondError('SuperadminController::listarRoles', $res['error'], 'No se pudieron consultar los roles.', 500);
        }

        return Http::json(['roles' => $res['data'] ?? []], 200);
    }

    public function listarHorarios(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'Turnos',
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

        $id = (string) ($req['params']['id'] ?? '');
        $body = $req['body'] ?? [];
        $nombre = trim((string) ($body['nombre_turno'] ?? ''));
        $horaInicio = trim((string) ($body['hora_inicio'] ?? ''));
        $horaFin = trim((string) ($body['hora_fin'] ?? ''));
        $patronHora = '/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/';

        if (!ctype_digit($id) || (int) $id < 1 || $nombre === ''
            || preg_match($patronHora, $horaInicio) !== 1
            || preg_match($patronHora, $horaFin) !== 1) {
            return Http::json(['mensaje' => 'Selecciona un turno e indica nombre, hora de inicio y hora de fin válidos.'], 400);
        }

        $inicioMinutos = (int) substr($horaInicio, 0, 2) * 60 + (int) substr($horaInicio, 3, 2);
        $finMinutos = (int) substr($horaFin, 0, 2) * 60 + (int) substr($horaFin, 3, 2);
        if ($inicioMinutos >= $finMinutos) {
            return Http::json(['mensaje' => 'La hora de fin debe ser posterior a la hora de inicio.'], 400);
        }

        $res = $this->supabase->update(
            'Turnos',
            ['nombre_turno' => $nombre, 'hora_inicio' => $horaInicio, 'hora_fin' => $horaFin],
            ['id_turno' => "eq.{$id}"],
            true
        );
        if ($res['error'] !== null) {
            return $this->logAndRespondError('SuperadminController::actualizarHorario', $res['error'], 'No se pudo actualizar el horario.', 400);
        }

        return Http::json(['mensaje' => 'Horario actualizado correctamente.', 'horario' => $res['data']], 200);
    }

    public function crearRol(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];
        $nombreRol = trim((string) ($body['Nombre_rol'] ?? ''));
        if ($nombreRol === '') {
            return Http::json(['mensaje' => 'El nombre del rol es obligatorio.'], 400);
        }

        $res = $this->supabase->insert('Roles', [
            'Nombre_rol' => $nombreRol,
            'Descripcion' => (string) ($body['Descripcion'] ?? ''),
        ], true);

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SuperadminController::crearRol', $res['error'], 'No se pudo crear el rol.', 400);
        }

        return Http::json(['mensaje' => 'Rol creado correctamente.', 'rol' => $res['data']], 201);
    }

    public function listarPeriodos(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'Periodo academicos',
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

        $body = $req['body'] ?? [];
        $nombre = trim((string) ($body['nombre_periodo'] ?? ''));
        $inicio = (string) ($body['fecha_inicio'] ?? '');
        $fin = (string) ($body['fecha_fin'] ?? '');
        $estado = (string) ($body['estado'] ?? 'activo');

        if ($nombre === '' || $inicio === '' || $fin === '') {
            return Http::json(['mensaje' => 'Completa nombre, fecha de inicio y fecha de fin del período.'], 400);
        }

        $res = $this->supabase->insert('Periodo academicos', [
            'nombre_periodo' => $nombre,
            'fecha_inicio' => $inicio,
            'fecha_fin' => $fin,
            'estado' => $estado,
        ], true);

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
            'fecha_publicacion' => gmdate('c'),
            'estado' => (string) ($body['estado'] ?? 'activo'),
        ];

        $res = $idFoto
            ? $this->supabase->update('Galeria', $registro, ['id_foto' => "eq.{$idFoto}"], true)
            : $this->supabase->insert('Galeria', $registro, true);

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SuperadminController::guardarFotoGaleria', $res['error'], 'No se pudo guardar la imagen en Galeria.', 400);
        }

        return Http::json(['mensaje' => 'Imagen de galería guardada.', 'foto' => $res['data']], $idFoto ? 200 : 201);
    }

    public function guardarInformacionInstitucional(array $req): array
    {
        if ($err = $this->asegurarDb()) {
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
            'fecha_actualizacion' => gmdate('c'),
        ];

        $res = $idInfo
            ? $this->supabase->update('Inftomacion institucional', $registro, ['id_informacion' => "eq.{$idInfo}"], true)
            : $this->supabase->insert('Inftomacion institucional', $registro, true);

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

        $res = $this->supabase->select(
            'Bitacora',
            'id_bitacora,in_usuario,accion_grado,descripcion,motivo,fecha_hora',
            [],
            ['order' => 'fecha_hora.desc', 'limit' => 200]
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SuperadminController::consultarBitacora', $res['error'], 'No se pudo consultar la bitácora.', 500);
        }

        return Http::json(['bitacora' => $res['data'] ?? []], 200);
    }
}
