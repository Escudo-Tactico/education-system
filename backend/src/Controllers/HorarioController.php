<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Http;

/**
 * Controlador de horarios académicos.
 *
 * Las reglas de integridad y concurrencia también están
 * protegidas mediante triggers en PostgreSQL.
 */
final class HorarioController extends BaseController
{
    private const DIAS = [
        'LUNES',
        'MARTES',
        'MIERCOLES',
        'JUEVES',
        'VIERNES',
    ];

    private const CONTEXTO = 'HorarioController';

    /**
     * Normaliza estados booleanos recibidos por HTTP.
     */
    private function normalizarEstado(mixed $valor): ?bool
    {
        if (is_bool($valor)) {
            return $valor;
        }

        if (!is_string($valor) && !is_int($valor)) {
            return null;
        }

        return match (strtolower(trim((string) $valor))) {
            '1', 'true', 'activo', 'activa', 'si', 'yes' => true,
            '0', 'false', 'inactivo', 'inactiva', 'no' => false,
            default => null,
        };
    }

    /**
     * Normaliza horas a HH:MM:SS.
     */
    private function normalizarHora(mixed $valor): ?string
    {
        if (!is_string($valor)) {
            return null;
        }

        $hora = trim($valor);

        if (
            preg_match(
                '/^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/',
                $hora,
                $coincidencias
            ) !== 1
        ) {
            return null;
        }

        $segundos = $coincidencias[3] ?? '00';

        return $coincidencias[1]
            . ':'
            . $coincidencias[2]
            . ':'
            . $segundos;
    }

    /**
     * Normaliza el día de la semana.
     */
    private function normalizarDia(mixed $valor): ?string
    {
        if (!is_string($valor)) {
            return null;
        }

        // Elimina tildes antes de convertir a mayúsculas. strtoupper()
        // solo transforma caracteres ASCII y no convierte por sí sola
        // las vocales acentuadas UTF-8 (por ejemplo, miércoles).
        $dia = strtr(trim($valor), [
            'á' => 'a',
            'é' => 'e',
            'í' => 'i',
            'ó' => 'o',
            'ú' => 'u',
            'Á' => 'A',
            'É' => 'E',
            'Í' => 'I',
            'Ó' => 'O',
            'Ú' => 'U',
        ]);

        $dia = strtoupper($dia);

        return in_array($dia, self::DIAS, true)
            ? $dia
            : null;
    }

    /**
     * Convierte un error de Supabase a texto interno.
     */
    private function detalleError(array $res): string
    {
        $error = $res['error'] ?? null;

        if (is_string($error)) {
            return $error;
        }

        $detalle = json_encode(
            $error ?? $res['data'] ?? [],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        return $detalle !== false
            ? $detalle
            : 'Error no serializable de Supabase.';
    }

    /**
     * Obtiene código PostgreSQL/PostgREST.
     */
    private function codigoError(array $res): ?string
    {
        foreach ([
            $res['data'] ?? null,
            $res['error'] ?? null,
        ] as $fuente) {
            if (is_array($fuente)) {
                if (isset($fuente['code'])) {
                    return strtoupper((string) $fuente['code']);
                }

                continue;
            }

            if (!is_string($fuente)) {
                continue;
            }

            $json = json_decode($fuente, true);

            if (is_array($json) && isset($json['code'])) {
                return strtoupper((string) $json['code']);
            }

            if (
                preg_match(
                    '/\b(PGRST[0-9]{3}|[0-9A-Z]{5})\b/i',
                    $fuente,
                    $m
                ) === 1
            ) {
                return strtoupper($m[1]);
            }
        }

        return null;
    }

    /**
     * Obtiene un registro por identificador.
     */
    private function obtenerUno(
        string $tabla,
        string $columnas,
        string $campoId,
        int $id,
        string $contexto
    ): array {
        $res = $this->supabase->select(
            $tabla,
            $columnas,
            [$campoId => 'eq.' . $id],
            ['maybeSingle' => true]
        );

        if ($res['error'] !== null) {
            return [
                'errorResponse' => $this->logAndRespondError(
                    $contexto,
                    $this->detalleError($res),
                    'No se pudo consultar la información requerida.',
                    500
                ),
            ];
        }

        $registro = $res['data'] ?? null;

        // SupabaseClient::select(..., ['maybeSingle' => true]) convierte
        // una lista vacía en null y una lista con resultados en su primer
        // elemento. Esta normalización también tolera transportes que
        // devuelvan directamente una lista o un arreglo asociativo.
        if (is_array($registro) && array_is_list($registro)) {
            $registro = $registro[0] ?? null;
        }

        if (!is_array($registro) || $registro === []) {
            return [
                'notFound' => true,
            ];
        }

        return [
            'data' => $registro,
        ];
    }

    /**
     * Comprueba que todas las entidades asociadas estén activas.
     */
    private function validarEntidades(
    array &$datos,
    string $contexto
): ?array {
    $consultas = [
        [
            'tabla' => 'asignaciones_docentes',
            'campo' => 'id_asignacion',
            'id' => $datos['id_asignacion'],
            'columnas' => 'id_asignacion,id_docente,id_asignatura,id_seccion,id_periodo,estado',
            'nombre' => 'La asignación docente',
        ],
        [
            'tabla' => 'turnos',
            'campo' => 'id_turno',
            'id' => $datos['id_turno'],
            'columnas' => 'id_turno,nombre_turno,hora_inicio,hora_fin,estado',
            'nombre' => 'El turno',
        ],
    ];

    $registros = [];

    foreach ($consultas as $consulta) {
        $resultado = $this->obtenerUno(
            $consulta['tabla'],
            $consulta['columnas'],
            $consulta['campo'],
            (int) $consulta['id'],
            $contexto
        );

        if (isset($resultado['errorResponse'])) {
            return $resultado['errorResponse'];
        }

        if (!isset($resultado['data'])) {
            return Http::json([
                'mensaje' => $consulta['nombre'] . ' indicada no existe.',
            ], 404);
        }

        $registro = $resultado['data'];

        if (
            $this->normalizarEstado(
                $registro['estado'] ?? false
            ) !== true
        ) {
            return Http::json([
                'mensaje' => $consulta['nombre'] . ' no está activa.',
            ], 409);
        }

        $registros[$consulta['tabla']] = $registro;
    }

    $asignacion = $registros['asignaciones_docentes'];

    $relaciones = [
        [
            'tabla' => 'docentes',
            'campo' => 'id_docente',
            'id' => $asignacion['id_docente'],
            'columnas' => 'id_docente,estado',
            'nombre' => 'El docente',
        ],
        [
            'tabla' => 'asignaturas',
            'campo' => 'id_asignatura',
            'id' => $asignacion['id_asignatura'],
            'columnas' => 'id_asignatura,estado',
            'nombre' => 'La asignatura',
        ],
        [
            'tabla' => 'secciones',
            'campo' => 'id_seccion',
            'id' => $asignacion['id_seccion'],
            'columnas' => 'id_seccion,id_aula,estado',
            'nombre' => 'La sección',
        ],
        [
            'tabla' => 'periodos_academicos',
            'campo' => 'id_periodo',
            'id' => $asignacion['id_periodo'],
            'columnas' => 'id_periodo,fecha_inicio,fecha_fin,estado',
            'nombre' => 'El período académico',
        ],
    ];

    foreach ($relaciones as $relacion) {
        $resultado = $this->obtenerUno(
            $relacion['tabla'],
            $relacion['columnas'],
            $relacion['campo'],
            (int) $relacion['id'],
            $contexto
        );

        if (isset($resultado['errorResponse'])) {
            return $resultado['errorResponse'];
        }

        if (!isset($resultado['data'])) {
            return Http::json([
                'mensaje' => $relacion['nombre'] . ' asociada no existe.',
            ], 404);
        }

        $registro = $resultado['data'];

        if (
            $this->normalizarEstado(
                $registro['estado'] ?? false
            ) !== true
        ) {
            return Http::json([
                'mensaje' => $relacion['nombre'] . ' no está activa.',
            ], 409);
        }

        $registros[$relacion['tabla']] = $registro;
    }

    // El aula se obtiene exclusivamente de la sección.
    $idAula = $this->enteroPositivo(
        $registros['secciones']['id_aula'] ?? null
    );

    if ($idAula === null) {
        return Http::json([
            'mensaje' => 'La sección de la asignación no tiene un aula válida.',
        ], 409);
    }

    $aula = $this->obtenerUno(
        'aulas',
        'id_aula,nombre_aula,estado',
        'id_aula',
        $idAula,
        $contexto
    );

    if (isset($aula['errorResponse'])) {
        return $aula['errorResponse'];
    }

    if (!isset($aula['data'])) {
        return Http::json([
            'mensaje' => 'El aula asignada a la sección no existe.',
        ], 409);
    }

    if (
        $this->normalizarEstado(
            $aula['data']['estado'] ?? false
        ) !== true
    ) {
        return Http::json([
            'mensaje' => 'El aula asignada a la sección no está activa.',
        ], 409);
    }

    // Este valor se utiliza para detectar conflictos de aula.
    $datos['id_aula'] = $idAula;

    $horaInicioTurno = $this->normalizarHora(
        $registros['turnos']['hora_inicio'] ?? null
    );

    $horaFinTurno = $this->normalizarHora(
        $registros['turnos']['hora_fin'] ?? null
    );

    if (
        $horaInicioTurno === null
        || $horaFinTurno === null
        || $datos['hora_inicio'] < $horaInicioTurno
        || $datos['hora_fin'] > $horaFinTurno
    ) {
        return Http::json([
            'mensaje' => 'El horario debe estar comprendido dentro del turno seleccionado.',
        ], 409);
    }

    return null;
}

    /**
     * Comprueba si dos períodos académicos tienen fechas coincidentes.
     *
     * Devuelve null cuando las fechas están incompletas o son inválidas.
     */
    private function periodosSeSolapan(
        array $periodoA,
        array $periodoB
    ): ?bool {
        $fechas = [
            (string) ($periodoA['fecha_inicio'] ?? ''),
            (string) ($periodoA['fecha_fin'] ?? ''),
            (string) ($periodoB['fecha_inicio'] ?? ''),
            (string) ($periodoB['fecha_fin'] ?? ''),
        ];

        foreach ($fechas as $fecha) {
            if (
                preg_match(
                    '/^(\d{4})-(\d{2})-(\d{2})$/',
                    $fecha,
                    $partes
                ) !== 1
                || !checkdate(
                    (int) $partes[2],
                    (int) $partes[3],
                    (int) $partes[1]
                )
            ) {
                return null;
            }
        }

        [$inicioA, $finA, $inicioB, $finB] = $fechas;

        if ($inicioA > $finA || $inicioB > $finB) {
            return null;
        }

        return $inicioA <= $finB && $inicioB <= $finA;
    }

    /**
     * Detecta conflictos preventivos.
     *
     * La validación definitiva contra concurrencia corresponde
     * a los triggers PostgreSQL ya instalados.
     */
    private function validarConflictos(
        array $datos,
        array $asignacionNueva,
        array $periodoNuevo,
        ?int $idExcluir,
        string $contexto
    ): ?array {
        $horariosRes = $this->supabase->select(
            'horarios',
            'id_horario,id_asignacion,id_aula,dia_semana,hora_inicio,hora_fin,estado',
            [
                'dia_semana' => 'eq.' . $datos['dia_semana'],
                'estado' => 'eq.true',
            ]
        );

        if ($horariosRes['error'] !== null) {
            return $this->logAndRespondError(
                $contexto,
                $this->detalleError($horariosRes),
                'No se pudieron comprobar los conflictos de horarios.',
                500
            );
        }

        $horarios = is_array($horariosRes['data'])
            ? $horariosRes['data']
            : [];

        $horarios = array_values(array_filter(
            $horarios,
            static fn (array $horario): bool =>
                $idExcluir === null
                || (int) $horario['id_horario'] !== $idExcluir
        ));

        if ($horarios === []) {
            return null;
        }

        $idsAsignaciones = array_values(array_unique(
            array_filter(array_column($horarios, 'id_asignacion'))
        ));

        $asignacionesRes = $this->supabase->select(
            'asignaciones_docentes',
            'id_asignacion,id_docente,id_seccion,id_periodo,estado',
            [
                'id_asignacion' => [
                    'in' => $idsAsignaciones,
                ],
            ]
        );

        if ($asignacionesRes['error'] !== null) {
            return $this->logAndRespondError(
                $contexto,
                $this->detalleError($asignacionesRes),
                'No se pudieron comprobar las asignaciones existentes.',
                500
            );
        }

        $asignaciones = [];

        foreach (
            is_array($asignacionesRes['data'])
                ? $asignacionesRes['data']
                : []
            as $asignacion
        ) {
            if (isset($asignacion['id_asignacion'])) {
                $asignaciones[
                    (string) $asignacion['id_asignacion']
                ] = $asignacion;
            }
        }

        $idsPeriodos = [];

        foreach ($asignaciones as $asignacion) {
            if (
                $this->normalizarEstado(
                    $asignacion['estado'] ?? false
                ) === true
            ) {
                $idsPeriodos[] = $asignacion['id_periodo'];
            }
        }

        $idsPeriodos = array_values(array_unique($idsPeriodos));

        if ($idsPeriodos === []) {
            return null;
        }

        $periodosRes = $this->supabase->select(
            'periodos_academicos',
            'id_periodo,fecha_inicio,fecha_fin,estado',
            [
                'id_periodo' => [
                    'in' => $idsPeriodos,
                ],
            ]
        );

        if ($periodosRes['error'] !== null) {
            return $this->logAndRespondError(
                $contexto,
                $this->detalleError($periodosRes),
                'No se pudieron comprobar los períodos académicos.',
                500
            );
        }

        $periodos = [];

        foreach (
            is_array($periodosRes['data'])
                ? $periodosRes['data']
                : []
            as $periodo
        ) {
            $periodos[(string) $periodo['id_periodo']] = $periodo;
        }

        foreach ($horarios as $horario) {
            $asignacionExistente = $asignaciones[
                (string) $horario['id_asignacion']
            ] ?? null;

            if ($asignacionExistente === null) {
                return $this->logAndRespondError(
                    $contexto,
                    'No se encontró la asignación docente de un horario activo.',
                    'No se pudieron validar las asignaciones de los horarios existentes.',
                    500
                );
            }

            if (
                $this->normalizarEstado(
                    $asignacionExistente['estado'] ?? false
                ) !== true
            ) {
                continue;
            }

            $periodoExistente = $periodos[
                (string) $asignacionExistente['id_periodo']
            ] ?? null;

            if ($periodoExistente === null) {
                return $this->logAndRespondError(
                    $contexto,
                    'No se encontró el período académico de una asignación con horario activo.',
                    'No se pudieron validar los períodos académicos de los horarios existentes.',
                    500
                );
            }

            if (
                $this->normalizarEstado(
                    $periodoExistente['estado'] ?? false
                ) !== true
            ) {
                continue;
            }

            $periodosSolapados = $this->periodosSeSolapan(
                $periodoNuevo,
                $periodoExistente
            );

            if ($periodosSolapados === null) {
                return $this->logAndRespondError(
                    $contexto,
                    'Uno de los períodos académicos tiene fechas incompletas o inválidas.',
                    'No se pudieron validar las fechas de los períodos académicos.',
                    500
                );
            }

            if (!$periodosSolapados) {
                continue;
            }

            // Los intervalos se interpretan como [inicio, fin): dos clases
            // contiguas (09:00-10:00 y 10:00-11:00) no se solapan.
            // Las horas ya están normalizadas a HH:MM:SS, por lo que la
            // comparación lexicográfica conserva el orden cronológico.
            $horasSeSolapan = (
                $datos['hora_inicio'] < $horario['hora_fin']
                && $horario['hora_inicio'] < $datos['hora_fin']
            );

            if (!$horasSeSolapan) {
                continue;
            }

            $mismoDocente = (
                (int) $asignacionNueva['id_docente']
                === (int) $asignacionExistente['id_docente']
            );

            $mismaSeccion = (
                (int) $asignacionNueva['id_seccion']
                === (int) $asignacionExistente['id_seccion']
            );

            $mismaAula = (
                (int) $datos['id_aula']
                === (int) $horario['id_aula']
            );

            if ($mismoDocente) {
                return Http::json([
                    'mensaje' => 'El docente ya tiene otro horario asignado en ese intervalo.',
                    'conflicto' => 'DOCENTE',
                    'id_horario_conflictivo' => $horario['id_horario'],
                ], 409);
            }

            if ($mismaSeccion) {
                return Http::json([
                    'mensaje' => 'La sección ya tiene otra clase en ese intervalo.',
                    'conflicto' => 'SECCION',
                    'id_horario_conflictivo' => $horario['id_horario'],
                ], 409);
            }

            if ($mismaAula) {
                return Http::json([
                    'mensaje' => 'El aula ya está ocupada en ese intervalo.',
                    'conflicto' => 'AULA',
                    'id_horario_conflictivo' => $horario['id_horario'],
                ], 409);
            }
        }

        return null;
    }

    /**
     * Consulta una tabla y construye un índice por identificador.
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
                    'in' => array_values(array_unique($ids)),
                ],
            ]
        );

        if ($res['error'] !== null) {
            return $res;
        }

        $indice = [];

        foreach (
            is_array($res['data'])
                ? $res['data']
                : []
            as $registro
        ) {
            if (isset($registro[$campoId])) {
                $indice[(string) $registro[$campoId]] = $registro;
            }
        }

        return [
            'data' => $indice,
            'error' => null,
        ];
    }

    /**
     * Lista horarios con información académica relacionada.
     */
    public function listarHorarios(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $query = is_array($req['query'] ?? null)
            ? $req['query']
            : $_GET;

        $filtros = [];

        foreach ([
            'id_asignacion',
            'id_aula',
            'id_turno',
        ] as $campo) {
            if (!isset($query[$campo]) || $query[$campo] === '') {
                continue;
            }

            $id = $this->enteroPositivo($query[$campo]);

            if ($id === null) {
                return Http::json([
                    'mensaje' => "El filtro {$campo} debe ser un entero positivo.",
                ], 400);
            }

            $filtros[$campo] = 'eq.' . $id;
        }

        // Los filtros académicos se resuelven antes de consultar horarios,
        // para que el límite de 200 no descarte coincidencias posteriores.
        $filtrosAsignacion = [];

        if (isset($query['id_asignacion']) && $query['id_asignacion'] !== '') {
            $filtrosAsignacion['id_asignacion'] = $filtros['id_asignacion'];
            unset($filtros['id_asignacion']);
        }

        foreach ([
            'id_docente',
            'id_asignatura',
            'id_seccion',
            'id_periodo',
        ] as $campo) {
            if (!isset($query[$campo]) || $query[$campo] === '') {
                continue;
            }

            $id = $this->enteroPositivo($query[$campo]);

            if ($id === null) {
                return Http::json([
                    'mensaje' => "El filtro {$campo} debe ser un entero positivo.",
                ], 400);
            }

            $filtrosAsignacion[$campo] = 'eq.' . $id;
        }

        if ($filtrosAsignacion !== []) {
            $asignacionesFiltradas = $this->supabase->select(
                'asignaciones_docentes',
                'id_asignacion',
                $filtrosAsignacion
            );

            if ($asignacionesFiltradas['error'] !== null) {
                return $this->logAndRespondError(
                    self::CONTEXTO . '::listarHorarios',
                    $this->detalleError($asignacionesFiltradas),
                    'No se pudieron aplicar los filtros académicos.',
                    500
                );
            }

            $idsAsignacionesFiltradas = array_values(array_unique(array_filter(
                array_column(
                    is_array($asignacionesFiltradas['data'])
                        ? $asignacionesFiltradas['data']
                        : [],
                    'id_asignacion'
                ),
                static fn ($id): bool => $id !== null
            )));

            if ($idsAsignacionesFiltradas === []) {
                return Http::json(['horarios' => []], 200);
            }

            $filtros['id_asignacion'] = [
                'in' => $idsAsignacionesFiltradas,
            ];
        }

        if (isset($query['dia_semana'])) {
            $dia = $this->normalizarDia($query['dia_semana']);

            if ($dia === null) {
                return Http::json([
                    'mensaje' => 'El día de la semana no es válido.',
                ], 400);
            }

            $filtros['dia_semana'] = 'eq.' . $dia;
        }

        if (array_key_exists('estado', $query)) {
            $estado = $this->normalizarEstado($query['estado']);

            if ($estado === null) {
                return Http::json([
                    'mensaje' => 'El filtro estado debe ser verdadero o falso.',
                ], 400);
            }

            $filtros['estado'] = 'eq.' . ($estado ? 'true' : 'false');
        }

        $res = $this->supabase->select(
            'horarios',
            'id_horario,id_asignacion,id_aula,id_turno,dia_semana,hora_inicio,hora_fin,estado',
            $filtros,
            [
                'order' => 'dia_semana.asc,hora_inicio.asc',
                'limit' => 200,
            ]
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                self::CONTEXTO . '::listarHorarios',
                $this->detalleError($res),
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

        $idsAsignaciones = array_values(array_unique(
            array_column($horarios, 'id_asignacion')
        ));

        $idsAulas = array_values(array_unique(
            array_column($horarios, 'id_aula')
        ));

        $idsTurnos = array_values(array_unique(
            array_column($horarios, 'id_turno')
        ));

        $asignaciones = $this->consultarIndice(
            'asignaciones_docentes',
            'id_asignacion,id_docente,id_asignatura,id_seccion,id_periodo,es_docente_guia,estado',
            'id_asignacion',
            $idsAsignaciones,
            self::CONTEXTO . '::listarHorarios'
        );

        $aulas = $this->consultarIndice(
            'aulas',
            'id_aula,nombre_aula,descripcion,estado',
            'id_aula',
            $idsAulas,
            self::CONTEXTO . '::listarHorarios'
        );

        $turnos = $this->consultarIndice(
            'turnos',
            'id_turno,nombre_turno,hora_inicio,hora_fin,estado',
            'id_turno',
            $idsTurnos,
            self::CONTEXTO . '::listarHorarios'
        );

        foreach ([$asignaciones, $aulas, $turnos] as $consulta) {
            if ($consulta['error'] !== null) {
                return $this->logAndRespondError(
                    self::CONTEXTO . '::listarHorarios',
                    $this->detalleError($consulta),
                    'No se pudieron completar los datos de los horarios.',
                    500
                );
            }
        }

        $mapaAsignaciones = $asignaciones['data'];

        $idsDocentes = [];
        $idsAsignaturas = [];
        $idsSecciones = [];
        $idsPeriodos = [];

        foreach ($mapaAsignaciones as $asignacion) {
            $idsDocentes[] = $asignacion['id_docente'];
            $idsAsignaturas[] = $asignacion['id_asignatura'];
            $idsSecciones[] = $asignacion['id_seccion'];
            $idsPeriodos[] = $asignacion['id_periodo'];
        }

        $docentes = $this->consultarIndice(
            'docentes',
            'id_docente,nombres,apellidos,estado',
            'id_docente',
            $idsDocentes,
            self::CONTEXTO . '::listarHorarios'
        );

        $asignaturas = $this->consultarIndice(
            'asignaturas',
            'id_asignatura,nombre_asignatura,estado',
            'id_asignatura',
            $idsAsignaturas,
            self::CONTEXTO . '::listarHorarios'
        );

        $secciones = $this->consultarIndice(
            'secciones',
            'id_seccion,nombre_seccion,id_grado,id_aula,estado',
            'id_seccion',
            $idsSecciones,
            self::CONTEXTO . '::listarHorarios'
        );

        $periodos = $this->consultarIndice(
            'periodos_academicos',
            'id_periodo,nombre_periodo,fecha_inicio,fecha_fin,estado',
            'id_periodo',
            $idsPeriodos,
            self::CONTEXTO . '::listarHorarios'
        );

        foreach ([$docentes, $asignaturas, $secciones, $periodos] as $consulta) {
            if ($consulta['error'] !== null) {
                return $this->logAndRespondError(
                    self::CONTEXTO . '::listarHorarios',
                    $this->detalleError($consulta),
                    'No se pudieron completar los datos académicos de los horarios.',
                    500
                );
            }
        }

        $idsGrados = [];

        foreach ($secciones['data'] as $seccion) {
            if (!empty($seccion['id_grado'])) {
                $idsGrados[] = $seccion['id_grado'];
            }
        }

        $grados = $this->consultarIndice(
            'grados',
            'id_grado,nombre_grado,estado',
            'id_grado',
            $idsGrados,
            self::CONTEXTO . '::listarHorarios'
        );

        if ($grados['error'] !== null) {
            return $this->logAndRespondError(
                self::CONTEXTO . '::listarHorarios',
                $this->detalleError($grados),
                'No se pudieron consultar los grados.',
                500
            );
        }

        $resultado = [];

        foreach ($horarios as $horario) {
            $asignacion = $mapaAsignaciones[
                (string) $horario['id_asignacion']
            ] ?? null;

            if ($asignacion === null) {
                continue;
            }

            $idSeccion = (string) $asignacion['id_seccion'];

            $seccion = $secciones['data'][$idSeccion] ?? null;

            $horario['asignacion'] = $asignacion;

            $horario['docente'] = $docentes['data'][
                (string) $asignacion['id_docente']
            ] ?? null;

            $horario['asignatura'] = $asignaturas['data'][
                (string) $asignacion['id_asignatura']
            ] ?? null;

            $horario['seccion'] = $seccion;

            $horario['grado'] = $seccion !== null
                ? (
                    $grados['data'][
                        (string) ($seccion['id_grado'] ?? '')
                    ] ?? null
                )
                : null;

            $horario['periodo'] = $periodos['data'][
                (string) $asignacion['id_periodo']
            ] ?? null;

            $horario['aula'] = $aulas['data'][
                (string) $horario['id_aula']
            ] ?? null;

            $horario['turno'] = $turnos['data'][
                (string) $horario['id_turno']
            ] ?? null;

            $resultado[] = $horario;
        }

        return Http::json([
            'horarios' => $resultado,
        ], 200);
    }

    /**
     * Crea un horario.
     */
    public function crearHorario(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];

        if (!is_array($body)) {
            return Http::json([
                'mensaje' => 'Los datos del horario no son válidos.',
            ], 400);
        }

        if (array_key_exists('id_aula', $body)) {
        return Http::json([
        'mensaje' => 'El aula no se selecciona en el horario. Se utiliza automáticamente el aula asignada a la sección.',
        ], 400);
        }

        $idAsignacion = $this->enteroPositivo(
            $body['id_asignacion'] ?? null
        );

        $idTurno = $this->enteroPositivo(
            $body['id_turno'] ?? null
        );

        $dia = $this->normalizarDia(
            $body['dia_semana'] ?? null
        );

        $horaInicio = $this->normalizarHora(
            $body['hora_inicio'] ?? null
        );

        $horaFin = $this->normalizarHora(
            $body['hora_fin'] ?? null
        );

        $estado = $this->normalizarEstado(
            $body['estado'] ?? true
        );

        if (
            $idAsignacion === null
            || $idTurno === null
            || $dia === null
            || $horaInicio === null
            || $horaFin === null
            || $estado === null
        ) {
            return Http::json([
                'mensaje' => 'Asignación, turno, día, horas y estado deben contener valores válidos.',
            ], 400);
        }

        if ($horaFin <= $horaInicio) {
            return Http::json([
                'mensaje' => 'La hora final debe ser posterior a la hora inicial.',
            ], 400);
        }

        $datos = [
            'id_asignacion' => $idAsignacion,
            'id_turno' => $idTurno,
            'dia_semana' => $dia,
            'hora_inicio' => $horaInicio,
            'hora_fin' => $horaFin,
            'estado' => $estado,
        ];

        if ($estado) {
            $validacion = $this->validarEntidades(
                $datos,
                self::CONTEXTO . '::crearHorario'
            );

            if ($validacion !== null) {
                return $validacion;
            }

            $asignacion = $this->obtenerUno(
                'asignaciones_docentes',
                'id_asignacion,id_docente,id_asignatura,id_seccion,id_periodo,estado',
                'id_asignacion',
                $idAsignacion,
                self::CONTEXTO . '::crearHorario'
            );

            if (isset($asignacion['errorResponse'])) {
                return $asignacion['errorResponse'];
            }

            $periodo = $this->obtenerUno(
                'periodos_academicos',
                'id_periodo,fecha_inicio,fecha_fin,estado',
                'id_periodo',
                (int) $asignacion['data']['id_periodo'],
                self::CONTEXTO . '::crearHorario'
            );

            if (isset($periodo['errorResponse'])) {
                return $periodo['errorResponse'];
            }

            $conflicto = $this->validarConflictos(
                $datos,
                $asignacion['data'],
                $periodo['data'],
                null,
                self::CONTEXTO . '::crearHorario'
            );

            if ($conflicto !== null) {
                return $conflicto;
            }
        }

        $res = $this->supabase->insert(
            'horarios',
            $datos,
            true
        );

        if ($res['error'] !== null) {
            return $this->responderErrorOperacion(
                'crearHorario',
                $res,
                'No se pudo registrar el horario.'
            );
        }

        $horario = $res['data'];

        if (is_array($horario) && array_is_list($horario)) {
            $horario = $horario[0] ?? null;
        }

        if (!is_array($horario)) {
            return Http::json([
                'mensaje' => 'El horario se registró, pero no se pudo recuperar su información.',
            ], 500);
        }

        return Http::json([
            'mensaje' => 'Horario registrado correctamente.',
            'horario' => $horario,
        ], 201);
    }

    /**
     * Actualiza un horario existente.
     */
    public function actualizarHorario(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $id = $this->enteroPositivo(
            $req['params']['id'] ?? null
        );

        $body = $req['body'] ?? [];

        if ($id === null || !is_array($body) || $body === []) {
            return Http::json([
                'mensaje' => 'El identificador y los datos del horario son obligatorios.',
            ], 400);
        }

        $permitidos = [
            'id_asignacion',

            'id_turno',
            'dia_semana',
            'hora_inicio',
            'hora_fin',
            'estado',
        ];

        if (array_diff(array_keys($body), $permitidos) !== []) {
            return Http::json([
                'mensaje' => 'La petición contiene campos no permitidos.',
            ], 400);
        }

        $actual = $this->obtenerUno(
            'horarios',
            'id_horario,id_asignacion,id_aula,id_turno,dia_semana,hora_inicio,hora_fin,estado',
            'id_horario',
            $id,
            self::CONTEXTO . '::actualizarHorario'
        );

        if (isset($actual['errorResponse'])) {
            return $actual['errorResponse'];
        }

        if (!isset($actual['data'])) {
            return Http::json([
                'mensaje' => 'El horario indicado no existe.',
            ], 404);
        }

        $registro = $actual['data'];
        $datos = $registro;

        foreach ([
    'id_asignacion',
    'id_turno',
    ] as $campo) {
            if (!array_key_exists($campo, $body)) {
                continue;
            }

            $valor = $this->enteroPositivo($body[$campo]);

            if ($valor === null) {
                return Http::json([
                    'mensaje' => "El campo {$campo} debe ser un entero positivo.",
                ], 400);
            }

            $datos[$campo] = $valor;
        }

        if (array_key_exists('dia_semana', $body)) {
            $dia = $this->normalizarDia($body['dia_semana']);

            if ($dia === null) {
                return Http::json([
                    'mensaje' => 'El día de la semana no es válido.',
                ], 400);
            }

            $datos['dia_semana'] = $dia;
        }

        foreach (['hora_inicio', 'hora_fin'] as $campo) {
            if (!array_key_exists($campo, $body)) {
                continue;
            }

            $hora = $this->normalizarHora($body[$campo]);

            if ($hora === null) {
                return Http::json([
                    'mensaje' => "El campo {$campo} no contiene una hora válida.",
                ], 400);
            }

            $datos[$campo] = $hora;
        }

        if (array_key_exists('estado', $body)) {
            $estado = $this->normalizarEstado($body['estado']);

            if ($estado === null) {
                return Http::json([
                    'mensaje' => 'El estado debe ser verdadero o falso.',
                ], 400);
            }

            $datos['estado'] = $estado;
        }

        if ($datos['hora_fin'] <= $datos['hora_inicio']) {
            return Http::json([
                'mensaje' => 'La hora final debe ser posterior a la hora inicial.',
            ], 400);
        }

        $cambios = [];

        foreach ($permitidos as $campo) {
            if (!array_key_exists($campo, $body)) {
                continue;
            }

            if ($campo === 'estado') {
                $estadoAnterior = $this->normalizarEstado(
                    $registro['estado'] ?? null
                );

                if ($estadoAnterior === null) {
                    return Http::json([
                        'mensaje' => 'El estado almacenado del horario no es válido.',
                    ], 409);
                }

                if ($datos['estado'] !== $estadoAnterior) {
                    $cambios[$campo] = $datos[$campo];
                }

                continue;
            }

            if ((string) $datos[$campo] !== (string) $registro[$campo]) {
                $cambios[$campo] = $datos[$campo];
            }
        }

        if ($cambios === []) {
            return Http::json([
                'mensaje' => 'No se detectaron cambios en el horario.',
            ], 400);
        }

        $estadoHorario = $this->normalizarEstado(
            $datos['estado'] ?? null
        );

        if ($estadoHorario === null) {
            return Http::json([
                'mensaje' => 'El estado actual del horario no es válido.',
            ], 409);
        }

        $datos['estado'] = $estadoHorario;

        if ($estadoHorario) {
            $validacion = $this->validarEntidades(
                $datos,
                self::CONTEXTO . '::actualizarHorario'
            );

            if ($validacion !== null) {
                return $validacion;
            }

            $asignacion = $this->obtenerUno(
                'asignaciones_docentes',
                'id_asignacion,id_docente,id_asignatura,id_seccion,id_periodo,estado',
                'id_asignacion',
                (int) $datos['id_asignacion'],
                self::CONTEXTO . '::actualizarHorario'
            );

            if (isset($asignacion['errorResponse'])) {
                return $asignacion['errorResponse'];
            }

            $periodo = $this->obtenerUno(
                'periodos_academicos',
                'id_periodo,fecha_inicio,fecha_fin,estado',
                'id_periodo',
                (int) $asignacion['data']['id_periodo'],
                self::CONTEXTO . '::actualizarHorario'
            );

            if (isset($periodo['errorResponse'])) {
                return $periodo['errorResponse'];
            }

            $conflicto = $this->validarConflictos(
                $datos,
                $asignacion['data'],
                $periodo['data'],
                $id,
                self::CONTEXTO . '::actualizarHorario'
            );

            if ($conflicto !== null) {
                return $conflicto;
            }
        }

        $res = $this->supabase->update(
            'horarios',
            $cambios,
            ['id_horario' => 'eq.' . $id],
            true
        );

        if ($res['error'] !== null) {
            return $this->responderErrorOperacion(
                'actualizarHorario',
                $res,
                'No se pudo actualizar el horario.'
            );
        }

        $horario = $res['data'];

        if (is_array($horario) && array_is_list($horario)) {
            $horario = $horario[0] ?? null;
        }

        if (!is_array($horario)) {
            return Http::json([
                'mensaje' => 'El horario no existe o ya no está disponible.',
            ], 404);
        }

        return Http::json([
            'mensaje' => 'Horario actualizado correctamente.',
            'horario' => $horario,
        ], 200);
    }

    /**
     * Activa o desactiva un horario.
     */
    public function cambiarEstadoHorario(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $id = $this->enteroPositivo(
            $req['params']['id'] ?? null
        );

        $body = $req['body'] ?? [];

        if (
            $id === null
            || !is_array($body)
            || !array_key_exists('estado', $body)
            || array_diff(array_keys($body), ['estado']) !== []
        ) {
            return Http::json([
                'mensaje' => 'Se requiere un identificador y únicamente el nuevo estado.',
            ], 400);
        }

        $estado = $this->normalizarEstado($body['estado']);

        if ($estado === null) {
            return Http::json([
                'mensaje' => 'El estado debe ser verdadero o falso.',
            ], 400);
        }

        return $this->actualizarHorario([
            'params' => [
                'id' => $id,
            ],
            'body' => [
                'estado' => $estado,
            ],
        ]);
    }

    /**
     * Traduce errores de integridad de PostgreSQL.
     */
    private function responderErrorOperacion(
        string $metodo,
        array $res,
        string $mensaje
    ): array {
        $codigo = $this->codigoError($res);

        if (in_array($codigo, ['23P01', '23505'], true)) {
            return $this->logAndRespondError(
                self::CONTEXTO . '::' . $metodo,
                "PostgreSQL {$codigo}: " . $this->detalleError($res),
                'El horario genera un conflicto con otro horario existente.',
                409
            );
        }

        if ($codigo === '23514') {
            return $this->logAndRespondError(
                self::CONTEXTO . '::' . $metodo,
                "PostgreSQL {$codigo}: " . $this->detalleError($res),
                'El horario incumple una regla de integridad académica.',
                409
            );
        }

        if ($codigo === '23503') {
            return Http::json([
                'mensaje' => 'Una de las asignaciones, aulas o turnos indicados ya no existe.',
            ], 409);
        }

        if ($codigo === 'PGRST116') {
            return Http::json([
                'mensaje' => 'El horario no existe o ya no está disponible.',
            ], 404);
        }

        return $this->logAndRespondError(
            self::CONTEXTO . '::' . $metodo,
            $this->detalleError($res),
            $mensaje,
            (int) ($res['status'] ?? 500)
        );
    }
}
