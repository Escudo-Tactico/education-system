<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Http;

/**
 * Controlador de Dirección:
 * docentes, catálogo académico, asignaciones,
 * solicitudes de modificación y bitácora.
 */
final class DirectorController extends BaseController
{
    private const PATRON_HORA = '/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/';

    private function normalizarEstadoBool(mixed $valor): ?bool
    {
    if (is_bool($valor)) {
        return $valor;
    }

    if (!is_string($valor) && !is_int($valor)) {
        return null;
    }

    $texto = strtolower(trim((string) $valor));

    if (in_array($texto, ['1', 'true', 'activo', 'activa', 'si', 'yes'], true)) {
        return true;
    }

    if (in_array($texto, ['0', 'false', 'inactivo', 'inactiva', 'no'], true)) {
        return false;
    }

        return null;
    }

    /**
     * Extrae el código SQLSTATE o PostgREST de una respuesta de Supabase.
     */
    private function codigoErrorPostgres(array $res): ?string
    {
    $esCodigoValido = static function (string $codigo): bool {
        return preg_match(
            '/^(?:[0-9A-Z]{5}|PGRST[0-9]{3})$/i',
            $codigo
        ) === 1;
    };

    $fuentes = [
        $res['data'] ?? null,
        $res['error'] ?? null,
    ];

    foreach ($fuentes as $fuente) {
        if (is_array($fuente)) {
            if (
                isset($fuente['code'])
                && is_string($fuente['code'])
                && $esCodigoValido($fuente['code'])
            ) {
                return strtoupper($fuente['code']);
            }

            $texto = json_encode(
                $fuente,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
        } elseif (is_string($fuente)) {
            $detalle = json_decode($fuente, true);

            if (
                is_array($detalle)
                && isset($detalle['code'])
                && is_string($detalle['code'])
                && $esCodigoValido($detalle['code'])
            ) {
                return strtoupper($detalle['code']);
            }

            $texto = $fuente;
        } else {
            continue;
        }

        if (!is_string($texto) || $texto === '') {
            continue;
        }

        if (
            preg_match(
                '/\b(?:SQLSTATE\s*\[?\s*|c[oó]digo(?:\s+de\s+error)?\s*[:=]?\s*|error\s*[:=]\s*)\[?((?:PGRST[0-9]{3}|[0-9A-Z]{5}))\]?\b/i',
                $texto,
                $coincidencias
            ) === 1
        ) {
            return strtoupper($coincidencias[1]);
        }

        if (
            preg_match(
                '/\b(PGRST[0-9]{3}|(?:23|P0|42|XX)[0-9A-Z]{3})\b/i',
                $texto,
                $coincidencias
            ) === 1
        ) {
            return strtoupper($coincidencias[1]);
        }
    }

    return null;
}
       /**
 * Extrae el nombre de una restricción PostgreSQL.
 *
 * Busca en estructuras anidadas, incluyendo:
 * - constraint
 * - constraint_name
 * - constraintName
 * - message
 * - detail
 *
 * También reconoce el nombre dentro de mensajes de PostgreSQL.
 */
private function restriccionErrorPostgres(array $res): ?string
{
    $buscar = function (mixed $valor) use (&$buscar): ?string {
        if (is_array($valor)) {
            foreach (['constraint', 'constraint_name', 'constraintName'] as $clave) {
                if (
                    isset($valor[$clave])
                    && is_string($valor[$clave])
                    && trim($valor[$clave]) !== ''
                ) {
                    return trim($valor[$clave]);
                }
            }

            foreach ($valor as $contenido) {
                $resultado = $buscar($contenido);

                if ($resultado !== null) {
                    return $resultado;
                }
            }

            return null;
        }

        if (!is_string($valor) || trim($valor) === '') {
            return null;
        }

        $texto = trim($valor);

        // Si el contenido es JSON, también se examina su estructura.
        $decodificado = json_decode($texto, true);

        if (is_array($decodificado)) {
            $resultado = $buscar($decodificado);

            if ($resultado !== null) {
                return $resultado;
            }
        }

        // Reconoce: violates check constraint "nombre_restriccion"
        // y variantes del mensaje de PostgreSQL.
        if (
            preg_match(
                '/\bconstraint\s+["\']?([a-zA-Z0-9_]+)["\']?/i',
                $texto,
                $coincidencias
            ) === 1
        ) {
            return $coincidencias[1];
        }

        return null;
    };

    return $buscar($res);
}
/**
 * Convierte errores de integridad PostgreSQL en respuestas HTTP 409.
 *
 * Devuelve null cuando el error no corresponde a 23505 o 23514.
 */

private function responderErrorIntegridadPostgres(
    string $contexto,
    array $res,
    string $mensajeDuplicado,
    string $mensajeIntegridad
): ?array {
    $codigo = $this->codigoErrorPostgres($res);

    if (!in_array($codigo, ['23505', '23514'], true)) {
        return null;
    }

    $restriccion = $this->restriccionErrorPostgres($res);

    $error = $res['error'] ?? null;

    if (is_string($error)) {
        $detalle = $error;
    } else {
        $detalle = json_encode(
            $error ?? $res['data'] ?? [],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        if ($detalle === false) {
            $detalle = 'Error no serializable devuelto por PostgreSQL.';
        }
    }

    $mensaje = $codigo === '23505'
        ? $mensajeDuplicado
        : $mensajeIntegridad;

    if ($codigo === '23514') {
        switch ($restriccion) {
            case 'ck_asignacion_entidades_activas':
                $mensaje = 'No se puede activar la asignación porque el docente, la asignatura, la sección o el período académico no está activo.';
                break;

            case 'ck_entidad_sin_asignaciones_activas':
                $mensaje = 'No se puede desactivar esta entidad porque todavía tiene asignaciones docentes activas.';
                break;

            case 'ck_aula_sin_secciones_asignadas':
                $mensaje = 'No se puede desactivar el aula porque está asignada a una sección. Primero debe asignarse otra aula libre y activa a esa sección.';
                break;

            default:
                $mensaje = $mensajeIntegridad;
                break;
        }
    }


    return $this->logAndRespondError(
        $contexto,
        "PostgreSQL {$codigo}: {$detalle}",
        $mensaje,
        409
    );
}
    /* =========================================================
     * DOCENTES
     * ========================================================= */

    public function listarDocentes(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'docentes',
            'id_docente,id_usuario,cedula,nombres,apellidos,telefono,correo,direccion,estado',
            [],
            ['order' => 'apellidos.asc']
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'DirectorController::listarDocentes',
                $res['error'],
                'No se pudo consultar la lista de docentes.',
                500
            );
        }

        return Http::json([
            'docentes' => $res['data'] ?? [],
        ], 200);
    }

    public function crearDocente(array $req): array
{
    if ($err = $this->asegurarDb()) {
        return $err;
    }

    $body = $req['body'] ?? [];

    if (!is_array($body)) {
        return Http::json([
            'mensaje' => 'Los datos del docente no son válidos.',
        ], 400);
    }

    $camposTextualesObligatorios = ['cedula', 'nombres', 'apellidos'];

    foreach ($camposTextualesObligatorios as $campo) {
        if (!isset($body[$campo]) || !is_string($body[$campo])) {
            return Http::json([
                'mensaje' => "El campo {$campo} es obligatorio y debe ser una cadena de texto.",
            ], 400);
        }
    }

    $camposTextualesOpcionales = ['telefono', 'correo', 'direccion'];
    $valoresOpcionales = [];

    foreach ($camposTextualesOpcionales as $campo) {
        if (!array_key_exists($campo, $body) || $body[$campo] === null) {
            $valoresOpcionales[$campo] = null;
            continue;
        }

        if (!is_string($body[$campo])) {
            return Http::json([
                'mensaje' => "El campo {$campo} debe ser una cadena de texto.",
            ], 400);
        }

        $valoresOpcionales[$campo] = trim($body[$campo]);
    }

    $cedula = trim($body['cedula']);
    $idUsuario = $this->enteroPositivo($body['id_usuario'] ?? null);
    $nombres = trim($body['nombres']);
    $apellidos = trim($body['apellidos']);
    $telefono = $valoresOpcionales['telefono'];
    $correo = $valoresOpcionales['correo'];
    $direccion = $valoresOpcionales['direccion'];

    $estado = $this->normalizarEstadoBool($body['estado'] ?? true);

    if (
        $cedula === ''
        || $nombres === ''
        || $apellidos === ''
        || $idUsuario === null
    ) {
        return Http::json([
            'mensaje' => 'Cédula, nombres, apellidos y un ID de usuario válido son obligatorios.',
        ], 400);
    }

    if (
        preg_match('/^-\s*\d/', $cedula) === 1
        || (
            $telefono !== null
            && $telefono !== ''
            && preg_match('/^-\s*\d/', $telefono) === 1
        )
    ) {
        return Http::json([
            'mensaje' => 'La cédula y el teléfono no pueden ser negativos.',
        ], 400);
    }

    if (
        $correo !== null
        && $correo !== ''
        && !filter_var($correo, FILTER_VALIDATE_EMAIL)
    ) {
        return Http::json([
            'mensaje' => 'El correo electrónico del docente no es válido.',
        ], 400);
    }

    if ($estado === null) {
        return Http::json([
            'mensaje' => 'El estado debe ser activo o inactivo.',
        ], 400);
    }

    $dupRes = $this->supabase->select(
        'docentes',
        'id_docente',
        ['id_usuario' => "eq.{$idUsuario}"],
        ['maybeSingle' => true]
    );

    if ($dupRes['error'] !== null) {
        return $this->logAndRespondError(
            'DirectorController::crearDocente',
            $dupRes['error'],
            'No se pudo verificar el usuario del docente.',
            500
        );
    }

    if (is_array($dupRes['data'] ?? null)) {
        return Http::json([
            'mensaje' => 'Ese usuario ya está asignado a otro docente.',
        ], 409);
    }

    $res = $this->supabase->insert('docentes', [
        'id_usuario' => $idUsuario,
        'cedula' => $cedula,
        'nombres' => $nombres,
        'apellidos' => $apellidos,
        'telefono' => $telefono,
        'correo' => $correo,
        'direccion' => $direccion,
        'estado' => $estado,
    ], true);

    if ($res['error'] !== null) {
        $errorIntegridad = $this->responderErrorIntegridadPostgres(
            'DirectorController::crearDocente',
            $res,
            'Ya existe un docente con alguno de los datos únicos proporcionados.',
            'No se pudo registrar el docente debido a una restricción de integridad.'
        );

        if ($errorIntegridad !== null) {
            return $errorIntegridad;
        }

        return $this->logAndRespondError(
            'DirectorController::crearDocente',
            $res['error'],
            'No se pudo registrar al docente.',
            400
        );
    }

    return Http::json([
        'mensaje' => 'Docente registrado correctamente.',
        'docente' => $res['data'],
    ], 201);
}

public function actualizarDocente(array $req): array
{
    if ($err = $this->asegurarDb()) {
        return $err;
    }

    $id = $this->enteroPositivo($req['params']['id'] ?? null);

    if ($id === null) {
        return Http::json([
            'mensaje' => 'ID de docente inválido.',
        ], 400);
    }

    $body = $req['body'] ?? [];

    if (!is_array($body)) {
        return Http::json([
            'mensaje' => 'Los datos de actualización del docente no son válidos.',
        ], 400);
    }

    $camposPermitidos = [
        'cedula',
        'nombres',
        'apellidos',
        'telefono',
        'correo',
        'direccion',
        'id_usuario',
        'estado',
    ];

    if (array_diff(array_keys($body), $camposPermitidos) !== []) {
        return Http::json([
            'mensaje' => 'La petición contiene campos no permitidos.',
        ], 400);
    }

    $campos = [];

    foreach (
        ['cedula', 'nombres', 'apellidos', 'telefono', 'correo', 'direccion']
        as $campo
    ) {
        if (!array_key_exists($campo, $body) || $body[$campo] === null) {
            continue;
        }

        // Los campos textuales deben recibirse como cadenas.
        if (!is_string($body[$campo])) {
            return Http::json([
                'mensaje' => "El campo {$campo} debe ser una cadena de texto.",
            ], 400);
        }

        $valor = trim($body[$campo]);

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
            && $valor !== ''
            && preg_match('/^-\s*\d/', $valor) === 1
        ) {
            return Http::json([
                'mensaje' => "El campo {$campo} no puede ser negativo.",
            ], 400);
        }

        if (
            $campo === 'correo'
            && $valor !== ''
            && !filter_var($valor, FILTER_VALIDATE_EMAIL)
        ) {
            return Http::json([
                'mensaje' => 'El correo electrónico del docente no es válido.',
            ], 400);
        }

        $campos[$campo] = $valor;
    }

    if (array_key_exists('id_usuario', $body) && $body['id_usuario'] !== null) {
        $idUsuario = $this->enteroPositivo($body['id_usuario']);

        if ($idUsuario === null) {
            return Http::json([
                'mensaje' => 'El ID de usuario debe ser un entero positivo.',
            ], 400);
        }

        $dupRes = $this->supabase->select(
            'docentes',
            'id_docente',
            ['id_usuario' => "eq.{$idUsuario}"],
            ['maybeSingle' => true]
        );

        if ($dupRes['error'] !== null) {
            return $this->logAndRespondError(
                'DirectorController::actualizarDocente',
                $dupRes['error'],
                'No se pudo verificar el usuario del docente.',
                500
            );
        }

        if (
            is_array($dupRes['data'] ?? null)
            && (int) ($dupRes['data']['id_docente'] ?? 0) !== $id
        ) {
            return Http::json([
                'mensaje' => 'Ese usuario ya está asignado a otro docente.',
            ], 409);
        }

        $campos['id_usuario'] = $idUsuario;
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
        'docentes',
        $campos,
        ['id_docente' => "eq.{$id}"],
        true
    );

    if ($res['error'] !== null) {
        // PostgREST devuelve 406/PGRST116 cuando no encuentra
        // exactamente un registro para una respuesta singular.
        if (
            (int) ($res['status'] ?? 0) === 406
            && $this->codigoErrorPostgres($res) === 'PGRST116'
        ) {
            return Http::json([
                'mensaje' => 'No se encontró el docente que se desea actualizar.',
            ], 404);
        }

        $estaDesactivando = (
            array_key_exists('estado', $campos)
            && $campos['estado'] === false
        );

        $mensajeIntegridad = $estaDesactivando
            ? 'No se puede desactivar el docente debido a una restricción de integridad.'
            : 'No se pudo actualizar el docente debido a una restricción de integridad.';

        $errorIntegridad = $this->responderErrorIntegridadPostgres(
            'DirectorController::actualizarDocente',
            $res,
            'Ya existe un docente con alguno de los datos únicos proporcionados.',
            $mensajeIntegridad
        );

        if ($errorIntegridad !== null) {
            return $errorIntegridad;
        }

        return $this->logAndRespondError(
            'DirectorController::actualizarDocente',
            $res['error'],
            'No se pudo actualizar el docente.',
            400
        );
    }

    if (empty($res['data'])) {
        return Http::json([
            'mensaje' => 'No se encontró el docente que se desea actualizar.',
        ], 404);
    }

    return Http::json([
        'mensaje' => 'Docente actualizado correctamente.',
        'docente' => $res['data'],
    ], 200);
}


    /* =========================================================
     * CATÁLOGO ACADÉMICO
     * ========================================================= */

    public function listarCatalogoAcademico(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $grados = $this->supabase->select(
            'grados',
            '*',
            [],
            ['order' => 'id_grado.asc']
        );

        $secciones = $this->supabase->select(
            'secciones',
            '*',
            [],
            ['order' => 'id_seccion.asc']
        );

        $asignaturas = $this->supabase->select(
            'asignaturas',
            '*',
            [],
            ['order' => 'id_asignatura.asc']
        );

        $aulas = $this->supabase->select(
            'aulas',
            '*',
            [],
            ['order' => 'id_aula.asc']
        );

        $turnos = $this->supabase->select(
            'turnos',
            '*',
            [],
            ['order' => 'id_turno.asc']
        );

        foreach ([$grados, $secciones, $asignaturas, $aulas, $turnos] as $consulta) {
            if ($consulta['error'] !== null) {
                return $this->logAndRespondError(
                    'DirectorController::listarCatalogoAcademico',
                    $consulta['error'],
                    'No se pudo cargar la estructura académica.',
                    500
                );
            }
        }

        return Http::json([
            'grados' => $grados['data'] ?? [],
            'secciones' => $secciones['data'] ?? [],
            'asignaturas' => $asignaturas['data'] ?? [],
            'aulas' => $aulas['data'] ?? [],
            'turnos' => $turnos['data'] ?? [],
        ], 200);
    }

    public function crearGrado(array $req): array
    {
        return $this->crearItemCatalogo(
            $req,
            'grados',
            ['nombre_grado'],
            ['nombre_grado', 'descripcion', 'estado'],
            'Grado creado correctamente.'
        );
    }

    public function actualizarGrado(array $req): array
    {
        return $this->actualizarItemCatalogo(
            $req,
            'grados',
            'id_grado',
            ['nombre_grado', 'descripcion', 'estado'],
            'Grado actualizado correctamente.'
        );
    }

    public function crearAsignatura(array $req): array
    {
        return $this->crearItemCatalogo(
            $req,
            'asignaturas',
            ['nombre_asignatura'],
            ['nombre_asignatura', 'descripcion', 'estado'],
            'Asignatura creada correctamente.'
        );
    }

    public function actualizarAsignatura(array $req): array
    {
        return $this->actualizarItemCatalogo(
            $req,
            'asignaturas',
            'id_asignatura',
            ['nombre_asignatura', 'descripcion', 'estado'],
            'Asignatura actualizada correctamente.'
        );
    }

    public function crearAula(array $req): array
    {
        return $this->crearItemCatalogo(
            $req,
            'aulas',
            ['nombre_aula'],
            ['nombre_aula', 'descripcion', 'estado'],
            'Aula registrada correctamente.'
        );
    }

    public function actualizarAula(array $req): array
    {
        return $this->actualizarItemCatalogo(
            $req,
            'aulas',
            'id_aula',
            ['nombre_aula', 'descripcion', 'estado'],
            'Aula actualizada correctamente.'
        );
    }

   public function crearTurno(array $req): array
{
    $body = $req['body'] ?? [];

    if (!is_array($body)) {
        return Http::json([
            'mensaje' => 'Los datos del turno no son válidos.',
        ], 400);
    }

    if ($err = $this->validarRangoHorario($body)) {
        return $err;
    }

    return $this->crearItemCatalogo(
        $req,
        'turnos',
        ['nombre_turno', 'hora_inicio', 'hora_fin'],
        ['nombre_turno', 'hora_inicio', 'hora_fin', 'estado'],
        'Turno registrado correctamente.'
    );
}

   public function actualizarTurno(array $req): array
{
    if ($err = $this->asegurarDb()) {
        return $err;
    }

    $id = $this->enteroPositivo($req['params']['id'] ?? null);
    $body = $req['body'] ?? [];

    if ($id === null) {
        return Http::json([
            'mensaje' => 'ID de turno inválido.',
        ], 400);
    }

    if (!is_array($body)) {
        return Http::json([
            'mensaje' => 'Los datos del turno no son válidos.',
        ], 400);
    }

    $camposPermitidos = [
        'nombre_turno',
        'hora_inicio',
        'hora_fin',
        'estado',
    ];

    if (array_diff(array_keys($body), $camposPermitidos) !== []) {
        return Http::json([
            'mensaje' => 'La petición contiene campos no permitidos.',
        ], 400);
    }

    if (
        !array_key_exists('hora_inicio', $body)
        && !array_key_exists('hora_fin', $body)
    ) {
        return $this->actualizarItemCatalogo(
            $req,
            'turnos',
            'id_turno',
            $camposPermitidos,
            'Turno actualizado correctamente.'
        );
    }

    $actual = $this->supabase->select(
        'turnos',
        'id_turno,hora_inicio,hora_fin',
        ['id_turno' => "eq.{$id}"],
        ['maybeSingle' => true]
    );

    if ($actual['error'] !== null) {
        return $this->logAndRespondError(
            'DirectorController::actualizarTurno',
            $actual['error'],
            'No se pudo consultar el turno que se desea actualizar.',
            500
        );
    }

    if (!is_array($actual['data'])) {
        return Http::json([
            'mensaje' => 'El turno indicado no existe.',
        ], 404);
    }

    $horarioFinal = [
        'hora_inicio' => $body['hora_inicio']
            ?? $actual['data']['hora_inicio'],
        'hora_fin' => $body['hora_fin']
            ?? $actual['data']['hora_fin'],
    ];

    if ($err = $this->validarRangoHorario($horarioFinal)) {
        return $err;
    }

    return $this->actualizarItemCatalogo(
        $req,
        'turnos',
        'id_turno',
        $camposPermitidos,
        'Turno actualizado correctamente.'
    );
}

    /* =========================================================
     * ASIGNACIONES DOCENTES
     * ========================================================= */

    public function listarAsignaciones(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'asignaciones_docentes',
            'id_asignacion,id_docente,id_asignatura,id_seccion,id_periodo,es_docente_guia,estado',
            [],
            ['order' => 'id_asignacion.asc']
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'DirectorController::listarAsignaciones',
                $res['error'],
                'No se pudieron consultar las asignaciones docentes.',
                500
            );
        }

        return Http::json([
            'asignaciones' => $res['data'] ?? [],
        ], 200);
    }

    public function crearAsignacion(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];

        if (!is_array($body)) {
            return Http::json([
                'mensaje' => 'Los datos de la asignación no son válidos.',
            ], 400);
        }

        $idDocente = $this->enteroPositivo($body['id_docente'] ?? null);
        $idAsignatura = $this->enteroPositivo($body['id_asignatura'] ?? null);
        $idSeccion = $this->enteroPositivo($body['id_seccion'] ?? null);
        $idPeriodo = $this->enteroPositivo($body['id_periodo'] ?? null);

        $esGuia = $this->normalizarEstadoBool(
            $body['es_docente_guia'] ?? false
        );

        $estado = $this->normalizarEstadoBool(
            $body['estado'] ?? true
        );

        if (
            $idDocente === null
            || $idAsignatura === null
            || $idSeccion === null
            || $idPeriodo === null
            || $esGuia === null
            || $estado === null
        ) {
            return Http::json([
                'mensaje' => 'Docente, asignatura, sección y período son obligatorios. Los estados deben ser válidos.',
            ], 400);
        }

        $datos = [
            'id_docente' => $idDocente,
            'id_asignatura' => $idAsignatura,
            'id_seccion' => $idSeccion,
            'id_periodo' => $idPeriodo,
            'es_docente_guia' => $esGuia,
            'estado' => $estado,
        ];

        if ($estado === true) {
            $validacion = $this->validarEntidadesAsignacion(
                $datos,
                'DirectorController::crearAsignacion'
            );

            if ($validacion !== null) {
                return $validacion;
            }

            $conflicto = $this->validarConflictosAsignacion($datos);

            if ($conflicto !== null) {
                return $conflicto;
            }
        }

        $res = $this->supabase->insert(
            'asignaciones_docentes',
            $datos,
            true
        );

        if ($res['error'] !== null) {
            $errorIntegridad = $this->responderErrorIntegridadPostgres(
                'DirectorController::crearAsignacion',
                $res,
                'La asignatura, sección y período ya tienen una asignación activa o existe un conflicto de docente.',
                'No se pudo registrar la asignación debido a una restricción de integridad.'
            );

            if ($errorIntegridad !== null) {
                return $errorIntegridad;
            }

            return $this->logAndRespondError(
                'DirectorController::crearAsignacion',
                is_string($res['error'])
                    ? $res['error']
                    : (json_encode($res['error'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: 'Error de Supabase.'),
                'No se pudo registrar la asignación docente.',
                (int) ($res['status'] ?? 400)
            );
        }

        $asignacion = $res['data'];

        if (is_array($asignacion) && array_is_list($asignacion)) {
            $asignacion = $asignacion[0] ?? null;
        }

        if (!is_array($asignacion)) {
            return Http::json([
                'mensaje' => 'La asignación se registró, pero no se pudo recuperar su información.',
            ], 500);
        }

        return Http::json([
            'mensaje' => 'Asignación docente registrada correctamente.',
            'asignacion' => $asignacion,
        ], 201);
    }

public function actualizarAsignacion(array $req): array
{
    if ($err = $this->asegurarDb()) {
        return $err;
    }

    $id = $this->enteroPositivo($req['params']['id'] ?? null);
    $body = $req['body'] ?? [];

    if ($id === null || !is_array($body) || $body === []) {
        return Http::json([
            'mensaje' => 'El identificador y los datos de actualización son obligatorios.',
        ], 400);
    }

    $camposPermitidos = [
        'id_docente',
        'id_asignatura',
        'id_seccion',
        'id_periodo',
        'es_docente_guia',
        'estado',
    ];

    if (array_diff(array_keys($body), $camposPermitidos) !== []) {
        return Http::json([
            'mensaje' => 'La petición contiene campos no permitidos.',
        ], 400);
    }

    $actual = $this->supabase->select(
        'asignaciones_docentes',
        'id_asignacion,id_docente,id_asignatura,id_seccion,id_periodo,es_docente_guia,estado',
        ['id_asignacion' => 'eq.' . $id],
        ['maybeSingle' => true]
    );

    if ($actual['error'] !== null) {
        return $this->logAndRespondError(
            'DirectorController::actualizarAsignacion',
            is_string($actual['error'])
                ? $actual['error']
                : (json_encode(
                    $actual['error'],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                ) ?: 'Error de Supabase.'),
            'No se pudo consultar la asignación.',
            500
        );
    }

    if (!is_array($actual['data'])) {
        return Http::json([
            'mensaje' => 'La asignación indicada no existe.',
        ], 404);
    }

    $registroActual = $actual['data'];
    $datos = $registroActual;

    foreach (
        ['id_docente', 'id_asignatura', 'id_seccion', 'id_periodo']
        as $campo
    ) {
        if (array_key_exists($campo, $body)) {
            $valor = $this->enteroPositivo($body[$campo]);

            if ($valor === null) {
                return Http::json([
                    'mensaje' => "El campo {$campo} debe ser un entero positivo.",
                ], 400);
            }

            $datos[$campo] = $valor;
        }
    }

    foreach (['es_docente_guia', 'estado'] as $campo) {
        if (array_key_exists($campo, $body)) {
            $valor = $this->normalizarEstadoBool($body[$campo]);

            if ($valor === null) {
                return Http::json([
                    'mensaje' => "El campo {$campo} debe ser verdadero o falso.",
                ], 400);
            }

            $datos[$campo] = $valor;
        }
    }

    $cambios = [];

    foreach ($camposPermitidos as $campo) {
        if (
            array_key_exists($campo, $body)
            && (string) $datos[$campo] !== (string) $registroActual[$campo]
        ) {
            $cambios[$campo] = $datos[$campo];
        }
    }

    if ($cambios === []) {
        return Http::json([
            'mensaje' => 'No se detectaron cambios válidos en la asignación.',
        ], 400);
    }

    if (($datos['estado'] ?? false) === true) {
        $validacion = $this->validarEntidadesAsignacion(
            $datos,
            'DirectorController::actualizarAsignacion'
        );

        if ($validacion !== null) {
            return $validacion;
        }

        $conflicto = $this->validarConflictosAsignacion($datos, $id);

        if ($conflicto !== null) {
            return $conflicto;
        }
    }

    $res = $this->supabase->update(
        'asignaciones_docentes',
        $cambios,
        ['id_asignacion' => 'eq.' . $id],
        true
    );

    if ($res['error'] !== null) {
        if (
            (int) ($res['status'] ?? 0) === 406
            && $this->codigoErrorPostgres($res) === 'PGRST116'
        ) {
            return Http::json([
                'mensaje' => 'La asignación indicada ya no existe o no está disponible.',
            ], 404);
        }

        $estaActivando = (
            ($datos['estado'] ?? false) === true
            && $this->normalizarEstadoBool($registroActual['estado'] ?? false) === false
        );

        $estaDesactivando = (
            ($datos['estado'] ?? false) === false
            && $this->normalizarEstadoBool($registroActual['estado'] ?? false) === true
        );

        $mensajeIntegridad = match (true) {
            $estaActivando =>
                'No se puede activar la asignación debido a una restricción de integridad.',
            $estaDesactivando =>
                'No se puede desactivar la asignación debido a una restricción de integridad.',
            default =>
                'No se pudo actualizar la asignación debido a una restricción de integridad.'
        };

        $errorIntegridad = $this->responderErrorIntegridadPostgres(
            'DirectorController::actualizarAsignacion',
            $res,
            'La modificación genera un conflicto con otra asignación activa.',
            $mensajeIntegridad
        );

        if ($errorIntegridad !== null) {
            return $errorIntegridad;
        }

        return $this->logAndRespondError(
            'DirectorController::actualizarAsignacion',
            is_string($res['error'])
                ? $res['error']
                : (json_encode(
                    $res['error'],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                ) ?: 'Error de Supabase.'),
            'No se pudo actualizar la asignación docente.',
            (int) ($res['status'] ?? 400)
        );
    }

    if (empty($res['data'])) {
        return Http::json([
            'mensaje' => 'No se pudo actualizar la asignación.',
        ], 404);
    }

    return Http::json([
        'mensaje' => 'Asignación docente actualizada correctamente.',
        'asignacion' => $res['data'],
    ], 200);
}



public function cambiarEstadoAsignacion(array $req): array
{
    if ($err = $this->asegurarDb()) {
        return $err;
    }

    $id = $this->enteroPositivo($req['params']['id'] ?? null);
    $body = $req['body'] ?? [];

    if (
        $id === null
        || !is_array($body)
        || !array_key_exists('estado', $body)
    ) {
        return Http::json([
            'mensaje' => 'El identificador y el nuevo estado son obligatorios.',
        ], 400);
    }

    if (array_diff(array_keys($body), ['estado']) !== []) {
        return Http::json([
            'mensaje' => 'Solo se permite modificar el estado de la asignación.',
        ], 400);
    }

    $estado = $this->normalizarEstadoBool($body['estado']);

    if ($estado === null) {
        return Http::json([
            'mensaje' => 'El estado debe ser verdadero o falso.',
        ], 400);
    }

    $actual = $this->supabase->select(
        'asignaciones_docentes',
        'id_asignacion,id_docente,id_asignatura,id_seccion,id_periodo,es_docente_guia,estado',
        ['id_asignacion' => 'eq.' . $id],
        ['maybeSingle' => true]
    );

    if ($actual['error'] !== null) {
        return $this->logAndRespondError(
            'DirectorController::cambiarEstadoAsignacion',
            is_string($actual['error'])
                ? $actual['error']
                : (json_encode(
                    $actual['error'],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                ) ?: 'Error de Supabase.'),
            'No se pudo consultar la asignación.',
            500
        );
    }

    if (!is_array($actual['data'])) {
        return Http::json([
            'mensaje' => 'La asignación indicada no existe.',
        ], 404);
    }

    $registro = $actual['data'];

    if ($this->normalizarEstadoBool($registro['estado'] ?? false) === $estado) {
        return Http::json([
            'mensaje' => 'La asignación ya tiene ese estado.',
        ], 409);
    }

    $datos = $registro;
    $datos['estado'] = $estado;

    if ($estado === true) {
        $validacion = $this->validarEntidadesAsignacion(
            $datos,
            'DirectorController::cambiarEstadoAsignacion'
        );

        if ($validacion !== null) {
            return $validacion;
        }

        $conflicto = $this->validarConflictosAsignacion($datos, $id);

        if ($conflicto !== null) {
            return $conflicto;
        }
    }

    $res = $this->supabase->update(
        'asignaciones_docentes',
        ['estado' => $estado],
        ['id_asignacion' => 'eq.' . $id],
        true
    );

    if ($res['error'] !== null) {
        if (
            (int) ($res['status'] ?? 0) === 406
            && $this->codigoErrorPostgres($res) === 'PGRST116'
        ) {
            return Http::json([
                'mensaje' => 'La asignación indicada ya no existe o no está disponible.',
            ], 404);
        }

        $mensajeIntegridad = $estado
            ? 'No se puede activar la asignación debido a una restricción de integridad.'
            : 'No se puede desactivar la asignación debido a una restricción de integridad.';

        $errorIntegridad = $this->responderErrorIntegridadPostgres(
            'DirectorController::cambiarEstadoAsignacion',
            $res,
            'No se puede activar la asignación porque existe un conflicto con otra asignación activa.',
            $mensajeIntegridad
        );

        if ($errorIntegridad !== null) {
            return $errorIntegridad;
        }

        return $this->logAndRespondError(
            'DirectorController::cambiarEstadoAsignacion',
            is_string($res['error'])
                ? $res['error']
                : (json_encode(
                    $res['error'],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                ) ?: 'Error de Supabase.'),
            'No se pudo cambiar el estado de la asignación.',
            (int) ($res['status'] ?? 400)
        );
    }

    if (empty($res['data'])) {
        return Http::json([
            'mensaje' => 'No se pudo actualizar el estado de la asignación.',
        ], 404);
    }

    return Http::json([
        'mensaje' => $estado
            ? 'Asignación activada correctamente.'
            : 'Asignación desactivada correctamente.',
        'asignacion' => $res['data'],
    ], 200);
}


    private function validarEntidadesAsignacion(
        array $datos,
        string $contexto
    ): ?array {
        $entidades = [
            [
                'tabla' => 'docentes',
                'clave' => 'id_docente',
                'id' => $datos['id_docente'],
                'nombre' => 'El docente',
            ],
            [
                'tabla' => 'asignaturas',
                'clave' => 'id_asignatura',
                'id' => $datos['id_asignatura'],
                'nombre' => 'La asignatura',
            ],
            [
                'tabla' => 'secciones',
                'clave' => 'id_seccion',
                'id' => $datos['id_seccion'],
                'nombre' => 'La sección',
            ],
            [
                'tabla' => 'periodos_academicos',
                'clave' => 'id_periodo',
                'id' => $datos['id_periodo'],
                'nombre' => 'El período académico',
            ],
        ];

        foreach ($entidades as $entidad) {
            $res = $this->supabase->select(
                $entidad['tabla'],
                $entidad['clave'] . ',estado',
                [
                    $entidad['clave'] => 'eq.' . $entidad['id'],
                ],
                ['maybeSingle' => true]
            );

            if ($res['error'] !== null) {
                return $this->logAndRespondError(
                    $contexto,
                    is_string($res['error'])
                        ? $res['error']
                        : (json_encode($res['error'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: 'Error de Supabase.'),
                    'No se pudieron validar las entidades de la asignación.',
                    500
                );
            }

            if (!is_array($res['data'])) {
                return Http::json([
                    'mensaje' => $entidad['nombre'] . ' indicado no existe.',
                ], 404);
            }

            if (!$this->normalizarEstadoBool($res['data']['estado'] ?? null)) {
                return Http::json([
                    'mensaje' => $entidad['nombre'] . ' debe estar activo.',
                ], 409);
            }
        }

        return null;
    }

   private function validarConflictosAsignacion(
    array $datos,
    ?int $idExcluir = null
): ?array {
    /*
     * Las asignaciones inactivas conservan el historial,
     * pero no bloquean una nueva asignación activa.
     */
    if (($datos['estado'] ?? false) !== true) {
        return null;
    }

    $existente = $this->supabase->select(
        'asignaciones_docentes',
        'id_asignacion,id_docente',
        [
            'id_asignatura' => 'eq.' . $datos['id_asignatura'],
            'id_seccion' => 'eq.' . $datos['id_seccion'],
            'id_periodo' => 'eq.' . $datos['id_periodo'],
            'estado' => 'eq.true',
        ],
        ['limit' => 1]
    );

    if ($existente['error'] !== null) {
        return $this->logAndRespondError(
            'DirectorController::validarConflictosAsignacion',
            is_string($existente['error'])
                ? $existente['error']
                : (
                    json_encode(
                        $existente['error'],
                        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                    ) ?: 'Error de Supabase.'
                ),
            'No se pudieron verificar los conflictos de asignación.',
            500
        );
    }

    foreach (
        is_array($existente['data'])
            ? $existente['data']
            : [] as $fila
    ) {
        if (
            $idExcluir === null
            || (int) $fila['id_asignacion'] !== $idExcluir
        ) {
            return Http::json([
                'mensaje' => 'La asignatura ya tiene un docente activo en esa sección y período. Debes actualizar o desactivar la asignación existente antes de sustituirlo.',
            ], 409);
        }
    }

    /*
     * Solo puede existir un docente guía activo
     * por sección y período.
     */
    if (
        ($datos['es_docente_guia'] ?? false) === true
        && ($datos['estado'] ?? false) === true
    ) {
        $guias = $this->supabase->select(
            'asignaciones_docentes',
            'id_asignacion',
            [
                'id_seccion' => 'eq.' . $datos['id_seccion'],
                'id_periodo' => 'eq.' . $datos['id_periodo'],
                'es_docente_guia' => 'eq.true',
                'estado' => 'eq.true',
            ],
            ['limit' => 1]
        );

        if ($guias['error'] !== null) {
            return $this->logAndRespondError(
                'DirectorController::validarConflictosAsignacion',
                is_string($guias['error'])
                    ? $guias['error']
                    : (
                        json_encode(
                            $guias['error'],
                            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                        ) ?: 'Error de Supabase.'
                    ),
                'No se pudo verificar el docente guía de la sección.',
                500
            );
        }

        foreach (
            is_array($guias['data'])
                ? $guias['data']
                : [] as $guia
        ) {
            if (
                $idExcluir === null
                || (int) $guia['id_asignacion'] !== $idExcluir
            ) {
                return Http::json([
                    'mensaje' => 'La sección ya tiene un docente guía activo para ese período.',
                ], 409);
            }
        }
    }

    return null;
}
    /* =========================================================
     * SOLICITUDES DE MODIFICACIÓN DE NOTAS
     * ========================================================= */

    public function listarSolicitudesModificacion(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'solicitudes_modificacion_notas',
            'id_solicitud,id_calificacion,id_usuario_solicitante,id_usuario_autorizador,nota_anterior,nota_nueva,motivo,estado',
            [],
            ['order' => 'id_solicitud.desc']
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'DirectorController::listarSolicitudesModificacion',
                is_string($res['error'])
                    ? $res['error']
                    : (json_encode($res['error'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: 'Error de Supabase.'),
                'No se pudieron consultar las solicitudes de modificación.',
                500
            );
        }

        return Http::json([
            'solicitudes' => $res['data'] ?? [],
        ], 200);
    }

    public function resolverSolicitudModificacion(array $req): array
{
    if ($err = $this->asegurarDb()) {
        return $err;
    }

    $id = $this->enteroPositivo($req['params']['id'] ?? null);

    if ($id === null) {
        return Http::json([
            'mensaje' => 'ID de solicitud inválido.',
        ], 400);
    }

    $body = $req['body'] ?? [];

    if (!is_array($body)) {
        return Http::json([
            'mensaje' => 'Los datos de resolución no son válidos.',
        ], 400);
    }

    if (array_diff(array_keys($body), ['estado']) !== []) {
        return Http::json([
            'mensaje' => 'La petición contiene campos no permitidos.',
        ], 400);
    }

   $estadoSolicitud = $body['estado'] ?? null;

if (!is_string($estadoSolicitud)) {
    return Http::json([
        'mensaje' => 'El estado debe ser aprobada o rechazada.',
    ], 400);
}

$decision = strtoupper(trim($estadoSolicitud));

    if (!in_array($decision, ['APROBADA', 'RECHAZADA'], true)) {
        return Http::json([
            'mensaje' => 'El estado debe ser aprobada o rechazada.',
        ], 400);
    }

    $res = $this->supabase->rpc(
        'resolver_solicitud_modificacion_nota',
        [
            'p_id_solicitud' => $id,
            'p_decision' => $decision,
        ]
    );

    if ($res['error'] !== null) {
        $status = (int) ($res['status'] ?? 400);
        $codigo = $this->codigoErrorPostgres($res);

        $detalleInterno = is_string($res['error'])
            ? $res['error']
            : (
                json_encode(
                    $res['error'],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                ) ?: 'Error no serializable devuelto por Supabase.'
            );

        if ($status < 400 || $status > 599) {
            $status = 400;
        }

        if ($codigo === 'P0002') {
            $status = 404;
        } elseif (in_array($codigo, ['23505', '23514'], true)) {
            $status = 409;
        } elseif ($codigo === '42501') {
            $status = 403;
        }

        return $this->logAndRespondError(
            'DirectorController::resolverSolicitudModificacion',
            $detalleInterno,
            'No se pudo procesar la solicitud de modificación.',
            $status
        );
    }

    $resultado = $res['data'] ?? null;

    if (is_array($resultado) && array_is_list($resultado)) {
        $resultado = $resultado[0] ?? null;
    }

    if (!is_array($resultado)) {
        return Http::json([
            'mensaje' => 'La solicitud se procesó, pero no se recibió una respuesta válida.',
        ], 500);
    }

    return Http::json([
        'mensaje' => "Solicitud {$decision} correctamente.",
        'resultado' => $resultado,
    ], 200);
}
    /* =========================================================
     * BITÁCORA
     * ========================================================= */

    public function consultarBitacora(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'bitacora',
            'id_bitacora,id_usuario,accion,descripcion,motivo,fecha_hora',
            [],
            [
                'order' => 'fecha_hora.desc',
                'limit' => 200,
            ]
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'DirectorController::consultarBitacora',
                is_string($res['error'])
                    ? $res['error']
                    : (json_encode($res['error'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: 'Error de Supabase.'),
                'No se pudo consultar la bitácora.',
                500
            );
        }

        return Http::json([
            'bitacora' => $res['data'] ?? [],
        ], 200);
    }

    /* =========================================================
     * MÉTODOS PRIVADOS DE CATÁLOGO
     * ========================================================= */

    private function validarRangoHorario(array $body): ?array
{
    $horaInicio = $body['hora_inicio'] ?? null;
    $horaFin = $body['hora_fin'] ?? null;

    if (
        !is_string($horaInicio)
        || !is_string($horaFin)
    ) {
        return Http::json([
            'mensaje' => 'Indica horas de inicio y fin válidas (HH:MM o HH:MM:SS).',
        ], 400);
    }

    $horaInicio = trim($horaInicio);
    $horaFin = trim($horaFin);

    if (
        preg_match(self::PATRON_HORA, $horaInicio) !== 1
        || preg_match(self::PATRON_HORA, $horaFin) !== 1
    ) {
        return Http::json([
            'mensaje' => 'Indica horas de inicio y fin válidas (HH:MM o HH:MM:SS).',
        ], 400);
    }

    $partesInicio = array_map('intval', explode(':', $horaInicio));
    $partesFin = array_map('intval', explode(':', $horaFin));

    $horaInicioSegundos =
        ($partesInicio[0] * 3600)
        + ($partesInicio[1] * 60)
        + ($partesInicio[2] ?? 0);

    $horaFinSegundos =
        ($partesFin[0] * 3600)
        + ($partesFin[1] * 60)
        + ($partesFin[2] ?? 0);

    if ($horaInicioSegundos >= $horaFinSegundos) {
        return Http::json([
            'mensaje' => 'La hora de fin debe ser posterior a la hora de inicio.',
        ], 400);
    }

    return null;
}
                private function validarNombreGrado(mixed $valor): ?array
{
    // Se conserva la posibilidad de usar nombres no numéricos,
    // pero los grados expresados numéricamente deben ser enteros del 1 al 6.
    if (!is_string($valor) && !is_int($valor) && !is_float($valor)) {
        return Http::json([
            'mensaje' => 'El nombre del grado no es válido.',
        ], 400);
    }

    $nombre = trim((string) $valor);

    if ($nombre === '') {
        return Http::json([
            'mensaje' => 'El nombre del grado no puede estar vacío.',
        ], 400);
    }

    if (is_numeric($nombre)) {
        if (
            preg_match('/^[1-6]$/', $nombre) !== 1
        ) {
            return Http::json([
                'mensaje' => 'El grado debe ser un número entero entre 1 y 6.',
            ], 400);
        }
    }

    return null;
}

    private function crearItemCatalogo(
    array $req,
    string $tabla,
    array $camposRequeridos,
    array $camposPermitidos,
    string $mensajeExito
): array {
    if ($err = $this->asegurarDb()) {
        return $err;
    }

    $body = $req['body'] ?? [];

    if (!is_array($body)) {
        return Http::json([
            'mensaje' => 'Los datos del registro no son válidos.',
        ], 400);
    }

    if (array_diff(array_keys($body), $camposPermitidos) !== []) {
        return Http::json([
            'mensaje' => 'La petición contiene campos no permitidos.',
        ], 400);
    }

    foreach ($camposRequeridos as $campo) {
        $esNombreGrado = $tabla === 'grados' && $campo === 'nombre_grado';
        $valor = $body[$campo] ?? null;

        $tipoValido = $esNombreGrado
            ? (is_string($valor) || is_int($valor) || is_float($valor))
            : is_string($valor);

        if (!$tipoValido || trim((string) $valor) === '') {
            return Http::json([
                'mensaje' => "El campo {$campo} es obligatorio y no tiene un formato válido.",
            ], 400);
        }
    }

    $registro = [];

    foreach ($camposPermitidos as $campo) {
        if (!array_key_exists($campo, $body) || $body[$campo] === null) {
            continue;
        }

        if ($campo === 'estado') {
            $estado = $this->normalizarEstadoBool($body[$campo]);

            if ($estado === null) {
                return Http::json([
                    'mensaje' => 'El estado debe ser activo o inactivo.',
                ], 400);
            }

            $registro[$campo] = $estado;
            continue;
        }

        // El nombre del grado admite valores numéricos para validar 1 a 6.
        $esNombreGrado = $tabla === 'grados' && $campo === 'nombre_grado';
        $tipoValido = $esNombreGrado
            ? (is_string($body[$campo]) || is_int($body[$campo]) || is_float($body[$campo]))
            : is_string($body[$campo]);

        if (!$tipoValido) {
            return Http::json([
                'mensaje' => "El campo {$campo} debe tener un tipo de dato válido.",
            ], 400);
        }

        $valor = is_string($body[$campo])
            ? trim($body[$campo])
            : $body[$campo];

        $registro[$campo] = $valor;
    }

    if ($tabla === 'grados' && isset($registro['nombre_grado'])) {
        if ($err = $this->validarNombreGrado($registro['nombre_grado'])) {
            return $err;
        }
    }

    if ($tabla === 'turnos') {
        if ($err = $this->validarRangoHorario($registro)) {
            return $err;
        }
    }

    $res = $this->supabase->insert($tabla, $registro, true);

    if ($res['error'] !== null) {
        $errorIntegridad = $this->responderErrorIntegridadPostgres(
            "DirectorController::crearItemCatalogo:{$tabla}",
            $res,
            'Ya existe un registro con alguno de los valores únicos proporcionados.',
            'No se pudo crear el registro debido a una restricción de integridad.'
        );

        if ($errorIntegridad !== null) {
            return $errorIntegridad;
        }

        return $this->logAndRespondError(
            "DirectorController::{$tabla}",
            is_string($res['error'])
                ? $res['error']
                : (
                    json_encode(
                        $res['error'],
                        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                    ) ?: 'Error de Supabase.'
                ),
            "No se pudo guardar el registro en {$tabla}.",
            400
        );
    }

    return Http::json([
        'mensaje' => $mensajeExito,
        'registro' => $res['data'],
    ], 201);
}


private function actualizarItemCatalogo(
    array $req,
    string $tabla,
    string $clavePrimaria,
    array $camposPermitidos,
    string $mensajeExito
): array {
    if ($err = $this->asegurarDb()) {
        return $err;
    }

    $id = $this->enteroPositivo($req['params']['id'] ?? null);

    if ($id === null) {
        return Http::json([
            'mensaje' => "ID inválido para {$tabla}.",
        ], 400);
    }

    $body = $req['body'] ?? [];

    if (!is_array($body)) {
        return Http::json([
            'mensaje' => "Los datos de actualización de {$tabla} no son válidos.",
        ], 400);
    }

    if (array_diff(array_keys($body), $camposPermitidos) !== []) {
        return Http::json([
            'mensaje' => 'La petición contiene campos no permitidos.',
        ], 400);
    }

    $campos = [];

    foreach ($camposPermitidos as $campo) {
        if (!array_key_exists($campo, $body) || $body[$campo] === null) {
            continue;
        }

        if ($campo === 'estado') {
            $estado = $this->normalizarEstadoBool($body[$campo]);

            if ($estado === null) {
                return Http::json([
                    'mensaje' => 'El estado debe ser activo o inactivo.',
                ], 400);
            }

            $campos[$campo] = $estado;
            continue;
        }

        // Los campos restantes del catálogo son textuales.
        if (!is_string($body[$campo])) {
            return Http::json([
                'mensaje' => "El campo {$campo} debe ser una cadena de texto.",
            ], 400);
        }

        $valor = trim($body[$campo]);

        if (
            str_starts_with($campo, 'nombre_')
            && $valor === ''
        ) {
            return Http::json([
                'mensaje' => "El campo {$campo} no puede estar vacío.",
            ], 400);
        }

        $campos[$campo] = $valor;
    }

    if ($campos === []) {
        return Http::json([
            'mensaje' => 'No se enviaron campos válidos para actualizar.',
        ], 400);
    }

    if ($tabla === 'grados' && isset($campos['nombre_grado'])) {
        if ($err = $this->validarNombreGrado($campos['nombre_grado'])) {
            return $err;
        }
    }

    $res = $this->supabase->update(
        $tabla,
        $campos,
        [$clavePrimaria => "eq.{$id}"],
        true
    );

    if ($res['error'] !== null) {
        if (
            (int) ($res['status'] ?? 0) === 406
            && $this->codigoErrorPostgres($res) === 'PGRST116'
        ) {
            return Http::json([
                'mensaje' => "No se encontró el registro de {$tabla} que se desea actualizar.",
            ], 404);
        }

        $estaDesactivando = (
            array_key_exists('estado', $campos)
            && $campos['estado'] === false
        );

        $mensajeIntegridad = 'No se pudo actualizar el registro debido a una restricción de integridad.';

        if ($estaDesactivando) {
            $mensajeIntegridad = match ($tabla) {
                'asignaturas' =>
                    'No se puede desactivar la asignatura debido a una restricción de integridad.',
                'secciones' =>
                    'No se puede desactivar la sección debido a una restricción de integridad.',
                'grados' =>
                    'No se puede desactivar el grado debido a una restricción de integridad.',
                'aulas' =>
                    'No se puede desactivar el aula debido a una restricción de integridad.',
                'turnos' =>
                    'No se puede desactivar el turno debido a una restricción de integridad.',
                default =>
                    'No se puede desactivar el registro debido a una restricción de integridad.'
            };
        }

        $errorIntegridad = $this->responderErrorIntegridadPostgres(
            "DirectorController::actualizarItemCatalogo:{$tabla}",
            $res,
            'Ya existe un registro con alguno de los valores únicos proporcionados.',
            $mensajeIntegridad
        );

        if ($errorIntegridad !== null) {
            return $errorIntegridad;
        }

        return $this->logAndRespondError(
            "DirectorController::{$tabla}",
            is_string($res['error'])
                ? $res['error']
                : (json_encode(
                    $res['error'],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                ) ?: 'Error de Supabase.'),
            "No se pudo actualizar el registro en {$tabla}.",
            (int) ($res['status'] ?? 400)
        );
    }

    if (empty($res['data'])) {
        return Http::json([
            'mensaje' => "No se encontró el registro de {$tabla} que se desea actualizar.",
        ], 404);
    }

    return Http::json([
        'mensaje' => $mensajeExito,
        'registro' => $res['data'],
    ], 200);
}
}