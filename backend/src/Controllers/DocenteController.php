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
    private const CALIFICACIONES_LITERALES = ['A', 'B', 'C', 'D', 'E', 'F'];

    private function esDocenteEstandar(array $req): bool
    {
        $rol = AuthMiddleware::normalizarRol((string) ($req['usuario']['Nombre_rol'] ?? $req['usuario']['rol'] ?? ''));
        return in_array($rol, ['docente', 'docentes'], true);
    }

    /**
     * @return array{idDocente?: int|string, idsAsignaciones?: array<int, mixed>, errorResponse?: array}
     */
    private function obtenerContextoDocente(array $req, string $contexto): array
    {
        $docenteRes = $this->supabase->select(
            'docentes',
            'id_docente',
            ['id_usuario' => 'eq.' . ($req['usuario']['id_usuario'] ?? 0)],
            ['maybeSingle' => true]
        );
        if ($docenteRes['error'] !== null) {
            return ['errorResponse' => $this->logAndRespondError($contexto, $docenteRes['error'], 'No se pudo verificar el perfil docente.', 500)];
        }
        if (!is_array($docenteRes['data'])) {
            return ['errorResponse' => Http::json(['mensaje' => 'La cuenta no tiene un perfil docente asociado.'], 403)];
        }

        $asignaciones = $this->supabase->select('asignaciones_docentes', 'id_asignacion,id_seccion', [
            'id_docente' => 'eq.' . $docenteRes['data']['id_docente'],
            'estado' => 'eq.true',
        ]);
        if ($asignaciones['error'] !== null) {
            return ['errorResponse' => $this->logAndRespondError($contexto, $asignaciones['error'], 'No se pudieron consultar las asignaciones docentes.', 500)];
        }

        $rows = is_array($asignaciones['data']) ? $asignaciones['data'] : [];
        return [
            'idDocente' => $docenteRes['data']['id_docente'],
            'idsAsignaciones' => array_values(array_filter(array_map(static fn (array $r) => $r['id_asignacion'] ?? null, $rows))),
            'idsSecciones' => array_values(array_unique(array_filter(array_map(static fn (array $r) => $r['id_seccion'] ?? null, $rows)))),
        ];
    }

    public function listarHorariosDocente(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $ctx = $this->obtenerContextoDocente($req, 'DocenteController::listarHorariosDocente');
        if (isset($ctx['errorResponse'])) {
            return $ctx['errorResponse'];
        }

        $idsAsignaciones = $ctx['idsAsignaciones'] ?? [];
        $horarios = $idsAsignaciones === []
            ? ['data' => [], 'error' => null]
            : $this->supabase->select('horarios', 'id_horario,id_asignacion,id_aula,id_turno,dia_semana,hora_inicio,hora_fin,estado', [
                'id_asignacion' => ['in' => $idsAsignaciones],
                'estado' => 'eq.true',
            ], ['order' => 'dia_semana.asc,hora_inicio.asc']);
        if ($horarios['error'] !== null) {
            return $this->logAndRespondError('DocenteController::listarHorariosDocente', $horarios['error'], 'No se pudieron consultar los horarios asignados.', 500);
        }

        $secciones = $this->supabase->select('secciones', 'id_seccion,id_grado,nombre_seccion,capacidad,id_aula,estado', [], ['order' => 'id_seccion.asc']);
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

    public function listarAlumnosDocente(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $ctx = $this->obtenerContextoDocente($req, 'DocenteController::listarAlumnosDocente');
        if (isset($ctx['errorResponse'])) {
            return $ctx['errorResponse'];
        }

        $idsSecciones = $ctx['idsSecciones'] ?? [];
        if ($idsSecciones === []) {
            return Http::json(['alumnos' => []], 200);
        }

        $inscRes = $this->supabase->select(
            'inscripciones',
            'id_estudiante,id_seccion,estado',
            ['id_seccion' => ['in' => $idsSecciones], 'estado' => 'eq.ACTIVA'],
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

        $idsEstudiantes = array_keys($seccionPorEstudiante);
        if ($idsEstudiantes === []) {
            return Http::json(['alumnos' => []], 200);
        }

        $estRes = $this->supabase->select(
            'estudiantes',
            'id_estudiante,cedula_escolar,nombres,apellidos,estado',
            ['id_estudiante' => ['in' => $idsEstudiantes]],
            ['order' => 'apellidos.asc']
        );
        if ($estRes['error'] !== null) {
            return $this->logAndRespondError('DocenteController::listarAlumnosDocente', $estRes['error'], 'No se pudieron consultar los estudiantes.', 500);
        }

        $alumnos = array_map(static function (array $est) use ($seccionPorEstudiante): array {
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

        $ctx = $this->obtenerContextoDocente($req, 'DocenteController::listarCalificaciones');
        if (isset($ctx['errorResponse'])) {
            return $ctx['errorResponse'];
        }

        $idsAsignaciones = $ctx['idsAsignaciones'] ?? [];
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
        $idEstudiante = $this->enteroPositivo($body['id_estudiante'] ?? null);
        $idAsignatura = $this->enteroPositivo($body['id_asignatura'] ?? null);
        $idAsignacion = $this->enteroPositivo($body['id_asignacion'] ?? null);
        $idLapso = $this->enteroPositivo($body['id_lapso'] ?? null);
        $idPeriodo = $this->enteroPositivo($body['id_periodo'] ?? null);
        $idSeccion = $this->enteroPositivo($body['id_seccion'] ?? null);
        $calificacion = strtoupper(trim((string) ($body['calificacion'] ?? '')));
        $actividad = trim((string) ($body['actividad'] ?? ''));

        if ($idEstudiante === null || $idAsignatura === null || $idAsignacion === null || $idLapso === null || $idPeriodo === null || $idSeccion === null || !in_array($calificacion, self::CALIFICACIONES_LITERALES, true) || $actividad === '') {
            return Http::json(['mensaje' => 'Estudiante, asignatura, actividad, asignación, lapso, período, sección y calificación (A-F) son obligatorios.'], 400);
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
            'solicitudes_modificacion_notas',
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
        $notaNueva = strtoupper(trim((string) ($body['nota_nueva'] ?? '')));
        $motivo = trim((string) ($body['motivo'] ?? ''));

        if ($idCalificacion === null || !in_array($notaNueva, self::CALIFICACIONES_LITERALES, true) || $motivo === '') {
            return Http::json(['mensaje' => 'Calificación, nota nueva (A-F) y motivo son obligatorios.'], 400);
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
            'reportes',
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
        $idEstudiante = null;
        if (isset($body['id_estudiante']) && $body['id_estudiante'] !== '' && $body['id_estudiante'] !== null) {
            $idEstudiante = $this->enteroPositivo($body['id_estudiante']);
            if ($idEstudiante === null) {
                return Http::json(['mensaje' => 'El ID de estudiante debe ser un entero positivo.'], 400);
            }
        }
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

        if (($idEstudiante === null && $idRepresentante === null) || $titulo === '' || $comentario === '') {
            return Http::json(['mensaje' => 'Estudiante o representante, título y comentario son obligatorios.'], 400);
        }

        if (!in_array($tipoReporte, self::TIPOS_REPORTE_VALIDOS, true)) {
            return Http::json(['mensaje' => 'Tipo de reporte inválido.'], 400);
        }

        $res = $this->supabase->insert('reportes', [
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
