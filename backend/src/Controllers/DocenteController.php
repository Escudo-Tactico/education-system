<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Http;

/**
 * Controlador Docente: horarios, calificaciones, solicitudes de cambio de nota y reportes.
 */
final class DocenteController extends BaseController
{
    public function listarHorariosDocente(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $docenteRes = $this->supabase->select('docentes', 'id_docente', ['id_usuario' => 'eq.' . ($req['usuario']['id_usuario'] ?? 0)], ['maybeSingle' => true]);
        if ($docenteRes['error'] !== null) {
            return $this->logAndRespondError('DocenteController::listarHorariosDocente', $docenteRes['error'], 'No se pudo verificar el perfil docente.', 500);
        }
        if (!is_array($docenteRes['data'])) {
            return Http::json(['mensaje' => 'La cuenta no tiene un perfil docente asociado.'], 403);
        }
        $asignaciones = $this->supabase->select('asignaciones_docentes', 'id_asignacion', [
            'id_docente' => 'eq.' . $docenteRes['data']['id_docente'],
            'estado' => 'eq.true',
        ]);
        if ($asignaciones['error'] !== null) {
            return $this->logAndRespondError('DocenteController::listarHorariosDocente', $asignaciones['error'], 'No se pudieron consultar las asignaciones docentes.', 500);
        }
        $idsAsignaciones = array_values(array_filter(array_map(static fn (array $row) => $row['id_asignacion'] ?? null, $asignaciones['data'] ?? [])));
        $horarios = $idsAsignaciones === []
            ? ['data' => [], 'error' => null]
            : $this->supabase->select('horarios', 'id_horario,id_asignacion,id_aula,id_turno,dia_semana,hora_inicio,hora_fin,estado', [
                'id_asignacion' => ['in' => $idsAsignaciones],
                'estado' => 'eq.true',
            ], ['order' => 'dia_semana.asc,hora_inicio.asc']);
        if ($horarios['error'] !== null) {
            return $this->logAndRespondError('DocenteController::listarHorariosDocente', $horarios['error'], 'No se pudieron consultar los horarios asignados.', 500);
        }

        $secciones = $this->supabase->select('secciones', 'id_seccion,id_grado,nombre_seccion,capacidad,estado', [], ['order' => 'id_seccion.asc']);
        $grados = $this->supabase->select('grados', 'id_grado,nombre_grado,estado', [], ['order' => 'id_grado.asc']);
        $aulas = $this->supabase->select('aulas', 'id_aula,nombre_aula,estado', [], ['order' => 'id_aula.asc']);
        $turnos = $this->supabase->select('turnos', 'id_turno,nombre_turno,hora_inicio,hora_fin,estado', [], ['order' => 'id_turno.asc']);

        foreach ([$secciones, $grados, $aulas, $turnos] as $consulta) {
            if ($consulta['error'] !== null) {
                return $this->logAndRespondError('DocenteController::listarHorariosDocente', $consulta['error'], 'No se pudieron consultar las secciones y horarios.', 500);
            }
        }

        return Http::json([
            'secciones' => $secciones['data'] ?? [],
            'grados' => $grados['data'] ?? [],
            'aulas' => $aulas['data'] ?? [],
            'turnos' => $turnos['data'] ?? [],
            'horarios' => $horarios['data'] ?? [],
        ], 200);
    }

    public function listarCalificaciones(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $docenteRes = $this->supabase->select('docentes', 'id_docente', ['id_usuario' => 'eq.' . ($req['usuario']['id_usuario'] ?? 0)], ['maybeSingle' => true]);
        if ($docenteRes['error'] !== null) {
            return $this->logAndRespondError('DocenteController::listarCalificaciones', $docenteRes['error'], 'No se pudo verificar el perfil docente.', 500);
        }
        if (!is_array($docenteRes['data'])) {
            return Http::json(['mensaje' => 'La cuenta no tiene un perfil docente asociado.'], 403);
        }
        $asignaciones = $this->supabase->select('asignaciones_docentes', 'id_asignacion', [
            'id_docente' => 'eq.' . $docenteRes['data']['id_docente'],
            'estado' => 'eq.true',
        ]);
        if ($asignaciones['error'] !== null) {
            return $this->logAndRespondError('DocenteController::listarCalificaciones', $asignaciones['error'], 'No se pudieron consultar las asignaciones docentes.', 500);
        }
        $idsAsignaciones = array_values(array_filter(array_map(static fn (array $row) => $row['id_asignacion'] ?? null, $asignaciones['data'] ?? [])));
        $res = $idsAsignaciones === []
            ? ['data' => [], 'error' => null]
            : $this->supabase->select(
                'calificaciones',
                'id_calificacion,id_estudiante,id_asignatura,calificacion,actividad,observacion,fecha_registro,id_usuario_registro,id_asignacion,id_lapso,id_periodo,id_seccion',
                ['id_asignacion' => ['in' => $idsAsignaciones]],
                ['order' => 'id_calificacion.desc']
            );

        if ($res['error'] !== null) {
            return $this->logAndRespondError('DocenteController::listarCalificaciones', $res['error'], 'No se pudieron consultar las calificaciones.', 500);
        }

        return Http::json(['calificaciones' => $res['data'] ?? []], 200);
    }

    public function registrarCalificacion(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];
        $idEstudiante = $body['id_estudiante'] ?? null;
        $idAsignatura = $body['id_asignatura'] ?? null;
        $calificacion = $body['calificacion'] ?? null;
        $actividad = trim((string) ($body['actividad'] ?? ''));
        $idAsignacion = $body['id_asignacion'] ?? null;
        $idLapso = $body['id_lapso'] ?? null;
        $idPeriodo = $body['id_periodo'] ?? null;
        $idSeccion = $body['id_seccion'] ?? null;
        $calificacion = strtoupper(trim((string) $calificacion));

        if (!$idEstudiante || !$idAsignatura || !$idAsignacion || !$idLapso || !$idPeriodo || !$idSeccion || !in_array($calificacion, ['A', 'B', 'C', 'D', 'E', 'F'], true) || $actividad === '') {
            return Http::json(['mensaje' => 'Estudiante, asignatura, actividad, asignación, lapso, período, sección y calificación son obligatorios.'], 400);
        }

        $docenteRes = $this->supabase->select('docentes', 'id_docente', ['id_usuario' => 'eq.' . ($req['usuario']['id_usuario'] ?? 0)], ['maybeSingle' => true]);
        if ($docenteRes['error'] !== null || !is_array($docenteRes['data'])) {
            return Http::json(['mensaje' => 'No se pudo verificar el perfil docente.'], 403);
        }
        $asignacion = $this->supabase->select('asignaciones_docentes', 'id_asignacion', [
            'id_asignacion' => 'eq.' . $idAsignacion,
            'id_docente' => 'eq.' . $docenteRes['data']['id_docente'],
            'id_asignatura' => 'eq.' . $idAsignatura,
            'id_seccion' => 'eq.' . $idSeccion,
            'id_periodo' => 'eq.' . $idPeriodo,
            'estado' => 'eq.true',
        ], ['maybeSingle' => true]);
        if ($asignacion['error'] !== null || !is_array($asignacion['data'])) {
            return Http::json(['mensaje' => 'La asignación no pertenece a tu perfil docente o no está activa.'], 403);
        }
        $inscripcion = $this->supabase->select('inscripciones', 'id_inscripcion', [
            'id_estudiante' => 'eq.' . $idEstudiante,
            'id_seccion' => 'eq.' . $idSeccion,
            'id_periodo' => 'eq.' . $idPeriodo,
            'estado' => 'eq.ACTIVA',
        ], ['maybeSingle' => true]);
        if ($inscripcion['error'] !== null || !is_array($inscripcion['data'])) {
            return Http::json(['mensaje' => 'El estudiante no tiene una inscripción activa en esa sección y período.'], 400);
        }
        $lapso = $this->supabase->select('lapsos_academicos', 'id_lapso', [
            'id_lapso' => 'eq.' . $idLapso,
            'id_periodo' => 'eq.' . $idPeriodo,
            'estado' => 'eq.true',
        ], ['maybeSingle' => true]);
        if ($lapso['error'] !== null || !is_array($lapso['data'])) {
            return Http::json(['mensaje' => 'El lapso no corresponde al período académico seleccionado o está inactivo.'], 400);
        }

        $res = $this->supabase->insert('calificaciones', [
            'id_estudiante' => $idEstudiante,
            'id_asignatura' => $idAsignatura,
            'calificacion' => $calificacion,
            'actividad' => $actividad,
            'observacion' => (string) ($body['observacion'] ?? ''),
            'fecha_registro' => gmdate('Y-m-d'),
            'id_usuario_registro' => $req['usuario']['id_usuario'] ?? null,
            'id_asignacion' => $idAsignacion,
            'id_lapso' => $idLapso,
            'id_periodo' => $idPeriodo,
            'id_seccion' => $idSeccion,
        ], true);

        if ($res['error'] !== null) {
            return $this->logAndRespondError('DocenteController::registrarCalificacion', $res['error'], 'No se pudo registrar la calificación.', 400);
        }

        return Http::json(['mensaje' => 'Calificación registrada correctamente.', 'calificacion' => $res['data']], 201);
    }

    public function solicitarModificacionNota(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];
        $idCalificacion = $body['id_calificacion'] ?? null;
        $notaNueva = $body['nota_nueva'] ?? null;
        $motivo = trim((string) ($body['motivo'] ?? ''));

        $notaNueva = strtoupper(trim((string) $notaNueva));
        if (!$idCalificacion || !in_array($notaNueva, ['A', 'B', 'C', 'D', 'E', 'F'], true) || $motivo === '') {
            return Http::json(['mensaje' => 'Calificación, nota nueva y motivo son obligatorios.'], 400);
        }

        $docenteRes = $this->supabase->select('docentes', 'id_docente', ['id_usuario' => 'eq.' . ($req['usuario']['id_usuario'] ?? 0)], ['maybeSingle' => true]);
        if ($docenteRes['error'] !== null || !is_array($docenteRes['data'])) {
            return Http::json(['mensaje' => 'No se pudo verificar el perfil docente.'], 403);
        }
        $actual = $this->supabase->select('calificaciones', 'id_calificacion,calificacion,id_asignacion', ['id_calificacion' => 'eq.' . $idCalificacion], ['maybeSingle' => true]);
        if ($actual['error'] !== null || !is_array($actual['data'])) {
            return Http::json(['mensaje' => 'No se encontró la calificación que deseas modificar.'], 404);
        }
        $asignacion = $this->supabase->select('asignaciones_docentes', 'id_asignacion', [
            'id_asignacion' => 'eq.' . $actual['data']['id_asignacion'],
            'id_docente' => 'eq.' . $docenteRes['data']['id_docente'],
            'estado' => 'eq.true',
        ], ['maybeSingle' => true]);
        if ($asignacion['error'] !== null || !is_array($asignacion['data'])) {
            return Http::json(['mensaje' => 'No puedes solicitar cambios sobre una calificación que no pertenece a tus asignaciones.'], 403);
        }

        $res = $this->supabase->insert('solicitudes_modificacion_notas', [
            'id_calificacion' => $idCalificacion,
            'id_usuario_solicitante' => $req['usuario']['id_usuario'] ?? null,
            'id_usuario_autorizador' => null,
            'nota_anterior' => $actual['data']['calificacion'],
            'nota_nueva' => $notaNueva,
            'motivo' => $motivo,
            'estado' => 'PENDIENTE',
        ], true);

        if ($res['error'] !== null) {
            return $this->logAndRespondError('DocenteController::solicitarModificacionNota', $res['error'], 'No se pudo enviar la solicitud de modificación.', 400);
        }

        return Http::json(['mensaje' => 'Solicitud enviada a Dirección para su revisión.', 'solicitud' => $res['data']], 201);
    }

    public function crearReporteDocente(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];
        $idEstudiante = $body['id_estudiante'] ?? null;
        $idRepresentante = $body['id_representante'] ?? null;
        $titulo = trim((string) ($body['titulo'] ?? ''));
        $comentario = trim((string) ($body['comentario'] ?? ''));

        if (!$idEstudiante || $titulo === '' || $comentario === '') {
            return Http::json(['mensaje' => 'Estudiante, título y comentario son obligatorios para un reporte docente.'], 400);
        }

        if ($idRepresentante) {
            if (!$this->supabase->hasAdminKey()) {
                return Http::json(['mensaje' => 'No se puede verificar el vínculo del representante en este momento.'], 503);
            }

            $vinculo = $this->supabase->selectPrivileged(
                'estudiante_representante',
                'id_estudiante_representante',
                [
                    'id_estudiante' => 'eq.' . $idEstudiante,
                    'id_representante' => 'eq.' . $idRepresentante,
                ],
                ['limit' => 1]
            );

            if ($vinculo['error'] !== null || empty($vinculo['data'])) {
                return Http::json(['mensaje' => 'El representante seleccionado no está vinculado con el estudiante indicado.'], 400);
            }
        }

        $res = $this->supabase->insert('reportes', [
            'id_estudiante' => $idEstudiante,
            'id_representante' => $idRepresentante,
            'id_usuario_autor' => $req['usuario']['id_usuario'] ?? null,
            'titulo' => $titulo,
            'tipo_reporte' => $body['tipo_reporte'] ?? 'academico',
            'comentario' => $comentario,
            'fecha_creacion' => gmdate('c'),
        ], true);

        if ($res['error'] !== null) {
            return $this->logAndRespondError('DocenteController::crearReporteDocente', $res['error'], 'No se pudo crear el reporte.', 400);
        }

        return Http::json(['mensaje' => 'Reporte enviado correctamente.', 'reporte' => $res['data']], 201);
    }
}
