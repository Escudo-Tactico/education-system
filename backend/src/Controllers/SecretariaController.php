<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Http;

/**
 * Controlador de Secretaría: estudiantes, secciones, inscripciones, documentos, horarios y reportes.
 */
final class SecretariaController extends BaseController
{
    public function listarEstudiantes(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'Estudiantes',
            'id_estudiante,cedula_escolar,nombres,apellidos,fecha_nacimiento,sexo,direccion,estado',
            [],
            ['order' => 'id_estudiante.desc']
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::listarEstudiantes', $res['error'], 'No se pudieron consultar los estudiantes.', 500);
        }

        return Http::json(['estudiantes' => $res['data'] ?? []], 200);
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
        $fechaNacimiento = (string) ($body['fecha_nacimiento'] ?? '');

        if ($cedulaEscolar === '' || $nombres === '' || $apellidos === '' || $fechaNacimiento === '') {
            return Http::json(['mensaje' => 'Cédula escolar, nombres, apellidos y fecha de nacimiento son obligatorios.'], 400);
        }

        $res = $this->supabase->insert('Estudiantes', [
            'cedula_escolar' => $cedulaEscolar,
            'nombres' => $nombres,
            'apellidos' => $apellidos,
            'fecha_nacimiento' => $fechaNacimiento,
            'sexo' => $body['sexo'] ?? null,
            'direccion' => $body['direccion'] ?? null,
            'estado' => $body['estado'] ?? 'activo',
        ], true);

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::registrarEstudiante', $res['error'], 'No se pudo registrar al estudiante.', 400);
        }

        return Http::json(['mensaje' => 'Estudiante registrado correctamente.', 'estudiante' => $res['data']], 201);
    }

    public function listarSecciones(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'Secciones',
            'id_seccion,id_grado,nombre_seccion,capacidad,estado',
            [],
            ['order' => 'id_seccion.asc']
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::listarSecciones', $res['error'], 'No se pudieron consultar las secciones.', 500);
        }

        return Http::json(['secciones' => $res['data'] ?? []], 200);
    }

    public function crearSeccion(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];

        $gradoValidado = $this->validarRangoEntero($body['id_grado'] ?? null, 'id_grado', 1, 6);
        if (!$gradoValidado['valido']) {
            return Http::json(['mensaje' => $gradoValidado['mensaje']], 400);
        }

        $nombreSeccion = trim((string) ($body['nombre_seccion'] ?? ''));
        if ($nombreSeccion === '') {
            return Http::json(['mensaje' => 'El nombre de sección es obligatorio.'], 400);
        }

        $capacidadValidado = $this->validarEnteroPositivo($body['capacidad'] ?? null, 'capacidad');
        if (!$capacidadValidado['valido']) {
            return Http::json(['mensaje' => $capacidadValidado['mensaje']], 400);
        }

        $res = $this->supabase->insert('Secciones', [
            'id_grado' => $gradoValidado['valor'],
            'nombre_seccion' => $nombreSeccion,
            'capacidad' => $capacidadValidado['valor'],
            'estado' => $body['estado'] ?? 'activo',
        ], true);

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::crearSeccion', $res['error'], 'No se pudo registrar la sección.', 400);
        }

        return Http::json(['mensaje' => 'Sección registrada correctamente.', 'seccion' => $res['data']], 201);
    }

    public function listarInscripciones(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'Inscripciones',
            'id_inscripcion,id_estudiante,id_periodo,id_grado,id_seccion,fecha_inscripcion,estado',
            [],
            ['order' => 'id_inscripcion.desc']
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::listarInscripciones', $res['error'], 'No se pudieron consultar las inscripciones.', 500);
        }

        return Http::json(['inscripciones' => $res['data'] ?? []], 200);
    }

    public function registrarInscripcion(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];

        $estudianteValidado = $this->validarEnteroPositivo($body['id_estudiante'] ?? null, 'id_estudiante');
        if (!$estudianteValidado['valido']) {
            return Http::json(['mensaje' => $estudianteValidado['mensaje']], 400);
        }

        $periodoValidado = $this->validarEnteroPositivo($body['id_periodo'] ?? null, 'id_periodo');
        if (!$periodoValidado['valido']) {
            return Http::json(['mensaje' => $periodoValidado['mensaje']], 400);
        }

        $gradoValidado = $this->validarRangoEntero($body['id_grado'] ?? null, 'id_grado', 1, 6);
        if (!$gradoValidado['valido']) {
            return Http::json(['mensaje' => $gradoValidado['mensaje']], 400);
        }

        $seccionValidado = $this->validarEnteroPositivo($body['id_seccion'] ?? null, 'id_seccion');
        if (!$seccionValidado['valido']) {
            return Http::json(['mensaje' => $seccionValidado['mensaje']], 400);
        }

        $estadosValidos = ['aceptada', 'en espera', 'rechazada'];
        $estadoRecibido = $body['estado'] ?? null;
        if ($estadoRecibido !== null) {
            $estado = strtolower(trim((string) $estadoRecibido));
            if (!in_array($estado, $estadosValidos, true)) {
                return Http::json(['mensaje' => 'El estado de inscripción debe ser aceptada, en espera o rechazada.'], 400);
            }
        } else {
            $estado = 'en espera';
        }

        $res = $this->supabase->insert('Inscripciones', [
            'id_estudiante' => $estudianteValidado['valor'],
            'id_periodo' => $periodoValidado['valor'],
            'id_grado' => $gradoValidado['valor'],
            'id_seccion' => $seccionValidado['valor'],
            'fecha_inscripcion' => $body['fecha_inscripcion'] ?? gmdate('Y-m-d'),
            'estado' => $estado,
        ], true);

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::registrarInscripcion', $res['error'], 'No se pudo registrar la inscripción.', 400);
        }

        return Http::json(['mensaje' => 'Inscripción registrada correctamente.', 'inscripcion' => $res['data']], 201);
    }

    public function actualizarEstadoInscripcion(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $idInscripcion = $req['params']['id'] ?? $req['body']['id_inscripcion'] ?? null;
        if (!$idInscripcion) {
            return Http::json(['mensaje' => 'ID de inscripción requerido.'], 400);
        }

        $body = $req['body'] ?? [];
        $estado = strtolower(trim((string) ($body['estado'] ?? '')));
        $estadosValidos = ['aceptada', 'en espera', 'rechazada'];
        if (!in_array($estado, $estadosValidos, true)) {
            return Http::json(['mensaje' => 'Estado inválido. Use aceptada, en espera o rechazada.'], 400);
        }

        $res = $this->supabase->update('Inscripciones', ['estado' => $estado], ['id_inscripcion' => "eq.{$idInscripcion}"], true);
        if ($res['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::actualizarEstadoInscripcion', $res['error'], 'No se pudo actualizar el estado de la inscripción.', 500);
        }

        return Http::json(['mensaje' => 'Estado de inscripción actualizado correctamente.'], 200);
    }

    public function listarDocumentos(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'Documentos',
            'id_documento,nombre_documento,descripcion,obligatorio,estado',
            [],
            ['order' => 'id_documento.asc']
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::listarDocumentos', $res['error'], 'No se pudieron consultar los documentos.', 500);
        }

        return Http::json(['documentos' => $res['data'] ?? []], 200);
    }

    public function guardarDocumento(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];

        // Flujo 1: registro de catálogo en Documentos
        if (!empty($body['nombre_documento'])) {
            $res = $this->supabase->insert('Documentos', [
                'nombre_documento' => trim((string) $body['nombre_documento']),
                'descripcion' => (string) ($body['descripcion'] ?? ''),
                'obligatorio' => (bool) ($body['obligatorio'] ?? false),
                'estado' => (string) ($body['estado'] ?? 'activo'),
            ], true);

            if ($res['error'] !== null) {
                return $this->logAndRespondError('SecretariaController::guardarDocumento', $res['error'], 'No se pudo guardar el documento.', 400);
            }

            return Http::json(['mensaje' => 'Documento guardado correctamente.', 'documento' => $res['data']], 201);
        }

        // Flujo 2: checklist de recaudos consignados por inscripción (enviado por secretaria.js)
        $idInscripcion = $body['id_inscripcion'] ?? null;
        $recaudos = $body['recaudos'] ?? null;
        if ($idInscripcion && is_array($recaudos) && count($recaudos) > 0) {
            $filas = array_map(fn (array $item): array => [
                'id_inscripcion' => $idInscripcion,
                'id_documento' => $item['id_documento'] ?? null,
                'estado' => $item['estado'] ?? 'pendiente',
                'fecha_entrega' => $item['fecha_entrega'] ?? null,
                'observacion' => $item['observacion'] ?? ($body['observacion'] ?? ''),
            ], $recaudos);

            $res = $this->supabase->insert('recaudos_inscripcion', $filas);
            if ($res['error'] !== null) {
                return $this->logAndRespondError('SecretariaController::guardarDocumento', $res['error'], 'No se pudo guardar el checklist de recaudos.', 400);
            }

            return Http::json(['mensaje' => 'Checklist de recaudos guardado correctamente.', 'recaudos' => $res['data'] ?? $filas], 201);
        }

        return Http::json(['mensaje' => 'El nombre del documento o la lista de recaudos de inscripción son obligatorios.'], 400);
    }

    public function listarHorarios(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $secciones = $this->supabase->select('Secciones', 'id_seccion,id_grado,nombre_seccion,capacidad,estado', [], ['order' => 'id_seccion.asc']);
        $grados = $this->supabase->select('Grados', 'id_grado,nombre_grado,estado', [], ['order' => 'id_grado.asc']);
        $aulas = $this->supabase->select('Aula', 'id_aula,nombre_aula,estado', [], ['order' => 'id_aula.asc']);
        $turnos = $this->supabase->select('Turnos', 'id_turno,nombre_turno,hora_inicio,hora_fin,estado', [], ['order' => 'id_turno.asc']);

        foreach ([$secciones, $grados, $aulas, $turnos] as $consulta) {
            if ($consulta['error'] !== null) {
                return $this->logAndRespondError('SecretariaController::listarHorarios', $consulta['error'], 'No se pudieron consultar los horarios.', 500);
            }
        }

        return Http::json([
            'secciones' => $secciones['data'] ?? [],
            'grados' => $grados['data'] ?? [],
            'aulas' => $aulas['data'] ?? [],
            'turnos' => $turnos['data'] ?? [],
        ], 200);
    }

    public function emitirReporte(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];
        $idEstudiante = $body['id_estudiante'] ?? null;
        $titulo = trim((string) ($body['titulo'] ?? ''));
        $comentario = trim((string) ($body['comentario'] ?? ''));

        if (!$idEstudiante || $titulo === '' || $comentario === '') {
            return Http::json(['mensaje' => 'Estudiante, título y comentario son obligatorios.'], 400);
        }

        $res = $this->supabase->insert('Reportes', [
            'id_estudiante' => $idEstudiante,
            'id_representante' => $body['id_representante'] ?? null,
            'id_usuario_autor' => $req['usuario']['id_usuario'] ?? null,
            'titulo' => $titulo,
            'tipo_reporte' => $body['tipo_reporte'] ?? 'administrativo',
            'comentario' => $comentario,
            'fecha_creacion' => gmdate('c'),
        ], true);

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::emitirReporte', $res['error'], 'No se pudo emitir el reporte.', 400);
        }

        return Http::json(['mensaje' => 'Reporte emitido correctamente.', 'reporte' => $res['data']], 201);
    }
}
