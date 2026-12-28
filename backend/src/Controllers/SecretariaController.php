<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Http;
use App\Middlewares\AuthMiddleware;
use App\Security\PasswordHasher;

/**
 * Controlador de Secretaría:
 * estudiantes, representantes, secciones, inscripciones,
 * documentos, horarios y reportes.
 */
final class SecretariaController extends BaseController
{
   private const ESTADOS_INSCRIPCION = [
    'ACTIVA',
    'INACTIVA',
];

    private const TIPOS_REPORTE_VALIDOS = [
        'academico',
        'conductual',
        'asistencia',
        'administrativo',
        'general',
    ];

    private function normalizarEstadoBool(mixed $valor): ?bool
    {
        if (is_bool($valor)) {
            return $valor;
        }

        if (is_int($valor)) {
            return match ($valor) {
                1 => true,
                0 => false,
                default => null,
            };
        }

        if (!is_string($valor)) {
            return null;
        }

        $texto = strtolower(trim($valor));

        if (in_array($texto, ['1', 'true', 'activo', 'activa', 'si', 'yes'], true)) {
            return true;
        }

        if (in_array($texto, ['0', 'false', 'inactivo', 'inactiva', 'no'], true)) {
            return false;
        }

        return null;
    }

    private function normalizarCapacidadSeccion(mixed $valor): ?int
    {
        if (is_int($valor)) {
            return $valor >= 0 && $valor <= 30 ? $valor : null;
        }

        if (
            !is_string($valor)
            || !preg_match('/^(0|[1-9]\d*)$/', trim($valor))
        ) {
            return null;
        }

        $capacidad = (int) trim($valor);

        return $capacidad >= 0 && $capacidad <= 30
            ? $capacidad
            : null;
    }

    /**
     * Extrae el SQLSTATE, la restricción y la columna del error de PostgREST.
     * PostgREST no siempre incluye constraint/column como propiedades; por eso
     * también se inspeccionan message, details y hint cuando están disponibles.
     *
     * @return array{codigo:?string, restriccion:?string, columna:?string, texto:string}
     */
    private function codigoErrorSeccion(array $res): array
    {
        $fuentes = [];
        $pendientes = [$res['error'] ?? ($res['data'] ?? null)];

        while ($pendientes !== []) {
            $fuente = array_pop($pendientes);

            if (is_array($fuente)) {
                foreach (['code', 'constraint', 'constraint_name', 'column', 'column_name', 'message', 'details', 'hint'] as $clave) {
                    if (isset($fuente[$clave]) && (is_string($fuente[$clave]) || is_numeric($fuente[$clave]))) {
                        $fuentes[] = (string) $fuente[$clave];
                    }
                }

                foreach ($fuente as $valor) {
                    if (is_array($valor)) {
                        $pendientes[] = $valor;
                    } elseif (is_string($valor)) {
                        $json = json_decode($valor, true);
                        if (is_array($json)) {
                            $pendientes[] = $json;
                        } else {
                            $fuentes[] = $valor;
                        }
                    }
                }

                continue;
            }

            if (is_string($fuente)) {
                $json = json_decode($fuente, true);
                if (is_array($json)) {
                    $pendientes[] = $json;
                } else {
                    $fuentes[] = $fuente;
                }
            }
        }

        $texto = implode(' ', array_unique($fuentes));
        $codigo = null;
        $restriccion = null;
        $columna = null;

        if (preg_match('/\b(23505|23514|23503|23502)\b/', $texto, $coincidencia)) {
            $codigo = $coincidencia[1];
        }

        if (preg_match('/\b(?:constraint|constraint_name)\s*[=:]\s*["\']?([a-zA-Z0-9_]+)["\']?/i', $texto, $coincidencia)) {
            $restriccion = $coincidencia[1];
        }

        $restriccionesConocidas = [
            'uq_secciones_aula_exclusiva',
            'ck_seccion_aula_activa',
            'fk_secciones_aula',
            'Secciones_id_grado_fkey',
            'ck_secciones_capacidad_no_menor_que_activas',
            'ck_aula_sin_secciones_asignadas',
            'ck_entidad_sin_asignaciones_activas',
        ];

        if ($restriccion === null) {
            foreach ($restriccionesConocidas as $nombre) {
                if (stripos($texto, $nombre) !== false) {
                    $restriccion = $nombre;
                    break;
                }
            }
        }

        if (preg_match('/\b(?:column|column_name)\s*[=:]\s*["\']?([a-zA-Z0-9_]+)["\']?/i', $texto, $coincidencia)) {
            $columna = $coincidencia[1];
        } elseif (preg_match('/\bcolumn\s+["\']?([a-zA-Z0-9_]+)["\']?\s+.*\bnull/i', $texto, $coincidencia)) {
            $columna = $coincidencia[1];
        }

        return [
            'codigo' => $codigo,
            'restriccion' => $restriccion,
            'columna' => $columna,
            'texto' => $texto,
        ];
    }

    private function responderErrorSeccion(
        string $contexto,
        array $res,
        string $mensaje
    ): array {
        $detalle = $this->codigoErrorSeccion($res);
        $codigo = $detalle['codigo'];
        $restriccion = $detalle['restriccion'];
        $columna = $detalle['columna'];

        if ($restriccion === 'uq_secciones_aula_exclusiva') {
            return Http::json([
                'mensaje' => 'El aula seleccionada ya está asignada a otra sección. Selecciona un aula libre.',
            ], 409);
        }

        if ($codigo === '23505') {
            return Http::json([
                'mensaje' => 'La operación genera un registro duplicado. Verifica los datos e inténtalo nuevamente.',
            ], 409);
        }

        if ($restriccion === 'ck_seccion_aula_activa') {
            return Http::json([
                'mensaje' => 'No se puede asignar una sección a un aula inactiva. Selecciona un aula activa.',
            ], 409);
        }

        if ($restriccion === 'ck_secciones_capacidad_no_menor_que_activas') {
            return Http::json([
                'mensaje' => 'No se puede reducir la capacidad por debajo de la cantidad de inscripciones activas.',
            ], 409);
        }

        if ($restriccion === 'ck_aula_sin_secciones_asignadas') {
            return Http::json([
                'mensaje' => 'No se puede desactivar un aula mientras esté asignada a una sección. Primero asigna otra aula libre y activa.',
            ], 409);
        }

        if ($restriccion === 'ck_entidad_sin_asignaciones_activas') {
            return Http::json([
                'mensaje' => 'No se puede desactivar la sección porque todavía tiene asignaciones docentes activas.',
            ], 409);
        }

        if ($restriccion === 'fk_secciones_aula') {
            return Http::json([
                'mensaje' => 'El aula indicada no existe. Selecciona un aula válida.',
            ], 400);
        }

        if ($restriccion === 'Secciones_id_grado_fkey') {
            return Http::json([
                'mensaje' => 'El grado indicado no existe. Selecciona un grado válido.',
            ], 400);
        }

        if ($codigo === '23502' && ($columna === 'id_aula' || stripos($detalle['texto'], 'id_aula') !== false)) {
            return Http::json([
                'mensaje' => 'Toda sección debe tener un aula asignada.',
            ], 400);
        }

        if ($codigo === '23503') {
            return Http::json([
                'mensaje' => 'El grado o el aula indicados no existen. Verifica los datos seleccionados.',
            ], 400);
        }

        if ($codigo === '23502') {
            return Http::json([
                'mensaje' => 'Falta un dato obligatorio para registrar o actualizar la sección.',
            ], 400);
        }

        if ($codigo === '23514') {
            return Http::json([
                'mensaje' => 'La operación no cumple una regla de integridad de la sección. Verifica el aula, el estado y la capacidad.',
            ], 409);
        }

        return $this->logAndRespondError(
            $contexto,
            $res['error'] ?? 'Error desconocido al guardar la sección.',
            'No se pudo completar la operación de la sección por un error interno.',
            500
        );
    }

    private function normalizarEstadoInscripcion(mixed $valor): ?string
    {
        $texto = strtoupper(trim((string) $valor));

        if ($texto === 'ACTIVO') {
            $texto = 'ACTIVA';
        }

        if ($texto === 'INACTIVO') {
            $texto = 'INACTIVA';
        }

        return in_array($texto, self::ESTADOS_INSCRIPCION, true)
            ? $texto
            : null;
    }

    public function listarEstudiantes(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'estudiantes',
            'id_estudiante,cedula_escolar,nombres,apellidos,fecha_nacimiento,sexo,direccion,estado',
            [],
            ['order' => 'id_estudiante.desc']
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'SecretariaController::listarEstudiantes',
                $res['error'],
                'No se pudieron consultar los estudiantes.',
                500
            );
        }

        return Http::json([
            'estudiantes' => $res['data'] ?? [],
        ], 200);
    }

    public function registrarEstudiante(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];

        $cedulaEscolar = trim((string) ($body['cedula_escolar'] ?? ''));
        $nombres = trim((string) ($body['nombres'] ?? ''));
        $apellidos = trim((string) ($body['apellidos'] ?? ''));
        $fechaNacimiento = trim((string) ($body['fecha_nacimiento'] ?? ''));

        $estado = $this->normalizarEstadoBool($body['estado'] ?? true);

        if (
            $cedulaEscolar === ''
            || $nombres === ''
            || $apellidos === ''
            || $fechaNacimiento === ''
        ) {
            return Http::json([
                'mensaje' => 'Cédula escolar, nombres, apellidos y fecha de nacimiento son obligatorios.',
            ], 400);
        }

        if (preg_match('/^-\s*\d/', $cedulaEscolar) === 1) {
            return Http::json([
                'mensaje' => 'La cédula escolar no puede ser negativa.',
            ], 400);
        }

        if (!$this->fechaValida($fechaNacimiento)) {
            return Http::json([
                'mensaje' => 'La fecha de nacimiento debe tener formato válido (YYYY-MM-DD).',
            ], 400);
        }

        if ($estado === null) {
            return Http::json([
                'mensaje' => 'El estado debe ser activo o inactivo.',
            ], 400);
        }

        $res = $this->supabase->insert('estudiantes', [
            'cedula_escolar' => $cedulaEscolar,
            'nombres' => $nombres,
            'apellidos' => $apellidos,
            'fecha_nacimiento' => $fechaNacimiento,
            'sexo' => isset($body['sexo'])
                ? trim((string) $body['sexo'])
                : null,
            'direccion' => isset($body['direccion'])
                ? trim((string) $body['direccion'])
                : null,
            'estado' => $estado,
        ], true);

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'SecretariaController::registrarEstudiante',
                $res['error'],
                'No se pudo registrar al estudiante.',
                400
            );
        }

        return Http::json([
            'mensaje' => 'Estudiante registrado correctamente.',
            'estudiante' => $res['data'],
        ], 201);
    }

    public function actualizarEstudiante(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $id = $this->enteroPositivo($req['params']['id'] ?? null);

        if ($id === null) {
            return Http::json([
                'mensaje' => 'ID de estudiante inválido.',
            ], 400);
        }

        $body = $req['body'] ?? [];
        $campos = [];

        foreach (
            ['cedula_escolar', 'nombres', 'apellidos', 'sexo', 'direccion']
            as $campo
        ) {
            if (array_key_exists($campo, $body) && $body[$campo] !== null) {
                $valor = trim((string) $body[$campo]);

                if (
                    $campo === 'cedula_escolar'
                    && preg_match('/^-\s*\d/', $valor) === 1
                ) {
                    return Http::json([
                        'mensaje' => 'La cédula escolar no puede ser negativa.',
                    ], 400);
                }

                if (
                    in_array($campo, ['cedula_escolar', 'nombres', 'apellidos'], true)
                    && $valor === ''
                ) {
                    return Http::json([
                        'mensaje' => "El campo {$campo} no puede estar vacío.",
                    ], 400);
                }

                $campos[$campo] = $valor;
            }
        }

        if (
            array_key_exists('fecha_nacimiento', $body)
            && $body['fecha_nacimiento'] !== null
        ) {
            $fecha = trim((string) $body['fecha_nacimiento']);

            if (!$this->fechaValida($fecha)) {
                return Http::json([
                    'mensaje' => 'La fecha de nacimiento debe tener formato válido (YYYY-MM-DD).',
                ], 400);
            }

            $campos['fecha_nacimiento'] = $fecha;
        }

        if (array_key_exists('estado', $body) && $body['estado'] !== null) {
            $estado = $this->normalizarEstadoBool($body['estado']);

            if ($estado === null) {
                return Http::json([
                    'mensaje' => 'El estado debe ser activo o inactivo.',
                ], 400);
            }

            $campos['estado'] = $estado;
        }

        if ($campos === []) {
            return Http::json([
                'mensaje' => 'No se enviaron campos válidos para actualizar.',
            ], 400);
        }

        $res = $this->supabase->update(
            'estudiantes',
            $campos,
            ['id_estudiante' => "eq.{$id}"],
            true
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'SecretariaController::actualizarEstudiante',
                $res['error'],
                'No se pudo actualizar el estudiante.',
                400
            );
        }

        return Http::json([
            'mensaje' => 'Estudiante actualizado correctamente.',
            'estudiante' => $res['data'],
        ], 200);
    }

    public function listarSecciones(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'secciones',
            'id_seccion,id_grado,nombre_seccion,capacidad,id_aula,estado',
            [],
            ['order' => 'id_seccion.asc']
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'SecretariaController::listarSecciones',
                $res['error'],
                'No se pudieron consultar las secciones.',
                500
            );
        }

        return Http::json([
            'secciones' => $res['data'] ?? [],
        ], 200);
    }

 public function crearSeccion(array $req): array
{
    if ($err = $this->asegurarDb()) {
        return $err;
    }

    $body = $req['body'] ?? [];

    if (!is_array($body)) {
        return Http::json([
            'mensaje' => 'Los datos de la sección no son válidos.',
        ], 400);
    }

    $idGrado = $this->enteroPositivo($body['id_grado'] ?? null);
    $idAula = $this->enteroPositivo($body['id_aula'] ?? null);

    $nombreSeccion = isset($body['nombre_seccion'])
        && is_string($body['nombre_seccion'])
        ? trim($body['nombre_seccion'])
        : '';

    if (!array_key_exists('capacidad', $body)) {
        return Http::json([
            'mensaje' => 'La capacidad de la sección es obligatoria y debe estar entre 0 y 30.',
        ], 400);
    }

    $capacidad = $this->normalizarCapacidadSeccion(
        $body['capacidad']
    );

    $estado = $this->normalizarEstadoBool($body['estado'] ?? true);

    if (
        $idGrado === null
        || $idAula === null
        || $nombreSeccion === ''
        || $capacidad === null
    ) {
        return Http::json([
            'mensaje' => 'Grado, aula, nombre de sección y una capacidad entre 0 y 30 son obligatorios.',
        ], 400);
    }

    if ($estado === null) {
        return Http::json([
            'mensaje' => 'El estado debe ser activo o inactivo.',
        ], 400);
    }

    $payload = [
        'id_grado' => $idGrado,
        'id_aula' => $idAula,
        'nombre_seccion' => $nombreSeccion,
        'capacidad' => $capacidad,
        'estado' => $estado,
    ];

    $res = $this->supabase->insert(
        'secciones',
        $payload,
        true
    );

    if ($res['error'] !== null) {
        return $this->responderErrorSeccion(
            'SecretariaController::crearSeccion',
            $res,
            'No se pudo registrar la sección. Comprueba que el aula exista, esté activa y no esté asignada a otra sección.'
        );
    }

    return Http::json([
        'mensaje' => 'Sección registrada correctamente.',
        'seccion' => $res['data'],
    ], 201);
}

public function actualizarSeccion(array $req): array
{
    if ($err = $this->asegurarDb()) {
        return $err;
    }

    $id = $this->enteroPositivo(
        $req['params']['id'] ?? null
    );

    if ($id === null) {
        return Http::json([
            'mensaje' => 'ID de sección inválido.',
        ], 400);
    }

    $body = $req['body'] ?? [];

    if (!is_array($body) || $body === []) {
        return Http::json([
            'mensaje' => 'Los datos de actualización de la sección no son válidos.',
        ], 400);
    }

    $camposPermitidos = [
        'id_grado',
        'capacidad',
        'id_aula',
        'nombre_seccion',
        'estado',
    ];

    if (array_diff(array_keys($body), $camposPermitidos) !== []) {
        return Http::json([
            'mensaje' => 'La petición contiene campos no permitidos.',
        ], 400);
    }

    $campos = [];

    /*
     * Identificadores que deben ser enteros positivos.
     */
    foreach (['id_grado', 'id_aula'] as $campo) {
        if (!array_key_exists($campo, $body)) {
            continue;
        }

        if (
            $campo === 'id_aula'
            && ($body[$campo] === null || $body[$campo] === '')
        ) {
            return Http::json([
                'mensaje' => 'No se puede quitar el aula de una sección. Debes asignar otra aula disponible.',
            ], 400);
        }

        if ($body[$campo] === null || $body[$campo] === '') {
            return Http::json([
                'mensaje' => "El campo {$campo} no puede estar vacío.",
            ], 400);
        }

        $valor = $this->enteroPositivo($body[$campo]);

        if ($valor === null) {
            return Http::json([
                'mensaje' => "El campo {$campo} debe ser un entero positivo.",
            ], 400);
        }

        $campos[$campo] = $valor;
    }

    /*
     * Capacidad: admite 0 a 30.
     * El valor 0 representa capacidad ilimitada.
     */
    if (array_key_exists('capacidad', $body)) {
        $capacidad = $this->normalizarCapacidadSeccion(
            $body['capacidad']
        );

        if ($capacidad === null) {
            return Http::json([
                'mensaje' => 'La capacidad debe ser un número entero entre 0 y 30. El valor 0 representa capacidad ilimitada.',
            ], 400);
        }

        $campos['capacidad'] = $capacidad;
    }

    if (array_key_exists('nombre_seccion', $body)) {
        if (!is_string($body['nombre_seccion'])) {
            return Http::json([
                'mensaje' => 'El nombre de la sección debe ser una cadena de texto.',
            ], 400);
        }

        $nombre = trim($body['nombre_seccion']);

        if ($nombre === '') {
            return Http::json([
                'mensaje' => 'El nombre de la sección no puede estar vacío.',
            ], 400);
        }

        $campos['nombre_seccion'] = $nombre;
    }

    if (array_key_exists('estado', $body)) {
        $estado = $this->normalizarEstadoBool($body['estado']);

        if ($estado === null) {
            return Http::json([
                'mensaje' => 'El estado debe ser activo o inactivo.',
            ], 400);
        }

        $campos['estado'] = $estado;
    }

    if ($campos === []) {
        return Http::json([
            'mensaje' => 'No se enviaron campos válidos para actualizar.',
        ], 400);
    }

    $res = $this->supabase->update(
        'secciones',
        $campos,
        ['id_seccion' => "eq.{$id}"],
        true
    );

    if ($res['error'] !== null) {
        return $this->responderErrorSeccion(
            'SecretariaController::actualizarSeccion',
            $res,
            'No se pudo actualizar la sección. Comprueba que el aula nueva exista, esté activa y esté libre, y que la capacidad no sea inferior a las inscripciones activas.'
        );
    }

    if (empty($res['data'])) {
        return Http::json([
            'mensaje' => 'No se encontró la sección que se desea actualizar.',
        ], 404);
    }

    return Http::json([
        'mensaje' => 'Sección actualizada correctamente. Los horarios conservarán automáticamente el aula asignada a la sección.',
        'seccion' => $res['data'],
    ], 200);
}
    public function listarInscripciones(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'inscripciones',
            'id_inscripcion,id_estudiante,id_periodo,id_grado,id_seccion,fecha_inscripcion,estado',
            [],
            ['order' => 'id_inscripcion.desc']
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'SecretariaController::listarInscripciones',
                $res['error'],
                'No se pudieron consultar las inscripciones.',
                500
            );
        }

        return Http::json([
            'inscripciones' => $res['data'] ?? [],
        ], 200);
    }

    public function registrarInscripcion(array $req): array
{
    if ($err = $this->asegurarDb()) {
        return $err;
    }

    $body = $req['body'] ?? [];

    $idEstudiante = $this->enteroPositivo($body['id_estudiante'] ?? null);
    $idPeriodo = $this->enteroPositivo($body['id_periodo'] ?? null);
    $idGrado = $this->enteroPositivo($body['id_grado'] ?? null);
    $idSeccion = $this->enteroPositivo($body['id_seccion'] ?? null);

    $fechaInscripcion = trim(
        (string) ($body['fecha_inscripcion'] ?? gmdate('Y-m-d'))
    );

    $estado = $this->normalizarEstadoInscripcion(
        $body['estado'] ?? 'ACTIVA'
    );

    if (
        $idEstudiante === null
        || $idPeriodo === null
        || $idGrado === null
        || $idSeccion === null
    ) {
        return Http::json([
            'mensaje' => 'Selecciona estudiante, período, grado y sección válidos.',
        ], 400);
    }

    if (!$this->fechaValida($fechaInscripcion)) {
        return Http::json([
            'mensaje' => 'La fecha de inscripción debe tener formato válido (YYYY-MM-DD).',
        ], 400);
    }

    if ($estado === null) {
        return Http::json([
            'mensaje' => 'Estado de inscripción inválido. Solo se permite ACTIVA o INACTIVA.',
        ], 400);
    }

    // Ambas modalidades deben comprobar que la sección exista
    // y pertenezca al grado indicado.
    //
    // Solo una inscripción ACTIVA debe comprobar duplicidad
    // y capacidad disponible.
    $validarDisponibilidad = $estado === 'ACTIVA';

    if (
        $errorRegla = $this->validarReglasInscripcion(
            $idEstudiante,
            $idPeriodo,
            $idGrado,
            $idSeccion,
            null,
            $validarDisponibilidad
        )
    ) {
        return $errorRegla;
    }

    $res = $this->supabase->insert('inscripciones', [
        'id_estudiante' => $idEstudiante,
        'id_periodo' => $idPeriodo,
        'id_grado' => $idGrado,
        'id_seccion' => $idSeccion,
        'fecha_inscripcion' => $fechaInscripcion,
        'estado' => $estado,
    ], true);

    if ($res['error'] !== null) {
        return $this->logAndRespondError(
            'SecretariaController::registrarInscripcion',
            $res['error'],
            'No se pudo registrar la inscripción.',
            400
        );
    }

    if (empty($res['data'])) {
        return Http::json([
            'mensaje' => 'No se pudo confirmar el registro de la inscripción.',
        ], 500);
    }

    return Http::json([
        'mensaje' => 'Inscripción registrada correctamente.',
        'inscripcion' => $res['data'],
    ], 201);
}

    public function actualizarInscripcion(array $req): array
{
    if ($err = $this->asegurarDb()) {
        return $err;
    }

    $id = $this->enteroPositivo($req['params']['id'] ?? null);

    if ($id === null) {
        return Http::json([
            'mensaje' => 'ID de inscripción inválido.',
        ], 400);
    }

    $actualRes = $this->supabase->select(
        'inscripciones',
        'id_inscripcion,id_estudiante,id_periodo,id_grado,id_seccion,fecha_inscripcion,estado',
        ['id_inscripcion' => "eq.{$id}"],
        ['maybeSingle' => true]
    );

    if ($actualRes['error'] !== null) {
        return $this->logAndRespondError(
            'SecretariaController::actualizarInscripcion',
            $actualRes['error'],
            'No se pudo consultar la inscripción.',
            500
        );
    }

    $actual = $actualRes['data'] ?? null;

    if (!is_array($actual)) {
        return Http::json([
            'mensaje' => 'La inscripción indicada no existe.',
        ], 404);
    }

    $body = $req['body'] ?? [];
    $campos = [];

    foreach (
        ['id_estudiante', 'id_periodo', 'id_grado', 'id_seccion']
        as $campoInt
    ) {
        if (
            array_key_exists($campoInt, $body)
            && $body[$campoInt] !== null
        ) {
            $val = $this->enteroPositivo($body[$campoInt]);

            if ($val === null) {
                return Http::json([
                    'mensaje' => "El campo {$campoInt} debe ser un entero positivo.",
                ], 400);
            }

            $campos[$campoInt] = $val;
        }
    }

    if (
        array_key_exists('fecha_inscripcion', $body)
        && $body['fecha_inscripcion'] !== null
    ) {
        $fecha = trim((string) $body['fecha_inscripcion']);

        if (!$this->fechaValida($fecha)) {
            return Http::json([
                'mensaje' => 'La fecha de inscripción debe tener formato válido (YYYY-MM-DD).',
            ], 400);
        }

        $campos['fecha_inscripcion'] = $fecha;
    }

    if (
        array_key_exists('estado', $body)
        && $body['estado'] !== null
    ) {
        $estado = $this->normalizarEstadoInscripcion($body['estado']);

        if ($estado === null) {
            return Http::json([
                'mensaje' => 'Estado de inscripción inválido. Solo se permite ACTIVA o INACTIVA.',
            ], 400);
        }

        $campos['estado'] = $estado;
    }

    if ($campos === []) {
        return Http::json([
            'mensaje' => 'No se enviaron campos válidos para actualizar.',
        ], 400);
    }

    $idEstudiante = (int) (
        $campos['id_estudiante']
        ?? $actual['id_estudiante']
    );

    $idPeriodo = (int) (
        $campos['id_periodo']
        ?? $actual['id_periodo']
    );

    $idGrado = (int) (
        $campos['id_grado']
        ?? $actual['id_grado']
    );

    $idSeccion = (int) (
        $campos['id_seccion']
        ?? $actual['id_seccion']
    );

    $estadoActual = $this->normalizarEstadoInscripcion(
        $actual['estado'] ?? null
    );

    $estadoDestino = $campos['estado'] ?? $estadoActual;

    if ($estadoActual === null || $estadoDestino === null) {
        return Http::json([
            'mensaje' => 'La inscripción tiene un estado no válido. No se puede actualizar.',
        ], 409);
    }

    // Determinar si cambió algún dato que afecta la ubicación
    // académica de la inscripción.
    $camposUbicacion = [
        'id_estudiante',
        'id_periodo',
        'id_grado',
        'id_seccion',
    ];

    $cambioUbicacion = false;

    foreach ($camposUbicacion as $campo) {
        if (
            array_key_exists($campo, $campos)
            && (int) $campos[$campo] !== (int) $actual[$campo]
        ) {
            $cambioUbicacion = true;
            break;
        }
    }

    $cambioEstado = $estadoDestino !== $estadoActual;

    // Comprobar integridad de sección/grado cuando cambia
    // la ubicación académica.
    //
    // Comprobar duplicidad y capacidad únicamente cuando:
    // - se activa una inscripción inactiva;
    // - se cambia la ubicación de una inscripción activa.
    //
    // No se comprueba capacidad al desactivar ni al cambiar
    // exclusivamente la fecha.
    $validarIntegridad = $cambioUbicacion;

    $validarDisponibilidad = (
        $estadoDestino === 'ACTIVA'
        && (
            $cambioEstado
            || $cambioUbicacion
        )
    );

    if ($validarIntegridad || $validarDisponibilidad) {
        if (
            $errorRegla = $this->validarReglasInscripcion(
                $idEstudiante,
                $idPeriodo,
                $idGrado,
                $idSeccion,
                $id,
                $validarDisponibilidad
            )
        ) {
            return $errorRegla;
        }
    }

    $res = $this->supabase->update(
        'inscripciones',
        $campos,
        ['id_inscripcion' => "eq.{$id}"],
        true
    );

    if ($res['error'] !== null) {
        return $this->logAndRespondError(
            'SecretariaController::actualizarInscripcion',
            $res['error'],
            'No se pudo actualizar la inscripción.',
            400
        );
    }

    if (empty($res['data'])) {
        return Http::json([
            'mensaje' => 'La inscripción no pudo actualizarse o dejó de existir.',
        ], 404);
    }

    return Http::json([
        'mensaje' => 'Inscripción actualizada correctamente.',
        'inscripcion' => $res['data'],
    ], 200);
}

    public function listarDocumentos(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'documentos',
            'id_documento,nombre_documento,descripcion,obligatorio,estado',
            [],
            ['order' => 'id_documento.asc']
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'SecretariaController::listarDocumentos',
                $res['error'],
                'No se pudieron consultar los documentos.',
                500
            );
        }

        return Http::json([
            'documentos' => $res['data'] ?? [],
        ], 200);
    }

    public function listarRecaudosPorInscripcion(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $idInscripcion = $this->enteroPositivo(
            $req['params']['id'] ?? null
        );

        if ($idInscripcion === null) {
            return Http::json([
                'mensaje' => 'ID de inscripción inválido.',
            ], 400);
        }

        $res = $this->supabase->select(
            'inscripcion_documentos',
            '*',
            ['id_inscripcion' => "eq.{$idInscripcion}"]
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'SecretariaController::listarRecaudosPorInscripcion',
                $res['error'],
                'No se pudieron consultar los recaudos de la inscripción.',
                500
            );
        }

        return Http::json([
            'recaudos' => $res['data'] ?? [],
        ], 200);
    }

    public function guardarDocumento(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];

        // Flujo 1: registro de catálogo en documentos.
        if (!empty($body['nombre_documento'])) {
            $estado = $this->normalizarEstadoBool(
                $body['estado'] ?? true
            );

            if ($estado === null) {
                return Http::json([
                    'mensaje' => 'El estado debe ser activo o inactivo.',
                ], 400);
            }

            $res = $this->supabase->insert('documentos', [
                'nombre_documento' => trim((string) $body['nombre_documento']),
                'descripcion' => (string) ($body['descripcion'] ?? ''),
                'obligatorio' => (bool) ($body['obligatorio'] ?? false),
                'estado' => $estado,
            ], true);

            if ($res['error'] !== null) {
                return $this->logAndRespondError(
                    'SecretariaController::guardarDocumento',
                    $res['error'],
                    'No se pudo guardar el documento.',
                    400
                );
            }

            return Http::json([
                'mensaje' => 'Documento guardado correctamente.',
                'documento' => $res['data'],
            ], 201);
        }

        // Flujo 2: checklist de recaudos consignados por inscripción.
        $idInscripcion = $this->enteroPositivo(
            $body['id_inscripcion'] ?? null
        );

        $recaudos = $body['recaudos'] ?? null;

        if (
            $idInscripcion !== null
            && is_array($recaudos)
            && count($recaudos) > 0
        ) {
            $filas = [];

            foreach ($recaudos as $item) {
                if (!is_array($item)) {
                    return Http::json([
                        'mensaje' => 'Formato inválido en la lista de recaudos.',
                    ], 400);
                }

                $idDocumento = $this->enteroPositivo(
                    $item['id_documento'] ?? null
                );

                $entregado = array_key_exists('entregado', $item)
                    ? filter_var($item['entregado'], FILTER_VALIDATE_BOOLEAN)
                    : strtolower(trim((string) ($item['estado'] ?? ''))) === 'entregado';

                $fechaEntrega = $item['fecha_entrega'] ?? null;

                if ($idDocumento === null) {
                    return Http::json([
                        'mensaje' => 'Cada recaudo debe indicar un id_documento válido.',
                    ], 400);
                }

                if (
                    $entregado
                    && ($fechaEntrega === null || $fechaEntrega === '')
                ) {
                    return Http::json([
                        'mensaje' => 'Cada recaudo entregado debe indicar su fecha de entrega.',
                    ], 400);
                }

                if (
                    $fechaEntrega !== null
                    && $fechaEntrega !== ''
                    && !$this->fechaValida((string) $fechaEntrega)
                ) {
                    return Http::json([
                        'mensaje' => 'La fecha de entrega debe tener formato válido (YYYY-MM-DD).',
                    ], 400);
                }

                $filas[] = [
                    'id_inscripcion' => $idInscripcion,
                    'id_documento' => $idDocumento,
                    'entregado' => $entregado,
                    'fecha_entrega' => $entregado ? $fechaEntrega : null,
                    'ruta_archivo' => null,
                    'observacion' => (string) (
                        $item['observacion'] ?? ($body['observacion'] ?? '')
                    ),
                ];
            }

            $res = $this->supabase->insert(
                'inscripcion_documentos',
                $filas
            );

            if ($res['error'] !== null) {
                return $this->logAndRespondError(
                    'SecretariaController::guardarDocumento',
                    $res['error'],
                    'No se pudo guardar el checklist de recaudos.',
                    400
                );
            }

            return Http::json([
                'mensaje' => 'Checklist de recaudos guardado correctamente.',
                'recaudos' => $res['data'] ?? $filas,
            ], 201);
        }

        return Http::json([
            'mensaje' => 'El nombre del documento o la lista de recaudos de inscripción son obligatorios.',
        ], 400);
    }

    /**
     * Comprueba que una ruta pertenece a la inscripción indicada
     * y cumple el formato de los archivos generados por el sistema.
     *
     * Formato:
     * ID_INSCRIPCION/32_CARACTERES_HEXADECIMALES.pdf|jpg|png
     */
    private function validarRutaArchivoRecaudo(
        int $idInscripcion,
        mixed $ruta
    ): bool {
        if (
            $idInscripcion <= 0
            || !is_string($ruta)
            || $ruta === ''
            || $ruta !== trim($ruta)
        ) {
            return false;
        }

        $patron = '/\A'
            . preg_quote((string) $idInscripcion, '/')
            . '\/[a-f0-9]{32}\.(?:pdf|jpg|png)'
            . '\z/i';

        return preg_match($patron, $ruta) === 1;
    }

    private const BUCKET_DOCUMENTOS = 'documentos-escolares';

    private ?string $archivoPendientesStorage = null;

    public function setArchivoPendientesStorage(string $ruta): void
    {
        $this->archivoPendientesStorage = $ruta;
    }

    private function obtenerArchivoPendientesStorage(): string
    {
        if ($this->archivoPendientesStorage !== null && $this->archivoPendientesStorage !== '') {
            return $this->archivoPendientesStorage;
        }
        return dirname(__DIR__, 2) . '/storage/eliminaciones_pendientes.json';
    }

    /**
     * @return array<string, array{bucket: string, ruta: string, origen: string, intentos: int, ultimo_error: string, fecha_registro: string, ultimo_intento: string}>
     */
    private function leerEliminacionesPendientes(): array
    {
        $archivo = $this->obtenerArchivoPendientesStorage();
        if (!is_file($archivo) || !is_readable($archivo)) {
            return [];
        }
        $contenido = file_get_contents($archivo);
        if ($contenido === false || trim($contenido) === '') {
            return [];
        }
        $datos = json_decode($contenido, true);
        return is_array($datos) ? $datos : [];
    }

    /**
     * @param array<string, array<string, mixed>> $pendientes
     */
    private function guardarEliminacionesPendientes(array $pendientes): bool
    {
        $archivo = $this->obtenerArchivoPendientesStorage();
        $directorio = dirname($archivo);
        if (!is_dir($directorio) && !@mkdir($directorio, 0775, true) && !is_dir($directorio)) {
            error_log('[SecretariaController::guardarEliminacionesPendientes] No se pudo crear directorio de seguimiento de Storage.');
            return false;
        }

        $json = json_encode($pendientes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return false;
        }

        return file_put_contents($archivo, $json, LOCK_EX) !== false;
    }

    private function registrarEliminacionPendiente(
        string $bucket,
        string $ruta,
        string $origen,
        string $errorDetalle = ''
    ): void {
        $clave = $bucket . ':' . $ruta;
        $ahora = gmdate('c');
        $pendientes = $this->leerEliminacionesPendientes();
        $actual = $pendientes[$clave] ?? null;

        $pendientes[$clave] = [
            'bucket' => $bucket,
            'ruta' => $ruta,
            'origen' => $origen,
            'intentos' => is_array($actual) ? ((int) ($actual['intentos'] ?? 0) + 1) : 1,
            'ultimo_error' => substr(trim($errorDetalle), 0, 240),
            'fecha_registro' => is_array($actual) ? (string) ($actual['fecha_registro'] ?? $ahora) : $ahora,
            'ultimo_intento' => $ahora,
        ];

        if (!$this->guardarEliminacionesPendientes($pendientes)) {
            error_log(
                '[SecretariaController::registrarEliminacionPendiente] '
                . 'No se pudo persistir eliminación pendiente para '
                . $bucket . '/' . $ruta
            );
        }
    }

    private function eliminarDePendientes(string $bucket, string $ruta): void
    {
        $clave = $bucket . ':' . $ruta;
        $pendientes = $this->leerEliminacionesPendientes();
        if (!isset($pendientes[$clave])) {
            return;
        }
        unset($pendientes[$clave]);
        $this->guardarEliminacionesPendientes($pendientes);
    }

    public function listarEliminacionesPendientes(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $pendientes = array_values($this->leerEliminacionesPendientes());
        return Http::json([
            'pendientes' => $pendientes,
            'total' => count($pendientes),
        ], 200);
    }

    public function reintentarEliminacionesPendientes(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $pendientes = $this->leerEliminacionesPendientes();
        if ($pendientes === []) {
            return Http::json([
                'mensaje' => 'No hay eliminaciones pendientes de Storage.',
                'eliminados' => 0,
                'pendientes' => 0,
                'errores' => [],
            ], 200);
        }

        $eliminados = 0;
        $errores = [];
        $ahora = gmdate('c');

        foreach ($pendientes as $clave => $item) {
            $bucket = (string) ($item['bucket'] ?? self::BUCKET_DOCUMENTOS);
            $ruta = (string) ($item['ruta'] ?? '');

            if ($ruta === '' || str_contains($ruta, '..') || str_starts_with($ruta, '/')) {
                $errores[] = ['ruta' => $ruta, 'error' => 'Ruta inválida en cola de pendientes.'];
                continue;
            }

            $res = $this->supabase->deleteStorageObject($bucket, $ruta);
            $status = (int) ($res['status'] ?? 0);

            if ((($res['error'] ?? null) === null && $status >= 200 && $status < 300) || $status === 404) {
                unset($pendientes[$clave]);
                $eliminados++;
                continue;
            }

            $detalleError = substr(trim((string) ($res['error'] ?? "HTTP {$status}")), 0, 240);
            $pendientes[$clave]['intentos'] = (int) ($item['intentos'] ?? 0) + 1;
            $pendientes[$clave]['ultimo_intento'] = $ahora;
            $pendientes[$clave]['ultimo_error'] = $detalleError;
            $errores[] = ['ruta' => $ruta, 'error' => $detalleError];
        }

        $this->guardarEliminacionesPendientes($pendientes);

        return Http::json([
            'mensaje' => 'Reintento de eliminaciones pendientes completado.',
            'eliminados' => $eliminados,
            'pendientes' => count($pendientes),
            'errores' => $errores,
        ], 200);
    }

    /**
     * Adjunta o reemplaza un archivo de un recaudo existente.
     *
     * :id corresponde a id_inscripcion.
     * :idRecaudo corresponde a id_inscripcion_documento.
     *
     * El archivo debe enviarse en multipart/form-data
     * utilizando el campo "archivo".
     */
    public function subirArchivoRecaudo(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $idInscripcionRuta = $this->enteroPositivo(
            $req['params']['id'] ?? null
        );

        $idRecaudo = $this->enteroPositivo(
            $req['params']['idRecaudo'] ?? null
        );

        if ($idInscripcionRuta === null || $idRecaudo === null) {
            return Http::json([
                'mensaje' => 'Los identificadores de inscripción y recaudo no son válidos.',
            ], 400);
        }

        $archivo = $req['files']['archivo'] ?? null;

        if (!is_array($archivo)) {
            return Http::json([
                'mensaje' => 'Debes adjuntar un archivo.',
            ], 400);
        }

        $errorCarga = (int) ($archivo['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($errorCarga !== UPLOAD_ERR_OK) {
            $estadoHttp = in_array(
                $errorCarga,
                [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE],
                true
            ) ? 413 : 400;

            return Http::json([
                'mensaje' => $estadoHttp === 413
                    ? 'El archivo supera el tamaño permitido.'
                    : 'No se pudo recibir el archivo correctamente.',
            ], $estadoHttp);
        }

        $temporal = (string) ($archivo['tmp_name'] ?? '');

        if (
            $temporal === ''
            || !is_file($temporal)
            || !is_readable($temporal)
        ) {
            return Http::json([
                'mensaje' => 'El archivo recibido no es válido.',
            ], 400);
        }

        if (
            PHP_SAPI !== 'cli'
            && !is_uploaded_file($temporal)
        ) {
            return Http::json([
                'mensaje' => 'El archivo no procede de una carga HTTP válida.',
            ], 400);
        }

        $tamano = filesize($temporal);
        $limite = 15 * 1024 * 1024;

        if ($tamano === false || $tamano <= 0) {
            return Http::json([
                'mensaje' => 'El archivo está vacío o no se pudo leer.',
            ], 400);
        }

        if ($tamano > $limite) {
            return Http::json([
                'mensaje' => 'El archivo no puede superar los 15 MB.',
            ], 413);
        }

        if (!class_exists(\finfo::class)) {
            return Http::json([
                'mensaje' => 'El servidor no tiene habilitada la validación MIME.',
            ], 503);
        }

        try {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($temporal);
        } catch (\Throwable $e) {
            return $this->logAndRespondError(
                'SecretariaController::subirArchivoRecaudo',
                $e->getMessage(),
                'No se pudo validar el tipo de archivo.',
                500
            );
        }

        $extensiones = [
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
        ];

        if (!is_string($mime) || !isset($extensiones[$mime])) {
            return Http::json([
                'mensaje' => 'Solo se permiten archivos PDF, JPEG y PNG.',
            ], 415);
        }

        // Consultar el recaudo mediante el JWT del usuario.
        $consulta = $this->supabase->select(
            'inscripcion_documentos',
            'id_inscripcion_documento,id_inscripcion,id_documento,ruta_archivo',
            [
                'id_inscripcion_documento' => "eq.{$idRecaudo}",
            ],
            ['limit' => 1]
        );

        if ($consulta['error'] !== null) {
            return $this->logAndRespondError(
                'SecretariaController::subirArchivoRecaudo',
                $consulta['error'],
                'No se pudo consultar el recaudo.',
                500
            );
        }

        $recaudos = $consulta['data'] ?? [];

        $recaudo = is_array($recaudos) && isset($recaudos[0])
            ? $recaudos[0]
            : null;

        if (!is_array($recaudo)) {
            return Http::json([
                'mensaje' => 'El recaudo indicado no existe.',
            ], 404);
        }

        $idInscripcion = $this->enteroPositivo(
            $recaudo['id_inscripcion'] ?? null
        );

        if ($idInscripcion === null) {
            return Http::json([
                'mensaje' => 'El recaudo no tiene una inscripción válida.',
            ], 409);
        }

        if ($idInscripcion !== $idInscripcionRuta) {
            return Http::json([
                'mensaje' => 'El recaudo no pertenece a la inscripción indicada.',
            ], 404);
        }

        $rutaAnterior = $recaudo['ruta_archivo'] ?? null;

        if (
            $rutaAnterior !== null
            && $rutaAnterior !== ''
            && !$this->validarRutaArchivoRecaudo(
                $idInscripcion,
                $rutaAnterior
            )
        ) {
            return Http::json([
                'mensaje' => 'La ruta del archivo anterior no es válida. No se realizará el reemplazo.',
            ], 409);
        }

        $contenido = file_get_contents($temporal);

        if ($contenido === false || $contenido === '') {
            return Http::json([
                'mensaje' => 'No se pudo leer el contenido del archivo.',
            ], 400);
        }

        try {
            $nombreArchivo = bin2hex(random_bytes(16))
                . '.'
                . $extensiones[$mime];
        } catch (\Throwable $e) {
            return $this->logAndRespondError(
                'SecretariaController::subirArchivoRecaudo',
                $e->getMessage(),
                'No se pudo generar el nombre del archivo.',
                500
            );
        }

        $rutaNueva = $idInscripcion . '/' . $nombreArchivo;

        // Cargar el archivo nuevo sin sobrescribir objetos existentes.
        $carga = $this->supabase->uploadStorageObject(
            'documentos-escolares',
            $rutaNueva,
            $contenido,
            $mime,
            false
        );

        if ($carga['error'] !== null) {
            return $this->logAndRespondError(
                'SecretariaController::subirArchivoRecaudo',
                $carga['error'],
                'No se pudo cargar el archivo en Storage.',
                502
            );
        }

        // Asociar el nuevo archivo al recaudo.
        $actualizacion = $this->supabase->update(
            'inscripcion_documentos',
            [
                'ruta_archivo' => $rutaNueva,
            ],
            [
                'id_inscripcion_documento' => "eq.{$idRecaudo}",
                'id_inscripcion' => "eq.{$idInscripcion}",
            ],
            true
        );

        if (
            $actualizacion['error'] !== null
            || empty($actualizacion['data'])
        ) {
            // Si falla la asociación, eliminar únicamente el archivo nuevo.
            $reversion = $this->supabase->deleteStorageObject(
                'documentos-escolares',
                $rutaNueva
            );

            if ($reversion['error'] !== null) {
                $this->registrarEliminacionPendiente(
                    'documentos-escolares',
                    $rutaNueva,
                    'subirArchivoRecaudo:reversion_nueva',
                    (string) $reversion['error']
                );
                error_log(
                    '[SecretariaController::subirArchivoRecaudo] '
                    . 'No se pudo revertir la carga nueva: '
                    . $reversion['error']
                );
            }

            return $this->logAndRespondError(
                'SecretariaController::subirArchivoRecaudo',
                $actualizacion['error']
                    ?? 'La actualización no devolvió registros.',
                'El archivo se recibió, pero no se pudo asociar al recaudo.',
                500
            );
        }

        // La referencia nueva ya está guardada. Se puede retirar la anterior.
        $archivoAnteriorEliminado = true;

        if (
            is_string($rutaAnterior)
            && $rutaAnterior !== ''
            && $rutaAnterior !== $rutaNueva
        ) {
            $eliminacionAnterior = $this->supabase->deleteStorageObject(
                'documentos-escolares',
                $rutaAnterior
            );

            if ($eliminacionAnterior['error'] !== null) {
                $archivoAnteriorEliminado = false;
                $this->registrarEliminacionPendiente(
                    'documentos-escolares',
                    $rutaAnterior,
                    'subirArchivoRecaudo:eliminar_anterior',
                    (string) $eliminacionAnterior['error']
                );

                error_log(
                    '[SecretariaController::subirArchivoRecaudo] '
                    . 'No se pudo eliminar el archivo anterior: '
                    . $eliminacionAnterior['error']
                );
            } else {
                $this->eliminarDePendientes('documentos-escolares', $rutaAnterior);
            }
        }

        return Http::json([
            'mensaje' => $archivoAnteriorEliminado
                ? 'Archivo adjuntado o reemplazado correctamente.'
                : 'El archivo nuevo quedó asociado, pero no se pudo eliminar el archivo anterior.',
            'recaudo' => $actualizacion['data'],
            'archivo_anterior_eliminado' => $archivoAnteriorEliminado,
        ], 200);
    }

    /**
     * Elimina el archivo adjunto de un recaudo.
     *
     * No elimina el registro del recaudo ni de la inscripción.
     */
    public function eliminarArchivoRecaudo(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $idInscripcion = $this->enteroPositivo(
            $req['params']['id'] ?? null
        );

        $idRecaudo = $this->enteroPositivo(
            $req['params']['idRecaudo'] ?? null
        );

        if ($idInscripcion === null || $idRecaudo === null) {
            return Http::json([
                'mensaje' => 'Los identificadores de inscripción y recaudo no son válidos.',
            ], 400);
        }

        // Consultar con JWT del usuario y respetar RLS.
        $consulta = $this->supabase->select(
            'inscripcion_documentos',
            'id_inscripcion_documento,id_inscripcion,ruta_archivo',
            [
                'id_inscripcion_documento' => "eq.{$idRecaudo}",
            ],
            ['limit' => 1]
        );

        if ($consulta['error'] !== null) {
            return $this->logAndRespondError(
                'SecretariaController::eliminarArchivoRecaudo',
                $consulta['error'],
                'No se pudo consultar el recaudo.',
                500
            );
        }

        $registros = $consulta['data'] ?? [];

        $recaudo = is_array($registros) && isset($registros[0])
            ? $registros[0]
            : null;

        if (!is_array($recaudo)) {
            return Http::json([
                'mensaje' => 'El recaudo no existe o no tienes autorización para modificarlo.',
            ], 404);
        }

        $idInscripcionRegistro = $this->enteroPositivo(
            $recaudo['id_inscripcion'] ?? null
        );

        if ($idInscripcionRegistro !== $idInscripcion) {
            return Http::json([
                'mensaje' => 'El recaudo no pertenece a la inscripción indicada.',
            ], 404);
        }

        $ruta = $recaudo['ruta_archivo'] ?? null;

        // Operación idempotente: no hay nada que eliminar.
        if ($ruta === null || $ruta === '') {
            return Http::json([
                'mensaje' => 'El recaudo no tiene un archivo adjunto.',
                'archivo_eliminado' => false,
                'sin_archivo' => true,
            ], 200);
        }

        if (
            !$this->validarRutaArchivoRecaudo(
                $idInscripcion,
                $ruta
            )
        ) {
            return Http::json([
                'mensaje' => 'La ruta del archivo asociado no es válida.',
            ], 409);
        }

        // Primero desvincular en la base de datos.
        $actualizacion = $this->supabase->update(
            'inscripcion_documentos',
            [
                'ruta_archivo' => null,
            ],
            [
                'id_inscripcion_documento' => "eq.{$idRecaudo}",
                'id_inscripcion' => "eq.{$idInscripcion}",
            ],
            true
        );

        if (
            $actualizacion['error'] !== null
            || empty($actualizacion['data'])
        ) {
            return $this->logAndRespondError(
                'SecretariaController::eliminarArchivoRecaudo',
                $actualizacion['error']
                    ?? 'La actualización no devolvió registros.',
                'No se pudo desvincular el archivo. El objeto original se conservó.',
                500
            );
        }

        // Después eliminar el objeto de Storage.
        $eliminacion = $this->supabase->deleteStorageObject(
            'documentos-escolares',
            $ruta
        );

        if ($eliminacion['error'] !== null) {
            $this->registrarEliminacionPendiente(
                'documentos-escolares',
                $ruta,
                'eliminarArchivoRecaudo',
                (string) $eliminacion['error']
            );
            error_log(
                '[SecretariaController::eliminarArchivoRecaudo] '
                . 'La referencia fue eliminada, pero el objeto Storage '
                . 'quedó pendiente de limpieza. Ruta: '
                . $ruta
                . '. Error: '
                . $eliminacion['error']
            );

            return Http::json([
                'mensaje' => 'El recaudo quedó sin archivo asociado, pero no se pudo eliminar el objeto de Storage. Se registró como limpieza pendiente para reintento.',
                'archivo_eliminado' => false,
                'referencia_eliminada' => true,
                'pendiente_reintento' => true,
            ], 500);
        }

        $this->eliminarDePendientes('documentos-escolares', $ruta);

        return Http::json([
            'mensaje' => 'Archivo del recaudo eliminado correctamente.',
            'archivo_eliminado' => true,
            'referencia_eliminada' => true,
        ], 200);
    }

    /**
     * Genera un enlace temporal para descargar el archivo de un recaudo.
     *
     * La consulta inicial utiliza el JWT del usuario y respeta RLS.
     * La clave administrativa solo se utiliza después de comprobar
     * que el usuario puede consultar el registro.
     */
    public function obtenerEnlaceArchivoRecaudo(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $idRecaudo = $this->enteroPositivo(
            $req['params']['idRecaudo'] ?? null
        );

        if ($idRecaudo === null) {
            return Http::json([
                'mensaje' => 'El identificador del recaudo no es válido.',
            ], 400);
        }

        // Esta consulta utiliza el JWT del usuario y está sujeta a RLS.
        $consulta = $this->supabase->select(
            'inscripcion_documentos',
            'id_inscripcion_documento,id_inscripcion,ruta_archivo',
            [
                'id_inscripcion_documento' => "eq.{$idRecaudo}",
            ],
            ['limit' => 1]
        );

        if ($consulta['error'] !== null) {
            return $this->logAndRespondError(
                'SecretariaController::obtenerEnlaceArchivoRecaudo',
                $consulta['error'],
                'No se pudo consultar el archivo solicitado.',
                500
            );
        }

        $registros = $consulta['data'] ?? [];

        $recaudo = is_array($registros) && isset($registros[0])
            ? $registros[0]
            : null;

        if (!is_array($recaudo)) {
            return Http::json([
                'mensaje' => 'El recaudo no existe o no tienes autorización para consultarlo.',
            ], 404);
        }

        $idInscripcion = $this->enteroPositivo(
            $recaudo['id_inscripcion'] ?? null
        );

        $ruta = $recaudo['ruta_archivo'] ?? null;

        if (
            $idInscripcion === null
            || $ruta === null
            || $ruta === ''
        ) {
            return Http::json([
                'mensaje' => 'Este recaudo todavía no tiene un archivo adjunto.',
            ], 404);
        }

        if (
            !$this->validarRutaArchivoRecaudo(
                $idInscripcion,
                $ruta
            )
        ) {
            return Http::json([
                'mensaje' => 'La ruta del archivo asociado no es válida.',
            ], 409);
        }

        // El enlace dura cinco minutos. No se acepta una ruta del cliente.
        $enlace = $this->supabase->createSignedStorageUrl(
            'documentos-escolares',
            $ruta,
            300
        );

        if ($enlace['error'] !== null) {
            $estado = (int) ($enlace['status'] ?? 502);
            $estado = $estado === 503 ? 503 : 502;

            return $this->logAndRespondError(
                'SecretariaController::obtenerEnlaceArchivoRecaudo',
                $enlace['error'],
                'No se pudo generar el enlace de descarga.',
                $estado
            );
        }

        $url = $enlace['data']['signedUrl'] ?? null;

        if (!is_string($url) || trim($url) === '') {
            return Http::json([
                'mensaje' => 'Supabase no devolvió un enlace de descarga válido.',
            ], 502);
        }

        return Http::json([
            'mensaje' => 'Enlace de descarga generado correctamente.',
            'archivo' => [
                'url' => $url,
                'expira_en_segundos' => 300,
            ],
        ], 200);
    }

    public function listarRepresentantes(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'representantes',
            'id_representante,id_usuario,cedula,nombres,apellidos,telefono,correo,direccion',
            [],
            ['order' => 'id_representante.desc']
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'SecretariaController::listarRepresentantes',
                $res['error'],
                'No se pudieron consultar los representantes.',
                500
            );
        }

        return Http::json([
            'representantes' => $res['data'] ?? [],
        ], 200);
    }

    public function actualizarRepresentante(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $id = $this->enteroPositivo($req['params']['id'] ?? null);

        if ($id === null) {
            return Http::json([
                'mensaje' => 'ID de representante inválido.',
            ], 400);
        }

        $body = $req['body'] ?? [];

        if (!is_array($body) || $body === []) {
            return Http::json([
                'mensaje' => 'Los datos de actualización del representante no son válidos.',
            ], 400);
        }

        $permitidos = ['cedula', 'nombres', 'apellidos', 'telefono', 'direccion'];

        if (array_diff(array_keys($body), $permitidos) !== []) {
            return Http::json([
                'mensaje' => 'Solo se pueden actualizar cédula, nombres, apellidos, teléfono y dirección del representante.',
            ], 400);
        }

        $campos = [];

        foreach ($permitidos as $campo) {
            if (!array_key_exists($campo, $body) || $body[$campo] === null) {
                continue;
            }

            $valor = trim((string) $body[$campo]);

            if (
                in_array($campo, ['cedula', 'nombres', 'apellidos'], true)
                && $valor === ''
            ) {
                return Http::json([
                    'mensaje' => "El campo {$campo} no puede estar vacío.",
                ], 400);
            }

            if (
                in_array($campo, ['cedula', 'telefono'], true)
                && preg_match('/^-\s*\d/', $valor) === 1
            ) {
                return Http::json([
                    'mensaje' => 'La cédula y el teléfono no pueden ser negativos.',
                ], 400);
            }

            $campos[$campo] = $valor;
        }

        if ($campos === []) {
            return Http::json([
                'mensaje' => 'No se enviaron campos válidos para actualizar.',
            ], 400);
        }

        $res = $this->supabase->update(
            'representantes',
            $campos,
            ['id_representante' => 'eq.' . $id],
            true
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'SecretariaController::actualizarRepresentante',
                $res['error'],
                'No se pudo actualizar el representante.',
                400
            );
        }

        if (!is_array($res['data']) || $res['data'] === []) {
            return Http::json([
                'mensaje' => 'No se encontró el representante solicitado.',
            ], 404);
        }

        return Http::json([
            'mensaje' => 'Representante actualizado correctamente.',
            'representante' => $res['data'],
        ], 200);
    }

public function crearRepresentante(array $req): array
{
    if ($err = $this->asegurarDb()) {
        return $err;
    }

    if (!$this->supabase->hasAdminKey()) {
        return Http::json([
            'mensaje' => 'El registro de cuentas de representante requiere configurar SUPABASE_SECRET_KEY en el servidor.',
        ], 503);
    }

    $body = $req['body'] ?? [];

    $cedula = trim((string) ($body['cedula'] ?? ''));
    $nombres = trim((string) ($body['nombres'] ?? $body['Nombres'] ?? ''));
    $apellidos = trim((string) ($body['apellidos'] ?? $body['Apellidos'] ?? ''));
    $telefono = trim((string) ($body['telefono'] ?? ''));
    $correo = strtolower(trim((string) ($body['correo'] ?? '')));
    $direccion = trim((string) ($body['direccion'] ?? ''));
    $nombreUsuario = trim((string) ($body['nombre_usuario'] ?? ''));
    $password = (string) ($body['password'] ?? '');

    if (
        $cedula === ''
        || $nombres === ''
        || $apellidos === ''
        || $nombreUsuario === ''
        || $correo === ''
        || $password === ''
    ) {
        return Http::json([
            'mensaje' => 'Completa cédula, nombres, apellidos, usuario, correo y contraseña del representante.',
        ], 400);
    }

    if (
        preg_match('/^-\s*\d/', $cedula) === 1
        || ($telefono !== '' && preg_match('/^-\s*\d/', $telefono) === 1)
    ) {
        return Http::json([
            'mensaje' => 'La cédula y el teléfono no pueden ser negativos.',
        ], 400);
    }

    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        return Http::json([
            'mensaje' => 'El correo electrónico del representante no es válido.',
        ], 400);
    }

    $longitudPassword = function_exists('mb_strlen')
        ? mb_strlen($password, 'UTF-8')
        : strlen($password);

    if ($longitudPassword < 12) {
        return Http::json([
            'mensaje' => 'La contraseña inicial debe tener al menos 12 caracteres.',
        ], 400);
    }

    /*
     * Registra los errores de compensación sin exponer
     * contraseñas ni otros datos de autenticación.
     */
    $registrarFalloCompensacion = static function (
        string $operacion,
        string $identificador,
        mixed $error
    ): void {
        error_log(
            '[SecretariaController::crearRepresentante] '
            . 'Falló la compensación: '
            . $operacion
            . '. Identificador: '
            . $identificador
            . '. Error: '
            . (is_scalar($error) ? (string) $error : 'Error no detallado.')
        );
    };

    /*
     * Compensación de una creación parcial:
     * 1. Eliminar el perfil por el UUID Auth.
     * 2. Eliminar la identidad Auth.
     *
     * Se intenta la segunda operación aunque falle la primera.
     */
    $compensarPerfilYAuth = function (
        string $authUserId,
        string $contexto
    ) use ($registrarFalloCompensacion): array {
        $delPerfil = $this->supabase->deletePrivileged(
            'usuarios',
            ['auth_user_id' => 'eq.' . $authUserId]
        );

        $perfilEliminado = ($delPerfil['error'] ?? null) === null;

        if (!$perfilEliminado) {
            $registrarFalloCompensacion(
                'eliminar perfil institucional por auth_user_id: '
                    . $contexto,
                $authUserId,
                $delPerfil['error'] ?? 'Respuesta inválida de Supabase.'
            );
        }

        $delAuth = $this->supabase->authAdminDeleteUser(
            $authUserId
        );

        $authEliminado = ($delAuth['error'] ?? null) === null;

        if (!$authEliminado) {
            $registrarFalloCompensacion(
                'eliminar identidad Auth: ' . $contexto,
                $authUserId,
                $delAuth['error'] ?? 'Respuesta inválida de Supabase.'
            );
        }

        return [
            'perfil_eliminado' => $perfilEliminado,
            'auth_eliminado' => $authEliminado,
            'completo' => $perfilEliminado && $authEliminado,
        ];
    };

    $esUuidValido = static function (string $uuid): bool {
        return preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $uuid
        ) === 1;
    };

    /*
     * ---------------------------------------------------------
     * VALIDACIÓN DEL ROL REPRESENTANTE
     * ---------------------------------------------------------
     */

    $rolesRes = $this->supabase->selectPrivileged(
        'roles',
        'id_rol,nombre_rol',
        []
    );

    if ($rolesRes['error'] !== null) {
        return $this->logAndRespondError(
            'SecretariaController::crearRepresentante',
            $rolesRes['error'],
            'No se pudo consultar el rol de Representante.',
            500
        );
    }

    $rolRep = null;

    foreach (($rolesRes['data'] ?? []) as $rol) {
        if (
            in_array(
                AuthMiddleware::normalizarRol(
                    (string) ($rol['nombre_rol'] ?? '')
                ),
                ['representante', 'representantes'],
                true
            )
        ) {
            $rolRep = $rol;
            break;
        }
    }

    if (!is_array($rolRep) || empty($rolRep['id_rol'])) {
        return Http::json([
            'mensaje' => 'El rol de Representante no está configurado en la tabla roles.',
        ], 400);
    }

    /*
     * ---------------------------------------------------------
     * VALIDACIÓN DE CORREO DUPLICADO
     * ---------------------------------------------------------
     */

    $duplicado = $this->supabase->selectPrivileged(
        'usuarios',
        'id_usuario',
        ['correo' => 'eq.' . $correo],
        ['limit' => 1]
    );

    if ($duplicado['error'] !== null) {
        return $this->logAndRespondError(
            'SecretariaController::crearRepresentante',
            $duplicado['error'],
            'No se pudo validar la disponibilidad del correo.',
            500
        );
    }

    if (!empty($duplicado['data'])) {
        return Http::json([
            'mensaje' => 'Ya existe un usuario registrado con ese correo electrónico.',
        ], 409);
    }

    /*
     * ---------------------------------------------------------
     * CREACIÓN DE IDENTIDAD SUPABASE AUTH
     * ---------------------------------------------------------
     */

    $auth = $this->supabase->authAdminCreateUser(
        $correo,
        PasswordHasher::toAuthPassword($password),
        true
    );

    $authData = is_array($auth['data'] ?? null)
        ? $auth['data']
        : [];

    $authUserId = (string) (
        $authData['id']
        ?? $authData['user']['id']
        ?? ''
    );

    if (
        ($auth['error'] ?? null) !== null
        || !is_array($auth['data'] ?? null)
    ) {
        /*
         * Si Auth devuelve un UUID válido junto con un error,
         * intentamos eliminar la identidad como compensación.
         */
        if ($esUuidValido($authUserId)) {
            $delAuth = $this->supabase->authAdminDeleteUser(
                $authUserId
            );

            if (($delAuth['error'] ?? null) !== null) {
                $registrarFalloCompensacion(
                    'eliminar identidad Auth después de un error de creación',
                    $authUserId,
                    $delAuth['error']
                );
            }
        } elseif (
            in_array(
                (int) ($auth['status'] ?? 0),
                [0, 408, 429, 500, 502, 503, 504],
                true
            )
        ) {
            /*
             * Ante un fallo de transporte o servicio no siempre
             * podemos asegurar que Auth no haya creado la identidad.
             */
            error_log(
                '[SecretariaController::crearRepresentante] '
                . 'Resultado incierto al crear identidad Auth. '
                . 'Se requiere reconciliación. Correo: '
                . $correo
                . '. Estado: '
                . (int) ($auth['status'] ?? 0)
            );
        }

        $status = in_array(
            (int) ($auth['status'] ?? 0),
            [400, 409, 422],
            true
        )
            ? 409
            : 502;

        return Http::json([
            'mensaje' => 'No fue posible crear la identidad de autenticación del representante.',
        ], $status);
    }

    /*
     * ---------------------------------------------------------
     * VALIDACIÓN DEL UUID DEVUELTO POR AUTH
     * ---------------------------------------------------------
     */

    if (!$esUuidValido($authUserId)) {
        /*
         * No intentamos borrar una identidad con un identificador
         * inválido. SupabaseClient rechaza ese UUID antes de enviar
         * la solicitud DELETE.
         *
         * Se registra el incidente para reconciliación manual.
         */
        error_log(
            '[SecretariaController::crearRepresentante] '
            . 'Supabase Auth respondió con un UUID inválido. '
            . 'Se requiere reconciliación manual. Correo: '
            . $correo
            . '. Identificador recibido: '
            . ($authUserId !== '' ? $authUserId : '(vacío)')
        );

        return Http::json([
            'mensaje' => 'Supabase Auth no devolvió un identificador válido. La operación requiere revisión administrativa.',
        ], 502);
    }

    /*
     * ---------------------------------------------------------
     * CREACIÓN DEL PERFIL INSTITUCIONAL
     * ---------------------------------------------------------
     */

    $usuarioRes = $this->supabase->insertPrivileged(
        'usuarios',
        [
            'id_rol' => $rolRep['id_rol'],
            'nombre_usuario' => $nombreUsuario,
            'correo' => $correo,
            'nombres' => $nombres,
            'apellidos' => $apellidos,
            'estado' => 1,
            'auth_user_id' => $authUserId,
        ]
    );


    if (
        ($usuarioRes['error'] ?? null) !== null
        || !is_array($usuarioRes['data'] ?? null)
        || empty($usuarioRes['data'][0])
    ) {
        /*
         * La respuesta de inserción puede ser incierta.
         * Buscamos y eliminamos cualquier perfil asociado al UUID
         * antes de eliminar la identidad Auth.
         */
        $compensacion = $compensarPerfilYAuth(
            $authUserId,
            'después de fallar la creación del perfil'
        );

        $mensaje = $compensacion['completo']
            ? 'No se pudo crear el perfil del representante. Se revirtieron los recursos de autenticación y perfil.'
            : 'No se pudo crear el perfil del representante y la compensación quedó incompleta. Se requiere revisión administrativa.';

        return $this->logAndRespondError(
            'SecretariaController::crearRepresentante',
            (string) (
                $usuarioRes['error']
                ?? 'La inserción del perfil no devolvió registros.'
            ),
            $mensaje,
            $compensacion['completo'] ? 400 : 500
        );
    }


    $usuarioCreado = $usuarioRes['data'][0];

    $idUsuarioCreado = (int) ($usuarioCreado['id_usuario'] ?? 0);


    if ($idUsuarioCreado <= 0) {
        error_log(
            '[SecretariaController::crearRepresentante] '
            . 'La inserción del perfil devolvió un id_usuario inválido. '
            . 'Se inicia compensación. UUID Auth: '
            . $authUserId
        );

        $compensacion = $compensarPerfilYAuth(
            $authUserId,
            'después de recibir un id_usuario inválido'
        );

        return Http::json([
            'mensaje' => $compensacion['completo']
                ? 'El perfil institucional devolvió un identificador inválido. Se revirtieron los recursos creados.'
                : 'El perfil institucional devolvió un identificador inválido y la compensación quedó incompleta. Se requiere revisión administrativa.',
        ], 500);
    }


    /*
     * No se devuelve el UUID interno de Supabase Auth al cliente.
     */
    unset($usuarioCreado['auth_user_id']);

    $usuarioCreado['nombre_rol'] = $rolRep['nombre_rol'];

    /*
     * ---------------------------------------------------------
     * CREACIÓN DEL REGISTRO DE REPRESENTANTE
     * ---------------------------------------------------------
     */

    $repRes = $this->supabase->insert(
        'representantes',
        [
            'id_usuario' => $idUsuarioCreado,
            'cedula' => $cedula,
            'nombres' => $nombres,
            'apellidos' => $apellidos,
            'telefono' => $telefono,
            'correo' => $correo,
            'direccion' => $direccion,
        ],
        true
    );

    if (($repRes['error'] ?? null) !== null) {
        /*
         * PRIMERA COMPENSACIÓN:
         * eliminar el perfil institucional.
         */

        $delPerfil = $this->supabase->deletePrivileged(
            'usuarios',
            ['id_usuario' => 'eq.' . $idUsuarioCreado]
        );

        if (($delPerfil['error'] ?? null) !== null) {
            $registrarFalloCompensacion(
                'eliminar perfil institucional',
                (string) $idUsuarioCreado,
                $delPerfil['error']
            );
        }

        /*
         * SEGUNDA COMPENSACIÓN:
         * eliminar la identidad Auth.
         *
         * Se intenta incluso si falla la eliminación del perfil.
         * La FK auth_user_id ON DELETE SET NULL permite desvincular
         * la identidad cuando el perfil todavía existe.
         */

        $delAuth = $this->supabase->authAdminDeleteUser(
            $authUserId
        );

        if (($delAuth['error'] ?? null) !== null) {
            $registrarFalloCompensacion(
                'eliminar identidad Auth',
                $authUserId,
                $delAuth['error']
            );
        }

        return $this->logAndRespondError(
            'SecretariaController::crearRepresentante',
            $repRes['error'],
            'No se pudo registrar el perfil del representante. Se intentó revertir el perfil institucional y la identidad de autenticación.',
            400
        );
    }

    /*
     * ---------------------------------------------------------
     * OPERACIÓN COMPLETADA
     * ---------------------------------------------------------
     */

    return Http::json([
        'mensaje' => 'Representante registrado correctamente.',
        'usuario' => $usuarioCreado,
        'representante' => $repRes['data'],
    ], 201);
}


public function vincularRepresentante(array $req): array
{
    if ($err = $this->asegurarDb()) {
        return $err;
    }

    $body = $req['body'] ?? [];

    if (!is_array($body)) {
        return Http::json([
            'mensaje' => 'Los datos del vínculo no son válidos.',
        ], 400);
    }

    /*
     * 1. Validar los datos recibidos.
     */
    $idEstudiante = $this->enteroPositivo(
        $body['id_estudiante'] ?? null
    );

    $idRepresentante = $this->enteroPositivo(
        $body['id_representante'] ?? null
    );

    $parentesco = trim(
        (string) ($body['parentesco'] ?? '')
    );

    $esPrincipal = filter_var(
        $body['es_principal'] ?? false,
        FILTER_VALIDATE_BOOLEAN
    );

    if (
        $idEstudiante === null
        || $idRepresentante === null
        || $parentesco === ''
    ) {
        return Http::json([
            'mensaje' => 'Estudiante, representante y parentesco son obligatorios.',
        ], 400);
    }

    /*
     * 2. Comprobar que el estudiante exista y esté activo.
     *
     * Esta consulta utiliza el JWT de Secretaría y respeta RLS.
     */
    $estudianteRes = $this->supabase->select(
        'estudiantes',
        'id_estudiante,estado',
        [
            'id_estudiante' => 'eq.' . $idEstudiante,
        ],
        [
            'maybeSingle' => true,
        ]
    );

    if ($estudianteRes['error'] !== null) {
        return $this->logAndRespondError(
            'SecretariaController::vincularRepresentante',
            $estudianteRes['error'],
            'No se pudo comprobar el estado del estudiante.',
            500
        );
    }

    $estudiante = $estudianteRes['data'] ?? null;

    if (!is_array($estudiante)) {
        return Http::json([
            'mensaje' => 'El estudiante indicado no existe.',
        ], 404);
    }

    $estadoEstudiante = $this->normalizarEstadoBool(
        $estudiante['estado'] ?? null
    );

    if ($estadoEstudiante === false) {
        return Http::json([
            'mensaje' => 'No se puede vincular un representante a un estudiante inactivo.',
        ], 409);
    }

    if ($estadoEstudiante !== true) {
        error_log(
            '[SecretariaController::vincularRepresentante] '
            . 'Estado inválido del estudiante #'
            . $idEstudiante
        );

        return Http::json([
            'mensaje' => 'No se pudo verificar correctamente el estado del estudiante.',
        ], 500);
    }

    /*
     * 3. Comprobar que el representante exista.
     *
     * Obtenemos su id_usuario desde la relación institucional.
     * Nunca utilizamos un id_usuario enviado por el cliente.
     */
    $representanteRes = $this->supabase->select(
        'representantes',
        'id_representante,id_usuario',
        [
            'id_representante' => 'eq.' . $idRepresentante,
        ],
        [
            'maybeSingle' => true,
        ]
    );

    if ($representanteRes['error'] !== null) {
        return $this->logAndRespondError(
            'SecretariaController::vincularRepresentante',
            $representanteRes['error'],
            'No se pudo comprobar el representante.',
            500
        );
    }

    $representante = $representanteRes['data'] ?? null;

    if (!is_array($representante)) {
        return Http::json([
            'mensaje' => 'El representante indicado no existe.',
        ], 404);
    }

    $idUsuario = $this->enteroPositivo(
        $representante['id_usuario'] ?? null
    );

    if ($idUsuario === null) {
        error_log(
            '[SecretariaController::vincularRepresentante] '
            . 'El representante #'
            . $idRepresentante
            . ' no tiene un usuario institucional válido.'
        );

        return Http::json([
            'mensaje' => 'El representante no tiene un usuario institucional válido.',
        ], 409);
    }

    /*
     * 4. Comprobar el estado y el rol del usuario institucional.
     *
     * Secretaría no tiene acceso RLS a los perfiles de otros usuarios.
     * Por eso se realiza una consulta administrativa limitada:
     * solamente se solicitan tres campos y se filtra por el id_usuario
     * obtenido del registro del representante.
     */
    $usuarioRes = $this->supabase->selectPrivileged(
        'usuarios',
        'id_usuario,id_rol,estado',
        [
            'id_usuario' => 'eq.' . $idUsuario,
        ],
        [
            'maybeSingle' => true,
        ]
    );

    if ($usuarioRes['error'] !== null) {
        if (($usuarioRes['status'] ?? 0) === 503) {
            error_log(
                '[SecretariaController::vincularRepresentante] '
                . 'No está disponible la consulta administrativa del usuario #'
                . $idUsuario
                . ': '
                . $usuarioRes['error']
            );

            return Http::json([
                'mensaje' => 'El servicio de validación institucional no está disponible.',
            ], 503);
        }

        return $this->logAndRespondError(
            'SecretariaController::vincularRepresentante',
            $usuarioRes['error'],
            'No se pudo comprobar el usuario institucional del representante.',
            500
        );
    }

    $usuario = $usuarioRes['data'] ?? null;

    if (!is_array($usuario)) {
        return Http::json([
            'mensaje' => 'El usuario institucional del representante no existe.',
        ], 409);
    }

    $estadoUsuario = $this->normalizarEstadoBool(
        $usuario['estado'] ?? null
    );

    if ($estadoUsuario === false) {
        return Http::json([
            'mensaje' => 'No se puede vincular un representante cuya cuenta institucional está inactiva.',
        ], 409);
    }

    if ($estadoUsuario !== true) {
        error_log(
            '[SecretariaController::vincularRepresentante] '
            . 'Estado inválido del usuario #'
            . $idUsuario
        );

        return Http::json([
            'mensaje' => 'No se pudo verificar correctamente el estado de la cuenta del representante.',
        ], 500);
    }

    /*
     * 5. Comprobar que el usuario tenga un id_rol válido.
     */
    $idRol = $this->enteroPositivo(
        $usuario['id_rol'] ?? null
    );

    if ($idRol === null) {
        return Http::json([
            'mensaje' => 'La cuenta del representante no tiene un rol institucional válido.',
        ], 409);
    }

    /*
     * 6. Consultar el rol vigente directamente en la tabla roles.
     *
     * No confiamos en el nombre del rol enviado por el cliente
     * ni en información almacenada en una sesión anterior.
     */
    $rolRes = $this->supabase->selectPrivileged(
        'roles',
        'id_rol,nombre_rol',
        [
            'id_rol' => 'eq.' . $idRol,
        ],
        [
            'maybeSingle' => true,
        ]
    );

    if ($rolRes['error'] !== null) {
        if (($rolRes['status'] ?? 0) === 503) {
            error_log(
                '[SecretariaController::vincularRepresentante] '
                . 'No está disponible la consulta del rol #'
                . $idRol
                . ': '
                . $rolRes['error']
            );

            return Http::json([
                'mensaje' => 'El servicio de validación de roles no está disponible.',
            ], 503);
        }

        return $this->logAndRespondError(
            'SecretariaController::vincularRepresentante',
            $rolRes['error'],
            'No se pudo comprobar el rol institucional del representante.',
            500
        );
    }

    $rol = $rolRes['data'] ?? null;

    if (!is_array($rol)) {
        return Http::json([
            'mensaje' => 'El rol institucional asignado al representante no existe.',
        ], 409);
    }

    $nombreRol = AuthMiddleware::normalizarRol(
        (string) ($rol['nombre_rol'] ?? '')
    );

    if (!in_array($nombreRol, ['representante', 'representantes'], true)) {
        return Http::json([
            'mensaje' => 'El usuario indicado no tiene actualmente el rol institucional de Representante.',
        ], 409);
    }

    /*
     * 7. Todas las validaciones fueron satisfactorias.
     * Ahora se puede crear el vínculo.
     *
     * La inserción continúa utilizando el JWT de Secretaría
     * y las políticas RLS existentes.
     */
    $res = $this->supabase->insert(
        'estudiante_representante',
        [
            'id_estudiante' => $idEstudiante,
            'id_representante' => $idRepresentante,
            'parentesco' => $parentesco,
            'es_principal' => $esPrincipal,
        ],
        true
    );

    if ($res['error'] !== null) {
        return $this->logAndRespondError(
            'SecretariaController::vincularRepresentante',
            $res['error'],
            'No se pudo vincular el representante con el estudiante.',
            400
        );
    }

    return Http::json([
        'mensaje' => 'Representante vinculado correctamente.',
        'vinculo' => $res['data'],
    ], 201);
}

    public function listarVinculosRepresentantes(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'estudiante_representante',
            'id_representante_estudiante,id_estudiante,id_representante,parentesco,es_principal',
            [],
            ['order' => 'id_representante_estudiante.desc']
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'SecretariaController::listarVinculosRepresentantes',
                $res['error'],
                'No se pudieron consultar los vínculos de representantes.',
                500
            );
        }

        return Http::json([
            'vinculos' => $res['data'] ?? [],
        ], 200);
    }

    public function desvincularRepresentante(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        if (!$this->supabase->hasAdminKey()) {
            return Http::json([
                'mensaje' => 'La desvinculación de representantes requiere configurar SUPABASE_SECRET_KEY en el servidor.',
            ], 503);
        }

        $idEstudiante = $this->enteroPositivo(
            $req['params']['idEstudiante'] ?? null
        );
        $idRepresentante = $this->enteroPositivo(
            $req['params']['idRepresentante'] ?? null
        );

        if ($idEstudiante === null || $idRepresentante === null) {
            return Http::json([
                'mensaje' => 'Estudiante y representante son obligatorios.',
            ], 400);
        }

        $filtros = [
            'id_estudiante' => 'eq.' . $idEstudiante,
            'id_representante' => 'eq.' . $idRepresentante,
        ];

        $existente = $this->supabase->selectPrivileged(
            'estudiante_representante',
            'id_representante_estudiante',
            $filtros,
            ['limit' => 1]
        );

        if ($existente['error'] !== null) {
            return $this->logAndRespondError(
                'SecretariaController::desvincularRepresentante',
                $existente['error'],
                'No se pudo comprobar el vínculo del representante.',
                500
            );
        }

        if (!is_array($existente['data']) || $existente['data'] === []) {
            return Http::json([
                'mensaje' => 'No se encontró el vínculo entre el estudiante y el representante.',
            ], 404);
        }

        $res = $this->supabase->deletePrivileged(
            'estudiante_representante',
            $filtros
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'SecretariaController::desvincularRepresentante',
                $res['error'],
                'No se pudo desvincular el representante.',
                400
            );
        }

        return Http::json([
            'mensaje' => 'Representante desvinculado correctamente.',
        ], 200);
    }

    public function listarHorarios(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $secciones = $this->supabase->select(
            'secciones',
            'id_seccion,id_grado,nombre_seccion,capacidad,id_aula,estado',
            [],
            ['order' => 'id_seccion.asc']
        );

        $grados = $this->supabase->select(
            'grados',
            'id_grado,nombre_grado,estado',
            [],
            ['order' => 'id_grado.asc']
        );

        $aulas = $this->supabase->select(
            'aulas',
            'id_aula,nombre_aula,estado',
            [],
            ['order' => 'id_aula.asc']
        );

        $turnos = $this->supabase->select(
            'turnos',
            'id_turno,nombre_turno,hora_inicio,hora_fin,estado',
            [],
            ['order' => 'id_turno.asc']
        );

        $horarios = $this->supabase->select(
            'horarios',
            'id_horario,id_asignacion,id_aula,id_turno,dia_semana,hora_inicio,hora_fin,estado',
            [],
            [
                'order' => 'dia_semana.asc,hora_inicio.asc',
                'limit' => 200,
            ]
        );

        $asignaciones = $this->supabase->select(
            'asignaciones_docentes',
            'id_asignacion,id_docente,id_asignatura,id_seccion,id_periodo,estado',
            [],
            ['order' => 'id_asignacion.asc', 'limit' => 200]
        );

        $docentes = $this->supabase->select(
            'docentes',
            'id_docente,nombres,apellidos,estado',
            [],
            ['order' => 'id_docente.asc', 'limit' => 200]
        );

        $asignaturas = $this->supabase->select(
            'asignaturas',
            'id_asignatura,nombre_asignatura,estado',
            [],
            ['order' => 'id_asignatura.asc', 'limit' => 200]
        );

        foreach (
            [
                $secciones,
                $grados,
                $aulas,
                $turnos,
                $horarios,
                $asignaciones,
                $docentes,
                $asignaturas,
            ] as $consulta
        ) {
            if ($consulta['error'] !== null) {
                return $this->logAndRespondError(
                    'SecretariaController::listarHorarios',
                    $consulta['error'],
                    'No se pudieron consultar los horarios.',
                    500
                );
            }
        }

        return Http::json([
            'secciones' => $secciones['data'] ?? [],
            'grados' => $grados['data'] ?? [],
            'aulas' => $aulas['data'] ?? [],
            'turnos' => $turnos['data'] ?? [],
            'horarios' => $horarios['data'] ?? [],
            'asignaciones' => $asignaciones['data'] ?? [],
            'docentes' => $docentes['data'] ?? [],
            'asignaturas' => $asignaturas['data'] ?? [],
        ], 200);
    }

    public function listarReportes(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'reportes',
            'id_reporte,id_estudiante,id_representante,id_usuario_autor,titulo,tipo_reporte,comentario,fecha_creacion',
            [],
            [
                'order' => 'fecha_creacion.desc',
                'limit' => 200,
            ]
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'SecretariaController::listarReportes',
                $res['error'],
                'No se pudieron consultar las notificaciones.',
                500
            );
        }

        return Http::json([
            'reportes' => $res['data'] ?? [],
        ], 200);
    }

    public function emitirReporte(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];

        $idEstudiante = null;

        if (
            isset($body['id_estudiante'])
            && $body['id_estudiante'] !== ''
            && $body['id_estudiante'] !== null
        ) {
            $idEstudiante = $this->enteroPositivo(
                $body['id_estudiante']
            );

            if ($idEstudiante === null) {
                return Http::json([
                    'mensaje' => 'El ID de estudiante debe ser un entero positivo.',
                ], 400);
            }
        }

        $idRepresentante = null;

        if (
            isset($body['id_representante'])
            && $body['id_representante'] !== ''
            && $body['id_representante'] !== null
        ) {
            $idRepresentante = $this->enteroPositivo(
                $body['id_representante']
            );

            if ($idRepresentante === null) {
                return Http::json([
                    'mensaje' => 'El ID de representante debe ser un entero positivo.',
                ], 400);
            }
        }

        $titulo = trim((string) ($body['titulo'] ?? ''));
        $comentario = trim((string) ($body['comentario'] ?? ''));

        $tipoReporte = strtolower(
            trim((string) ($body['tipo_reporte'] ?? 'administrativo'))
        );

        if (
            ($idEstudiante === null && $idRepresentante === null)
            || $titulo === ''
            || $comentario === ''
        ) {
            return Http::json([
                'mensaje' => 'Estudiante o representante, título y comentario son obligatorios.',
            ], 400);
        }

        if (!in_array($tipoReporte, self::TIPOS_REPORTE_VALIDOS, true)) {
            return Http::json([
                'mensaje' => 'Tipo de reporte inválido.',
            ], 400);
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
            return $this->logAndRespondError(
                'SecretariaController::emitirReporte',
                $res['error'],
                'No se pudo emitir el reporte.',
                400
            );
        }

        return Http::json([
            'mensaje' => 'Reporte emitido correctamente.',
            'reporte' => $res['data'],
        ], 201);
    }

   private function entidadEstaActiva(mixed $estado): bool
   {
       if (is_bool($estado)) {
           return $estado;
       }
       if (is_int($estado) || (is_string($estado) && ctype_digit(trim($estado)))) {
           return (int) trim((string) $estado) === 1;
       }
       if (is_string($estado)) {
           $norm = strtoupper(trim($estado));
           return in_array($norm, ['ACTIVO', 'ACTIVA', 'TRUE', 'HABILITADO', 'HABILITADA', 'SI', 'SÍ', 'YES'], true);
       }
       return false;
   }

   private function validarReglasInscripcion(
    int $idEstudiante,
    int $idPeriodo,
    int $idGrado,
    int $idSeccion,
    ?int $idInscripcionActual,
    bool $validarDisponibilidad = true
): ?array {
    // 1. Comprobar que la sección exista.
    $secRes = $this->supabase->select(
        'secciones',
        'id_seccion,id_grado,capacidad,estado',
        ['id_seccion' => "eq.{$idSeccion}"],
        ['maybeSingle' => true]
    );

    if ($secRes['error'] !== null) {
        return $this->logAndRespondError(
            'SecretariaController::validarReglasInscripcion',
            $secRes['error'],
            'No se pudo validar la sección.',
            500
        );
    }

    $seccion = $secRes['data'] ?? null;

    if (!is_array($seccion)) {
        return Http::json([
            'mensaje' => 'La sección indicada no existe.',
        ], 404);
    }

    // 2. Comprobar correspondencia entre sección y grado.
    if ((int) ($seccion['id_grado'] ?? 0) !== $idGrado) {
        return Http::json([
            'mensaje' => 'La sección seleccionada no pertenece al grado indicado.',
        ], 400);
    }

    // 3. Comprobar integridad de capacidad.
    $capacidad = $this->normalizarCapacidadSeccion(
        $seccion['capacidad'] ?? null
    );

    if ($capacidad === null) {
        return $this->logAndRespondError(
            'SecretariaController::validarReglasInscripcion',
            'La sección tiene una capacidad nula o fuera del rango permitido de 0 a 30.',
            'La capacidad configurada para esta sección no es válida. Debe corregirse antes de registrar inscripciones.',
            500
        );
    }

    // Una inscripción INACTIVA no consume capacidad
    // ni bloquea otra inscripción.
    if (!$validarDisponibilidad) {
        return null;
    }

    // 3b. Validar que sección, estudiante, período y grado estén activos/habilitados.
    if (array_key_exists('estado', $seccion) && !$this->entidadEstaActiva($seccion['estado'])) {
        return Http::json([
            'mensaje' => 'La sección seleccionada se encuentra inactiva.',
        ], 409);
    }

    $estRes = $this->supabase->select(
        'estudiantes',
        'id_estudiante,estado',
        ['id_estudiante' => "eq.{$idEstudiante}"],
        ['maybeSingle' => true]
    );
    if ($estRes['error'] !== null) {
        return $this->logAndRespondError(
            'SecretariaController::validarReglasInscripcion',
            $estRes['error'],
            'No se pudo validar el estado del estudiante.',
            500
        );
    }
    $estudiante = $estRes['data'] ?? null;
    if (!is_array($estudiante)) {
        return Http::json(['mensaje' => 'El estudiante indicado no existe.'], 404);
    }
    if (array_key_exists('estado', $estudiante) && !$this->entidadEstaActiva($estudiante['estado'])) {
        return Http::json(['mensaje' => 'No se puede inscribir o reactivar a un estudiante inactivo.'], 409);
    }

    $perRes = $this->supabase->select(
        'periodos_academicos',
        'id_periodo,estado',
        ['id_periodo' => "eq.{$idPeriodo}"],
        ['maybeSingle' => true]
    );
    if ($perRes['error'] !== null) {
        return $this->logAndRespondError(
            'SecretariaController::validarReglasInscripcion',
            $perRes['error'],
            'No se pudo validar el período académico.',
            500
        );
    }
    $periodo = $perRes['data'] ?? null;
    if (!is_array($periodo)) {
        return Http::json(['mensaje' => 'El período académico indicado no existe.'], 404);
    }
    if (array_key_exists('estado', $periodo) && !$this->entidadEstaActiva($periodo['estado'])) {
        return Http::json(['mensaje' => 'El período académico no se encuentra habilitado.'], 409);
    }

    $gradoRes = $this->supabase->select(
        'grados',
        'id_grado,estado',
        ['id_grado' => "eq.{$idGrado}"],
        ['maybeSingle' => true]
    );
    if ($gradoRes['error'] !== null) {
        return $this->logAndRespondError(
            'SecretariaController::validarReglasInscripcion',
            $gradoRes['error'],
            'No se pudo validar el grado académico.',
            500
        );
    }
    $grado = $gradoRes['data'] ?? null;
    if (!is_array($grado)) {
        return Http::json(['mensaje' => 'El grado indicado no existe.'], 404);
    }
    if (array_key_exists('estado', $grado) && !$this->entidadEstaActiva($grado['estado'])) {
        return Http::json(['mensaje' => 'El grado seleccionado se encuentra inactivo.'], 409);
    }

    // 4. Comprobar que el estudiante no tenga otra
    // inscripción ACTIVA en el mismo período.
    $dupRes = $this->supabase->select(
        'inscripciones',
        'id_inscripcion',
        [
            'id_estudiante' => "eq.{$idEstudiante}",
            'id_periodo' => "eq.{$idPeriodo}",
            'estado' => 'eq.ACTIVA',
        ]
    );

    if ($dupRes['error'] !== null) {
        return $this->logAndRespondError(
            'SecretariaController::validarReglasInscripcion',
            $dupRes['error'],
            'No se pudo validar la duplicidad de inscripción.',
            500
        );
    }

    $duplicadas = array_filter(
        is_array($dupRes['data']) ? $dupRes['data'] : [],
        fn (array $row): bool =>
            $idInscripcionActual === null
            || (int) ($row['id_inscripcion'] ?? 0) !== $idInscripcionActual
    );

    if (count($duplicadas) > 0) {
        return Http::json([
            'mensaje' => 'El estudiante ya tiene una inscripción ACTIVA en este período académico.',
        ], 409);
    }

    // 5. Comprobar capacidad.
    // Solo las inscripciones ACTIVA ocupan un puesto.
    // Una capacidad 0 significa ilimitada.
    if ($capacidad > 0) {
        $ocupRes = $this->supabase->select(
            'inscripciones',
            'id_inscripcion',
            [
                'id_seccion' => "eq.{$idSeccion}",
                'id_periodo' => "eq.{$idPeriodo}",
                'estado' => 'eq.ACTIVA',
            ]
        );

        if ($ocupRes['error'] !== null) {
            return $this->logAndRespondError(
                'SecretariaController::validarReglasInscripcion',
                $ocupRes['error'],
                'No se pudo validar la capacidad de la sección.',
                500
            );
        }

        $ocupadas = array_filter(
            is_array($ocupRes['data']) ? $ocupRes['data'] : [],
            fn (array $row): bool =>
                $idInscripcionActual === null
                || (int) ($row['id_inscripcion'] ?? 0) !== $idInscripcionActual
        );

        if (count($ocupadas) >= $capacidad) {
            return Http::json([
                'mensaje' => 'La sección alcanzó su capacidad máxima para este período.',
            ], 409);
        }
    }

    return null;
}
}