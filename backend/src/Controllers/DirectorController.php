<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Http;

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

        $res = $this->supabase->select(
            'Docentes',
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

        $body = $req['body'] ?? [];
        $cedula = trim((string) ($body['cedula'] ?? ''));
        $nombres = trim((string) ($body['nombres'] ?? ''));
        $apellidos = trim((string) ($body['apellidos'] ?? ''));

        if ($cedula === '' || $nombres === '' || $apellidos === '') {
            return Http::json(['mensaje' => 'Cédula, nombres y apellidos son obligatorios.'], 400);
        }

        $res = $this->supabase->insert('Docentes', [
            'id_usuario' => $body['id_usuario'] ?? null,
            'cedula' => $cedula,
            'nombres' => $nombres,
            'apellidos' => $apellidos,
            'telefono' => $body['telefono'] ?? null,
            'correo' => $body['correo'] ?? null,
            'direccion' => $body['direccion'] ?? null,
            'estado' => $body['estado'] ?? 'activo',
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

        $grados = $this->supabase->select('Grados', '*', [], ['order' => 'id_grado.asc']);
        $secciones = $this->supabase->select('Secciones', '*', [], ['order' => 'id_seccion.asc']);
        $asignaturas = $this->supabase->select('Asignaturas', '*', [], ['order' => 'id_asignatura.asc']);
        $aulas = $this->supabase->select('Aula', '*', [], ['order' => 'id_aula.asc']);
        $turnos = $this->supabase->select('Turnos', '*', [], ['order' => 'id_turno.asc']);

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
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];

        $nombreGrado = trim((string) ($body['nombre_grado'] ?? ''));
        if ($nombreGrado === '') {
            return Http::json(['mensaje' => 'El nombre del grado es obligatorio.'], 400);
        }

        $numeroGradoRaw = $body['numero_grado'] ?? null;
        if ($numeroGradoRaw === null || $numeroGradoRaw === '') {
            return Http::json(['mensaje' => 'El número de grado es obligatorio.'], 400);
        }

        $numeroValidado = $this->validarRangoEntero($numeroGradoRaw, 'numero_grado', 1, 6);
        if (!$numeroValidado['valido']) {
            return Http::json(['mensaje' => $numeroValidado['mensaje']], 400);
        }

        // Solo se insertan los campos que existen en la tabla Grados
        $insertBody = [
            'nombre_grado' => $nombreGrado,
            'descripcion' => $body['descripcion'] ?? null,
            'estado' => $body['estado'] ?? 'activo',
        ];

        $res = $this->supabase->insert('Grados', $insertBody, true);
        if ($res['error'] !== null) {
            return $this->logAndRespondError('DirectorController::Grados', $res['error'], 'No se pudo guardar el grado.', 400);
        }

        return Http::json(['mensaje' => 'Grado creado correctamente.', 'registro' => $res['data']], 201);
    }

    public function crearAsignatura(array $req): array
    {
        return $this->crearItemCatalogo($req, 'Asignaturas', ['nombre_asignatura'], 'Asignatura creada correctamente.');
    }

    public function crearAula(array $req): array
    {
        return $this->crearItemCatalogo($req, 'Aula', ['nombre_aula'], 'Aula registrada correctamente.');
    }

    public function crearTurno(array $req): array
    {
        return $this->crearItemCatalogo($req, 'Turnos', ['nombre_turno', 'hora_inicio', 'hora_fin'], 'Turno registrado correctamente.');
    }

    public function listarSolicitudesModificacion(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'Solicitudes_modificacion',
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
        $estado = strtolower(trim((string) ($req['body']['estado'] ?? '')));

        if (!in_array($estado, ['aprobada', 'rechazada'], true)) {
            return Http::json(['mensaje' => 'El estado debe ser aprobada o rechazada.'], 400);
        }

        $res = $this->supabase->update(
            'Solicitudes_modificacion',
            [
                'estado' => $estado,
                'id_usuario_autorizador' => $req['usuario']['id_usuario'] ?? null,
            ],
            ['id_solicitud' => "eq.{$id}"],
            true
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError('DirectorController::resolverSolicitudModificacion', $res['error'], 'No se pudo procesar la solicitud de modificación.', 400);
        }

        $solicitud = $res['data'];
        if ($estado === 'aprobada' && is_array($solicitud) && !empty($solicitud['id_calificacion'])) {
            $updNota = $this->supabase->update(
                'Calificaciones',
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

        $res = $this->supabase->select(
            'Bitacora',
            'id_bitacora,in_usuario,accion_grado,descripcion,motivo,fecha_hora',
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

        $res = $this->supabase->insert($tabla, $body, true);
        if ($res['error'] !== null) {
            return $this->logAndRespondError("DirectorController::{$tabla}", $res['error'], "No se pudo guardar el registro en {$tabla}.", 400);
        }

        return Http::json(['mensaje' => $mensajeExito, 'registro' => $res['data']], 201);
    }
}
