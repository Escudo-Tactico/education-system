<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Http;
use App\Middlewares\AuthMiddleware;

/**
 * Controlador de Dirección: docentes, catálogo académico, solicitudes y bitácora.
 */
final class DirectorController extends BaseController
{
    public function listarDocentes(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }
        if ($err = $this->asegurarClaveAdministrativa()) {
            return $err;
        }

        $res = $this->supabase->selectPrivileged(
            'docentes',
            'id_docente,id_usuario,cedula,nombres,apellidos,telefono,correo,direccion,estado',
            [],
            ['order' => 'apellidos.asc']
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError('DirectorController::listarDocentes', $res['error'], 'No se pudo consultar la lista de docentes.', 500);
        }

        return Http::json(['docentes' => $res['data'] ?? []], 200);
    }

    public function crearDocente(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }
        if ($err = $this->asegurarClaveAdministrativa()) {
            return $err;
        }

        $body = $req['body'] ?? [];
        $cedula = trim((string) ($body['cedula'] ?? ''));
        $idUsuario = filter_var($body['id_usuario'] ?? null, FILTER_VALIDATE_INT);
        $nombres = trim((string) ($body['nombres'] ?? ''));
        $apellidos = trim((string) ($body['apellidos'] ?? ''));

        if ($cedula === '' || $nombres === '' || $apellidos === '' || $idUsuario === false || $idUsuario < 1) {
            return Http::json(['mensaje' => 'Cédula, nombres y apellidos son obligatorios.'], 400);
        }

        $usuario = $this->supabase->selectPrivileged(
            'usuarios',
            'id_usuario,id_rol',
            ['id_usuario' => 'eq.' . $idUsuario],
            ['maybeSingle' => true]
        );
        if ($usuario['error'] !== null || !is_array($usuario['data'])) {
            return Http::json(['mensaje' => 'El usuario institucional indicado no existe.'], 400);
        }

        $rolUsuario = $this->supabase->selectPrivileged(
            'roles',
            'nombre_rol',
            ['id_rol' => 'eq.' . $usuario['data']['id_rol']],
            ['maybeSingle' => true]
        );
        if ($rolUsuario['error'] !== null || !is_array($rolUsuario['data']) ||
            AuthMiddleware::normalizarRol((string) $rolUsuario['data']['nombre_rol']) !== 'docente') {
            return Http::json(['mensaje' => 'El usuario seleccionado debe tener asignado el rol DOCENTE.'], 400);
        }

        $existente = $this->supabase->selectPrivileged(
            'docentes',
            'id_docente',
            ['id_usuario' => 'eq.' . $idUsuario],
            ['limit' => 1]
        );
        if ($existente['error'] !== null) {
            return $this->logAndRespondError('DirectorController::crearDocente', $existente['error'], 'No se pudo validar el perfil docente.', 500);
        }
        if (!empty($existente['data'])) {
            return Http::json(['mensaje' => 'Ese usuario ya tiene un perfil docente registrado.'], 409);
        }

        $res = $this->supabase->insertPrivileged('docentes', [
            'id_usuario' => $idUsuario,
            'cedula' => $cedula,
            'nombres' => $nombres,
            'apellidos' => $apellidos,
            'telefono' => $body['telefono'] ?? null,
            'correo' => $body['correo'] ?? null,
            'direccion' => $body['direccion'] ?? null,
            'estado' => filter_var($body['estado'] ?? true, FILTER_VALIDATE_BOOLEAN),
        ], true);

        if ($res['error'] !== null) {
            return $this->logAndRespondError('DirectorController::crearDocente', $res['error'], 'No se pudo registrar al docente.', 400);
        }

        return Http::json(['mensaje' => 'Docente registrado correctamente.', 'docente' => $res['data']], 201);
    }

    public function listarCatalogoAcademico(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $grados = $this->supabase->select('grados', '*', [], ['order' => 'id_grado.asc']);
        $secciones = $this->supabase->select('secciones', '*', [], ['order' => 'id_seccion.asc']);
        $asignaturas = $this->supabase->select('asignaturas', '*', [], ['order' => 'id_asignatura.asc']);
        $aulas = $this->supabase->select('aulas', '*', [], ['order' => 'id_aula.asc']);
        $turnos = $this->supabase->select('turnos', '*', [], ['order' => 'id_turno.asc']);

        foreach ([$grados, $secciones, $asignaturas, $aulas, $turnos] as $consulta) {
            if ($consulta['error'] !== null) {
                return $this->logAndRespondError('DirectorController::listarCatalogoAcademico', $consulta['error'], 'No se pudo cargar la estructura académica.', 500);
            }
        }

        return Http::json([
            'grados' => $grados['data'] ?? [],
            'secciones' => $secciones['data'] ?? [],
            'asignaturas' => $asignaturas['data'] ?? [],
            'aulas' => $aulas['data'] ?? [],
            'turnos' => $turnos['data'] ?? [],
        ], 200);
    }

    public function crearGrado(array $req): array
    {
        return $this->crearItemCatalogo($req, 'grados', ['nombre_grado'], 'Grado creado correctamente.');
    }

    public function crearAsignatura(array $req): array
    {
        return $this->crearItemCatalogo($req, 'asignaturas', ['nombre_asignatura'], 'Asignatura creada correctamente.');
    }

    public function crearAula(array $req): array
    {
        return $this->crearItemCatalogo($req, 'aulas', ['nombre_aula'], 'Aula registrada correctamente.');
    }

    public function crearTurno(array $req): array
    {
        return $this->crearItemCatalogo($req, 'turnos', ['nombre_turno', 'hora_inicio', 'hora_fin'], 'Turno registrado correctamente.');
    }

    public function listarSolicitudesModificacion(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'solicitudes_modificacion_notas',
            'id_solicitud,id_calificacion,id_usuario_solicitante,id_usuario_autorizador,nota_anterior,nota_nueva,motivo,estado',
            [],
            ['order' => 'id_solicitud.desc']
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError('DirectorController::listarSolicitudesModificacion', $res['error'], 'No se pudieron consultar las solicitudes de modificación.', 500);
        }

        return Http::json(['solicitudes' => $res['data'] ?? []], 200);
    }

    public function resolverSolicitudModificacion(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $id = $req['params']['id'] ?? '';
        $estado = strtoupper(trim((string) ($req['body']['estado'] ?? '')));

        if (!in_array($estado, ['APROBADA', 'RECHAZADA'], true)) {
            return Http::json(['mensaje' => 'El estado debe ser aprobada o rechazada.'], 400);
        }

        $solicitudActual = $this->supabase->select('solicitudes_modificacion_notas', 'id_solicitud,id_calificacion,nota_nueva,estado', ['id_solicitud' => 'eq.' . $id, 'estado' => 'eq.PENDIENTE'], ['maybeSingle' => true]);
        if ($solicitudActual['error'] !== null || !is_array($solicitudActual['data'])) {
            return Http::json(['mensaje' => 'La solicitud no existe o ya fue procesada.'], 404);
        }

        $res = $this->supabase->update(
            'solicitudes_modificacion_notas',
            [
                'estado' => $estado,
                'id_usuario_autorizador' => $req['usuario']['id_usuario'] ?? null,
                'fecha_respuesta' => gmdate('c'),
            ],
            ['id_solicitud' => "eq.{$id}", 'estado' => 'eq.PENDIENTE'],
            true
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError('DirectorController::resolverSolicitudModificacion', $res['error'], 'No se pudo procesar la solicitud de modificación.', 400);
        }

        $solicitud = $res['data'];
        if ($estado === 'APROBADA' && is_array($solicitud) && !empty($solicitud['id_calificacion'])) {
            $updNota = $this->supabase->update(
                'calificaciones',
                ['calificacion' => $solicitud['nota_nueva']],
                ['id_calificacion' => 'eq.' . $solicitud['id_calificacion']]
            );
            if ($updNota['error'] !== null) {
                return $this->logAndRespondError('DirectorController::resolverSolicitudModificacion', $updNota['error'], 'Solicitud aprobada, pero no se pudo actualizar la calificación.', 500);
            }
        }

        return Http::json(['mensaje' => "Solicitud {$estado} correctamente.", 'solicitud' => $solicitud], 200);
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
            return $this->logAndRespondError('DirectorController::consultarBitacora', $res['error'], 'No se pudo consultar la bitácora.', 500);
        }

        return Http::json(['bitacora' => $res['data'] ?? []], 200);
    }

    private function crearItemCatalogo(array $req, string $tabla, array $camposRequeridos, string $mensajeExito): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];
        foreach ($camposRequeridos as $campo) {
            if (empty($body[$campo])) {
                return Http::json(['mensaje' => "El campo {$campo} es obligatorio."], 400);
            }
        }

        $payload = $body;
        if (array_key_exists('estado', $payload)) {
            $payload['estado'] = in_array(strtolower((string) $payload['estado']), ['1', 'true', 'activo', 'si', 'yes'], true);
        }

        $res = $this->supabase->insert($tabla, $payload, true);
        if ($res['error'] !== null) {
            return $this->logAndRespondError("DirectorController::{$tabla}", $res['error'], "No se pudo guardar el registro en {$tabla}.", 400);
        }

        return Http::json(['mensaje' => $mensajeExito, 'registro' => $res['data']], 201);
    }
}
