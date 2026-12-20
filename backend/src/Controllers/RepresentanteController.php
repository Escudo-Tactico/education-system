<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Http;

/**
 * Controlador de Representante: consulta exclusiva de sus estudiantes vinculados.
 */
final class RepresentanteController extends BaseController
{
    public function obtenerResumenRepresentante(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $contexto = $this->cargarContextoRepresentante($req);
        if (isset($contexto['errorResponse'])) {
            return $contexto['errorResponse'];
        }

        $representante = $contexto['representante'];
        $vinculos = $contexto['vinculos'];
        $idsEstudiantes = $contexto['idsEstudiantes'];

        if ($representante === null) {
            return Http::json([
                'representante' => null,
                'estudiantes' => [],
                'inscripciones' => [],
                'calificaciones' => [],
                'reportes' => [],
            ], 200);
        }

        $idRepresentante = (int) $representante['id_representante'];
        $filtroReportes = $idsEstudiantes === []
            ? '(id_representante.eq.' . $idRepresentante . ')'
            : '(id_estudiante.in.(' . implode(',', array_map('intval', $idsEstudiantes)) . '),id_representante.eq.' . $idRepresentante . ')';
        $reportesRes = $this->supabase->select('reportes', '*', ['or' => $filtroReportes], ['order' => 'fecha_creacion.desc']);
        if ($reportesRes['error'] !== null) {
            return $this->logAndRespondError('RepresentanteController::obtenerResumenRepresentante', $reportesRes['error'], 'No se pudieron consultar los reportes del representante.', 500);
        }

        if ($idsEstudiantes === []) {
            return Http::json([
                'representante' => $representante,
                'estudiantes' => [],
                'inscripciones' => [],
                'calificaciones' => [],
                'reportes' => $reportesRes['data'] ?? [],
            ], 200);
        }

        $inscripcionesRes = $this->supabase->select('inscripciones', '*', ['id_estudiante' => ['in' => $idsEstudiantes]]);
        $calificacionesRes = $this->supabase->select('calificaciones', '*', ['id_estudiante' => ['in' => $idsEstudiantes]]);

        foreach ([$inscripcionesRes, $calificacionesRes] as $consulta) {
            if ($consulta['error'] !== null) {
                return $this->logAndRespondError('RepresentanteController::obtenerResumenRepresentante', $consulta['error'], 'No se pudo consultar la información académica de tus representados.', 500);
            }
        }

        $inscripciones = is_array($inscripcionesRes['data']) ? $inscripcionesRes['data'] : [];
        $calificaciones = is_array($calificacionesRes['data']) ? $calificacionesRes['data'] : [];

        $mapaGrados = $this->indexarCatalogo('grados', 'id_grado', 'nombre_grado');
        $mapaSecciones = $this->indexarCatalogo('secciones', 'id_seccion', 'nombre_seccion');
        $mapaPeriodos = $this->indexarCatalogo('periodos_academicos', 'id_periodo', 'nombre_periodo');
        $mapaAsignaturas = $this->indexarCatalogo('asignaturas', 'id_asignatura', 'nombre_asignatura');

        $inscripciones = array_map(static function (array $insc) use ($mapaGrados, $mapaSecciones, $mapaPeriodos): array {
            $insc['nombre_grado'] = $mapaGrados[$insc['id_grado'] ?? ''] ?? null;
            $insc['nombre_seccion'] = $mapaSecciones[$insc['id_seccion'] ?? ''] ?? null;
            $insc['nombre_periodo'] = $mapaPeriodos[$insc['id_periodo'] ?? ''] ?? null;
            return $insc;
        }, $inscripciones);

        $calificaciones = array_map(static function (array $cal) use ($mapaAsignaturas): array {
            $cal['nombre_asignatura'] = $mapaAsignaturas[$cal['id_asignatura'] ?? ''] ?? null;
            return $cal;
        }, $calificaciones);

        return Http::json([
            'representante' => $representante,
            'estudiantes' => $vinculos,
            'inscripciones' => $inscripciones,
            'calificaciones' => $calificaciones,
            'reportes' => $reportesRes['data'] ?? [],
        ], 200);
    }

    public function obtenerHorariosRepresentado(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $contexto = $this->cargarContextoRepresentante($req);
        if (isset($contexto['errorResponse'])) {
            return $contexto['errorResponse'];
        }

        $idsEstudiantes = $contexto['idsEstudiantes'];
        if ($idsEstudiantes === []) {
            return Http::json(['secciones' => [], 'grados' => [], 'aulas' => [], 'turnos' => []], 200);
        }

        $inscRes = $this->supabase->select('inscripciones', 'id_seccion,id_grado', ['id_estudiante' => ['in' => $idsEstudiantes]]);
        if ($inscRes['error'] !== null) {
            return $this->logAndRespondError('RepresentanteController::obtenerHorariosRepresentado', $inscRes['error'], 'No se pudieron consultar los horarios de tus representados.', 500);
        }

        $idsSecciones = array_values(array_unique(array_filter(array_map(static fn (array $i) => $i['id_seccion'] ?? null, is_array($inscRes['data']) ? $inscRes['data'] : []))));
        if ($idsSecciones === []) {
            return Http::json(['secciones' => [], 'grados' => [], 'aulas' => [], 'turnos' => []], 200);
        }

        $secciones = $this->supabase->select('secciones', 'id_seccion,id_grado,nombre_seccion,capacidad,id_aula,estado', ['id_seccion' => ['in' => $idsSecciones]]);
        $grados = $this->supabase->select('grados', 'id_grado,nombre_grado,estado', [], ['order' => 'id_grado.asc']);
        $aulas = $this->supabase->select('aulas', 'id_aula,nombre_aula,estado', [], ['order' => 'id_aula.asc']);
        $turnos = $this->supabase->select('turnos', 'id_turno,nombre_turno,hora_inicio,hora_fin,estado', [], ['order' => 'id_turno.asc']);

        foreach ([$secciones, $grados, $aulas, $turnos] as $consulta) {
            if ($consulta['error'] !== null) {
                return $this->logAndRespondError('RepresentanteController::obtenerHorariosRepresentado', $consulta['error'], 'No se pudieron consultar los horarios.', 500);
            }
        }

        return Http::json([
            'secciones' => $secciones['data'] ?? [],
            'grados' => $grados['data'] ?? [],
            'aulas' => $aulas['data'] ?? [],
            'turnos' => $turnos['data'] ?? [],
        ], 200);
    }

    public function obtenerRecaudosRepresentado(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $contexto = $this->cargarContextoRepresentante($req);
        if (isset($contexto['errorResponse'])) {
            return $contexto['errorResponse'];
        }

        $idsEstudiantes = $contexto['idsEstudiantes'];
        if ($idsEstudiantes === []) {
            return Http::json(['recaudos' => []], 200);
        }

        $inscRes = $this->supabase->select('inscripciones', 'id_inscripcion', ['id_estudiante' => ['in' => $idsEstudiantes]]);
        if ($inscRes['error'] !== null) {
            return $this->logAndRespondError('RepresentanteController::obtenerRecaudosRepresentado', $inscRes['error'], 'No se pudieron consultar las inscripciones.', 500);
        }

        $idsInscripciones = array_values(array_filter(array_map(static fn (array $i) => $i['id_inscripcion'] ?? null, is_array($inscRes['data']) ? $inscRes['data'] : [])));
        if ($idsInscripciones === []) {
            return Http::json(['recaudos' => []], 200);
        }

        $recaudosRes = $this->supabase->select('inscripcion_documentos', '*', ['id_inscripcion' => ['in' => $idsInscripciones]]);
        if ($recaudosRes['error'] !== null) {
            return $this->logAndRespondError('RepresentanteController::obtenerRecaudosRepresentado', $recaudosRes['error'], 'No se pudieron consultar los recaudos.', 500);
        }

        return Http::json(['recaudos' => $recaudosRes['data'] ?? []], 200);
    }

    public function marcarReporteLeido(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $idReporte = $this->enteroPositivo($req['params']['id'] ?? null);
        if ($idReporte === null) {
            return Http::json(['mensaje' => 'ID de reporte inválido.'], 400);
        }

        $contexto = $this->cargarContextoRepresentante($req);
        if (isset($contexto['errorResponse'])) {
            return $contexto['errorResponse'];
        }

        $representante = $contexto['representante'];
        if ($representante === null) {
            return Http::json(['mensaje' => 'No se encontró un perfil de representante asociado a tu cuenta.'], 403);
        }

        $idsEstudiantes = array_map('strval', $contexto['idsEstudiantes']);
        $idRepresentante = (string) ($representante['id_representante'] ?? '');

        $repRes = $this->supabase->select(
            'reportes',
            'id_reporte,id_estudiante,id_representante,estado_lectura',
            ['id_reporte' => "eq.{$idReporte}"],
            ['maybeSingle' => true]
        );
        if ($repRes['error'] !== null) {
            return $this->logAndRespondError('RepresentanteController::marcarReporteLeido', $repRes['error'], 'No se pudo verificar el reporte.', 500);
        }

        $reporte = $repRes['data'] ?? null;
        if (!is_array($reporte)) {
            return Http::json(['mensaje' => 'El reporte indicado no existe.'], 404);
        }

        $esDeSuEstudiante = isset($reporte['id_estudiante']) && in_array((string) $reporte['id_estudiante'], $idsEstudiantes, true);
        $esDirecto = isset($reporte['id_representante']) && (string) $reporte['id_representante'] === $idRepresentante;
        if (!$esDeSuEstudiante && !$esDirecto) {
            return Http::json(['mensaje' => 'No tienes permiso para modificar un reporte que no corresponde a tus representados.'], 403);
        }

        $updRes = $this->supabase->update(
            'reportes',
            ['estado_lectura' => 'LEIDO', 'fecha_lectura' => gmdate('c')],
            ['id_reporte' => "eq.{$idReporte}"],
            true
        );
        if ($updRes['error'] !== null) {
            return $this->logAndRespondError('RepresentanteController::marcarReporteLeido', $updRes['error'], 'No se pudo marcar el reporte como leído.', 400);
        }

        return Http::json(['mensaje' => 'Reporte marcado como leído.', 'reporte' => $updRes['data']], 200);
    }

    /**
     * @return array{representante: ?array, vinculos: array<int, array>, idsEstudiantes: array<int, mixed>, errorResponse?: array}
     */
    private function cargarContextoRepresentante(array $req): array
    {
        $idUsuario = $req['usuario']['id_usuario'] ?? null;
        if (!$idUsuario) {
            return ['representante' => null, 'vinculos' => [], 'idsEstudiantes' => [], 'errorResponse' => Http::json(['mensaje' => 'Sesión no válida.'], 401)];
        }

        $repRes = $this->supabase->select(
            'representantes',
            'id_representante,cedula,nombres,apellidos,telefono,correo',
            ['id_usuario' => "eq.{$idUsuario}"],
            ['maybeSingle' => true]
        );
        if ($repRes['error'] !== null) {
            return [
                'representante' => null,
                'vinculos' => [],
                'idsEstudiantes' => [],
                'errorResponse' => $this->logAndRespondError('RepresentanteController::cargarContextoRepresentante', $repRes['error'], 'No se pudo consultar la información del representante.', 500),
            ];
        }

        $representante = $repRes['data'] ?? null;
        if (!is_array($representante)) {
            return ['representante' => null, 'vinculos' => [], 'idsEstudiantes' => []];
        }

        $vinculosRes = $this->supabase->select(
            'estudiante_representante',
            'id_estudiante_representante,id_estudiante,parentesco,es_principal,estudiantes(*)',
            ['id_representante' => 'eq.' . $representante['id_representante']]
        );
        if ($vinculosRes['error'] !== null) {
            return [
                'representante' => $representante,
                'vinculos' => [],
                'idsEstudiantes' => [],
                'errorResponse' => $this->logAndRespondError('RepresentanteController::cargarContextoRepresentante', $vinculosRes['error'], 'No se pudo consultar la información del representante.', 500),
            ];
        }

        $vinculos = is_array($vinculosRes['data']) ? $vinculosRes['data'] : [];
        $idsEstudiantes = array_values(array_filter(array_map(static fn (array $v) => $v['id_estudiante'] ?? null, $vinculos)));

        return [
            'representante' => $representante,
            'vinculos' => $vinculos,
            'idsEstudiantes' => $idsEstudiantes,
        ];
    }

    /**
     * @return array<int|string, mixed>
     */
    private function indexarCatalogo(string $tabla, string $campoId, string $campoNombre): array
    {
        $res = $this->supabase->select($tabla, "{$campoId},{$campoNombre}");
        if ($res['error'] !== null || !is_array($res['data'])) {
            return [];
        }
        $mapa = [];
        foreach ($res['data'] as $row) {
            if (isset($row[$campoId])) {
                $mapa[$row[$campoId]] = $row[$campoNombre] ?? null;
            }
        }
        return $mapa;
    }
}
