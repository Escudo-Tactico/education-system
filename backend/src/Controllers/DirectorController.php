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

        $texto = strtolower(trim((string) $valor));

        if (in_array($texto, ['1', 'true', 'activo', 'activa', 'si', 'yes'], true)) {
            return true;
        }

        if (in_array($texto, ['0', 'false', 'inactivo', 'inactiva', 'no'], true)) {
            return false;
        }

        return null;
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

        $cedula = trim((string) ($body['cedula'] ?? ''));
        $idUsuario = $this->enteroPositivo($body['id_usuario'] ?? null);
        $nombres = trim((string) ($body['nombres'] ?? ''));
        $apellidos = trim((string) ($body['apellidos'] ?? ''));

        $telefono = isset($body['telefono'])
            ? trim((string) $body['telefono'])
            : null;

        $correo = isset($body['correo'])
            ? trim((string) $body['correo'])
            : null;

        $direccion = isset($body['direccion'])
            ? trim((string) $body['direccion'])
            : null;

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
        $campos = [];

        foreach (
            ['cedula', 'nombres', 'apellidos', 'telefono', 'correo', 'direccion']
            as $campo
        ) {
            if (array_key_exists($campo, $body) && $body[$campo] !== null) {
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
        }

        if (
            array_key_exists('id_usuario', $body)
            && $body['id_usuario'] !== null
            && $body['id_usuario'] !== ''
        ) {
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

        // Usa la sesión autenticada. Requiere policy RLS UPDATE para DIRECTOR.
        $res = $this->supabase->update(
            'docentes',
            $campos,
            ['id_docente' => "eq.{$id}"],
            true
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'DirectorController::actualizarDocente',
                $res['error'],
                'No se pudo actualizar el docente.',
                400
            );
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
        if ($err = $this->validarRangoHorario($req['body'] ?? [])) {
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
        $body = $req['body'] ?? [];

        if (
            array_key_exists('hora_inicio', $body)
            || array_key_exists('hora_fin', $body)
        ) {
            if ($err = $this->validarRangoHorario($body)) {
                return $err;
            }
        }

        return $this->actualizarItemCatalogo(
            $req,
            'turnos',
            'id_turno',
            ['nombre_turno', 'hora_inicio', 'hora_fin', 'estado'],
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

        // Usa el JWT del Director y las políticas RLS de la tabla.
        $res = $this->supabase->insert(
            'asignaciones_docentes',
            $datos,
            true
        );

        if ($res['error'] !== null) {
            $codigo = $res['data']['code'] ?? null;

            if ($codigo === '23505') {
                return Http::json([
                    'mensaje' => 'La asignatura, sección y período ya tienen una asignación registrada.',
                ], 409);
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
                    : (json_encode($actual['error'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: 'Error de Supabase.'),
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

        // Usa el JWT del Director y las políticas RLS de la tabla.
        $res = $this->supabase->update(
            'asignaciones_docentes',
            $cambios,
            ['id_asignacion' => 'eq.' . $id],
            true
        );

        if ($res['error'] !== null) {
            $codigo = $res['data']['code'] ?? null;

            if ($codigo === '23505') {
                return Http::json([
                    'mensaje' => 'La modificación genera un conflicto con otra asignación existente.',
                ], 409);
            }

            return $this->logAndRespondError(
                'DirectorController::actualizarAsignacion',
                is_string($res['error'])
                    ? $res['error']
                    : (json_encode($res['error'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: 'Error de Supabase.'),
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
                    : (json_encode($actual['error'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: 'Error de Supabase.'),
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

        if ((bool) $registro['estado'] === $estado) {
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

        // Usa el JWT del Director y las políticas RLS de la tabla.
        $res = $this->supabase->update(
            'asignaciones_docentes',
            ['estado' => $estado],
            ['id_asignacion' => 'eq.' . $id],
            true
        );

        if ($res['error'] !== null) {
            $codigo = $res['data']['code'] ?? null;

            if ($codigo === '23505') {
                return Http::json([
                    'mensaje' => 'No se puede activar la asignación porque existe un conflicto con otra asignación.',
                ], 409);
            }

            return $this->logAndRespondError(
                'DirectorController::cambiarEstadoAsignacion',
                is_string($res['error'])
                    ? $res['error']
                    : (json_encode($res['error'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: 'Error de Supabase.'),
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
        $existente = $this->supabase->select(
            'asignaciones_docentes',
            'id_asignacion,id_docente',
            [
                'id_asignatura' => 'eq.' . $datos['id_asignatura'],
                'id_seccion' => 'eq.' . $datos['id_seccion'],
                'id_periodo' => 'eq.' . $datos['id_periodo'],
            ],
            ['limit' => 1]
        );

        if ($existente['error'] !== null) {
            return $this->logAndRespondError(
                'DirectorController::validarConflictosAsignacion',
                is_string($existente['error'])
                    ? $existente['error']
                    : (json_encode($existente['error'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: 'Error de Supabase.'),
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
                    'mensaje' => 'La asignatura ya está asignada a esa sección y período. Debes actualizar la asignación existente para sustituir al docente.',
                ], 409);
            }
        }

        if (
            $datos['es_docente_guia'] === true
            && $datos['estado'] === true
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
                        : (json_encode($guias['error'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: 'Error de Supabase.'),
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

        $decision = strtoupper(trim(
            (string) ($req['body']['estado'] ?? '')
        ));

        if (!in_array($decision, ['APROBADA', 'RECHAZADA'], true)) {
            return Http::json([
                'mensaje' => 'El estado debe ser aprobada o rechazada.',
            ], 400);
        }

        /*
         * La RPC realiza dentro de una sola transacción:
         * - Validación de sesión y rol DIRECTOR.
         * - Bloqueo y comprobación de la solicitud pendiente.
         * - Validación de la nota anterior.
         * - Actualización de la calificación si se aprueba.
         * - Actualización del estado de la solicitud.
         *
         * No se envían id_usuario_autorizador ni fecha_respuesta:
         * la función y el trigger de PostgreSQL se encargan de ello.
         */
        $res = $this->supabase->rpc(
            'resolver_solicitud_modificacion_nota',
            [
                'p_id_solicitud' => $id,
                'p_decision' => $decision,
            ]
        );

        if ($res['error'] !== null) {
            $status = (int) ($res['status'] ?? 400);

            $codigo = null;

            if (is_array($res['data'] ?? null)) {
                $codigo = $res['data']['code'] ?? null;
            }

            if ($codigo === null && is_array($res['error'])) {
                $codigo = $res['error']['code'] ?? null;
            }

            if (is_string($res['error'])) {
                $detalleInterno = $res['error'];
            } else {
                $detalleInterno = json_encode(
                    $res['error'],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                );

                if ($detalleInterno === false) {
                    $detalleInterno = 'Error no serializable devuelto por Supabase.';
                }
            }

            if ($status < 400 || $status > 599) {
                $status = 400;
            }

            if ($codigo === 'P0002') {
                $status = 404;
            } elseif ($codigo === '23505') {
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
        $horaInicio = trim((string) ($body['hora_inicio'] ?? ''));
        $horaFin = trim((string) ($body['hora_fin'] ?? ''));

        if (
            preg_match(self::PATRON_HORA, $horaInicio) !== 1
            || preg_match(self::PATRON_HORA, $horaFin) !== 1
        ) {
            return Http::json([
                'mensaje' => 'Indica horas de inicio y fin válidas (HH:MM).',
            ], 400);
        }

        $inicioMin = (int) substr($horaInicio, 0, 2) * 60
            + (int) substr($horaInicio, 3, 2);

        $finMin = (int) substr($horaFin, 0, 2) * 60
            + (int) substr($horaFin, 3, 2);

        if ($inicioMin >= $finMin) {
            return Http::json([
                'mensaje' => 'La hora de fin debe ser posterior a la hora de inicio.',
            ], 400);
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

        foreach ($camposRequeridos as $campo) {
            if (
                !isset($body[$campo])
                || trim((string) $body[$campo]) === ''
            ) {
                return Http::json([
                    'mensaje' => "El campo {$campo} es obligatorio.",
                ], 400);
            }
        }

        $registro = [];

        foreach ($camposPermitidos as $campo) {
            if (!array_key_exists($campo, $body) || $body[$campo] === null) {
                continue;
            }

            $valor = is_string($body[$campo])
                ? trim($body[$campo])
                : $body[$campo];

            if ($campo === 'estado') {
                $estado = $this->normalizarEstadoBool($valor);

                if ($estado === null) {
                    return Http::json([
                        'mensaje' => 'El estado debe ser activo o inactivo.',
                    ], 400);
                }

                $valor = $estado;
            }

            $registro[$campo] = $valor;
        }

        if (
            $tabla === 'grados'
            && isset($registro['nombre_grado'])
            && is_numeric($registro['nombre_grado'])
        ) {
            $numGrado = (int) $registro['nombre_grado'];

            if ($numGrado < 1 || $numGrado > 6) {
                return Http::json([
                    'mensaje' => 'El grado debe estar entre 1 y 6.',
                ], 400);
            }
        }

        $res = $this->supabase->insert($tabla, $registro, true);

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                "DirectorController::{$tabla}",
                is_string($res['error'])
                    ? $res['error']
                    : (json_encode($res['error'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: 'Error de Supabase.'),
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
        $campos = [];

        foreach ($camposPermitidos as $campo) {
            if (!array_key_exists($campo, $body) || $body[$campo] === null) {
                continue;
            }

            $valor = is_string($body[$campo])
                ? trim($body[$campo])
                : $body[$campo];

            if ($campo === 'estado') {
                $estado = $this->normalizarEstadoBool($valor);

                if ($estado === null) {
                    return Http::json([
                        'mensaje' => 'El estado debe ser activo o inactivo.',
                    ], 400);
                }

                $valor = $estado;
            } elseif (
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

        $res = $this->supabase->update(
            $tabla,
            $campos,
            [$clavePrimaria => "eq.{$id}"],
            true
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                "DirectorController::{$tabla}",
                is_string($res['error'])
                    ? $res['error']
                    : (json_encode($res['error'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: 'Error de Supabase.'),
                "No se pudo actualizar el registro en {$tabla}.",
                400
            );
        }

        return Http::json([
            'mensaje' => $mensajeExito,
            'registro' => $res['data'],
        ], 200);
    }
}
