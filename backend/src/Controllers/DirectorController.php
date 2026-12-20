<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Http;

/**
 * Controlador de Dirección: docentes, catálogo académico, solicitudes y bitácora.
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
            return $this->logAndRespondError('DirectorController::listarDocentes', $res['error'], 'No se pudo consultar la lista de docentes.', 500);
        }

        return Http::json(['docentes' => $res['data'] ?? []], 200);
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
        $telefono = isset($body['telefono']) ? trim((string) $body['telefono']) : null;
        $correo = isset($body['correo']) ? trim((string) $body['correo']) : null;
        $direccion = isset($body['direccion']) ? trim((string) $body['direccion']) : null;
        $estado = $this->normalizarEstadoBool($body['estado'] ?? true);

        if ($cedula === '' || $nombres === '' || $apellidos === '' || $idUsuario === null) {
            return Http::json(['mensaje' => 'Cédula, nombres, apellidos y un ID de usuario válido son obligatorios.'], 400);
        }

        if (preg_match('/^-\s*\d/', $cedula) === 1 || ($telefono !== null && $telefono !== '' && preg_match('/^-\s*\d/', $telefono) === 1)) {
            return Http::json(['mensaje' => 'La cédula y el teléfono no pueden ser negativos.'], 400);
        }

        if ($correo !== null && $correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            return Http::json(['mensaje' => 'El correo electrónico del docente no es válido.'], 400);
        }

        if ($estado === null) {
            return Http::json(['mensaje' => 'El estado debe ser activo o inactivo.'], 400);
        }

        $dupRes = $this->supabase->select('docentes', 'id_docente', ['id_usuario' => "eq.{$idUsuario}"], ['maybeSingle' => true]);
        if ($dupRes['error'] !== null) {
            return $this->logAndRespondError('DirectorController::crearDocente', $dupRes['error'], 'No se pudo verificar el usuario del docente.', 500);
        }
        if (is_array($dupRes['data'] ?? null)) {
            return Http::json(['mensaje' => 'Ese usuario ya está asignado a otro docente.'], 409);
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
            return $this->logAndRespondError('DirectorController::crearDocente', $res['error'], 'No se pudo registrar al docente.', 400);
        }

        return Http::json(['mensaje' => 'Docente registrado correctamente.', 'docente' => $res['data']], 201);
    }

    public function actualizarDocente(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $id = $this->enteroPositivo($req['params']['id'] ?? null);
        if ($id === null) {
            return Http::json(['mensaje' => 'ID de docente inválido.'], 400);
        }

        $body = $req['body'] ?? [];
        $campos = [];

        foreach (['cedula', 'nombres', 'apellidos', 'telefono', 'correo', 'direccion'] as $campo) {
            if (array_key_exists($campo, $body) && $body[$campo] !== null) {
                $valor = trim((string) $body[$campo]);
                if (in_array($campo, ['cedula', 'nombres', 'apellidos'], true) && $valor === '') {
                    return Http::json(['mensaje' => "El campo {$campo} no puede estar vacío."], 400);
                }
                if (in_array($campo, ['cedula', 'telefono'], true) && $valor !== '' && preg_match('/^-\s*\d/', $valor) === 1) {
                    return Http::json(['mensaje' => "El campo {$campo} no puede ser negativo."], 400);
                }
                if ($campo === 'correo' && $valor !== '' && !filter_var($valor, FILTER_VALIDATE_EMAIL)) {
                    return Http::json(['mensaje' => 'El correo electrónico del docente no es válido.'], 400);
                }
                $campos[$campo] = $valor;
            }
        }

        if (array_key_exists('id_usuario', $body) && $body['id_usuario'] !== null && $body['id_usuario'] !== '') {
            $idUsuario = $this->enteroPositivo($body['id_usuario']);
            if ($idUsuario === null) {
                return Http::json(['mensaje' => 'El ID de usuario debe ser un entero positivo.'], 400);
            }
            $dupRes = $this->supabase->select('docentes', 'id_docente', ['id_usuario' => "eq.{$idUsuario}"], ['maybeSingle' => true]);
            if ($dupRes['error'] !== null) {
                return $this->logAndRespondError('DirectorController::actualizarDocente', $dupRes['error'], 'No se pudo verificar el usuario del docente.', 500);
            }
            if (is_array($dupRes['data'] ?? null) && (int) ($dupRes['data']['id_docente'] ?? 0) !== $id) {
                return Http::json(['mensaje' => 'Ese usuario ya está asignado a otro docente.'], 409);
            }
            $campos['id_usuario'] = $idUsuario;
        }

        if (array_key_exists('estado', $body) && $body['estado'] !== null) {
            $estado = $this->normalizarEstadoBool($body['estado']);
            if ($estado === null) {
                return Http::json(['mensaje' => 'El estado debe ser activo o inactivo.'], 400);
            }
            $campos['estado'] = $estado;
        }

        if ($campos === []) {
            return Http::json(['mensaje' => 'No se enviaron campos válidos para actualizar.'], 400);
        }

        $res = $this->supabase->update('docentes', $campos, ['id_docente' => "eq.{$id}"], true);
        if ($res['error'] !== null) {
            return $this->logAndRespondError('DirectorController::actualizarDocente', $res['error'], 'No se pudo actualizar el docente.', 400);
        }

        return Http::json(['mensaje' => 'Docente actualizado correctamente.', 'docente' => $res['data']], 200);
    }

    public function listarCatalogoAcademico(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $grados = $this->supabase->select('grados', '*', [], ['order' => 'id_grado.asc']);
        $secciones = $this->supabase->select('secciones', '*', [], ['order' => 'id_seccion.asc']);
        $asignaturas = $this->supabase->select('asignaturas', '*', [], ['order' => 'id_asignatura.asc']);
        $aulas = $this->supabase->select('aulas', '*', [], ['order' => 'id_aula.asc']);
        $turnos = $this->supabase->select('turnos', '*', [], ['order' => 'id_turno.asc']);

        foreach ([$grados, $secciones, $asignaturas, $aulas, $turnos] as $consulta) {
            if ($consulta['error'] !== null) {
                return $this->logAndRespondError('DirectorController::listarCatalogoAcademico', $consulta['error'], 'No se pudo cargar la estructura académica.', 500);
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
        if (array_key_exists('hora_inicio', $body) || array_key_exists('hora_fin', $body)) {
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
            return $this->logAndRespondError('DirectorController::listarSolicitudesModificacion', $res['error'], 'No se pudieron consultar las solicitudes de modificación.', 500);
        }

        return Http::json(['solicitudes' => $res['data'] ?? []], 200);
    }

    public function resolverSolicitudModificacion(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $id = $this->enteroPositivo($req['params']['id'] ?? null);
        if ($id === null) {
            return Http::json(['mensaje' => 'ID de solicitud inválido.'], 400);
        }

        $estado = strtoupper(trim((string) ($req['body']['estado'] ?? '')));
        if (!in_array($estado, ['APROBADA', 'RECHAZADA'], true)) {
            return Http::json(['mensaje' => 'El estado debe ser aprobada o rechazada.'], 400);
        }

        $actualRes = $this->supabase->select(
            'solicitudes_modificacion_notas',
            'id_solicitud,id_calificacion,nota_anterior,nota_nueva,estado',
            ['id_solicitud' => "eq.{$id}"],
            ['maybeSingle' => true]
        );
        if ($actualRes['error'] !== null) {
            return $this->logAndRespondError('DirectorController::resolverSolicitudModificacion', $actualRes['error'], 'No se pudo consultar la solicitud.', 500);
        }
        $actual = $actualRes['data'] ?? null;
        if (!is_array($actual)) {
            return Http::json(['mensaje' => 'La solicitud indicada no existe.'], 404);
        }
        if (strtoupper((string) ($actual['estado'] ?? '')) !== 'PENDIENTE') {
            return Http::json(['mensaje' => 'Esta solicitud ya fue procesada anteriormente.'], 409);
        }

        $res = $this->supabase->update(
            'solicitudes_modificacion_notas',
            [
                'estado' => $estado,
                'id_usuario_autorizador' => $req['usuario']['id_usuario'] ?? null,
                'fecha_respuesta' => gmdate('c'),
            ],
            ['id_solicitud' => "eq.{$id}", 'estado' => 'eq.PENDIENTE'],
            true
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError('DirectorController::resolverSolicitudModificacion', $res['error'], 'No se pudo procesar la solicitud de modificación.', 400);
        }

        $solicitud = $res['data'];
        if ($estado === 'APROBADA' && is_array($solicitud) && !empty($solicitud['id_calificacion'])) {
            $updNota = $this->supabase->update(
                'calificaciones',
                ['calificacion' => $solicitud['nota_nueva']],
                ['id_calificacion' => 'eq.' . $solicitud['id_calificacion']]
            );
            if ($updNota['error'] !== null) {
                $this->supabase->update(
                    'solicitudes_modificacion_notas',
                    ['estado' => 'PENDIENTE', 'id_usuario_autorizador' => null, 'fecha_respuesta' => null],
                    ['id_solicitud' => "eq.{$id}"]
                );
                return $this->logAndRespondError('DirectorController::resolverSolicitudModificacion', $updNota['error'], 'No se pudo actualizar la calificación; la solicitud volvió a pendiente.', 500);
            }
        }

        return Http::json(['mensaje' => "Solicitud {$estado} correctamente.", 'solicitud' => $solicitud], 200);
    }

    public function consultarBitacora(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'bitacora',
            'id_bitacora,id_usuario,accion,descripcion,motivo,fecha_hora',
            [],
            ['order' => 'fecha_hora.desc', 'limit' => 200]
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError('DirectorController::consultarBitacora', $res['error'], 'No se pudo consultar la bitácora.', 500);
        }

        return Http::json(['bitacora' => $res['data'] ?? []], 200);
    }

    private function validarRangoHorario(array $body): ?array
    {
        $horaInicio = trim((string) ($body['hora_inicio'] ?? ''));
        $horaFin = trim((string) ($body['hora_fin'] ?? ''));

        if (preg_match(self::PATRON_HORA, $horaInicio) !== 1 || preg_match(self::PATRON_HORA, $horaFin) !== 1) {
            return Http::json(['mensaje' => 'Indica horas de inicio y fin válidas (HH:MM).'], 400);
        }

        $inicioMin = (int) substr($horaInicio, 0, 2) * 60 + (int) substr($horaInicio, 3, 2);
        $finMin = (int) substr($horaFin, 0, 2) * 60 + (int) substr($horaFin, 3, 2);
        if ($inicioMin >= $finMin) {
            return Http::json(['mensaje' => 'La hora de fin debe ser posterior a la hora de inicio.'], 400);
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
            if (!isset($body[$campo]) || trim((string) $body[$campo]) === '') {
                return Http::json(['mensaje' => "El campo {$campo} es obligatorio."], 400);
            }
        }

        $registro = [];
        foreach ($camposPermitidos as $campo) {
            if (!array_key_exists($campo, $body) || $body[$campo] === null) {
                continue;
            }
            $valor = is_string($body[$campo]) ? trim($body[$campo]) : $body[$campo];
            if ($campo === 'estado') {
                $estado = $this->normalizarEstadoBool($valor);
                if ($estado === null) {
                    return Http::json(['mensaje' => 'El estado debe ser activo o inactivo.'], 400);
                }
                $valor = $estado;
            }
            $registro[$campo] = $valor;
        }

        if ($tabla === 'grados' && isset($registro['nombre_grado']) && is_numeric($registro['nombre_grado'])) {
            $numGrado = (int) $registro['nombre_grado'];
            if ($numGrado < 1 || $numGrado > 6) {
                return Http::json(['mensaje' => 'El grado debe estar entre 1 y 6.'], 400);
            }
        }

        $res = $this->supabase->insert($tabla, $registro, true);
        if ($res['error'] !== null) {
            return $this->logAndRespondError("DirectorController::{$tabla}", $res['error'], "No se pudo guardar el registro en {$tabla}.", 400);
        }

        return Http::json(['mensaje' => $mensajeExito, 'registro' => $res['data']], 201);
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
            return Http::json(['mensaje' => "ID inválido para {$tabla}."], 400);
        }

        $body = $req['body'] ?? [];
        $campos = [];
        foreach ($camposPermitidos as $campo) {
            if (!array_key_exists($campo, $body) || $body[$campo] === null) {
                continue;
            }
            $valor = is_string($body[$campo]) ? trim($body[$campo]) : $body[$campo];
            if ($campo === 'estado') {
                $estado = $this->normalizarEstadoBool($valor);
                if ($estado === null) {
                    return Http::json(['mensaje' => 'El estado debe ser activo o inactivo.'], 400);
                }
                $valor = $estado;
            } elseif (str_starts_with($campo, 'nombre_') && $valor === '') {
                return Http::json(['mensaje' => "El campo {$campo} no puede estar vacío."], 400);
            }
            $campos[$campo] = $valor;
        }

        if ($campos === []) {
            return Http::json(['mensaje' => 'No se enviaron campos válidos para actualizar.'], 400);
        }

        $res = $this->supabase->update($tabla, $campos, [$clavePrimaria => "eq.{$id}"], true);
        if ($res['error'] !== null) {
            return $this->logAndRespondError("DirectorController::{$tabla}", $res['error'], "No se pudo actualizar el registro en {$tabla}.", 400);
        }

        return Http::json(['mensaje' => $mensajeExito, 'registro' => $res['data']], 200);
    }
}
