<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Http;
use App\Middlewares\AuthMiddleware;

/**
 * Controlador del módulo Docente.
 *
 * Responsabilidades:
 * - Consultar el perfil del docente autenticado.
 * - Consultar sus asignaciones académicas.
 * - Consultar horarios y estudiantes.
 * - Consultar y registrar calificaciones.
 * - Solicitar modificaciones de calificaciones.
 * - Consultar y emitir reportes.
 *
 * La identidad del docente siempre se obtiene desde el usuario
 * autenticado. No se confía en identificadores enviados por el cliente
 * para determinar los permisos.
 */
final class DocenteController extends BaseController
{
    private const CALIFICACIONES_VALIDAS = [
        'A', 'B', 'C', 'D', 'E', 'F',
    ];

    private const TIPOS_REPORTE_VALIDOS = [
        'academico',
        'conductual',
        'asistencia',
        'administrativo',
        'general',
    ];

    /*
    |--------------------------------------------------------------------------
    | IDENTIDAD Y CONTEXTO DOCENTE
    |--------------------------------------------------------------------------
    */

    private function esDocente(array $req): bool
    {
        $rol = AuthMiddleware::normalizarRol(
            (string) (
                $req['usuario']['Nombre_rol']
                ?? $req['usuario']['rol']
                ?? ''
            )
        );

        return in_array($rol, ['docente', 'docentes'], true);
    }

    /**
     * Obtiene el ID institucional del usuario autenticado.
     */
    private function obtenerIdUsuario(array $req): ?int
    {
        return $this->enteroPositivo(
            $req['usuario']['id_usuario'] ?? null
        );
    }

    /**
     * Busca el perfil docente asociado al usuario autenticado.
     *
     * @return array{docente?: array, errorResponse?: array}
     */
    private function obtenerPerfilInterno(
        array $req,
        string $contexto
    ): array {
        if (!$this->esDocente($req)) {
            return [
                'errorResponse' => Http::json([
                    'mensaje' => 'No tienes permisos para acceder al módulo docente.',
                ], 403),
            ];
        }

        $idUsuario = $this->obtenerIdUsuario($req);

        if ($idUsuario === null) {
            return [
                'errorResponse' => Http::json([
                    'mensaje' => 'No se pudo identificar al usuario autenticado.',
                ], 401),
            ];
        }

        $res = $this->supabase->select(
            'docentes',
            'id_docente,id_usuario,cedula,nombres,apellidos,telefono,correo,direccion,estado',
            [
                'id_usuario' => 'eq.' . $idUsuario,
            ],
            [
                'maybeSingle' => true,
            ]
        );

        if ($res['error'] !== null) {
            return [
                'errorResponse' => $this->logAndRespondError(
                    $contexto,
                    $res['error'],
                    'No se pudo consultar el perfil docente.',
                    500
                ),
            ];
        }

        if (!is_array($res['data'])) {
            return [
                'errorResponse' => Http::json([
                    'mensaje' => 'La cuenta autenticada no tiene un perfil docente asociado.',
                ], 403),
            ];
        }

        if (($res['data']['estado'] ?? false) !== true) {
            return [
                'errorResponse' => Http::json([
                    'mensaje' => 'El perfil docente se encuentra inactivo.',
                ], 403),
            ];
        }

        return [
            'docente' => $res['data'],
        ];
    }

    /**
     * Obtiene el perfil y las asignaciones activas del docente.
     *
     * @return array
     */
    private function obtenerContextoDocente(
        array $req,
        string $contexto
    ): array {
        $perfil = $this->obtenerPerfilInterno($req, $contexto);

        if (isset($perfil['errorResponse'])) {
            return $perfil;
        }

        $docente = $perfil['docente'];

        $res = $this->supabase->select(
            'asignaciones_docentes',
            'id_asignacion,id_docente,id_asignatura,id_seccion,id_periodo,es_docente_guia,estado',
            [
                'id_docente' => 'eq.' . $docente['id_docente'],
                'estado' => 'eq.true',
            ],
            [
                'order' => 'id_periodo.desc,id_seccion.asc',
            ]
        );

        if ($res['error'] !== null) {
            return [
                'errorResponse' => $this->logAndRespondError(
                    $contexto,
                    $res['error'],
                    'No se pudieron consultar las asignaciones docentes.',
                    500
                ),
            ];
        }

        $asignaciones = is_array($res['data'])
            ? $res['data']
            : [];

        $idsAsignaciones = [];
        $idsSecciones = [];
        $idsPeriodos = [];
        $idsAsignaturas = [];

        foreach ($asignaciones as $asignacion) {
            if (!is_array($asignacion)) {
                continue;
            }

            if (!empty($asignacion['id_asignacion'])) {
                $idsAsignaciones[] = $asignacion['id_asignacion'];
            }

            if (!empty($asignacion['id_seccion'])) {
                $idsSecciones[] = $asignacion['id_seccion'];
            }

            if (!empty($asignacion['id_periodo'])) {
                $idsPeriodos[] = $asignacion['id_periodo'];
            }

            if (!empty($asignacion['id_asignatura'])) {
                $idsAsignaturas[] = $asignacion['id_asignatura'];
            }
        }

        return [
            'docente' => $docente,
            'asignaciones' => $asignaciones,
            'idsAsignaciones' => array_values(array_unique($idsAsignaciones)),
            'idsSecciones' => array_values(array_unique($idsSecciones)),
            'idsPeriodos' => array_values(array_unique($idsPeriodos)),
            'idsAsignaturas' => array_values(array_unique($idsAsignaturas)),
        ];
    }

    /**
     * Consulta un catálogo y devuelve un índice por identificador.
     */
    private function consultarIndice(
        string $tabla,
        string $columnas,
        string $campoId,
        array $ids,
        string $contexto
    ): array {
        if ($ids === []) {
            return [
                'data' => [],
                'error' => null,
            ];
        }

        $res = $this->supabase->select(
            $tabla,
            $columnas,
            [
                $campoId => [
                    'in' => $ids,
                ],
            ]
        );

        if ($res['error'] !== null) {
            return $res;
        }

        $indice = [];

        foreach (
            is_array($res['data']) ? $res['data'] : []
            as $fila
        ) {
            if (isset($fila[$campoId])) {
                $indice[(string) $fila[$campoId]] = $fila;
            }
        }

        return [
            'data' => $indice,
            'error' => null,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | PERFIL DOCENTE
    |--------------------------------------------------------------------------
    */

    public function listarPerfilDocente(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $perfil = $this->obtenerPerfilInterno(
            $req,
            'DocenteController::listarPerfilDocente'
        );

        if (isset($perfil['errorResponse'])) {
            return $perfil['errorResponse'];
        }

        return Http::json([
            'docente' => $perfil['docente'],
        ], 200);
    }

    /*
    |--------------------------------------------------------------------------
    | ASIGNACIONES DOCENTES
    |--------------------------------------------------------------------------
    */

    public function listarAsignacionesDocente(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $ctx = $this->obtenerContextoDocente(
            $req,
            'DocenteController::listarAsignacionesDocente'
        );

        if (isset($ctx['errorResponse'])) {
            return $ctx['errorResponse'];
        }

        $asignaciones = $ctx['asignaciones'] ?? [];

        if ($asignaciones === []) {
            return Http::json([
                'asignaciones' => [],
            ], 200);
        }

        $asignaturas = $this->consultarIndice(
            'asignaturas',
            'id_asignatura,nombre_asignatura,descripcion,estado',
            'id_asignatura',
            $ctx['idsAsignaturas'],
            'DocenteController::listarAsignacionesDocente'
        );

        $secciones = $this->consultarIndice(
            'secciones',
            'id_seccion,nombre_seccion,id_grado,capacidad,id_aula,estado',
            'id_seccion',
            $ctx['idsSecciones'],
            'DocenteController::listarAsignacionesDocente'
        );

        $periodos = $this->consultarIndice(
            'periodos_academicos',
            'id_periodo,nombre_periodo,fecha_inicio,fecha_fin,estado',
            'id_periodo',
            $ctx['idsPeriodos'],
            'DocenteController::listarAsignacionesDocente'
        );

        $idsGrados = [];
        $idsAulas = [];

        foreach (
            is_array($secciones['data'] ?? null)
                ? $secciones['data']
                : []
            as $seccion
        ) {
            if (!empty($seccion['id_grado'])) {
                $idsGrados[] = $seccion['id_grado'];
            }

            if (!empty($seccion['id_aula'])) {
                $idsAulas[] = $seccion['id_aula'];
            }
        }

        $grados = $this->consultarIndice(
            'grados',
            'id_grado,nombre_grado,estado',
            'id_grado',
            array_values(array_unique($idsGrados)),
            'DocenteController::listarAsignacionesDocente'
        );

        $aulas = $this->consultarIndice(
            'aulas',
            'id_aula,nombre_aula,estado',
            'id_aula',
            array_values(array_unique($idsAulas)),
            'DocenteController::listarAsignacionesDocente'
        );

        foreach ([
            $asignaturas,
            $secciones,
            $periodos,
            $grados,
            $aulas,
        ] as $consulta) {
            if (($consulta['error'] ?? null) !== null) {
                return $this->logAndRespondError(
                    'DocenteController::listarAsignacionesDocente',
                    (string) $consulta['error'],
                    'No se pudieron completar los datos de las asignaciones.',
                    500
                );
            }
        }

        $resultado = [];

        foreach ($asignaciones as $asignacion) {
            $idAsignatura = (string) $asignacion['id_asignatura'];
            $idSeccion = (string) $asignacion['id_seccion'];
            $idPeriodo = (string) $asignacion['id_periodo'];

            $seccion = $secciones['data'][$idSeccion] ?? null;

            $resultado[] = [
                'id_asignacion' => $asignacion['id_asignacion'],
                'id_docente' => $asignacion['id_docente'],
                'id_asignatura' => $asignacion['id_asignatura'],
                'id_seccion' => $asignacion['id_seccion'],
                'id_periodo' => $asignacion['id_periodo'],
                'es_docente_guia' => $asignacion['es_docente_guia'],
                'estado' => $asignacion['estado'],

                'asignatura' => $asignaturas['data'][$idAsignatura] ?? null,

                'seccion' => $seccion,

                'grado' => $seccion !== null
                    ? (
                        $grados['data'][
                            (string) ($seccion['id_grado'] ?? '')
                        ] ?? null
                    )
                    : null,

                'aula' => $seccion !== null
                    ? (
                        $aulas['data'][
                            (string) ($seccion['id_aula'] ?? '')
                        ] ?? null
                    )
                    : null,

                'periodo' => $periodos['data'][$idPeriodo] ?? null,
            ];
        }

        return Http::json([
            'asignaciones' => $resultado,
        ], 200);
    }

    /*
    |--------------------------------------------------------------------------
    | HORARIOS
    |--------------------------------------------------------------------------
    */

    public function listarHorariosDocente(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $ctx = $this->obtenerContextoDocente(
            $req,
            'DocenteController::listarHorariosDocente'
        );

        if (isset($ctx['errorResponse'])) {
            return $ctx['errorResponse'];
        }

        $idsAsignaciones = $ctx['idsAsignaciones'] ?? [];

        if ($idsAsignaciones === []) {
            return Http::json([
                'horarios' => [],
            ], 200);
        }

        $res = $this->supabase->select(
            'horarios',
            'id_horario,id_asignacion,id_aula,id_turno,dia_semana,hora_inicio,hora_fin,estado',
            [
                'id_asignacion' => [
                    'in' => $idsAsignaciones,
                ],
                'estado' => 'eq.true',
            ],
            [
                'order' => 'dia_semana.asc,hora_inicio.asc',
            ]
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'DocenteController::listarHorariosDocente',
                $res['error'],
                'No se pudieron consultar los horarios.',
                500
            );
        }

        $horarios = is_array($res['data'])
            ? $res['data']
            : [];

        if ($horarios === []) {
            return Http::json([
                'horarios' => [],
            ], 200);
        }

        $idsAulas = [];
        $idsTurnos = [];
        $idsAsignacionesHorario = [];

        foreach ($horarios as $horario) {
            $idsAulas[] = $horario['id_aula'];
            $idsTurnos[] = $horario['id_turno'];
            $idsAsignacionesHorario[] = $horario['id_asignacion'];
        }

        $asignaciones = [];

        foreach ($ctx['asignaciones'] as $asignacion) {
            $asignaciones[
                (string) $asignacion['id_asignacion']
            ] = $asignacion;
        }

        $aulas = $this->consultarIndice(
            'aulas',
            'id_aula,nombre_aula,estado',
            'id_aula',
            array_values(array_unique($idsAulas)),
            'DocenteController::listarHorariosDocente'
        );

        $turnos = $this->consultarIndice(
            'turnos',
            'id_turno,nombre_turno,hora_inicio,hora_fin,estado',
            'id_turno',
            array_values(array_unique($idsTurnos)),
            'DocenteController::listarHorariosDocente'
        );

        $idsSecciones = [];

        foreach ($asignaciones as $asignacion) {
            $idsSecciones[] = $asignacion['id_seccion'];
        }

        $secciones = $this->consultarIndice(
            'secciones',
            'id_seccion,nombre_seccion,id_grado,estado',
            'id_seccion',
            array_values(array_unique($idsSecciones)),
            'DocenteController::listarHorariosDocente'
        );

        $idsGrados = [];

        foreach ($secciones['data'] ?? [] as $seccion) {
            if (!empty($seccion['id_grado'])) {
                $idsGrados[] = $seccion['id_grado'];
            }
        }

        $grados = $this->consultarIndice(
            'grados',
            'id_grado,nombre_grado,estado',
            'id_grado',
            array_values(array_unique($idsGrados)),
            'DocenteController::listarHorariosDocente'
        );

        foreach ([$aulas, $turnos, $secciones, $grados] as $consulta) {
            if (($consulta['error'] ?? null) !== null) {
                return $this->logAndRespondError(
                    'DocenteController::listarHorariosDocente',
                    (string) $consulta['error'],
                    'No se pudieron completar los datos de los horarios.',
                    500
                );
            }
        }

        $resultado = [];

        foreach ($horarios as $horario) {
            $idAsignacion = (string) $horario['id_asignacion'];
            $asignacion = $asignaciones[$idAsignacion] ?? null;

            if ($asignacion === null) {
                continue;
            }

            $idSeccion = (string) $asignacion['id_seccion'];
            $seccion = $secciones['data'][$idSeccion] ?? null;

            $resultado[] = [
                'id_horario' => $horario['id_horario'],
                'dia_semana' => $horario['dia_semana'],
                'hora_inicio' => $horario['hora_inicio'],
                'hora_fin' => $horario['hora_fin'],

                'asignacion' => $asignacion,

                'aula' => $aulas['data'][
                    (string) $horario['id_aula']
                ] ?? null,

                'turno' => $turnos['data'][
                    (string) $horario['id_turno']
                ] ?? null,

                'seccion' => $seccion,

                'grado' => $seccion !== null
                    ? (
                        $grados['data'][
                            (string) ($seccion['id_grado'] ?? '')
                        ] ?? null
                    )
                    : null,
            ];
        }

        return Http::json([
            'horarios' => $resultado,
        ], 200);
    }

    /*
    |--------------------------------------------------------------------------
    | ALUMNOS
    |--------------------------------------------------------------------------
    */

    public function listarAlumnosDocente(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $ctx = $this->obtenerContextoDocente(
            $req,
            'DocenteController::listarAlumnosDocente'
        );

        if (isset($ctx['errorResponse'])) {
            return $ctx['errorResponse'];
        }

        $idsSecciones = $ctx['idsSecciones'] ?? [];
        $idsPeriodos = $ctx['idsPeriodos'] ?? [];

        if ($idsSecciones === [] || $idsPeriodos === []) {
            return Http::json([
                'alumnos' => [],
            ], 200);
        }

        $inscripciones = $this->supabase->select(
            'inscripciones',
            'id_inscripcion,id_estudiante,id_seccion,id_periodo,estado',
            [
                'id_seccion' => [
                    'in' => $idsSecciones,
                ],
                'id_periodo' => [
                    'in' => $idsPeriodos,
                ],
                'estado' => 'eq.ACTIVA',
            ],
            [
                'order' => 'id_inscripcion.desc',
            ]
        );

        if ($inscripciones['error'] !== null) {
            return $this->logAndRespondError(
                'DocenteController::listarAlumnosDocente',
                $inscripciones['error'],
                'No se pudieron consultar las inscripciones de los estudiantes.',
                500
            );
        }

        /*
         * Se conservan las parejas sección/período asignadas.
         * No basta con que una sección o un período coincidan
         * por separado: deben coincidir ambos con una asignación.
         */
        $parejasPermitidas = [];

        foreach ($ctx['asignaciones'] as $asignacion) {
            $clave = $asignacion['id_seccion']
                . ':'
                . $asignacion['id_periodo'];

            $parejasPermitidas[$clave] = true;
        }

        $inscripcionesValidas = [];
        $idsEstudiantes = [];

        foreach (
            is_array($inscripciones['data'])
                ? $inscripciones['data']
                : []
            as $inscripcion
        ) {
            $clave = $inscripcion['id_seccion']
                . ':'
                . $inscripcion['id_periodo'];

            if (!isset($parejasPermitidas[$clave])) {
                continue;
            }

            $inscripcionesValidas[] = $inscripcion;
            $idsEstudiantes[] = $inscripcion['id_estudiante'];
        }

        $idsEstudiantes = array_values(
            array_unique($idsEstudiantes)
        );

        if ($idsEstudiantes === []) {
            return Http::json([
                'alumnos' => [],
            ], 200);
        }

        $estudiantes = $this->supabase->select(
            'estudiantes',
            'id_estudiante,cedula_escolar,nombres,apellidos,estado',
            [
                'id_estudiante' => [
                    'in' => $idsEstudiantes,
                ],
            ],
            [
                'order' => 'apellidos.asc,nombres.asc',
            ]
        );

        if ($estudiantes['error'] !== null) {
            return $this->logAndRespondError(
                'DocenteController::listarAlumnosDocente',
                $estudiantes['error'],
                'No se pudieron consultar los datos de los estudiantes.',
                500
            );
        }

        $estudiantesPorId = [];

        foreach (
            is_array($estudiantes['data'])
                ? $estudiantes['data']
                : []
            as $estudiante
        ) {
            $estudiantesPorId[
                (string) $estudiante['id_estudiante']
            ] = $estudiante;
        }

        /*
         * Un estudiante puede aparecer en distintos períodos.
         * Se devuelve cada inscripción vinculada a la asignación
         * correspondiente, sin mezclar secciones.
         */
        $alumnos = [];

        foreach ($inscripcionesValidas as $inscripcion) {
            $idEstudiante = (string) $inscripcion['id_estudiante'];

            if (!isset($estudiantesPorId[$idEstudiante])) {
                continue;
            }

            $estudiante = $estudiantesPorId[$idEstudiante];

            $alumnos[] = [
                'id_inscripcion' => $inscripcion['id_inscripcion'],
                'id_estudiante' => $estudiante['id_estudiante'],
                'cedula_escolar' => $estudiante['cedula_escolar'],
                'nombres' => $estudiante['nombres'],
                'apellidos' => $estudiante['apellidos'],
                'estado' => $estudiante['estado'],
                'id_seccion' => $inscripcion['id_seccion'],
                'id_periodo' => $inscripcion['id_periodo'],
            ];
        }

        return Http::json([
            'alumnos' => $alumnos,
        ], 200);
    }

    /*
    |--------------------------------------------------------------------------
    | CALIFICACIONES
    |--------------------------------------------------------------------------
    */

    public function listarCalificaciones(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $ctx = $this->obtenerContextoDocente(
            $req,
            'DocenteController::listarCalificaciones'
        );

        if (isset($ctx['errorResponse'])) {
            return $ctx['errorResponse'];
        }

        $idsAsignaciones = $ctx['idsAsignaciones'] ?? [];

        if ($idsAsignaciones === []) {
            return Http::json([
                'calificaciones' => [],
            ], 200);
        }

        $filtros = [
            'id_asignacion' => [
                'in' => $idsAsignaciones,
            ],
        ];

        foreach ([
            'id_estudiante',
            'id_asignatura',
            'id_lapso',
            'id_periodo',
            'id_seccion',
        ] as $campo) {
            if (!isset($req['query'][$campo])) {
                continue;
            }

            $valor = $this->enteroPositivo(
                $req['query'][$campo]
            );

            if ($valor === null) {
                return Http::json([
                    'mensaje' => "El filtro {$campo} debe ser un entero positivo.",
                ], 400);
            }

            $filtros[$campo] = 'eq.' . $valor;
        }

        $res = $this->supabase->select(
            'calificaciones',
            'id_calificacion,id_estudiante,id_asignatura,calificacion,actividad,observacion,fecha_registro,id_usuario_registro,id_asignacion,id_lapso,id_periodo,id_seccion',
            $filtros,
            [
                'order' => 'id_calificacion.desc',
            ]
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'DocenteController::listarCalificaciones',
                $res['error'],
                'No se pudieron consultar las calificaciones.',
                500
            );
        }

        return Http::json([
            'calificaciones' => $res['data'] ?? [],
        ], 200);
    }

    public function registrarCalificacion(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $ctx = $this->obtenerContextoDocente(
            $req,
            'DocenteController::registrarCalificacion'
        );

        if (isset($ctx['errorResponse'])) {
            return $ctx['errorResponse'];
        }

        $body = $req['body'] ?? [];

        $idEstudiante = $this->enteroPositivo(
            $body['id_estudiante'] ?? null
        );

        $idAsignatura = $this->enteroPositivo(
            $body['id_asignatura'] ?? null
        );

        $idAsignacion = $this->enteroPositivo(
            $body['id_asignacion'] ?? null
        );

        $idLapso = $this->enteroPositivo(
            $body['id_lapso'] ?? null
        );

        $idPeriodo = $this->enteroPositivo(
            $body['id_periodo'] ?? null
        );

        $idSeccion = $this->enteroPositivo(
            $body['id_seccion'] ?? null
        );

        $calificacion = strtoupper(
            trim((string) ($body['calificacion'] ?? ''))
        );

        $actividad = trim(
            (string) ($body['actividad'] ?? '')
        );

        $observacion = trim(
            (string) ($body['observacion'] ?? '')
        );

        if (
            $idEstudiante === null
            || $idAsignatura === null
            || $idAsignacion === null
            || $idLapso === null
            || $idPeriodo === null
            || $idSeccion === null
            || !in_array($calificacion, self::CALIFICACIONES_VALIDAS, true)
            || $actividad === ''
        ) {
            return Http::json([
                'mensaje' => 'Estudiante, asignatura, asignación, lapso, período, sección, actividad y calificación A-F son obligatorios.',
            ], 400);
        }

        if (mb_strlen($actividad) > 150) {
            return Http::json([
                'mensaje' => 'La actividad no puede superar los 150 caracteres.',
            ], 400);
        }

        $asignacionValida = false;

        foreach ($ctx['asignaciones'] as $asignacion) {
            if (
                (int) $asignacion['id_asignacion'] === $idAsignacion
                && (int) $asignacion['id_asignatura'] === $idAsignatura
                && (int) $asignacion['id_seccion'] === $idSeccion
                && (int) $asignacion['id_periodo'] === $idPeriodo
            ) {
                $asignacionValida = true;
                break;
            }
        }

        if (!$asignacionValida) {
            return Http::json([
                'mensaje' => 'La asignación no pertenece a tu perfil docente o no está activa.',
            ], 403);
        }

        $inscripcion = $this->supabase->select(
            'inscripciones',
            'id_inscripcion',
            [
                'id_estudiante' => 'eq.' . $idEstudiante,
                'id_seccion' => 'eq.' . $idSeccion,
                'id_periodo' => 'eq.' . $idPeriodo,
                'estado' => 'eq.ACTIVA',
            ],
            [
                'maybeSingle' => true,
            ]
        );

        if ($inscripcion['error'] !== null) {
            return $this->logAndRespondError(
                'DocenteController::registrarCalificacion',
                $inscripcion['error'],
                'No se pudo verificar la inscripción del estudiante.',
                500
            );
        }

        if (!is_array($inscripcion['data'])) {
            return Http::json([
                'mensaje' => 'El estudiante no tiene una inscripción activa en esa sección y período.',
            ], 400);
        }

        $lapso = $this->supabase->select(
            'lapsos_academicos',
            'id_lapso',
            [
                'id_lapso' => 'eq.' . $idLapso,
                'id_periodo' => 'eq.' . $idPeriodo,
                'estado' => 'eq.true',
            ],
            [
                'maybeSingle' => true,
            ]
        );

        if ($lapso['error'] !== null) {
            return $this->logAndRespondError(
                'DocenteController::registrarCalificacion',
                $lapso['error'],
                'No se pudo verificar el lapso académico.',
                500
            );
        }

        if (!is_array($lapso['data'])) {
            return Http::json([
                'mensaje' => 'El lapso no corresponde al período académico o se encuentra inactivo.',
            ], 400);
        }

        $res = $this->supabase->insert(
            'calificaciones',
            [
                'id_estudiante' => $idEstudiante,
                'id_asignatura' => $idAsignatura,
                'calificacion' => $calificacion,
                'actividad' => $actividad,
                'observacion' => $observacion,
                'fecha_registro' => gmdate('Y-m-d'),
                'id_usuario_registro' => $this->obtenerIdUsuario($req),
                'id_asignacion' => $idAsignacion,
                'id_lapso' => $idLapso,
                'id_periodo' => $idPeriodo,
                'id_seccion' => $idSeccion,
            ],
            true
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'DocenteController::registrarCalificacion',
                $res['error'],
                'No se pudo registrar la calificación.',
                400
            );
        }

        return Http::json([
            'mensaje' => 'Calificación registrada correctamente.',
            'calificacion' => $res['data'],
        ], 201);
    }

    /*
    |--------------------------------------------------------------------------
    | SOLICITUDES DE MODIFICACIÓN DE CALIFICACIONES
    |--------------------------------------------------------------------------
    */

    public function listarSolicitudesDocente(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $idUsuario = $this->obtenerIdUsuario($req);

        if (!$this->esDocente($req) || $idUsuario === null) {
            return Http::json([
                'mensaje' => 'No se pudo verificar la identidad del docente.',
            ], 403);
        }

        $res = $this->supabase->select(
            'solicitudes_modificacion_notas',
            'id_solicitud,id_calificacion,id_usuario_solicitante,id_usuario_autorizador,nota_anterior,nota_nueva,motivo,estado,fecha_solicitud,fecha_respuesta',
            [
                'id_usuario_solicitante' => 'eq.' . $idUsuario,
            ],
            [
                'order' => 'id_solicitud.desc',
            ]
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'DocenteController::listarSolicitudesDocente',
                $res['error'],
                'No se pudieron consultar las solicitudes.',
                500
            );
        }

        return Http::json([
            'solicitudes' => $res['data'] ?? [],
        ], 200);
    }

    public function solicitarModificacionNota(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $ctx = $this->obtenerContextoDocente(
            $req,
            'DocenteController::solicitarModificacionNota'
        );

        if (isset($ctx['errorResponse'])) {
            return $ctx['errorResponse'];
        }

        $body = $req['body'] ?? [];

        $idCalificacion = $this->enteroPositivo(
            $body['id_calificacion'] ?? null
        );

        $notaNueva = strtoupper(
            trim((string) ($body['nota_nueva'] ?? ''))
        );

        $motivo = trim(
            (string) ($body['motivo'] ?? '')
        );

        if (
            $idCalificacion === null
            || !in_array($notaNueva, self::CALIFICACIONES_VALIDAS, true)
            || $motivo === ''
        ) {
            return Http::json([
                'mensaje' => 'La calificación, la nota nueva A-F y el motivo son obligatorios.',
            ], 400);
        }

        if (mb_strlen($motivo) > 2000) {
            return Http::json([
                'mensaje' => 'El motivo no puede superar los 2000 caracteres.',
            ], 400);
        }

        $actual = $this->supabase->select(
            'calificaciones',
            'id_calificacion,calificacion,id_asignacion',
            [
                'id_calificacion' => 'eq.' . $idCalificacion,
            ],
            [
                'maybeSingle' => true,
            ]
        );

        if ($actual['error'] !== null) {
            return $this->logAndRespondError(
                'DocenteController::solicitarModificacionNota',
                $actual['error'],
                'No se pudo consultar la calificación.',
                500
            );
        }

        if (!is_array($actual['data'])) {
            return Http::json([
                'mensaje' => 'No se encontró la calificación solicitada.',
            ], 404);
        }

        $idAsignacionCalificacion = (int) (
            $actual['data']['id_asignacion'] ?? 0
        );

        $asignacionValida = false;

        foreach ($ctx['asignaciones'] as $asignacion) {
            if (
                (int) $asignacion['id_asignacion']
                === $idAsignacionCalificacion
            ) {
                $asignacionValida = true;
                break;
            }
        }

        if (!$asignacionValida) {
            return Http::json([
                'mensaje' => 'No puedes solicitar cambios sobre una calificación que no pertenece a tus asignaciones activas.',
            ], 403);
        }

        $notaAnterior = strtoupper(
            trim((string) ($actual['data']['calificacion'] ?? ''))
        );

        if (!in_array($notaAnterior, self::CALIFICACIONES_VALIDAS, true)) {
            return Http::json([
                'mensaje' => 'La calificación actual no tiene un valor válido para solicitar su modificación.',
            ], 409);
        }

        if ($notaAnterior === $notaNueva) {
            return Http::json([
                'mensaje' => 'La nota nueva debe ser diferente de la calificación actual.',
            ], 400);
        }

        $res = $this->supabase->insert(
            'solicitudes_modificacion_notas',
            [
                'id_calificacion' => $idCalificacion,
                'id_usuario_solicitante' => $this->obtenerIdUsuario($req),
                'id_usuario_autorizador' => null,
                'nota_anterior' => $notaAnterior,
                'nota_nueva' => $notaNueva,
                'motivo' => $motivo,
                'estado' => 'PENDIENTE',
            ],
            true
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'DocenteController::solicitarModificacionNota',
                $res['error'],
                'No se pudo enviar la solicitud de modificación.',
                400
            );
        }

        return Http::json([
            'mensaje' => 'Solicitud enviada a Dirección para su revisión.',
            'solicitud' => $res['data'],
        ], 201);
    }

    /*
    |--------------------------------------------------------------------------
    | REPORTES
    |--------------------------------------------------------------------------
    */

    public function listarReportesDocente(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $idUsuario = $this->obtenerIdUsuario($req);

        if (!$this->esDocente($req) || $idUsuario === null) {
            return Http::json([
                'mensaje' => 'No se pudo verificar la identidad del docente.',
            ], 403);
        }

        /*
         * RLS también limita la consulta al autor del reporte.
         * Se mantiene el filtro explícito para que el contrato
         * del controlador sea claro y restrictivo.
         */
        $res = $this->supabase->select(
            'reportes',
            'id_reporte,id_estudiante,id_representante,id_usuario_autor,titulo,tipo_reporte,comentario,fecha_creacion,estado_lectura,fecha_lectura',
            [
                'id_usuario_autor' => 'eq.' . $idUsuario,
            ],
            [
                'order' => 'fecha_creacion.desc',
                'limit' => 200,
            ]
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'DocenteController::listarReportesDocente',
                $res['error'],
                'No se pudieron consultar los reportes.',
                500
            );
        }

        return Http::json([
            'reportes' => $res['data'] ?? [],
        ], 200);
    }

    public function crearReporteDocente(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $ctx = $this->obtenerContextoDocente(
            $req,
            'DocenteController::crearReporteDocente'
        );

        if (isset($ctx['errorResponse'])) {
            return $ctx['errorResponse'];
        }

        $body = $req['body'] ?? [];

        /*
         * Para un docente, el reporte debe estar asociado
         * a un estudiante de una sección/período asignado.
         *
         * La política RLS actual no permite que el docente
         * inserte reportes dirigidos solamente a un representante.
         */
        $idEstudiante = $this->enteroPositivo(
            $body['id_estudiante'] ?? null
        );

        if ($idEstudiante === null) {
            return Http::json([
                'mensaje' => 'Debes indicar un estudiante válido de una de tus secciones.',
            ], 400);
        }

        $titulo = trim(
            (string) ($body['titulo'] ?? '')
        );

        $comentario = trim(
            (string) ($body['comentario'] ?? '')
        );

        $tipoReporte = strtolower(
            trim((string) ($body['tipo_reporte'] ?? 'academico'))
        );

        if ($titulo === '' || $comentario === '') {
            return Http::json([
                'mensaje' => 'El título y el comentario son obligatorios.',
            ], 400);
        }

        if (
            !in_array(
                $tipoReporte,
                self::TIPOS_REPORTE_VALIDOS,
                true
            )
        ) {
            return Http::json([
                'mensaje' => 'El tipo de reporte no es válido.',
            ], 400);
        }

        if (mb_strlen($titulo) > 150) {
            return Http::json([
                'mensaje' => 'El título no puede superar los 150 caracteres.',
            ], 400);
        }

        if (mb_strlen($comentario) > 5000) {
            return Http::json([
                'mensaje' => 'El comentario no puede superar los 5000 caracteres.',
            ], 400);
        }

        /*
         * Se comprueba que exista una inscripción activa
         * del estudiante en una pareja sección/período
         * asignada al docente.
         */
        $inscripciones = $this->supabase->select(
            'inscripciones',
            'id_inscripcion,id_estudiante,id_seccion,id_periodo,estado',
            [
                'id_estudiante' => 'eq.' . $idEstudiante,
                'estado' => 'eq.ACTIVA',
                'id_seccion' => [
                    'in' => $ctx['idsSecciones'],
                ],
                'id_periodo' => [
                    'in' => $ctx['idsPeriodos'],
                ],
            ]
        );

        if ($inscripciones['error'] !== null) {
            return $this->logAndRespondError(
                'DocenteController::crearReporteDocente',
                $inscripciones['error'],
                'No se pudo verificar la inscripción del estudiante.',
                500
            );
        }

        $parejasPermitidas = [];

        foreach ($ctx['asignaciones'] as $asignacion) {
            $parejasPermitidas[
                $asignacion['id_seccion']
                . ':'
                . $asignacion['id_periodo']
            ] = true;
        }

        $inscripcionValida = false;

        foreach (
            is_array($inscripciones['data'])
                ? $inscripciones['data']
                : []
            as $inscripcion
        ) {
            $clave = $inscripcion['id_seccion']
                . ':'
                . $inscripcion['id_periodo'];

            if (isset($parejasPermitidas[$clave])) {
                $inscripcionValida = true;
                break;
            }
        }

        if (!$inscripcionValida) {
            return Http::json([
                'mensaje' => 'El estudiante no tiene una inscripción activa en una sección y período asignados a tu perfil.',
            ], 403);
        }

        $res = $this->supabase->insert(
            'reportes',
            [
                'id_estudiante' => $idEstudiante,
                'id_representante' => null,
                'id_usuario_autor' => $this->obtenerIdUsuario($req),
                'titulo' => $titulo,
                'tipo_reporte' => $tipoReporte,
                'comentario' => $comentario,
            ],
            true
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'DocenteController::crearReporteDocente',
                $res['error'],
                'No se pudo crear el reporte.',
                400
            );
        }

        return Http::json([
            'mensaje' => 'Reporte enviado correctamente.',
            'reporte' => $res['data'],
        ], 201);
    }
}
