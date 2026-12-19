<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Http;

/**
 * Controlador de Secretaría: estudiantes, representantes, secciones, inscripciones, documentos, horarios y reportes.
 */
final class SecretariaController extends BaseController
{
    private const ESTADOS_GENERALES = ['activo', 'inactivo'];
    private const ESTADOS_INSCRIPCION = ['pendiente', 'en_revision', 'aprobada', 'rechazada'];
    private const ESTADOS_RECAUDO = ['pendiente', 'entregado', 'opcional'];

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
        $fechaNacimiento = trim((string) ($body['fecha_nacimiento'] ?? ''));
        $estado = strtolower(trim((string) ($body['estado'] ?? 'activo')));

        if ($cedulaEscolar === '' || $nombres === '' || $apellidos === '' || $fechaNacimiento === '') {
            return Http::json(['mensaje' => 'Cédula escolar, nombres, apellidos y fecha de nacimiento son obligatorios.'], 400);
        }

        if (preg_match('/^-\s*\d/', $cedulaEscolar) === 1) {
            return Http::json(['mensaje' => 'La cédula escolar no puede ser negativa.'], 400);
        }

        if (!$this->fechaValida($fechaNacimiento)) {
            return Http::json(['mensaje' => 'La fecha de nacimiento debe tener formato válido (YYYY-MM-DD).'], 400);
        }

        if (!in_array($estado, self::ESTADOS_GENERALES, true)) {
            return Http::json(['mensaje' => 'El estado debe ser activo o inactivo.'], 400);
        }

        $res = $this->supabase->insert('Estudiantes', [
            'cedula_escolar' => $cedulaEscolar,
            'nombres' => $nombres,
            'apellidos' => $apellidos,
            'fecha_nacimiento' => $fechaNacimiento,
            'sexo' => isset($body['sexo']) ? trim((string) $body['sexo']) : null,
            'direccion' => isset($body['direccion']) ? trim((string) $body['direccion']) : null,
            'estado' => $estado,
        ], true);

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::registrarEstudiante', $res['error'], 'No se pudo registrar al estudiante.', 400);
        }

        return Http::json(['mensaje' => 'Estudiante registrado correctamente.', 'estudiante' => $res['data']], 201);
    }

    public function actualizarEstudiante(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $id = $this->enteroPositivo($req['params']['id'] ?? null);
        if ($id === null) {
            return Http::json(['mensaje' => 'ID de estudiante inválido.'], 400);
        }

        $body = $req['body'] ?? [];
        $campos = [];

        foreach (['cedula_escolar', 'nombres', 'apellidos', 'sexo', 'direccion'] as $campo) {
            if (array_key_exists($campo, $body) && $body[$campo] !== null) {
                $valor = trim((string) $body[$campo]);
                if ($campo === 'cedula_escolar' && preg_match('/^-\s*\d/', $valor) === 1) {
                    return Http::json(['mensaje' => 'La cédula escolar no puede ser negativa.'], 400);
                }
                if (in_array($campo, ['cedula_escolar', 'nombres', 'apellidos'], true) && $valor === '') {
                    return Http::json(['mensaje' => "El campo {$campo} no puede estar vacío."], 400);
                }
                $campos[$campo] = $valor;
            }
        }

        if (array_key_exists('fecha_nacimiento', $body) && $body['fecha_nacimiento'] !== null) {
            $fecha = trim((string) $body['fecha_nacimiento']);
            if (!$this->fechaValida($fecha)) {
                return Http::json(['mensaje' => 'La fecha de nacimiento debe tener formato válido (YYYY-MM-DD).'], 400);
            }
            $campos['fecha_nacimiento'] = $fecha;
        }

        if (array_key_exists('estado', $body) && $body['estado'] !== null) {
            $estado = strtolower(trim((string) $body['estado']));
            if (!in_array($estado, self::ESTADOS_GENERALES, true)) {
                return Http::json(['mensaje' => 'El estado debe ser activo o inactivo.'], 400);
            }
            $campos['estado'] = $estado;
        }

        if ($campos === []) {
            return Http::json(['mensaje' => 'No se enviaron campos válidos para actualizar.'], 400);
        }

        $res = $this->supabase->update('Estudiantes', $campos, ['id_estudiante' => "eq.{$id}"], true);
        if ($res['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::actualizarEstudiante', $res['error'], 'No se pudo actualizar el estudiante.', 400);
        }

        return Http::json(['mensaje' => 'Estudiante actualizado correctamente.', 'estudiante' => $res['data']], 200);
    }

    public function listarSecciones(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'Secciones',
            'id_seccion,id_grado,nombre_seccion,capacidad,id_aula,estado',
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
        $idGrado = $this->enteroPositivo($body['id_grado'] ?? null);
        $nombreSeccion = trim((string) ($body['nombre_seccion'] ?? ''));
        $capacidad = $this->enteroPositivo($body['capacidad'] ?? null);
        $idAula = $this->enteroPositivo($body['id_aula'] ?? null);
        $estado = strtolower(trim((string) ($body['estado'] ?? 'activo')));

        if ($idGrado === null || $nombreSeccion === '' || $capacidad === null || $idAula === null) {
            return Http::json(['mensaje' => 'Grado, nombre de sección, capacidad positiva y aula asignada son obligatorios.'], 400);
        }

        if (!in_array($estado, self::ESTADOS_GENERALES, true)) {
            return Http::json(['mensaje' => 'El estado debe ser activo o inactivo.'], 400);
        }

        $res = $this->supabase->insert('Secciones', [
            'id_grado' => $idGrado,
            'nombre_seccion' => $nombreSeccion,
            'capacidad' => $capacidad,
            'id_aula' => $idAula,
            'estado' => $estado,
        ], true);

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::crearSeccion', $res['error'], 'No se pudo registrar la sección.', 400);
        }

        return Http::json(['mensaje' => 'Sección registrada correctamente.', 'seccion' => $res['data']], 201);
    }

    public function actualizarSeccion(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $id = $this->enteroPositivo($req['params']['id'] ?? null);
        if ($id === null) {
            return Http::json(['mensaje' => 'ID de sección inválido.'], 400);
        }

        $body = $req['body'] ?? [];
        $campos = [];

        foreach (['id_grado', 'capacidad', 'id_aula'] as $campoInt) {
            if (array_key_exists($campoInt, $body) && $body[$campoInt] !== null) {
                $val = $this->enteroPositivo($body[$campoInt]);
                if ($val === null) {
                    return Http::json(['mensaje' => "El campo {$campoInt} debe ser un entero positivo."], 400);
                }
                $campos[$campoInt] = $val;
            }
        }

        if (array_key_exists('nombre_seccion', $body) && $body['nombre_seccion'] !== null) {
            $nombre = trim((string) $body['nombre_seccion']);
            if ($nombre === '') {
                return Http::json(['mensaje' => 'El nombre de la sección no puede estar vacío.'], 400);
            }
            $campos['nombre_seccion'] = $nombre;
        }

        if (array_key_exists('estado', $body) && $body['estado'] !== null) {
            $estado = strtolower(trim((string) $body['estado']));
            if (!in_array($estado, self::ESTADOS_GENERALES, true)) {
                return Http::json(['mensaje' => 'El estado debe ser activo o inactivo.'], 400);
            }
            $campos['estado'] = $estado;
        }

        if ($campos === []) {
            return Http::json(['mensaje' => 'No se enviaron campos válidos para actualizar.'], 400);
        }

        $res = $this->supabase->update('Secciones', $campos, ['id_seccion' => "eq.{$id}"], true);
        if ($res['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::actualizarSeccion', $res['error'], 'No se pudo actualizar la sección.', 400);
        }

        return Http::json(['mensaje' => 'Sección actualizada correctamente.', 'seccion' => $res['data']], 200);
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
        $idEstudiante = $this->enteroPositivo($body['id_estudiante'] ?? null);
        $idPeriodo = $this->enteroPositivo($body['id_periodo'] ?? null);
        $idGrado = $this->enteroPositivo($body['id_grado'] ?? null);
        $idSeccion = $this->enteroPositivo($body['id_seccion'] ?? null);
        $fechaInscripcion = trim((string) ($body['fecha_inscripcion'] ?? gmdate('Y-m-d')));
        $estado = strtolower(trim((string) ($body['estado'] ?? 'pendiente')));

        if ($idEstudiante === null || $idPeriodo === null || $idGrado === null || $idSeccion === null) {
            return Http::json(['mensaje' => 'Selecciona estudiante, período, grado y sección válidos.'], 400);
        }

        if (!$this->fechaValida($fechaInscripcion)) {
            return Http::json(['mensaje' => 'La fecha de inscripción debe tener formato válido (YYYY-MM-DD).'], 400);
        }

        if (!in_array($estado, self::ESTADOS_INSCRIPCION, true)) {
            return Http::json(['mensaje' => 'Estado de inscripción inválido.'], 400);
        }

        if ($errorRegla = $this->validarReglasInscripcion($idEstudiante, $idPeriodo, $idGrado, $idSeccion, null)) {
            return $errorRegla;
        }

        $res = $this->supabase->insert('Inscripciones', [
            'id_estudiante' => $idEstudiante,
            'id_periodo' => $idPeriodo,
            'id_grado' => $idGrado,
            'id_seccion' => $idSeccion,
            'fecha_inscripcion' => $fechaInscripcion,
            'estado' => $estado,
        ], true);

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::registrarInscripcion', $res['error'], 'No se pudo registrar la inscripción.', 400);
        }

        return Http::json(['mensaje' => 'Inscripción registrada correctamente.', 'inscripcion' => $res['data']], 201);
    }

    public function actualizarInscripcion(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $id = $this->enteroPositivo($req['params']['id'] ?? null);
        if ($id === null) {
            return Http::json(['mensaje' => 'ID de inscripción inválido.'], 400);
        }

        $actualRes = $this->supabase->select(
            'Inscripciones',
            'id_inscripcion,id_estudiante,id_periodo,id_grado,id_seccion,fecha_inscripcion,estado',
            ['id_inscripcion' => "eq.{$id}"],
            ['maybeSingle' => true]
        );
        if ($actualRes['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::actualizarInscripcion', $actualRes['error'], 'No se pudo consultar la inscripción.', 500);
        }
        $actual = $actualRes['data'] ?? null;
        if (!is_array($actual)) {
            return Http::json(['mensaje' => 'La inscripción indicada no existe.'], 404);
        }

        $body = $req['body'] ?? [];
        $campos = [];

        foreach (['id_estudiante', 'id_periodo', 'id_grado', 'id_seccion'] as $campoInt) {
            if (array_key_exists($campoInt, $body) && $body[$campoInt] !== null) {
                $val = $this->enteroPositivo($body[$campoInt]);
                if ($val === null) {
                    return Http::json(['mensaje' => "El campo {$campoInt} debe ser un entero positivo."], 400);
                }
                $campos[$campoInt] = $val;
            }
        }

        if (array_key_exists('fecha_inscripcion', $body) && $body['fecha_inscripcion'] !== null) {
            $fecha = trim((string) $body['fecha_inscripcion']);
            if (!$this->fechaValida($fecha)) {
                return Http::json(['mensaje' => 'La fecha de inscripción debe tener formato válido (YYYY-MM-DD).'], 400);
            }
            $campos['fecha_inscripcion'] = $fecha;
        }

        if (array_key_exists('estado', $body) && $body['estado'] !== null) {
            $estado = strtolower(trim((string) $body['estado']));
            if (!in_array($estado, self::ESTADOS_INSCRIPCION, true)) {
                return Http::json(['mensaje' => 'Estado de inscripción inválido.'], 400);
            }
            $campos['estado'] = $estado;
        }

        if ($campos === []) {
            return Http::json(['mensaje' => 'No se enviaron campos válidos para actualizar.'], 400);
        }

        $idEstudiante = (int) ($campos['id_estudiante'] ?? $actual['id_estudiante']);
        $idPeriodo = (int) ($campos['id_periodo'] ?? $actual['id_periodo']);
        $idGrado = (int) ($campos['id_grado'] ?? $actual['id_grado']);
        $idSeccion = (int) ($campos['id_seccion'] ?? $actual['id_seccion']);

        if ($errorRegla = $this->validarReglasInscripcion($idEstudiante, $idPeriodo, $idGrado, $idSeccion, $id)) {
            return $errorRegla;
        }

        $res = $this->supabase->update('Inscripciones', $campos, ['id_inscripcion' => "eq.{$id}"], true);
        if ($res['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::actualizarInscripcion', $res['error'], 'No se pudo actualizar la inscripción.', 400);
        }

        return Http::json(['mensaje' => 'Inscripción actualizada correctamente.', 'inscripcion' => $res['data']], 200);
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

    public function listarRecaudosPorInscripcion(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $idInscripcion = $this->enteroPositivo($req['params']['id'] ?? null);
        if ($idInscripcion === null) {
            return Http::json(['mensaje' => 'ID de inscripción inválido.'], 400);
        }

        $res = $this->supabase->select(
            'recaudos_inscripcion',
            '*',
            ['id_inscripcion' => "eq.{$idInscripcion}"]
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::listarRecaudosPorInscripcion', $res['error'], 'No se pudieron consultar los recaudos de la inscripción.', 500);
        }

        return Http::json(['recaudos' => $res['data'] ?? []], 200);
    }

    public function guardarDocumento(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];

        // Flujo 1: registro de catálogo en Documentos
        if (!empty($body['nombre_documento'])) {
            $estado = strtolower(trim((string) ($body['estado'] ?? 'activo')));
            if (!in_array($estado, self::ESTADOS_GENERALES, true)) {
                return Http::json(['mensaje' => 'El estado debe ser activo o inactivo.'], 400);
            }

            $res = $this->supabase->insert('Documentos', [
                'nombre_documento' => trim((string) $body['nombre_documento']),
                'descripcion' => (string) ($body['descripcion'] ?? ''),
                'obligatorio' => (bool) ($body['obligatorio'] ?? false),
                'estado' => $estado,
            ], true);

            if ($res['error'] !== null) {
                return $this->logAndRespondError('SecretariaController::guardarDocumento', $res['error'], 'No se pudo guardar el documento.', 400);
            }

            return Http::json(['mensaje' => 'Documento guardado correctamente.', 'documento' => $res['data']], 201);
        }

        // Flujo 2: checklist de recaudos consignados por inscripción (enviado por secretaria.js)
        $idInscripcion = $this->enteroPositivo($body['id_inscripcion'] ?? null);
        $recaudos = $body['recaudos'] ?? null;
        if ($idInscripcion !== null && is_array($recaudos) && count($recaudos) > 0) {
            $filas = [];
            foreach ($recaudos as $item) {
                if (!is_array($item)) {
                    return Http::json(['mensaje' => 'Formato inválido en la lista de recaudos.'], 400);
                }
                $idDocumento = $this->enteroPositivo($item['id_documento'] ?? null);
                $estadoRecaudo = strtolower(trim((string) ($item['estado'] ?? 'pendiente')));
                $fechaEntrega = $item['fecha_entrega'] ?? null;

                if ($idDocumento === null) {
                    return Http::json(['mensaje' => 'Cada recaudo debe indicar un id_documento válido.'], 400);
                }
                if (!in_array($estadoRecaudo, self::ESTADOS_RECAUDO, true)) {
                    return Http::json(['mensaje' => 'Estado de recaudo inválido.'], 400);
                }
                if ($fechaEntrega !== null && $fechaEntrega !== '' && !$this->fechaValida((string) $fechaEntrega)) {
                    return Http::json(['mensaje' => 'La fecha de entrega debe tener formato válido (YYYY-MM-DD).'], 400);
                }

                $filas[] = [
                    'id_inscripcion' => $idInscripcion,
                    'id_documento' => $idDocumento,
                    'estado' => $estadoRecaudo,
                    'fecha_entrega' => ($fechaEntrega === '' ? null : $fechaEntrega),
                    'observacion' => (string) ($item['observacion'] ?? ($body['observacion'] ?? '')),
                ];
            }

            $res = $this->supabase->insert('recaudos_inscripcion', $filas);
            if ($res['error'] !== null) {
                return $this->logAndRespondError('SecretariaController::guardarDocumento', $res['error'], 'No se pudo guardar el checklist de recaudos.', 400);
            }

            return Http::json(['mensaje' => 'Checklist de recaudos guardado correctamente.', 'recaudos' => $res['data'] ?? $filas], 201);
        }

        return Http::json(['mensaje' => 'El nombre del documento o la lista de recaudos de inscripción son obligatorios.'], 400);
    }

    public function listarRepresentantes(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'Representantes',
            'id_representante,id_usuario,cedula,Nombres,Apellidos,telefono,correo,direccion',
            [],
            ['order' => 'id_representante.desc']
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::listarRepresentantes', $res['error'], 'No se pudieron consultar los representantes.', 500);
        }

        return Http::json(['representantes' => $res['data'] ?? []], 200);
    }

    public function crearRepresentante(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];
        $cedula = trim((string) ($body['cedula'] ?? ''));
        $nombres = trim((string) ($body['Nombres'] ?? $body['nombres'] ?? ''));
        $apellidos = trim((string) ($body['Apellidos'] ?? $body['apellidos'] ?? ''));
        $telefono = trim((string) ($body['telefono'] ?? ''));
        $correo = trim((string) ($body['correo'] ?? ''));
        $direccion = trim((string) ($body['direccion'] ?? ''));
        $nombreUsuario = trim((string) ($body['nombre_usuario'] ?? ''));
        $password = (string) ($body['password'] ?? $body['contraseña'] ?? '');

        if ($cedula === '' || $nombres === '' || $apellidos === '' || $nombreUsuario === '' || $correo === '' || $password === '') {
            return Http::json(['mensaje' => 'Completa cédula, nombres, apellidos, usuario, correo y contraseña del representante.'], 400);
        }

        if (preg_match('/^-\s*\d/', $cedula) === 1 || ($telefono !== '' && preg_match('/^-\s*\d/', $telefono) === 1)) {
            return Http::json(['mensaje' => 'La cédula y el teléfono no pueden ser negativos.'], 400);
        }

        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            return Http::json(['mensaje' => 'El correo electrónico del representante no es válido.'], 400);
        }

        if (strlen($password) < 6) {
            return Http::json(['mensaje' => 'La contraseña debe tener al menos 6 caracteres.'], 400);
        }

        $rolRes = $this->supabase->select(
            'Roles',
            'Id_Rol,Nombre_rol',
            ['Nombre_rol' => 'ilike.*representante*'],
            ['maybeSingle' => true]
        );
        $rolRep = $rolRes['data'] ?? null;
        if (!is_array($rolRep) || empty($rolRep['Id_Rol'])) {
            return Http::json(['mensaje' => 'El rol de Representante no está configurado en la tabla Roles.'], 400);
        }

        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);
        $usuarioRes = $this->supabase->insert('Usuarios', [
            'id_rol' => $rolRep['Id_Rol'],
            'nombre_usuario' => $nombreUsuario,
            'correo' => $correo,
            'contraseña' => $hash,
            'estado' => 'activo',
            'fecha_creacion' => gmdate('c'),
        ], true);

        if ($usuarioRes['error'] !== null || !is_array($usuarioRes['data'])) {
            return $this->logAndRespondError('SecretariaController::crearRepresentante', (string) ($usuarioRes['error'] ?? 'Error creando usuario'), 'No se pudo crear la cuenta de usuario del representante.', 400);
        }

        $usuarioCreado = $usuarioRes['data'];
        unset($usuarioCreado['contraseña']);

        $repRes = $this->supabase->insert('Representantes', [
            'id_usuario' => $usuarioCreado['id_usuario'],
            'cedula' => $cedula,
            'Nombres' => $nombres,
            'Apellidos' => $apellidos,
            'telefono' => $telefono,
            'correo' => $correo,
            'direccion' => $direccion,
        ], true);

        if ($repRes['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::crearRepresentante', $repRes['error'], 'La cuenta fue creada, pero no se pudo registrar el perfil del representante.', 400);
        }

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
        $idEstudiante = $this->enteroPositivo($body['id_estudiante'] ?? null);
        $idRepresentante = $this->enteroPositivo($body['id_representante'] ?? null);
        $parentesco = trim((string) ($body['parentesco'] ?? ''));
        $esPrincipal = !empty($body['es_principal']) ? 1 : 0;

        if ($idEstudiante === null || $idRepresentante === null || $parentesco === '') {
            return Http::json(['mensaje' => 'Estudiante, representante y parentesco son obligatorios.'], 400);
        }

        $res = $this->supabase->insert('Estudiante-representante', [
            'id_estudiante' => $idEstudiante,
            'id_representante' => $idRepresentante,
            'parentesco' => $parentesco,
            'es_principal' => $esPrincipal,
        ], true);

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::vincularRepresentante', $res['error'], 'No se pudo vincular el representante con el estudiante.', 400);
        }

        return Http::json(['mensaje' => 'Representante vinculado correctamente.', 'vinculo' => $res['data']], 201);
    }

    public function listarHorarios(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $secciones = $this->supabase->select('Secciones', 'id_seccion,id_grado,nombre_seccion,capacidad,id_aula,estado', [], ['order' => 'id_seccion.asc']);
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

    public function listarReportes(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $res = $this->supabase->select(
            'Reportes',
            'id_reporte,id_estudiante,id_representante,id_usuario_autor,titulo,tipo_reporte,comentario,fecha_creacion',
            [],
            ['order' => 'fecha_creacion.desc', 'limit' => 200]
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::listarReportes', $res['error'], 'No se pudieron consultar las notificaciones.', 500);
        }

        return Http::json(['reportes' => $res['data'] ?? []], 200);
    }

    public function emitirReporte(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];
        $idEstudiante = $this->enteroPositivo($body['id_estudiante'] ?? null);
        $idRepresentante = null;
        if (isset($body['id_representante']) && $body['id_representante'] !== '' && $body['id_representante'] !== null) {
            $idRepresentante = $this->enteroPositivo($body['id_representante']);
            if ($idRepresentante === null) {
                return Http::json(['mensaje' => 'El ID de representante debe ser un entero positivo.'], 400);
            }
        }

        $titulo = trim((string) ($body['titulo'] ?? ''));
        $comentario = trim((string) ($body['comentario'] ?? ''));

        if ($idEstudiante === null || $titulo === '' || $comentario === '') {
            return Http::json(['mensaje' => 'Estudiante válido, título y comentario son obligatorios.'], 400);
        }

        $res = $this->supabase->insert('Reportes', [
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

    private function validarReglasInscripcion(
        int $idEstudiante,
        int $idPeriodo,
        int $idGrado,
        int $idSeccion,
        ?int $idInscripcionActual
    ): ?array {
        // 1. Verificar que la sección exista y corresponda al grado
        $secRes = $this->supabase->select(
            'Secciones',
            'id_seccion,id_grado,capacidad',
            ['id_seccion' => "eq.{$idSeccion}"],
            ['maybeSingle' => true]
        );
        if ($secRes['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::validarReglasInscripcion', $secRes['error'], 'No se pudo validar la sección.', 500);
        }
        $seccion = $secRes['data'] ?? null;
        if (!is_array($seccion)) {
            return Http::json(['mensaje' => 'La sección indicada no existe.'], 404);
        }
        if ((int) ($seccion['id_grado'] ?? 0) !== $idGrado) {
            return Http::json(['mensaje' => 'La sección seleccionada no pertenece al grado indicado.'], 400);
        }

        // 2. Evitar doble inscripción del estudiante en el mismo período
        $dupRes = $this->supabase->select(
            'Inscripciones',
            'id_inscripcion',
            ['id_estudiante' => "eq.{$idEstudiante}", 'id_periodo' => "eq.{$idPeriodo}"]
        );
        if ($dupRes['error'] !== null) {
            return $this->logAndRespondError('SecretariaController::validarReglasInscripcion', $dupRes['error'], 'No se pudo validar la duplicidad de inscripción.', 500);
        }
        $duplicadas = array_filter(
            is_array($dupRes['data']) ? $dupRes['data'] : [],
            fn (array $row): bool => $idInscripcionActual === null || (int) ($row['id_inscripcion'] ?? 0) !== $idInscripcionActual
        );
        if (count($duplicadas) > 0) {
            return Http::json(['mensaje' => 'El estudiante ya tiene una inscripción registrada en este período académico.'], 409);
        }

        // 3. Respetar capacidad máxima de la sección en el período
        $cap = (int) ($seccion['capacidad'] ?? 0);
        if ($cap > 0) {
            $ocupRes = $this->supabase->select(
                'Inscripciones',
                'id_inscripcion',
                ['id_seccion' => "eq.{$idSeccion}", 'id_periodo' => "eq.{$idPeriodo}"]
            );
            if ($ocupRes['error'] !== null) {
                return $this->logAndRespondError('SecretariaController::validarReglasInscripcion', $ocupRes['error'], 'No se pudo validar la capacidad de la sección.', 500);
            }
            $ocupadas = array_filter(
                is_array($ocupRes['data']) ? $ocupRes['data'] : [],
                fn (array $row): bool => $idInscripcionActual === null || (int) ($row['id_inscripcion'] ?? 0) !== $idInscripcionActual
            );
            if (count($ocupadas) >= $cap) {
                return Http::json(['mensaje' => 'La sección alcanzó su capacidad máxima para este período.'], 409);
            }
        }

        return null;
    }
}
