<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Http;
use App\Middlewares\AuthMiddleware;

/**
 * Controlador Docente: horarios, alumnos, calificaciones, solicitudes de cambio de nota y reportes.
 */
final class DocenteController extends BaseController
{
    private const TIPOS_REPORTE_VALIDOS = ['academico', 'conductual', 'asistencia', 'administrativo', 'general'];

    private function esDocenteEstandar(array $req): bool
    {
        $rol = AuthMiddleware::normalizarRol((string) ($req['usuario']['Nombre_rol'] ?? $req['usuario']['rol'] ?? ''));
        return in_array($rol, ['docente', 'docentes'], true);
    }

    public function listarHorariosDocente(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $secciones = $this->supabase->select('Secciones', 'id_seccion,id_grado,nombre_seccion,capacidad,id_aula,estado', [], ['order' => 'id_seccion.asc']);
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

    public function listarAlumnosDocente(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $estRes = $this->supabase->select(
            'Estudiantes',
            'id_estudiante,cedula_escolar,nombres,apellidos,estado',
            [],
            ['order' => 'apellidos.asc']
        );
        if ($estRes['error'] !== null) {
            return $this->logAndRespondError('DocenteController::listarAlumnosDocente', $estRes['error'], 'No se pudieron consultar los estudiantes.', 500);
        }

        $inscRes = $this->supabase->select(
            'Inscripciones',
            'id_estudiante,id_seccion,estado',
            [],
            ['order' => 'id_inscripcion.desc']
        );
        if ($inscRes['error'] !== null) {
            return $this->logAndRespondError('DocenteController::listarAlumnosDocente', $inscRes['error'], 'No se pudieron consultar las inscripciones.', 500);
        }

        $seccionPorEstudiante = [];
        foreach (is_array($inscRes['data']) ? $inscRes['data'] : [] as $insc) {
            $idEst = $insc['id_estudiante'] ?? null;
            if ($idEst !== null && !isset($seccionPorEstudiante[$idEst])) {
                $seccionPorEstudiante[$idEst] = $insc['id_seccion'] ?? null;
            }
        }

        $alumnos = array_map(function (array $est) use ($seccionPorEstudiante): array {
            $idEst = $est['id_estudiante'] ?? null;
            $est['id_seccion'] = $idEst !== null ? ($seccionPorEstudiante[$idEst] ?? null) : null;
            return $est;
        }, is_array($estRes['data']) ? $estRes['data'] : []);

        return Http::json(['alumnos' => $alumnos], 200);
    }

    public function listarCalificaciones(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $filtros = [];
        if ($this->esDocenteEstandar($req) && !empty($req['usuario']['id_usuario'])) {
            $filtros['id_usuario_registro'] = 'eq.' . $req['usuario']['id_usuario'];
        }

        $res = $this->supabase->select(
            'Calificaciones',
            'id_calificacion,id_estudiante,id_asignatura,calificacion,actividad,observacion,fecha_registro,id_usuario_registro',
            $filtros,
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
        $idEstudiante = $this->enteroPositivo($body['id_estudiante'] ?? null);
        $idAsignatura = $this->enteroPositivo($body['id_asignatura'] ?? null);
        $calificacion = $this->numeroEnRango($body['calificacion'] ?? null, 0, 20);
        $actividad = trim((string) ($body['actividad'] ?? ''));

        if ($idEstudiante === null || $idAsignatura === null || $actividad === '') {
            return Http::json(['mensaje' => 'Estudiante, asignatura, actividad y calificación son obligatorios.'], 400);
        }

        if ($calificacion === null) {
            return Http::json(['mensaje' => 'La calificación debe ser un número entre 0 y 20.'], 400);
        }

        $res = $this->supabase->insert('Calificaciones', [
            'id_estudiante' => $idEstudiante,
            'id_asignatura' => $idAsignatura,
            'calificacion' => $calificacion,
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

    public function listarSolicitudesDocente(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $filtros = [];
        if ($this->esDocenteEstandar($req) && !empty($req['usuario']['id_usuario'])) {
            $filtros['id_usuario_solicitante'] = 'eq.' . $req['usuario']['id_usuario'];
        }

        $res = $this->supabase->select(
            'Solicitudes_modificacion',
            'id_solicitud,id_calificacion,id_usuario_solicitante,id_usuario_autorizador,nota_anterior,nota_nueva,motivo,estado',
            $filtros,
            ['order' => 'id_solicitud.desc']
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError('DocenteController::listarSolicitudesDocente', $res['error'], 'No se pudieron consultar las solicitudes.', 500);
        }

        return Http::json(['solicitudes' => $res['data'] ?? []], 200);
    }

    public function solicitarModificacionNota(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];
        $idCalificacion = $this->enteroPositivo($body['id_calificacion'] ?? null);
        $notaNueva = $this->numeroEnRango($body['nota_nueva'] ?? null, 0, 20);
        $motivo = trim((string) ($body['motivo'] ?? ''));

        if ($idCalificacion === null || $motivo === '') {
            return Http::json(['mensaje' => 'Calificación válida, nota nueva y motivo son obligatorios.'], 400);
        }

        if ($notaNueva === null) {
            return Http::json(['mensaje' => 'La nota nueva debe ser un número entre 0 y 20.'], 400);
        }

        // Obtener la nota_anterior real desde la base de datos en lugar de confiar en el cliente
        $calRes = $this->supabase->select(
            'Calificaciones',
            'id_calificacion,calificacion,id_usuario_registro',
            ['id_calificacion' => "eq.{$idCalificacion}"],
            ['maybeSingle' => true]
        );
        if ($calRes['error'] !== null) {
            return $this->logAndRespondError('DocenteController::solicitarModificacionNota', $calRes['error'], 'No se pudo verificar la calificación.', 500);
        }
        $calActual = $calRes['data'] ?? null;
        if (!is_array($calActual)) {
            return Http::json(['mensaje' => 'La calificación indicada no existe.'], 404);
        }

        $idUsuarioActual = $req['usuario']['id_usuario'] ?? null;
        if ($this->esDocenteEstandar($req) && !empty($calActual['id_usuario_registro']) && (string) $calActual['id_usuario_registro'] !== (string) $idUsuarioActual) {
            return Http::json(['mensaje' => 'No tienes permiso para solicitar cambios sobre una calificación de otro docente.'], 403);
        }

        $res = $this->supabase->insert('Solicitudes_modificacion', [
            'id_calificacion' => $idCalificacion,
            'id_usuario_solicitante' => $idUsuarioActual,
            'id_usuario_autorizador' => null,
            'nota_anterior' => $calActual['calificacion'] ?? null,
            'nota_nueva' => $notaNueva,
            'motivo' => $motivo,
            'estado' => 'pendiente',
        ], true);

        if ($res['error'] !== null) {
            return $this->logAndRespondError('DocenteController::solicitarModificacionNota', $res['error'], 'No se pudo enviar la solicitud de modificación.', 400);
        }

        return Http::json(['mensaje' => 'Solicitud enviada a Dirección para su revisión.', 'solicitud' => $res['data']], 201);
    }

    public function listarReportesDocente(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $filtros = [];
        if ($this->esDocenteEstandar($req) && !empty($req['usuario']['id_usuario'])) {
            $filtros['id_usuario_autor'] = 'eq.' . $req['usuario']['id_usuario'];
        }

        $res = $this->supabase->select(
            'Reportes',
            'id_reporte,id_estudiante,id_representante,id_usuario_autor,titulo,tipo_reporte,comentario,fecha_creacion',
            $filtros,
            ['order' => 'fecha_creacion.desc', 'limit' => 200]
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError('DocenteController::listarReportesDocente', $res['error'], 'No se pudieron consultar los reportes.', 500);
        }

        return Http::json(['reportes' => $res['data'] ?? []], 200);
    }

    public function crearReporteDocente(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];
        $idEstudiante = $this->enteroPositivo($body['id_estudiante'] ?? null);
        $idRepresentante = null;
        if (isset($body['id_representante']) && $body['id_representante'] !== '' && $body['id_representante'] !== null) {
            $idRepresentante = $this->enteroPositivo($body['id_representante']);
            if ($idRepresentante === null) {
                return Http::json(['mensaje' => 'El ID de representante debe ser un entero positivo.'], 400);
            }
        }

        $titulo = trim((string) ($body['titulo'] ?? ''));
        $comentario = trim((string) ($body['comentario'] ?? ''));
        $tipoReporte = strtolower(trim((string) ($body['tipo_reporte'] ?? 'academico')));

        if ($idEstudiante === null || $titulo === '' || $comentario === '') {
            return Http::json(['mensaje' => 'Estudiante válido, título y comentario son obligatorios.'], 400);
        }

        if (!in_array($tipoReporte, self::TIPOS_REPORTE_VALIDOS, true)) {
            return Http::json(['mensaje' => 'Tipo de reporte inválido.'], 400);
        }

        $res = $this->supabase->insert('Reportes', [
            'id_estudiante' => $idEstudiante,
            'id_representante' => $idRepresentante,
            'id_usuario_autor' => $req['usuario']['id_usuario'] ?? null,
            'titulo' => $titulo,
            'tipo_reporte' => $tipoReporte,
            'comentario' => $comentario,
            'fecha_creacion' => gmdate('c'),
        ], true);

        if ($res['error'] !== null) {
            return $this->logAndRespondError('DocenteController::crearReporteDocente', $res['error'], 'No se pudo crear el reporte.', 400);
        }

        return Http::json(['mensaje' => 'Reporte enviado correctamente.', 'reporte' => $res['data']], 201);
    }
}
