<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Http;

/**
 * Controlador de Representante.
 *
 * Permite consultar exclusivamente la información académica
 * de los estudiantes vinculados al representante autenticado.
 */
final class RepresentanteController extends BaseController
{
    /**
     * Obtiene el resumen académico del representante.
     */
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

        /*
         * Los reportes pueden estar asociados directamente
         * al representante o a alguno de sus estudiantes.
         */
        $filtroReportes = $idsEstudiantes === []
            ? '(id_representante.eq.' . $idRepresentante . ')'
            : '(id_estudiante.in.('
                . implode(',', array_map('intval', $idsEstudiantes))
                . '),id_representante.eq.'
                . $idRepresentante
                . ')';

        $reportesRes = $this->supabase->select(
            'reportes',
            '*',
            ['or' => $filtroReportes],
            ['order' => 'fecha_creacion.desc']
        );

        if ($reportesRes['error'] !== null) {
            return $this->logAndRespondError(
                'RepresentanteController::obtenerResumenRepresentante',
                $reportesRes['error'],
                'No se pudieron consultar los reportes del representante.',
                500
            );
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

        $inscripcionesRes = $this->supabase->select(
            'inscripciones',
            '*',
            [
                'id_estudiante' => ['in' => $idsEstudiantes],
            ]
        );

        $calificacionesRes = $this->supabase->select(
            'calificaciones',
            '*',
            [
                'id_estudiante' => ['in' => $idsEstudiantes],
            ]
        );

        foreach ([$inscripcionesRes, $calificacionesRes] as $consulta) {
            if ($consulta['error'] !== null) {
                return $this->logAndRespondError(
                    'RepresentanteController::obtenerResumenRepresentante',
                    $consulta['error'],
                    'No se pudo consultar la información académica de tus representados.',
                    500
                );
            }
        }

        $inscripciones = is_array($inscripcionesRes['data'])
            ? $inscripcionesRes['data']
            : [];

        $calificaciones = is_array($calificacionesRes['data'])
            ? $calificacionesRes['data']
            : [];

        $mapaGrados = $this->indexarCatalogo(
            'grados',
            'id_grado',
            'nombre_grado'
        );

        $mapaSecciones = $this->indexarCatalogo(
            'secciones',
            'id_seccion',
            'nombre_seccion'
        );

        $mapaPeriodos = $this->indexarCatalogo(
            'periodos_academicos',
            'id_periodo',
            'nombre_periodo'
        );

        $mapaAsignaturas = $this->indexarCatalogo(
            'asignaturas',
            'id_asignatura',
            'nombre_asignatura'
        );

        $inscripciones = array_map(
            static function (array $insc) use (
                $mapaGrados,
                $mapaSecciones,
                $mapaPeriodos
            ): array {
                $insc['nombre_grado'] =
                    $mapaGrados[$insc['id_grado'] ?? ''] ?? null;

                $insc['nombre_seccion'] =
                    $mapaSecciones[$insc['id_seccion'] ?? ''] ?? null;

                $insc['nombre_periodo'] =
                    $mapaPeriodos[$insc['id_periodo'] ?? ''] ?? null;

                return $insc;
            },
            $inscripciones
        );

        $calificaciones = array_map(
            static function (array $cal) use ($mapaAsignaturas): array {
                $cal['nombre_asignatura'] =
                    $mapaAsignaturas[$cal['id_asignatura'] ?? ''] ?? null;

                return $cal;
            },
            $calificaciones
        );

        return Http::json([
            'representante' => $representante,
            'estudiantes' => $vinculos,
            'inscripciones' => $inscripciones,
            'calificaciones' => $calificaciones,
            'reportes' => $reportesRes['data'] ?? [],
        ], 200);
    }

    /**
     * Obtiene los horarios reales de los estudiantes vinculados.
     *
     * Recorrido:
     *
     * representante
     *   -> estudiante_representante
     *   -> inscripciones activas
     *   -> asignaciones_docentes
     *   -> horarios
     *
     * La política RLS de Supabase limita la consulta de asignaciones
     * a las que corresponden a estudiantes vinculados.
     */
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
            return Http::json([
                'secciones' => [],
                'grados' => [],
                'aulas' => [],
                'turnos' => [],
                'asignaturas' => [],
                'horarios' => [],
            ], 200);
        }

        /*
         * 1. Consultar las inscripciones activas.
         */
        $inscRes = $this->supabase->select(
            'inscripciones',
            'id_inscripcion,id_estudiante,id_seccion,id_periodo,id_grado,estado',
            [
                'id_estudiante' => ['in' => $idsEstudiantes],
                'estado' => 'eq.ACTIVA',
            ]
        );

        if ($inscRes['error'] !== null) {
            return $this->logAndRespondError(
                'RepresentanteController::obtenerHorariosRepresentado',
                $inscRes['error'],
                'No se pudieron consultar las inscripciones de tus representados.',
                500
            );
        }

        $inscripciones = is_array($inscRes['data'])
            ? $inscRes['data']
            : [];

        if ($inscripciones === []) {
            return Http::json([
                'secciones' => [],
                'grados' => [],
                'aulas' => [],
                'turnos' => [],
                'asignaturas' => [],
                'horarios' => [],
            ], 200);
        }

        /*
         * 2. Construir las parejas sección/período autorizadas.
         *
         * Esto evita mezclar una sección inscrita en un período
         * con asignaciones de otro período académico.
         */
        $paresSeccionPeriodo = [];
        $idsSecciones = [];
        $idsPeriodos = [];

        foreach ($inscripciones as $inscripcion) {
            $idSeccion = $inscripcion['id_seccion'] ?? null;
            $idPeriodo = $inscripcion['id_periodo'] ?? null;

            if ($idSeccion === null || $idPeriodo === null) {
                continue;
            }

            $clave = (string) $idSeccion
                . ':'
                . (string) $idPeriodo;

            $paresSeccionPeriodo[$clave] = true;
            $idsSecciones[] = $idSeccion;
            $idsPeriodos[] = $idPeriodo;
        }

        $idsSecciones = array_values(
            array_unique($idsSecciones)
        );

        $idsPeriodos = array_values(
            array_unique($idsPeriodos)
        );

        if ($idsSecciones === [] || $idsPeriodos === []) {
            return Http::json([
                'secciones' => [],
                'grados' => [],
                'aulas' => [],
                'turnos' => [],
                'asignaturas' => [],
                'horarios' => [],
            ], 200);
        }

        /*
         * 3. Consultar las asignaciones docentes activas.
         *
         * La política RLS asignaciones_consultar_representante
         * verifica el rol y la relación con el estudiante.
         */
        $asignacionesRes = $this->supabase->select(
            'asignaciones_docentes',
            'id_asignacion,id_docente,id_asignatura,id_seccion,id_periodo,es_docente_guia,estado',
            [
                'id_seccion' => ['in' => $idsSecciones],
                'id_periodo' => ['in' => $idsPeriodos],
                'estado' => 'eq.true',
            ]
        );

        if ($asignacionesRes['error'] !== null) {
            return $this->logAndRespondError(
                'RepresentanteController::obtenerHorariosRepresentado',
                $asignacionesRes['error'],
                'No se pudieron consultar las asignaciones académicas.',
                500
            );
        }

        $asignaciones = is_array($asignacionesRes['data'])
            ? $asignacionesRes['data']
            : [];

        /*
         * Comprobación adicional de la pareja sección/período.
         */
        $asignaciones = array_values(
            array_filter(
                $asignaciones,
                static function (array $asignacion) use (
                    $paresSeccionPeriodo
                ): bool {
                    $clave = (string) (
                        $asignacion['id_seccion'] ?? ''
                    )
                        . ':'
                        . (string) (
                            $asignacion['id_periodo'] ?? ''
                        );

                    return isset($paresSeccionPeriodo[$clave]);
                }
            )
        );

        if ($asignaciones === []) {
            return Http::json([
                'secciones' => [],
                'grados' => [],
                'aulas' => [],
                'turnos' => [],
                'asignaturas' => [],
                'horarios' => [],
            ], 200);
        }

        $idsAsignaciones = array_values(
            array_unique(
                array_filter(
                    array_map(
                        static fn (array $a) =>
                            $a['id_asignacion'] ?? null,
                        $asignaciones
                    )
                )
            )
        );

        if ($idsAsignaciones === []) {
            return Http::json([
                'secciones' => [],
                'grados' => [],
                'aulas' => [],
                'turnos' => [],
                'asignaturas' => [],
                'horarios' => [],
            ], 200);
        }

        /*
         * 4. Consultar los horarios reales.
         */
        $horariosRes = $this->supabase->select(
            'horarios',
            'id_horario,id_asignacion,id_aula,id_turno,dia_semana,hora_inicio,hora_fin,estado',
            [
                'id_asignacion' => ['in' => $idsAsignaciones],
                'estado' => 'eq.true',
            ],
            [
                'order' => 'dia_semana.asc,hora_inicio.asc',
            ]
        );

        if ($horariosRes['error'] !== null) {
            return $this->logAndRespondError(
                'RepresentanteController::obtenerHorariosRepresentado',
                $horariosRes['error'],
                'No se pudieron consultar los horarios de tus representados.',
                500
            );
        }

        $horarios = is_array($horariosRes['data'])
            ? $horariosRes['data']
            : [];

        /*
         * 5. Obtener identificadores de los catálogos necesarios.
         */
        $idsAulas = array_values(
            array_unique(
                array_filter(
                    array_map(
                        static fn (array $h) =>
                            $h['id_aula'] ?? null,
                        $horarios
                    )
                )
            )
        );

        $idsTurnos = array_values(
            array_unique(
                array_filter(
                    array_map(
                        static fn (array $h) =>
                            $h['id_turno'] ?? null,
                        $horarios
                    )
                )
            )
        );

        $idsAsignaturas = array_values(
            array_unique(
                array_filter(
                    array_map(
                        static fn (array $a) =>
                            $a['id_asignatura'] ?? null,
                        $asignaciones
                    )
                )
            )
        );

        /*
         * 6. Consultar las secciones correspondientes.
         */
        $seccionesRes = $this->supabase->select(
            'secciones',
            'id_seccion,id_grado,nombre_seccion,capacidad,id_aula,estado',
            [
                'id_seccion' => ['in' => $idsSecciones],
            ]
        );

        if ($seccionesRes['error'] !== null) {
            return $this->logAndRespondError(
                'RepresentanteController::obtenerHorariosRepresentado',
                $seccionesRes['error'],
                'No se pudieron consultar las secciones.',
                500
            );
        }

        $secciones = is_array($seccionesRes['data'])
            ? $seccionesRes['data']
            : [];

        $idsGrados = array_values(
            array_unique(
                array_filter(
                    array_map(
                        static fn (array $s) =>
                            $s['id_grado'] ?? null,
                        $secciones
                    )
                )
            )
        );

        /*
         * 7. Consultar grados, aulas, turnos y asignaturas.
         */
        $grados = [];
        $aulas = [];
        $turnos = [];
        $asignaturas = [];

        if ($idsGrados !== []) {
            $gradosRes = $this->supabase->select(
                'grados',
                'id_grado,nombre_grado,estado',
                [
                    'id_grado' => ['in' => $idsGrados],
                ]
            );

            if ($gradosRes['error'] !== null) {
                return $this->logAndRespondError(
                    'RepresentanteController::obtenerHorariosRepresentado',
                    $gradosRes['error'],
                    'No se pudieron consultar los grados.',
                    500
                );
            }

            $grados = is_array($gradosRes['data'])
                ? $gradosRes['data']
                : [];
        }

        if ($idsAulas !== []) {
            $aulasRes = $this->supabase->select(
                'aulas',
                'id_aula,nombre_aula,estado',
                [
                    'id_aula' => ['in' => $idsAulas],
                ]
            );

            if ($aulasRes['error'] !== null) {
                return $this->logAndRespondError(
                    'RepresentanteController::obtenerHorariosRepresentado',
                    $aulasRes['error'],
                    'No se pudieron consultar las aulas.',
                    500
                );
            }

            $aulas = is_array($aulasRes['data'])
                ? $aulasRes['data']
                : [];
        }

        if ($idsTurnos !== []) {
            $turnosRes = $this->supabase->select(
                'turnos',
                'id_turno,nombre_turno,hora_inicio,hora_fin,estado',
                [
                    'id_turno' => ['in' => $idsTurnos],
                ]
            );

            if ($turnosRes['error'] !== null) {
                return $this->logAndRespondError(
                    'RepresentanteController::obtenerHorariosRepresentado',
                    $turnosRes['error'],
                    'No se pudieron consultar los turnos.',
                    500
                );
            }

            $turnos = is_array($turnosRes['data'])
                ? $turnosRes['data']
                : [];
        }

        if ($idsAsignaturas !== []) {
            $asignaturasRes = $this->supabase->select(
                'asignaturas',
                'id_asignatura,nombre_asignatura,estado',
                [
                    'id_asignatura' => ['in' => $idsAsignaturas],
                ]
            );

            if ($asignaturasRes['error'] !== null) {
                return $this->logAndRespondError(
                    'RepresentanteController::obtenerHorariosRepresentado',
                    $asignaturasRes['error'],
                    'No se pudieron consultar las asignaturas.',
                    500
                );
            }

            $asignaturas = is_array($asignaturasRes['data'])
                ? $asignaturasRes['data']
                : [];
        }

        /*
         * 8. Crear índices para relacionar los registros.
         */
        $indexar = static function (
            array $filas,
            string $campoId
        ): array {
            $indice = [];

            foreach ($filas as $fila) {
                if (isset($fila[$campoId])) {
                    $indice[(string) $fila[$campoId]] = $fila;
                }
            }

            return $indice;
        };

        $mapaAsignaciones = $indexar(
            $asignaciones,
            'id_asignacion'
        );

        $mapaSecciones = $indexar(
            $secciones,
            'id_seccion'
        );

        $mapaGrados = $indexar(
            $grados,
            'id_grado'
        );

        $mapaAulas = $indexar(
            $aulas,
            'id_aula'
        );

        $mapaTurnos = $indexar(
            $turnos,
            'id_turno'
        );

        $mapaAsignaturas = $indexar(
            $asignaturas,
            'id_asignatura'
        );

        /*
         * 9. Enriquecer cada horario con sus datos académicos.
         */
        $horarios = array_map(
            static function (array $horario) use (
                $mapaAsignaciones,
                $mapaSecciones,
                $mapaGrados,
                $mapaAulas,
                $mapaTurnos,
                $mapaAsignaturas
            ): array {
                $asignacion = $mapaAsignaciones[
                    (string) ($horario['id_asignacion'] ?? '')
                ] ?? [];

                $seccion = $mapaSecciones[
                    (string) ($asignacion['id_seccion'] ?? '')
                ] ?? null;

                $horario['asignacion'] = $asignacion;

                $horario['seccion'] = $seccion;

                $horario['grado'] = $seccion !== null
                    ? (
                        $mapaGrados[
                            (string) ($seccion['id_grado'] ?? '')
                        ] ?? null
                    )
                    : null;

                $horario['aula'] = $mapaAulas[
                    (string) ($horario['id_aula'] ?? '')
                ] ?? null;

                $horario['turno'] = $mapaTurnos[
                    (string) ($horario['id_turno'] ?? '')
                ] ?? null;

                $horario['asignatura'] = $mapaAsignaturas[
                    (string) ($asignacion['id_asignatura'] ?? '')
                ] ?? null;

                return $horario;
            },
            $horarios
        );

        return Http::json([
            'secciones' => $secciones,
            'grados' => $grados,
            'aulas' => $aulas,
            'turnos' => $turnos,
            'asignaturas' => $asignaturas,
            'horarios' => $horarios,
        ], 200);
    }

    /**
     * Obtiene los recaudos de las inscripciones de los estudiantes.
     */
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
            return Http::json([
                'recaudos' => [],
            ], 200);
        }

        $inscRes = $this->supabase->select(
            'inscripciones',
            'id_inscripcion',
            [
                'id_estudiante' => ['in' => $idsEstudiantes],
            ]
        );

        if ($inscRes['error'] !== null) {
            return $this->logAndRespondError(
                'RepresentanteController::obtenerRecaudosRepresentado',
                $inscRes['error'],
                'No se pudieron consultar las inscripciones.',
                500
            );
        }

        $idsInscripciones = array_values(
            array_filter(
                array_map(
                    static fn (array $i) =>
                        $i['id_inscripcion'] ?? null,
                    is_array($inscRes['data'])
                        ? $inscRes['data']
                        : []
                )
            )
        );

        if ($idsInscripciones === []) {
            return Http::json([
                'recaudos' => [],
            ], 200);
        }

        $recaudosRes = $this->supabase->select(
            'inscripcion_documentos',
            '*',
            [
                'id_inscripcion' => ['in' => $idsInscripciones],
            ]
        );

        if ($recaudosRes['error'] !== null) {
            return $this->logAndRespondError(
                'RepresentanteController::obtenerRecaudosRepresentado',
                $recaudosRes['error'],
                'No se pudieron consultar los recaudos.',
                500
            );
        }

        return Http::json([
            'recaudos' => $recaudosRes['data'] ?? [],
        ], 200);
    }

    /**
     * Marca como leído un reporte perteneciente al representante
     * o a uno de sus estudiantes vinculados.
     */
    public function marcarReporteLeido(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $idReporte = $this->enteroPositivo(
            $req['params']['id'] ?? null
        );

        if ($idReporte === null) {
            return Http::json([
                'mensaje' => 'ID de reporte inválido.',
            ], 400);
        }

        $contexto = $this->cargarContextoRepresentante($req);

        if (isset($contexto['errorResponse'])) {
            return $contexto['errorResponse'];
        }

        $representante = $contexto['representante'];

        if ($representante === null) {
            return Http::json([
                'mensaje' => 'No se encontró un perfil de representante asociado a tu cuenta.',
            ], 403);
        }

        $idsEstudiantes = array_map(
            'strval',
            $contexto['idsEstudiantes']
        );

        $idRepresentante = (string) (
            $representante['id_representante'] ?? ''
        );

        $repRes = $this->supabase->select(
            'reportes',
            'id_reporte,id_estudiante,id_representante,estado_lectura',
            [
                'id_reporte' => "eq.{$idReporte}",
            ],
            [
                'maybeSingle' => true,
            ]
        );

        if ($repRes['error'] !== null) {
            return $this->logAndRespondError(
                'RepresentanteController::marcarReporteLeido',
                $repRes['error'],
                'No se pudo verificar el reporte.',
                500
            );
        }

        $reporte = $repRes['data'] ?? null;

        if (!is_array($reporte)) {
            return Http::json([
                'mensaje' => 'El reporte indicado no existe.',
            ], 404);
        }

        $esDeSuEstudiante = isset($reporte['id_estudiante'])
            && in_array(
                (string) $reporte['id_estudiante'],
                $idsEstudiantes,
                true
            );

        $esDirecto = isset($reporte['id_representante'])
            && (string) $reporte['id_representante']
                === $idRepresentante;

        if (!$esDeSuEstudiante && !$esDirecto) {
            return Http::json([
                'mensaje' => 'No tienes permiso para modificar un reporte que no corresponde a tus representados.',
            ], 403);
        }

        $updRes = $this->supabase->update(
            'reportes',
            [
                'estado_lectura' => 'LEIDO',
                'fecha_lectura' => gmdate('c'),
            ],
            [
                'id_reporte' => "eq.{$idReporte}",
            ],
            true
        );

        if ($updRes['error'] !== null) {
            return $this->logAndRespondError(
                'RepresentanteController::marcarReporteLeido',
                $updRes['error'],
                'No se pudo marcar el reporte como leído.',
                400
            );
        }

        return Http::json([
            'mensaje' => 'Reporte marcado como leído.',
            'reporte' => $updRes['data'],
        ], 200);
    }

    /**
     * Carga el perfil y los estudiantes vinculados
     * al usuario autenticado.
     *
     * No se utiliza ningún ID de representante enviado
     * por el cliente para determinar sus permisos.
     *
     * @return array{
     *     representante: ?array,
     *     vinculos: array<int, array>,
     *     idsEstudiantes: array<int, mixed>,
     *     errorResponse?: array
     * }
     */
    private function cargarContextoRepresentante(array $req): array
    {
        $idUsuario = $req['usuario']['id_usuario'] ?? null;

        if (!$idUsuario) {
            return [
                'representante' => null,
                'vinculos' => [],
                'idsEstudiantes' => [],
                'errorResponse' => Http::json([
                    'mensaje' => 'Sesión no válida.',
                ], 401),
            ];
        }

        $repRes = $this->supabase->select(
            'representantes',
            'id_representante,cedula,nombres,apellidos,telefono,correo',
            [
                'id_usuario' => "eq.{$idUsuario}",
            ],
            [
                'maybeSingle' => true,
            ]
        );

        if ($repRes['error'] !== null) {
            return [
                'representante' => null,
                'vinculos' => [],
                'idsEstudiantes' => [],
                'errorResponse' => $this->logAndRespondError(
                    'RepresentanteController::cargarContextoRepresentante',
                    $repRes['error'],
                    'No se pudo consultar la información del representante.',
                    500
                ),
            ];
        }

        $representante = $repRes['data'] ?? null;

        if (!is_array($representante)) {
            return [
                'representante' => null,
                'vinculos' => [],
                'idsEstudiantes' => [],
            ];
        }

        $vinculosRes = $this->supabase->select(
            'estudiante_representante',
            'id_estudiante_representante,id_estudiante,parentesco,es_principal,estudiantes(*)',
            [
                'id_representante' =>
                    'eq.' . $representante['id_representante'],
            ]
        );

        if ($vinculosRes['error'] !== null) {
            return [
                'representante' => $representante,
                'vinculos' => [],
                'idsEstudiantes' => [],
                'errorResponse' => $this->logAndRespondError(
                    'RepresentanteController::cargarContextoRepresentante',
                    $vinculosRes['error'],
                    'No se pudo consultar la información de los estudiantes vinculados.',
                    500
                ),
            ];
        }

        $vinculos = is_array($vinculosRes['data'])
            ? $vinculosRes['data']
            : [];

        $idsEstudiantes = array_values(
            array_unique(
                array_filter(
                    array_map(
                        static fn (array $v) =>
                            $v['id_estudiante'] ?? null,
                        $vinculos
                    )
                )
            )
        );

        return [
            'representante' => $representante,
            'vinculos' => $vinculos,
            'idsEstudiantes' => $idsEstudiantes,
        ];
    }

    /**
     * Construye un mapa ID => nombre para un catálogo.
     *
     * @return array<int|string, mixed>
     */
    private function indexarCatalogo(
        string $tabla,
        string $campoId,
        string $campoNombre
    ): array {
        $res = $this->supabase->select(
            $tabla,
            "{$campoId},{$campoNombre}"
        );

        if (
            $res['error'] !== null
            || !is_array($res['data'])
        ) {
            return [];
        }

        $mapa = [];

        foreach ($res['data'] as $row) {
            if (isset($row[$campoId])) {
                $mapa[$row[$campoId]] =
                    $row[$campoNombre] ?? null;
            }
        }

        return $mapa;
    }
}
