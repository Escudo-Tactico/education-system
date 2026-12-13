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
            'Representantes',
            'id_representante,cedula,Nombres,Apellidos,telefono,correo',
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
            'Estudiante-representante',
            'id_representante_estudiante,id_estudiante,parentesco,es_principal,Estudiantes(*)',
            ['id_representante' => 'eq.' . $representante['id_representante']]
        );

        if ($vinculosRes['error'] !== null) {
            return $this->logAndRespondError('RepresentanteController::obtenerResumenRepresentante', $vinculosRes['error'], 'No se pudo consultar la información del representante.', 500);
        }

        $vinculos = is_array($vinculosRes['data']) ? $vinculosRes['data'] : [];
        $idsEstudiantes = array_values(array_filter(array_map(fn (array $v) => $v['id_estudiante'] ?? null, $vinculos)));

        if ($idsEstudiantes === []) {
            return Http::json([
                'representante' => $representante,
                'estudiantes' => [],
                'inscripciones' => [],
                'calificaciones' => [],
                'reportes' => [],
            ], 200);
        }

        $inscripciones = $this->supabase->select('Inscripciones', '*', ['id_estudiante' => ['in' => $idsEstudiantes]]);
        $calificaciones = $this->supabase->select('Calificaciones', '*', ['id_estudiante' => ['in' => $idsEstudiantes]]);
        $reportes = $this->supabase->select('Reportes', '*', ['id_estudiante' => ['in' => $idsEstudiantes]], ['order' => 'fecha_creacion.desc']);

        foreach ([$inscripciones, $calificaciones, $reportes] as $consulta) {
            if ($consulta['error'] !== null) {
                return $this->logAndRespondError('RepresentanteController::obtenerResumenRepresentante', $consulta['error'], 'No se pudo consultar la información académica de tus representados.', 500);
            }
        }

        // Obtener grados y secciones para mostrar nombres amigables
        $gradosRes = $this->supabase->select('Grados', 'id_grado,nombre_grado', [], ['order' => 'id_grado.asc']);
        $seccionesRes = $this->supabase->select('Secciones', 'id_seccion,nombre_seccion,id_grado', [], ['order' => 'id_seccion.asc']);

        $grados = [];
        if ($gradosRes['error'] === null && is_array($gradosRes['data'])) {
            foreach ($gradosRes['data'] as $g) {
                $grados[$g['id_grado']] = $g['nombre_grado'];
            }
        }

        $secciones = [];
        if ($seccionesRes['error'] === null && is_array($seccionesRes['data'])) {
            foreach ($seccionesRes['data'] as $s) {
                $secciones[$s['id_seccion']] = $s['nombre_seccion'];
            }
        }

        return Http::json([
            'representante' => $representante,
            'estudiantes' => $vinculos,
            'inscripciones' => $inscripciones['data'] ?? [],
            'calificaciones' => $calificaciones['data'] ?? [],
            'reportes' => $reportes['data'] ?? [],
            'grados' => $grados,
            'secciones' => $secciones,
        ], 200);
    }
}
