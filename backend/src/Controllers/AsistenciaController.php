<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Http;
use App\Middlewares\AuthMiddleware;

final class AsistenciaController extends BaseController
{
    private const ESTADOS_VALIDOS = [
        'PRESENTE',
        'AUSENTE',
        'TARDANZA',
        'JUSTIFICADO',
    ];

    /**
     * Comprueba que el usuario autenticado sea docente.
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

        return $rol === 'docente';
    }

    /**
     * Comprueba que el docente tenga una asignación activa
     * en la sección y período solicitados.
     */
    private function verificarAsignacion(
        array $req,
        int $idSeccion,
        int $idPeriodo,
        string $contexto
    ): array {
        if (!$this->esDocente($req)) {
            return [
                'error' => Http::json([
                    'mensaje' => 'Esta operación está reservada a docentes.',
                ], 403),
            ];
        }

        $idUsuario = $this->enteroPositivo(
            $req['usuario']['id_usuario'] ?? null
        );

        if ($idUsuario === null) {
            return [
                'error' => Http::json([
                    'mensaje' => 'No se pudo identificar al usuario.',
                ], 403),
            ];
        }

        $docente = $this->supabase->select(
            'docentes',
            'id_docente',
            [
                'id_usuario' => 'eq.' . $idUsuario,
            ],
            [
                'maybeSingle' => true,
            ]
        );

        if ($docente['error'] !== null) {
            return [
                'error' => $this->logAndRespondError(
                    $contexto,
                    $docente['error'],
                    'No se pudo verificar el perfil docente.',
                    500
                ),
            ];
        }

        if (!is_array($docente['data'])) {
            return [
                'error' => Http::json([
                    'mensaje' => 'No existe un perfil docente asociado.',
                ], 403),
            ];
        }

        $idDocente = (int) $docente['data']['id_docente'];

        if ($idDocente < 1) {
            return [
                'error' => Http::json([
                    'mensaje' => 'El perfil docente no es válido.',
                ], 403),
            ];
        }

        $asignacion = $this->supabase->select(
            'asignaciones_docentes',
            'id_asignacion,id_seccion,id_periodo',
            [
                'id_docente' => 'eq.' . $idDocente,
                'id_seccion' => 'eq.' . $idSeccion,
                'id_periodo' => 'eq.' . $idPeriodo,
                'estado' => 'eq.true',
            ],
            [
                'limit' => 1,
            ]
        );

        if ($asignacion['error'] !== null) {
            return [
                'error' => $this->logAndRespondError(
                    $contexto,
                    $asignacion['error'],
                    'No se pudieron verificar las asignaciones.',
                    500
                ),
            ];
        }

        if (empty($asignacion['data'])) {
            return [
                'error' => Http::json([
                    'mensaje' => 'No tienes una asignación activa en esa sección y período.',
                ], 403),
            ];
        }

        return [
            'id_docente' => $idDocente,
            'id_usuario' => $idUsuario,
        ];
    }

    /**
     * Comprueba que el período exista, esté activo y que
     * la fecha indicada esté dentro de sus fechas académicas.
     *
     * Se utiliza para registrar y actualizar asistencia.
     */
    private function verificarPeriodo(
        int $idPeriodo,
        string $fecha,
        string $contexto
    ): array {
        $periodo = $this->supabase->select(
            'periodos_academicos',
            'id_periodo,fecha_inicio,fecha_fin,estado',
            [
                'id_periodo' => 'eq.' . $idPeriodo,
            ],
            [
                'maybeSingle' => true,
            ]
        );

        if ($periodo['error'] !== null) {
            return [
                'error' => $this->logAndRespondError(
                    $contexto,
                    $periodo['error'],
                    'No se pudo consultar el período académico.',
                    500
                ),
            ];
        }

        $data = $periodo['data'];

        if (!is_array($data)) {
            return [
                'error' => Http::json([
                    'mensaje' => 'El período académico no existe o no está disponible.',
                ], 404),
            ];
        }

        if (($data['estado'] ?? false) !== true) {
            return [
                'error' => Http::json([
                    'mensaje' => 'No se permite operar con períodos académicos inactivos.',
                ], 403),
            ];
        }

        if (
            $fecha < $data['fecha_inicio']
            || $fecha > $data['fecha_fin']
        ) {
            return [
                'error' => Http::json([
                    'mensaje' => 'La fecha indicada está fuera del período académico.',
                ], 400),
            ];
        }

        return [
            'periodo' => $data,
        ];
    }

    /**
     * Comprueba que el período exista y que la fecha esté dentro
     * de su rango académico.
     *
     * Permite consultar períodos históricos, incluso inactivos.
     * No se utiliza para registrar ni actualizar asistencia.
     */
    private function verificarPeriodoConsulta(
        int $idPeriodo,
        string $fecha,
        string $contexto
    ): array {
        $periodo = $this->supabase->select(
            'periodos_academicos',
            'id_periodo,fecha_inicio,fecha_fin,estado',
            [
                'id_periodo' => 'eq.' . $idPeriodo,
            ],
            [
                'maybeSingle' => true,
            ]
        );

        if ($periodo['error'] !== null) {
            return [
                'error' => $this->logAndRespondError(
                    $contexto,
                    $periodo['error'],
                    'No se pudo consultar el período académico.',
                    500
                ),
            ];
        }

        $data = $periodo['data'];

        if (!is_array($data)) {
            return [
                'error' => Http::json([
                    'mensaje' => 'El período académico no existe.',
                ], 404),
            ];
        }

        if (
            $fecha < $data['fecha_inicio']
            || $fecha > $data['fecha_fin']
        ) {
            return [
                'error' => Http::json([
                    'mensaje' => 'La fecha indicada está fuera del período académico.',
                ], 400),
            ];
        }

        return [
            'periodo' => $data,
        ];
    }

    /**
     * Construye la lista de estudiantes con su asistencia.
     *
     * La asistencia se busca por estudiante, período y fecha,
     * no por sección, porque existe una restricción UNIQUE
     * que permite un único registro diario por estudiante.
     *
     * No filtra estudiantes por su estado actual, para permitir
     * consultar correctamente los registros históricos.
     *
     * Los métodos que llaman a esta función son responsables
     * de determinar previamente qué estudiantes puede consultar
     * cada rol.
     */
    private function construirListadoAsistencia(
        array $idsEstudiantes,
        int $idPeriodo,
        string $fecha,
        string $contexto
    ): array {
        if ($idsEstudiantes === []) {
            return [
                'alumnos' => [],
            ];
        }

        $idsEstudiantes = array_values(array_unique(
            array_filter(
                array_map('intval', $idsEstudiantes),
                static fn (int $id): bool => $id > 0
            )
        ));

        if ($idsEstudiantes === []) {
            return [
                'alumnos' => [],
            ];
        }

        $estudiantes = $this->supabase->select(
            'estudiantes',
            'id_estudiante,cedula_escolar,nombres,apellidos,estado,foto_url',
            [
                'id_estudiante' => [
                    'in' => $idsEstudiantes,
                ],
            ],
            [
                'order' => 'apellidos.asc',
            ]
        );

        if ($estudiantes['error'] !== null) {
            return [
                'error' => $this->logAndRespondError(
                    $contexto,
                    $estudiantes['error'],
                    'No se pudieron consultar los estudiantes.',
                    500
                ),
            ];
        }

        $asistencias = $this->supabase->select(
            'asistencia',
            'id_asistencia,id_estudiante,id_seccion,id_periodo,fecha,estado,observacion,fecha_registro',
            [
                'id_estudiante' => [
                    'in' => $idsEstudiantes,
                ],
                'id_periodo' => 'eq.' . $idPeriodo,
                'fecha' => 'eq.' . $fecha,
            ]
        );

        if ($asistencias['error'] !== null) {
            return [
                'error' => $this->logAndRespondError(
                    $contexto,
                    $asistencias['error'],
                    'No se pudo consultar la asistencia registrada.',
                    500
                ),
            ];
        }

        $porEstudiante = [];

        foreach (
            is_array($asistencias['data'])
                ? $asistencias['data']
                : [] as $registro
        ) {
            $registro['seccion_registro_id'] =
                (int) $registro['id_seccion'];

            $porEstudiante[(string) $registro['id_estudiante']] =
                $registro;
        }

        $alumnos = [];

        foreach (
            is_array($estudiantes['data'])
                ? $estudiantes['data']
                : [] as $estudiante
        ) {
            $id = (string) $estudiante['id_estudiante'];

            $estudiante['asistencia'] =
                $porEstudiante[$id] ?? null;

            $alumnos[] = $estudiante;
        }

        return [
            'alumnos' => $alumnos,
        ];
    }

    /**
     * GET /api/docente/asistencia
     */
    public function listarAsistencia(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $query = $req['query'] ?? [];

        $idSeccion = $this->enteroPositivo(
            $query['seccion_id'] ?? null
        );

        $idPeriodo = $this->enteroPositivo(
            $query['periodo_id'] ?? null
        );

        $fecha = $query['fecha'] ?? null;

        if (
            $idSeccion === null
            || $idPeriodo === null
            || !is_string($fecha)
            || !$this->fechaValida($fecha)
        ) {
            return Http::json([
                'mensaje' => 'Sección, período y fecha válida (AAAA-MM-DD) son obligatorios.',
            ], 400);
        }

        $ctx = $this->verificarAsignacion(
            $req,
            $idSeccion,
            $idPeriodo,
            'AsistenciaController::listarAsistencia'
        );

        if (isset($ctx['error'])) {
            return $ctx['error'];
        }

        $periodo = $this->verificarPeriodo(
            $idPeriodo,
            $fecha,
            'AsistenciaController::listarAsistencia'
        );

        if (isset($periodo['error'])) {
            return $periodo['error'];
        }

        $inscripciones = $this->supabase->select(
            'inscripciones',
            'id_estudiante,id_seccion,id_periodo,estado',
            [
                'id_seccion' => 'eq.' . $idSeccion,
                'id_periodo' => 'eq.' . $idPeriodo,
                'estado' => 'eq.ACTIVA',
            ],
            [
                'order' => 'id_estudiante.asc',
            ]
        );

        if ($inscripciones['error'] !== null) {
            return $this->logAndRespondError(
                'AsistenciaController::listarAsistencia',
                $inscripciones['error'],
                'No se pudieron consultar las inscripciones.',
                500
            );
        }

        $idsEstudiantes = array_values(array_unique(array_filter(
            array_map(
                static fn (array $row) => $row['id_estudiante'] ?? null,
                is_array($inscripciones['data'])
                    ? $inscripciones['data']
                    : []
            )
        )));

        $resultado = $this->construirListadoAsistencia(
            $idsEstudiantes,
            $idPeriodo,
            $fecha,
            'AsistenciaController::listarAsistencia'
        );

        if (isset($resultado['error'])) {
            return $resultado['error'];
        }

        return Http::json([
            'seccion_id' => $idSeccion,
            'periodo_id' => $idPeriodo,
            'fecha' => $fecha,
            'alumnos' => $resultado['alumnos'],
        ]);
    }

    /**
     * GET /api/director/asistencia
     */
    public function listarAsistenciaDirector(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $rol = AuthMiddleware::normalizarRol(
            (string) (
                $req['usuario']['Nombre_rol']
                ?? $req['usuario']['rol']
                ?? ''
            )
        );

        if ($rol !== 'direccion') {
            return Http::json([
                'mensaje' => 'Esta consulta está reservada a Dirección.',
            ], 403);
        }

        $query = $req['query'] ?? [];

        $idPeriodo = $this->enteroPositivo(
            $query['periodo_id'] ?? null
        );

        $fecha = $query['fecha'] ?? null;

        $seccionSolicitada = $query['seccion_id'] ?? null;
        $idSeccion = null;

        if ($seccionSolicitada !== null && $seccionSolicitada !== '') {
            $idSeccion = $this->enteroPositivo($seccionSolicitada);

            if ($idSeccion === null) {
                return Http::json([
                    'mensaje' => 'El identificador de sección no es válido.',
                ], 400);
            }
        }

        if (
            $idPeriodo === null
            || !is_string($fecha)
            || !$this->fechaValida($fecha)
        ) {
            return Http::json([
                'mensaje' => 'Período y fecha válida (AAAA-MM-DD) son obligatorios.',
            ], 400);
        }

        $periodo = $this->verificarPeriodoConsulta(
            $idPeriodo,
            $fecha,
            'AsistenciaController::listarAsistenciaDirector'
        );

        if (isset($periodo['error'])) {
            return $periodo['error'];
        }

        $filtros = [
            'id_periodo' => 'eq.' . $idPeriodo,
        ];

        if ($idSeccion !== null) {
            $filtros['id_seccion'] = 'eq.' . $idSeccion;
        }

        $inscripciones = $this->supabase->select(
            'inscripciones',
            'id_estudiante,id_seccion,id_periodo,estado',
            $filtros,
            [
                'order' => 'id_estudiante.asc',
            ]
        );

        if ($inscripciones['error'] !== null) {
            return $this->logAndRespondError(
                'AsistenciaController::listarAsistenciaDirector',
                $inscripciones['error'],
                'No se pudieron consultar las inscripciones.',
                500
            );
        }

        $idsEstudiantes = array_values(array_unique(array_filter(
            array_map(
                static fn (array $row) => $row['id_estudiante'] ?? null,
                is_array($inscripciones['data'])
                    ? $inscripciones['data']
                    : []
            )
        )));

        $resultado = $this->construirListadoAsistencia(
            $idsEstudiantes,
            $idPeriodo,
            $fecha,
            'AsistenciaController::listarAsistenciaDirector'
        );

        if (isset($resultado['error'])) {
            return $resultado['error'];
        }

        return Http::json([
            'seccion_id' => $idSeccion,
            'periodo_id' => $idPeriodo,
            'fecha' => $fecha,
            'alumnos' => $resultado['alumnos'],
        ]);
    }

    /**
     * GET /api/representante/asistencia
     */
    public function listarAsistenciaRepresentante(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $rol = AuthMiddleware::normalizarRol(
            (string) (
                $req['usuario']['Nombre_rol']
                ?? $req['usuario']['rol']
                ?? ''
            )
        );

        if ($rol !== 'representante') {
            return Http::json([
                'mensaje' => 'Esta consulta está reservada a representantes.',
            ], 403);
        }

        $idUsuario = $this->enteroPositivo(
            $req['usuario']['id_usuario'] ?? null
        );

        if ($idUsuario === null) {
            return Http::json([
                'mensaje' => 'No se pudo identificar al representante autenticado.',
            ], 401);
        }

        $query = $req['query'] ?? [];

        $idPeriodo = $this->enteroPositivo(
            $query['periodo_id'] ?? null
        );

        $fecha = $query['fecha'] ?? null;

        if (
            $idPeriodo === null
            || !is_string($fecha)
            || !$this->fechaValida($fecha)
        ) {
            return Http::json([
                'mensaje' => 'Período y fecha válida (AAAA-MM-DD) son obligatorios.',
            ], 400);
        }

        $periodo = $this->verificarPeriodoConsulta(
            $idPeriodo,
            $fecha,
            'AsistenciaController::listarAsistenciaRepresentante'
        );

        if (isset($periodo['error'])) {
            return $periodo['error'];
        }

        $representante = $this->supabase->select(
            'representantes',
            'id_representante',
            [
                'id_usuario' => 'eq.' . $idUsuario,
            ],
            [
                'maybeSingle' => true,
            ]
        );

        if ($representante['error'] !== null) {
            return $this->logAndRespondError(
                'AsistenciaController::listarAsistenciaRepresentante',
                $representante['error'],
                'No se pudo consultar el perfil del representante.',
                500
            );
        }

        if (!is_array($representante['data'])) {
            return Http::json([
                'mensaje' => 'No existe un perfil de representante asociado.',
            ], 403);
        }

        $idRepresentante = (int) $representante['data']['id_representante'];

        $vinculos = $this->supabase->select(
            'estudiante_representante',
            'id_estudiante',
            [
                'id_representante' => 'eq.' . $idRepresentante,
            ]
        );

        if ($vinculos['error'] !== null) {
            return $this->logAndRespondError(
                'AsistenciaController::listarAsistenciaRepresentante',
                $vinculos['error'],
                'No se pudieron consultar los estudiantes vinculados.',
                500
            );
        }

        $idsEstudiantes = array_values(array_unique(array_filter(
            array_map(
                static fn (array $row) => $row['id_estudiante'] ?? null,
                is_array($vinculos['data'])
                    ? $vinculos['data']
                    : []
            )
        )));

        $resultado = $this->construirListadoAsistencia(
            $idsEstudiantes,
            $idPeriodo,
            $fecha,
            'AsistenciaController::listarAsistenciaRepresentante'
        );

        if (isset($resultado['error'])) {
            return $resultado['error'];
        }

        return Http::json([
            'periodo_id' => $idPeriodo,
            'fecha' => $fecha,
            'alumnos' => $resultado['alumnos'],
        ]);
    }

    /**
     * POST /api/docente/asistencia
     */
    public function registrarAsistencia(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];

        $idSeccion = $this->enteroPositivo(
            $body['id_seccion'] ?? null
        );

        $idPeriodo = $this->enteroPositivo(
            $body['id_periodo'] ?? null
        );

        $fecha = $body['fecha'] ?? null;
        $registros = $body['asistencias'] ?? null;

        if (
            $idSeccion === null
            || $idPeriodo === null
            || !is_string($fecha)
            || !$this->fechaValida($fecha)
            || !is_array($registros)
            || $registros === []
        ) {
            return Http::json([
                'mensaje' => 'Sección, período, fecha y lista de asistencias son obligatorios.',
            ], 400);
        }

        if (count($registros) > 200) {
            return Http::json([
                'mensaje' => 'No se pueden registrar más de 200 estudiantes por operación.',
            ], 400);
        }

        $ctx = $this->verificarAsignacion(
            $req,
            $idSeccion,
            $idPeriodo,
            'AsistenciaController::registrarAsistencia'
        );

        if (isset($ctx['error'])) {
            return $ctx['error'];
        }

        $periodo = $this->verificarPeriodo(
            $idPeriodo,
            $fecha,
            'AsistenciaController::registrarAsistencia'
        );

        if (isset($periodo['error'])) {
            return $periodo['error'];
        }

        $idsEstudiantes = [];
        $filas = [];
        $vistos = [];

        foreach ($registros as $registro) {
            if (!is_array($registro)) {
                return Http::json([
                    'mensaje' => 'Cada asistencia debe ser un objeto válido.',
                ], 400);
            }

            $idEstudiante = $this->enteroPositivo(
                $registro['id_estudiante'] ?? null
            );

            $estado = strtoupper(trim(
                (string) ($registro['estado'] ?? '')
            ));

            $observacion = trim(
                (string) ($registro['observacion'] ?? '')
            );

            if (
                $idEstudiante === null
                || !in_array($estado, self::ESTADOS_VALIDOS, true)
            ) {
                return Http::json([
                    'mensaje' => 'Cada estudiante debe tener un ID válido y un estado permitido.',
                ], 400);
            }

            if (isset($vistos[$idEstudiante])) {
                return Http::json([
                    'mensaje' => 'La lista contiene estudiantes duplicados.',
                ], 400);
            }

            if (mb_strlen($observacion) > 2000) {
                return Http::json([
                    'mensaje' => 'La observación no puede superar los 2000 caracteres.',
                ], 400);
            }

            $vistos[$idEstudiante] = true;
            $idsEstudiantes[] = $idEstudiante;

            $filas[] = [
                'id_estudiante' => $idEstudiante,
                'id_seccion' => $idSeccion,
                'id_periodo' => $idPeriodo,
                'id_usuario_registro' => $ctx['id_usuario'],
                'fecha' => $fecha,
                'estado' => $estado,
                'observacion' => $observacion !== ''
                    ? $observacion
                    : null,
            ];
        }

        $inscripciones = $this->supabase->select(
            'inscripciones',
            'id_estudiante',
            [
                'id_estudiante' => [
                    'in' => $idsEstudiantes,
                ],
                'id_seccion' => 'eq.' . $idSeccion,
                'id_periodo' => 'eq.' . $idPeriodo,
                'estado' => 'eq.ACTIVA',
            ]
        );

        if ($inscripciones['error'] !== null) {
            return $this->logAndRespondError(
                'AsistenciaController::registrarAsistencia',
                $inscripciones['error'],
                'No se pudieron verificar las inscripciones.',
                500
            );
        }

        $inscritos = array_map(
            static fn (array $row): string =>
                (string) $row['id_estudiante'],
            is_array($inscripciones['data'])
                ? $inscripciones['data']
                : []
        );

        $noInscritos = array_values(array_diff(
            array_map('strval', $idsEstudiantes),
            $inscritos
        ));

        if ($noInscritos !== []) {
            return Http::json([
                'mensaje' => 'Hay estudiantes que no tienen inscripción activa en esa sección y período.',
                'estudiantes_invalidos' => $noInscritos,
            ], 400);
        }

        $resultado = $this->supabase->insert(
            'asistencia',
            $filas
        );

        if ($resultado['error'] !== null) {
            $codigo = $resultado['data']['code'] ?? null;

            if ($codigo === '23505') {
                return Http::json([
                    'mensaje' => 'Ya existe asistencia para uno o más estudiantes en esa fecha y período, independientemente de la sección.',
                ], 409);
            }

            if (in_array($codigo, ['42501', 'PGRST301'], true)) {
                return Http::json([
                    'mensaje' => 'No tienes permisos para registrar esta asistencia.',
                ], 403);
            }

            return $this->logAndRespondError(
                'AsistenciaController::registrarAsistencia',
                $resultado['error'],
                'No se pudo registrar la asistencia.',
                500
            );
        }

        return Http::json([
            'mensaje' => 'Asistencia registrada correctamente.',
            'cantidad' => count($filas),
            'asistencias' => $resultado['data'] ?? [],
        ], 201);
    }

    /**
     * PUT /api/docente/asistencia/:id
     *
     * Permite corregir únicamente el estado y la observación.
     * No permite modificar registros de períodos inactivos.
     */
    public function actualizarAsistencia(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $idAsistencia = $this->enteroPositivo(
            $req['params']['id'] ?? null
        );

        $body = $req['body'] ?? [];

        if (
            $idAsistencia === null
            || !is_array($body)
            || $body === []
        ) {
            return Http::json([
                'mensaje' => 'Identificador y datos de actualización son obligatorios.',
            ], 400);
        }

        $camposPermitidos = [
            'estado',
            'observacion',
        ];

        if (array_diff(array_keys($body), $camposPermitidos) !== []) {
            return Http::json([
                'mensaje' => 'Solo puedes modificar estado y observación.',
            ], 400);
        }

        $cambios = [];

        if (array_key_exists('estado', $body)) {
            $estado = strtoupper(trim((string) $body['estado']));

            if (!in_array($estado, self::ESTADOS_VALIDOS, true)) {
                return Http::json([
                    'mensaje' => 'El estado de asistencia no es válido.',
                ], 400);
            }

            $cambios['estado'] = $estado;
        }

        if (array_key_exists('observacion', $body)) {
            if (
                $body['observacion'] !== null
                && !is_string($body['observacion'])
            ) {
                return Http::json([
                    'mensaje' => 'La observación debe ser un texto válido.',
                ], 400);
            }

            $observacion = trim(
                (string) ($body['observacion'] ?? '')
            );

            if (mb_strlen($observacion) > 2000) {
                return Http::json([
                    'mensaje' => 'La observación no puede superar los 2000 caracteres.',
                ], 400);
            }

            $cambios['observacion'] = $observacion !== ''
                ? $observacion
                : null;
        }

        if ($cambios === []) {
            return Http::json([
                'mensaje' => 'No se recibieron campos válidos para actualizar.',
            ], 400);
        }

        $actual = $this->supabase->select(
            'asistencia',
            'id_asistencia,id_estudiante,id_seccion,id_periodo,id_usuario_registro,fecha,estado,observacion',
            [
                'id_asistencia' => 'eq.' . $idAsistencia,
            ],
            [
                'maybeSingle' => true,
            ]
        );

        if ($actual['error'] !== null) {
            return $this->logAndRespondError(
                'AsistenciaController::actualizarAsistencia',
                $actual['error'],
                'No se pudo consultar el registro de asistencia.',
                500
            );
        }

        if (!is_array($actual['data'])) {
            return Http::json([
                'mensaje' => 'No se encontró el registro de asistencia.',
            ], 404);
        }

        $registro = $actual['data'];

        $periodo = $this->verificarPeriodo(
            (int) $registro['id_periodo'],
            (string) $registro['fecha'],
            'AsistenciaController::actualizarAsistencia'
        );

        if (isset($periodo['error'])) {
            return $periodo['error'];
        }

        $ctx = $this->verificarAsignacion(
            $req,
            (int) $registro['id_seccion'],
            (int) $registro['id_periodo'],
            'AsistenciaController::actualizarAsistencia'
        );

        if (isset($ctx['error'])) {
            return $ctx['error'];
        }

        $resultado = $this->supabase->update(
            'asistencia',
            $cambios,
            [
                'id_asistencia' => 'eq.' . $idAsistencia,
                'id_seccion' => 'eq.' . $registro['id_seccion'],
                'id_periodo' => 'eq.' . $registro['id_periodo'],
            ]
        );

        if ($resultado['error'] !== null) {
            $codigo = $resultado['data']['code'] ?? null;

            if (in_array($codigo, ['42501', 'PGRST301'], true)) {
                return Http::json([
                    'mensaje' => 'No tienes permisos para actualizar esta asistencia.',
                ], 403);
            }

            return $this->logAndRespondError(
                'AsistenciaController::actualizarAsistencia',
                $resultado['error'],
                'No se pudo actualizar la asistencia.',
                500
            );
        }

        if (empty($resultado['data'])) {
            return Http::json([
                'mensaje' => 'No se pudo actualizar el registro. Verifica los permisos.',
            ], 403);
        }

        return Http::json([
            'mensaje' => 'Asistencia actualizada correctamente.',
            'asistencia' => $resultado['data'][0] ?? null,
        ]);
    }
}
