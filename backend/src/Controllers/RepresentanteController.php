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

        if ($representante === null || $idsEstudiantes === []) {
            return Http::json([
                'representante' => $representante,
                'estudiantes' => [],
                'inscripciones' => [],
                'calificaciones' => [],
                'reportes' => [],
            ], 200);
        }

        $inscripcionesRes = $this->supabase->select('Inscripciones', '*', ['id_estudiante' => ['in' => $idsEstudiantes]]);
        $calificacionesRes = $this->supabase->select('Calificaciones', '*', ['id_estudiante' => ['in' => $idsEstudiantes]]);
        $reportesRes = $this->supabase->select('Reportes', '*', ['id_estudiante' => ['in' => $idsEstudiantes]], ['order' => 'fecha_creacion.desc']);

        foreach ([$inscripcionesRes, $calificacionesRes, $reportesRes] as $consulta) {
            if ($consulta['error'] !== null) {
                return $this->logAndRespondError('RepresentanteController::obtenerResumenRepresentante', $consulta['error'], 'No se pudo consultar la información académica de tus representados.', 500);
            }
        }

        $inscripciones = is_array($inscripcionesRes['data']) ? $inscripcionesRes['data'] : [];
        $calificaciones = is_array($calificacionesRes['data']) ? $calificacionesRes['data'] : [];

        // Enriquecer con nombres legibles de catálogos sin romper campos originales
        $mapaGrados = $this->indexarCatalogo('Grados', 'id_grado', 'nombre_grado');
        $mapaSecciones = $this->indexarCatalogo('Secciones', 'id_seccion', 'nombre_seccion');
        $mapaPeriodos = $this->indexarCatalogo('Periodo academicos', 'id_periodo', 'nombre_periodo');
        $mapaAsignaturas = $this->indexarCatalogo('Asignaturas', 'id_asignatura', 'nombre_asignatura');

        $inscripciones = array_map(function (array $insc) use ($mapaGrados, $mapaSecciones, $mapaPeriodos): array {
            $insc['nombre_grado'] = $mapaGrados[$insc['id_grado'] ?? ''] ?? null;
            $insc['nombre_seccion'] = $mapaSecciones[$insc['id_seccion'] ?? ''] ?? null;
            $insc['nombre_periodo'] = $mapaPeriodos[$insc['id_periodo'] ?? ''] ?? null;
            return $insc;
        }, $inscripciones);

        $calificaciones = array_map(function (array $cal) use ($mapaAsignaturas): array {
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

        $inscRes = $this->supabase->select('Inscripciones', 'id_seccion,id_grado', ['id_estudiante' => ['in' => $idsEstudiantes]]);
        if ($inscRes['error'] !== null) {
            return $this->logAndRespondError('RepresentanteController::obtenerHorariosRepresentado', $inscRes['error'], 'No se pudieron consultar los horarios de tus representados.', 500);
        }

        $idsSecciones = array_values(array_unique(array_filter(array_map(fn (array $i) => $i['id_seccion'] ?? null, is_array($inscRes['data']) ? $inscRes['data'] : []))));
        if ($idsSecciones === []) {
            return Http::json(['secciones' => [], 'grados' => [], 'aulas' => [], 'turnos' => []], 200);
        }

        $secciones = $this->supabase->select('Secciones', 'id_seccion,id_grado,nombre_seccion,capacidad,id_aula,estado', ['id_seccion' => ['in' => $idsSecciones]]);
        $grados = $this->supabase->select('Grados', 'id_grado,nombre_grado,estado', [], ['order' => 'id_grado.asc']);
        $aulas = $this->supabase->select('Aula', 'id_aula,nombre_aula,estado', [], ['order' => 'id_aula.asc']);
        $turnos = $this->supabase->select('Turnos', 'id_turno,nombre_turno,hora_inicio,hora_fin,estado', [], ['order' => 'id_turno.asc']);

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

        $inscRes = $this->supabase->select('Inscripciones', 'id_inscripcion', ['id_estudiante' => ['in' => $idsEstudiantes]]);
        if ($inscRes['error'] !== null) {
            return $this->logAndRespondError('RepresentanteController::obtenerRecaudosRepresentado', $inscRes['error'], 'No se pudieron consultar las inscripciones.', 500);
        }

        $idsInscripciones = array_values(array_filter(array_map(fn (array $i) => $i['id_inscripcion'] ?? null, is_array($inscRes['data']) ? $inscRes['data'] : [])));
        if ($idsInscripciones === []) {
            return Http::json(['recaudos' => []], 200);
        }

        $recaudosRes = $this->supabase->select('recaudos_inscripcion', '*', ['id_inscripcion' => ['in' => $idsInscripciones]]);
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

        $idsEstudiantes = array_map('strval', $contexto['idsEstudiantes']);
        $repRes = $this->supabase->select(
            'Reportes',
            'id_reporte,id_estudiante,leido',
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

        if (!in_array((string) ($reporte['id_estudiante'] ?? ''), $idsEstudiantes, true)) {
            return Http::json(['mensaje' => 'No tienes permiso para modificar un reporte que no corresponde a tus representados.'], 403);
        }

        $updRes = $this->supabase->update(
            'Reportes',
            ['leido' => true, 'fecha_lectura' => gmdate('c')],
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
            'Representantes',
            'id_representante,cedula,Nombres,Apellidos,telefono,correo',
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
            'Estudiante-representante',
            'id_representante_estudiante,id_estudiante,parentesco,es_principal,Estudiantes(*)',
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
        $idsEstudiantes = array_values(array_filter(array_map(fn (array $v) => $v['id_estudiante'] ?? null, $vinculos)));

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
        foreach ($res['data'] as $fila) {
            if (is_array($fila) && isset($fila[$campoId])) {
                $mapa[$fila[$campoId]] = $fila[$campoNombre] ?? null;
            }
        }
        return $mapa;
    }
}
