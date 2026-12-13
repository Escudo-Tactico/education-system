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

        $secciones = $this->supabase->select('Secciones', 'id_seccion,id_grado,nombre_seccion,capacidad,estado', [], ['order' => 'id_seccion.asc']);
        $grados = $this->supabase->select('Grados', 'id_grado,nombre_grado,estado', [], ['order' => 'id_grado.asc']);
        $aulas = $this->supabase->select('Aula', 'id_aula,nombre_aula,estado', [], ['order' => 'id_aula.asc']);
        $turnos = $this->supabase->select('Turnos', 'id_turno,nombre_turno,hora_inicio,hora_fin,estado', [], ['order' => 'id_turno.asc']);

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
        ], 200);
    }

    public function listarCalificaciones(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'Calificaciones',
            'id_calificacion,id_estudiante,id_asignatura,calificacion,actividad,observacion,fecha_registro,id_usuario_registro',
            [],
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

        $estudianteValidado = $this->validarEnteroPositivo($body['id_estudiante'] ?? null, 'id_estudiante');
        if (!$estudianteValidado['valido']) {
            return Http::json(['mensaje' => $estudianteValidado['mensaje']], 400);
        }

        $asignaturaValidado = $this->validarEnteroPositivo($body['id_asignatura'] ?? null, 'id_asignatura');
        if (!$asignaturaValidado['valido']) {
            return Http::json(['mensaje' => $asignaturaValidado['mensaje']], 400);
        }

        $calificacionRaw = $body['calificacion'] ?? null;
        if ($calificacionRaw === null || $calificacionRaw === '') {
            return Http::json(['mensaje' => 'La calificación es obligatoria.'], 400);
        }

        $calificacionFloat = (float) $calificacionRaw;
        if ($calificacionFloat < 0 || $calificacionFloat > 20) {
            return Http::json(['mensaje' => 'La calificación debe estar entre 0 y 20.'], 400);
        }

        $actividad = trim((string) ($body['actividad'] ?? ''));
        if ($actividad === '') {
            return Http::json(['mensaje' => 'La actividad es obligatoria.'], 400);
        }

        $res = $this->supabase->insert('Calificaciones', [
            'id_estudiante' => $estudianteValidado['valor'],
            'id_asignatura' => $asignaturaValidado['valor'],
            'calificacion' => $calificacionFloat,
            'actividad' => $actividad,
            'observacion' => (string) ($body['observacion'] ?? ''),
            'fecha_registro' => gmdate('c'),
            'id_usuario_registro' => $req['usuario']['id_usuario'] ?? null,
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

        $calificacionValidado = $this->validarEnteroPositivo($body['id_calificacion'] ?? null, 'id_calificacion');
        if (!$calificacionValidado['valido']) {
            return Http::json(['mensaje' => $calificacionValidado['mensaje']], 400);
        }

        $notaNuevaRaw = $body['nota_nueva'] ?? null;
        if ($notaNuevaRaw === null || $notaNuevaRaw === '') {
            return Http::json(['mensaje' => 'La nota nueva es obligatoria.'], 400);
        }

        $notaNuevaFloat = (float) $notaNuevaRaw;
        if ($notaNuevaFloat < 0 || $notaNuevaFloat > 20) {
            return Http::json(['mensaje' => 'La nota nueva debe estar entre 0 y 20.'], 400);
        }

        $motivo = trim((string) ($body['motivo'] ?? ''));
        if ($motivo === '') {
            return Http::json(['mensaje' => 'El motivo es obligatorio.'], 400);
        }

        $res = $this->supabase->insert('Solicitudes_modificacion', [
            'id_calificacion' => $calificacionValidado['valor'],
            'id_usuario_solicitante' => $req['usuario']['id_usuario'] ?? null,
            'id_usuario_autorizador' => null,
            'nota_anterior' => $body['nota_anterior'] ?? null,
            'nota_nueva' => $notaNuevaFloat,
            'motivo' => $motivo,
            'estado' => 'pendiente',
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

        $estudianteValidado = $this->validarEnteroPositivo($body['id_estudiante'] ?? null, 'id_estudiante');
        if (!$estudianteValidado['valido']) {
            return Http::json(['mensaje' => $estudianteValidado['mensaje']], 400);
        }

        $titulo = trim((string) ($body['titulo'] ?? ''));
        $comentario = trim((string) ($body['comentario'] ?? ''));

        if ($titulo === '' || $comentario === '') {
            return Http::json(['mensaje' => 'Título y comentario son obligatorios.'], 400);
        }

        $res = $this->supabase->insert('Reportes', [
            'id_estudiante' => $estudianteValidado['valor'],
            'id_representante' => $body['id_representante'] ?? null,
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
