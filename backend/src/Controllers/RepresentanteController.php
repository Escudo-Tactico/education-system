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

        $idUsuario = $req['usuario']['id_usuario'] ?? null;
        if (!$idUsuario) {
            return Http::json(['mensaje' => 'Sesión no válida.'], 401);
        }

        $repRes = $this->supabase->select(
            'representantes',
            'id_representante,cedula,nombres,apellidos,telefono,correo',
            ['id_usuario' => "eq.{$idUsuario}"],
            ['maybeSingle' => true]
        );

        if ($repRes['error'] !== null) {
            return $this->logAndRespondError('RepresentanteController::obtenerResumenRepresentante', $repRes['error'], 'No se pudo consultar la información del representante.', 500);
        }

        $representante = $repRes['data'] ?? null;
        if (!is_array($representante)) {
            return Http::json([
                'representante' => null,
                'estudiantes' => [],
                'inscripciones' => [],
                'calificaciones' => [],
                'reportes' => [],
            ], 200);
        }

        $vinculosRes = $this->supabase->select(
            'estudiante_representante',
            'id_representante_estudiante,id_estudiante,parentesco,es_principal,estudiantes(*)',
            ['id_representante' => 'eq.' . $representante['id_representante']]
        );

        if ($vinculosRes['error'] !== null) {
            return $this->logAndRespondError('RepresentanteController::obtenerResumenRepresentante', $vinculosRes['error'], 'No se pudo consultar la información del representante.', 500);
        }

        $vinculos = is_array($vinculosRes['data']) ? $vinculosRes['data'] : [];
        $idsEstudiantes = array_values(array_filter(array_map(fn (array $v) => $v['id_estudiante'] ?? null, $vinculos)));
        $idRepresentante = (int) $representante['id_representante'];
        $filtroReportes = $idsEstudiantes === []
            ? '(id_representante.eq.' . $idRepresentante . ')'
            : '(id_estudiante.in.(' . implode(',', array_map('intval', $idsEstudiantes)) . '),id_representante.eq.' . $idRepresentante . ')';
        $reportes = $this->supabase->select('reportes', '*', ['or' => $filtroReportes], ['order' => 'fecha_creacion.desc']);
        if ($reportes['error'] !== null) {
            return $this->logAndRespondError('RepresentanteController::obtenerResumenRepresentante', $reportes['error'], 'No se pudieron consultar los reportes del representante.', 500);
        }

        if ($idsEstudiantes === []) {
            return Http::json([
                'representante' => $representante,
                'estudiantes' => [],
                'inscripciones' => [],
                'calificaciones' => [],
                'reportes' => $reportes['data'] ?? [],
            ], 200);
        }

        $inscripciones = $this->supabase->select('inscripciones', '*', ['id_estudiante' => ['in' => $idsEstudiantes]]);
        $calificaciones = $this->supabase->select('calificaciones', '*', ['id_estudiante' => ['in' => $idsEstudiantes]]);

        foreach ([$inscripciones, $calificaciones] as $consulta) {
            if ($consulta['error'] !== null) {
                return $this->logAndRespondError('RepresentanteController::obtenerResumenRepresentante', $consulta['error'], 'No se pudo consultar la información académica de tus representados.', 500);
            }
        }

        return Http::json([
            'representante' => $representante,
            'estudiantes' => $vinculos,
            'inscripciones' => $inscripciones['data'] ?? [],
            'calificaciones' => $calificaciones['data'] ?? [],
            'reportes' => $reportes['data'] ?? [],
        ], 200);
    }
}
