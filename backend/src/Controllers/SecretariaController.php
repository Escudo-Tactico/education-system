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
            'estudiantes',
            'id_estudiante,cedula_escolar,nombres,apellidos,fecha_nacimiento,sexo,direccion,estado,foto_url',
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
        if ($err = $this->asegurarClaveAdministrativa()) {
            return $err;
        }

        $body = $req['body'] ?? [];
        $cedulaEscolar = trim((string) ($body['cedula_escolar'] ?? ''));
        $nombres = trim((string) ($body['nombres'] ?? ''));
        $apellidos = trim((string) ($body['apellidos'] ?? ''));
        $fechaNacimiento = (string) ($body['fecha_nacimiento'] ?? '');
        $fotoUrl = trim((string) ($body['foto_url'] ?? ''));

        if ($fotoUrl !== '' && (
            filter_var($fotoUrl, FILTER_VALIDATE_URL) === false ||
            strtolower((string) parse_url($fotoUrl, PHP_URL_SCHEME)) !== 'https'
        )) {
            return Http::json(['mensaje' => 'La fotografía debe tener una URL HTTPS válida.'], 400);
        }

        if ($cedulaEscolar === '' || $nombres === '' || $apellidos === '' || $fechaNacimiento === '') {
            return Http::json(['mensaje' => 'Cédula escolar, nombres, apellidos y fecha de nacimiento son obligatorios.'], 400);
        }

        $res = $this->supabase->insertPrivileged('estudiantes', [
            'cedula_escolar' => $cedulaEscolar,
            'nombres' => $nombres,
            'apellidos' => $apellidos,
            'fecha_nacimiento' => $fechaNacimiento,
            'sexo' => $body['sexo'] ?? null,
            'direccion' => $body['direccion'] ?? null,
            'estado' => in_array(strtolower((string) ($body['estado'] ?? 'activo')), ['1', 'true', 'activo', 'si', 'yes'], true),
            'foto_url' => $fotoUrl !== '' ? $fotoUrl : null,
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
            'secciones',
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
        $idGrado = $body['id_grado'] ?? null;
        $nombreSeccion = trim((string) ($body['nombre_seccion'] ?? ''));
        $capacidad = $body['capacidad'] ?? null;

        if (!$idGrado || $nombreSeccion === '' || !$capacidad) {
            return Http::json(['mensaje' => 'Grado, nombre de sección y capacidad son obligatorios.'], 400);
        }

        $res = $this->supabase->insert('secciones', [
            'id_grado' => $idGrado,
            'nombre_seccion' => $nombreSeccion,
            'capacidad' => (int) $capacidad,
            'estado' => filter_var($body['estado'] ?? true, FILTER_VALIDATE_BOOLEAN),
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
            'inscripciones',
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
        $idEstudiante = $body['id_estudiante'] ?? null;
        $idPeriodo = $body['id_periodo'] ?? null;
        $idGrado = $body['id_grado'] ?? null;
        $idSeccion = $body['id_seccion'] ?? null;

        if (!$idEstudiante || !$idPeriodo || !$idGrado || !$idSeccion) {
            return Http::json(['mensaje' => 'Selecciona estudiante, período, grado y sección.'], 400);
        }

        $estadoInscripcion = strtoupper(trim((string) ($body['estado'] ?? 'ACTIVA')));
        if ($estadoInscripcion === 'ACTIVO') $estadoInscripcion = 'ACTIVA';
        if ($estadoInscripcion === 'INACTIVO') $estadoInscripcion = 'INACTIVA';
        if (!in_array($estadoInscripcion, ['ACTIVA', 'INACTIVA'], true)) {
            return Http::json(['mensaje' => 'El estado de la inscripción debe ser ACTIVA o INACTIVA.'], 400);
        }

        $res = $this->supabase->insert('inscripciones', [
            'id_estudiante' => $idEstudiante,
            'id_periodo' => $idPeriodo,
            'id_grado' => $idGrado,
            'id_seccion' => $idSeccion,
            'fecha_inscripcion' => $body['fecha_inscripcion'] ?? gmdate('Y-m-d'),
            'estado' => $estadoInscripcion,
        ], true);

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::registrarInscripcion', $res['error'], 'No se pudo registrar la inscripción.', 400);
        }

        return Http::json(['mensaje' => 'Inscripción registrada correctamente.', 'inscripcion' => $res['data']], 201);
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
            $res = $this->supabase->insert('documentos', [
                'nombre_documento' => trim((string) $body['nombre_documento']),
                'descripcion' => (string) ($body['descripcion'] ?? ''),
                'obligatorio' => (bool) ($body['obligatorio'] ?? false),
                'estado' => filter_var($body['estado'] ?? true, FILTER_VALIDATE_BOOLEAN),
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
            foreach ($recaudos as $item) {
                $entregado = array_key_exists('entregado', $item)
                    ? filter_var($item['entregado'], FILTER_VALIDATE_BOOLEAN)
                    : strtolower((string) ($item['estado'] ?? '')) === 'entregado';
                if (empty($item['id_documento']) || ($entregado && empty($item['fecha_entrega']))) {
                    return Http::json(['mensaje' => 'Cada recaudo debe indicar un documento y, si fue entregado, su fecha de entrega.'], 400);
                }
            }

            $filas = array_map(static function (array $item) use ($idInscripcion, $body): array {
                $entregado = array_key_exists('entregado', $item)
                    ? filter_var($item['entregado'], FILTER_VALIDATE_BOOLEAN)
                    : strtolower((string) ($item['estado'] ?? '')) === 'entregado';

                return [
                    'id_inscripcion' => $idInscripcion,
                    'id_documento' => $item['id_documento'] ?? null,
                    'entregado' => $entregado,
                    'fecha_entrega' => $entregado ? ($item['fecha_entrega'] ?? null) : null,
                    'ruta_archivo' => $item['ruta_archivo'] ?? null,
                    'observacion' => $item['observacion'] ?? ($body['observacion'] ?? ''),
                ];
            }, $recaudos);

            $res = $this->supabase->insert('inscripcion_documentos', $filas);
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

        $secciones = $this->supabase->select('secciones', 'id_seccion,id_grado,nombre_seccion,capacidad,estado', [], ['order' => 'id_seccion.asc']);
        $grados = $this->supabase->select('grados', 'id_grado,nombre_grado,estado', [], ['order' => 'id_grado.asc']);
        $aulas = $this->supabase->select('aulas', 'id_aula,nombre_aula,estado', [], ['order' => 'id_aula.asc']);
        $turnos = $this->supabase->select('turnos', 'id_turno,nombre_turno,hora_inicio,hora_fin,estado', [], ['order' => 'id_turno.asc']);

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
        $idRepresentante = $body['id_representante'] ?? null;
        $titulo = trim((string) ($body['titulo'] ?? ''));
        $comentario = trim((string) ($body['comentario'] ?? ''));

        if ((!$idEstudiante && !$idRepresentante) || $titulo === '' || $comentario === '') {
            return Http::json(['mensaje' => 'Estudiante, título y comentario son obligatorios.'], 400);
        }

        $res = $this->supabase->insert('reportes', [
            'id_estudiante' => $idEstudiante,
            'id_representante' => $idRepresentante,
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
