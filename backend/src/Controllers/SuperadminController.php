<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Http;
use App\Middlewares\AuthMiddleware;

/**
 * Controlador de Superadministrador: usuarios, roles, períodos, horarios, portal y bitácora.
 */
final class SuperadminController extends BaseController
{
    private function obtenerNombreRolPorId(int|string $idRol): ?string
    {
        if (!is_numeric($idRol)) {
            return (string) $idRol;
        }

        $rolRes = $this->supabase->select(
            'Roles',
            'Id_Rol,Nombre_rol',
            ['Id_Rol' => "eq.{$idRol}"],
            ['maybeSingle' => true]
        );

        if (is_array($rolRes['data'] ?? null) && isset($rolRes['data']['Nombre_rol'])) {
            return (string) $rolRes['data']['Nombre_rol'];
        }

        return null;
    }

    private function esRolSuperadmin(int|string $idRol): bool
    {
        $nombre = $this->obtenerNombreRolPorId($idRol);
        if ($nombre !== null) {
            return AuthMiddleware::esRolSuperadmin($nombre);
        }
        return (int) $idRol === 1;
    }

    private function esRolRepresentante(int|string $idRol): bool
    {
        $nombre = $this->obtenerNombreRolPorId($idRol);
        if ($nombre !== null) {
            return AuthMiddleware::esRolRepresentante($nombre);
        }
        return (int) $idRol === 5;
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
            return Http::json(['mensaje' => 'El Superadministrador no tiene permiso para crear usuarios con el rol de Representante.'], 403);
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
            $actual = $this->supabase->select(
                'Usuarios',
                'id_usuario,id_rol',
                ['id_usuario' => "eq.{$id}"],
                ['maybeSingle' => true]
            );
            $rolActual = is_array($actual['data'] ?? null) ? ($actual['data']['id_rol'] ?? null) : null;
            if ((string) $rolActual !== (string) $campos['id_rol']) {
                return Http::json(['mensaje' => 'El Superadministrador no tiene permiso para asignar el rol de Representante.'], 403);
            }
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

    private function normalizarHora(string $hora): ?string
    {
        $limpia = trim($hora);
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $limpia, $m) !== 1) {
            return null;
        }
        $segundos = $m[3] ?? '00';
        return "{$m[1]}:{$m[2]}:{$segundos}";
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

        $id = trim((string) ($req['params']['id'] ?? ''));
        if ($id === '') {
            return Http::json(['mensaje' => 'El identificador del horario es obligatorio.'], 400);
        }

        $body = $req['body'] ?? [];
        $campos = [];

        if (array_key_exists('nombre_turno', $body) && $body['nombre_turno'] !== null) {
            $nombreTurno = trim((string) $body['nombre_turno']);
            if ($nombreTurno === '') {
                return Http::json(['mensaje' => 'El nombre del turno no puede estar vacío.'], 400);
            }
            $campos['nombre_turno'] = $nombreTurno;
        }

        foreach (['hora_inicio', 'hora_fin'] as $campoHora) {
            if (array_key_exists($campoHora, $body) && $body[$campoHora] !== null) {
                $hora = trim((string) $body[$campoHora]);
                if ($this->normalizarHora($hora) === null) {
                    return Http::json(['mensaje' => "Formato de {$campoHora} inválido. Usa HH:MM."], 400);
                }
                $campos[$campoHora] = $hora;
            }
        }

        if (array_key_exists('estado', $body) && $body['estado'] !== null) {
            $estado = trim((string) $body['estado']);
            if (!in_array(strtolower($estado), ['activo', 'inactivo', '1', '0'], true)) {
                return Http::json(['mensaje' => 'El estado debe ser activo o inactivo.'], 400);
            }
            $campos['estado'] = $estado;
        }

        if ($campos === []) {
            return Http::json(['mensaje' => 'No se enviaron campos válidos para actualizar el horario.'], 400);
        }

        $existenteRes = $this->supabase->select(
            'Turnos',
            'id_turno,nombre_turno,hora_inicio,hora_fin,estado',
            ['id_turno' => "eq.{$id}"],
            ['maybeSingle' => true]
        );

        if ($existenteRes['error'] !== null) {
            return $this->logAndRespondError('SuperadminController::actualizarHorario', $existenteRes['error'], 'No se pudo consultar el horario solicitado.', 500);
        }

        $existente = $existenteRes['data'] ?? null;
        if (!is_array($existente)) {
            return Http::json(['mensaje' => 'No se encontró el horario especificado.'], 404);
        }

        $inicioNorm = $this->normalizarHora((string) ($campos['hora_inicio'] ?? $existente['hora_inicio'] ?? ''));
        $finNorm = $this->normalizarHora((string) ($campos['hora_fin'] ?? $existente['hora_fin'] ?? ''));
        if ($inicioNorm !== null && $finNorm !== null && $inicioNorm >= $finNorm) {
            return Http::json(['mensaje' => 'La hora de inicio debe ser anterior a la hora de fin.'], 400);
        }

        $res = $this->supabase->update('Turnos', $campos, ['id_turno' => "eq.{$id}"], true);
        if ($res['error'] !== null) {
            return $this->logAndRespondError('SuperadminController::actualizarHorario', $res['error'], 'No se pudo actualizar el horario.', 400);
        }

        return Http::json(['mensaje' => 'Horario actualizado correctamente.', 'horario' => $res['data']], 200);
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
