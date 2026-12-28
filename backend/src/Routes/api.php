<?php

declare(strict_types=1);

use App\Config\SupabaseClient;
use App\Controllers\AuthController;
use App\Controllers\AsistenciaController;
use App\Controllers\DirectorController;
use App\Controllers\HorarioController;
use App\Controllers\DocenteController;
use App\Controllers\PortalController;
use App\Controllers\RepresentanteController;
use App\Controllers\SecretariaController;
use App\Controllers\SuperadminController;
use App\Core\Http;
use App\Core\Router;
use App\Middlewares\AuthMiddleware;
use App\Middlewares\BitacoraMiddleware;

/**
 * Registra todas las rutas REST de la aplicación.
 */
function registrarRutasApi(Router $router, ?SupabaseClient $supabase): void
{
    $auth = new AuthController($supabase);
    $portal = new PortalController($supabase);
    $superadmin = new SuperadminController($supabase);
    $director = new DirectorController($supabase);
    $horario = new HorarioController($supabase);
    $secretaria = new SecretariaController($supabase);
    $docente = new DocenteController($supabase);
    $asistencia = new AsistenciaController($supabase);
    $representante = new RepresentanteController($supabase);

    $tokenMw = AuthMiddleware::verificarToken($supabase);

    $auditar = fn (string $accion, callable|string $desc): array =>
        $supabase !== null
            ? [BitacoraMiddleware::auditarAccion($supabase, $accion, $desc)]
            : [];

    // =====================================================
    // SALUD DEL SERVIDOR
    // =====================================================

    $router->get('/api/salud', fn (array $req): array => Http::json([
        'ok' => true,
        'motor' => 'PHP ' . PHP_VERSION,
        'mensaje' => 'Servidor PHP de la Escuela Maestro Feliciano Rodríguez activo.',
    ]));

    // =====================================================
    // AUTENTICACIÓN
    // =====================================================

    $router->post('/api/auth/login', [$auth, 'login']);
    $router->post('/api/auth/logout', [$auth, 'logout']);
    $router->post('/api/auth/registro', [$auth, 'registrarRepresentantePublico']);
    $router->post('/api/auth/recuperar-password', [$auth, 'recuperarPassword']);
    $router->post('/api/auth/restablecer-password', [$auth, 'restablecerPassword']);

    // =====================================================
    // PORTAL PÚBLICO
    // =====================================================

    $router->get('/api/portal/galeria', [$portal, 'obtenerGaleriaPublica']);
    $router->get('/api/portal/informacion', [$portal, 'obtenerInformacionPublica']);
    $router->get('/api/portal/docentes', [$portal, 'obtenerDocentesPublicos']);

    // Alias público compatible con portal.js.
    $router->get('/api/docentes', [$portal, 'obtenerDocentesPublicos']);

    // =====================================================
    // SUPERADMIN
    // =====================================================

    $mwSuperadmin = [
        $tokenMw,
        AuthMiddleware::permitirRoles('superadmin')
    ];

    $router->get(
        '/api/superadmin/usuarios',
        [$superadmin, 'listarUsuarios'],
        $mwSuperadmin
    );

    $router->post(
        '/api/superadmin/usuarios',
        [$superadmin, 'crearUsuario'],
        array_merge(
            $mwSuperadmin,
            $auditar(
                'CREAR_USUARIO',
                fn (array $r) => 'Creación de usuario: ' .
                    ($r['body']['nombre_usuario'] ?? '')
            )
        )
    );

    $router->put(
        '/api/superadmin/usuarios/:id',
        [$superadmin, 'actualizarUsuario'],
        array_merge(
            $mwSuperadmin,
            $auditar(
                'ACTUALIZAR_USUARIO',
                fn (array $r) => 'Actualización de usuario #' .
                    ($r['params']['id'] ?? '')
            )
        )
    );

    $router->put(
        '/api/superadmin/usuarios/:id/password',
        [$superadmin, 'restablecerPasswordUsuario'],
        array_merge(
            $mwSuperadmin,
            $auditar(
                'RESTABLECER_PASSWORD_USUARIO',
                fn (array $r) => 'Restablecimiento de contraseña del usuario #' .
                    ($r['params']['id'] ?? '')
            )
        )
    );

    $router->delete(
        '/api/superadmin/usuarios/:id',
        [$superadmin, 'eliminarUsuario'],
        array_merge(
            $mwSuperadmin,
            $auditar(
                'ELIMINAR_USUARIO',
                fn (array $r) => 'Eliminación de usuario #' .
                    ($r['params']['id'] ?? '')
            )
        )
    );

    $router->get(
        '/api/superadmin/roles',
        [$superadmin, 'listarRoles'],
        $mwSuperadmin
    );

    $router->post(
        '/api/superadmin/roles',
        [$superadmin, 'crearRol'],
        array_merge(
            $mwSuperadmin,
            $auditar(
                'CREAR_ROL',
                fn (array $r) => 'Creación de rol: ' .
                    ($r['body']['nombre_rol'] ?? $r['body']['Nombre_rol'] ?? '')
            )
        )
    );

    $router->get(
        '/api/superadmin/horarios',
        [$superadmin, 'listarHorarios'],
        $mwSuperadmin
    );

    $router->put(
        '/api/superadmin/horarios/:id',
        [$superadmin, 'actualizarHorario'],
        array_merge(
            $mwSuperadmin,
            $auditar(
                'ACTUALIZAR_HORARIO',
                fn (array $r) => 'Actualización de horario #' .
                    ($r['params']['id'] ?? '')
            )
        )
    );

    $router->get(
        '/api/superadmin/periodos',
        [$superadmin, 'listarPeriodos'],
        $mwSuperadmin
    );

    $router->post(
        '/api/superadmin/periodos',
        [$superadmin, 'crearPeriodo'],
        array_merge(
            $mwSuperadmin,
            $auditar(
                'CREAR_PERIODO',
                fn (array $r) => 'Registro de período: ' .
                    ($r['body']['nombre_periodo'] ?? '')
            )
        )
    );

    $router->put(
        '/api/superadmin/periodos/:id',
        [$superadmin, 'actualizarPeriodo'],
        array_merge(
            $mwSuperadmin,
            $auditar(
                'ACTUALIZAR_PERIODO',
                fn (array $r) => 'Actualización de período #' .
                    ($r['params']['id'] ?? '')
            )
        )
    );

    // -----------------------------------------------------
    // GALERÍA INSTITUCIONAL
    // -----------------------------------------------------
    //
    // POST /api/superadmin/galeria
    //
    // Content-Type: multipart/form-data
    //
    // Campos:
    // titulo       Obligatorio.
    // descripcion Opcional.
    // estado       Opcional.
    // id_foto      Opcional para reemplazar una fotografía.
    // imagen       Archivo de imagen.
    //
    // Formatos permitidos: JPEG, PNG y WebP.
    //
    // El controlador debe validar el archivo, subirlo al
    // bucket privado y guardar su ruta interna en galeria.
    // No se deben almacenar URL externas.

    $router->get(
        '/api/superadmin/galeria',
        [$superadmin, 'listarGaleria'],
        $mwSuperadmin
    );

    $router->post(
        '/api/superadmin/galeria',
        [$superadmin, 'guardarFotoGaleria'],
        array_merge(
            $mwSuperadmin,
            $auditar(
                'GUARDAR_GALERIA',
                fn (array $r) => 'Registro o actualización de fotografía: ' .
                    ($r['body']['titulo'] ?? '')
            )
        )
    );

    // -----------------------------------------------------
    // ELIMINAR FOTOGRAFÍA DE GALERÍA
    // -----------------------------------------------------
    //
    // DELETE /api/superadmin/galeria/:id
    //
    // El controlador debe eliminar el objeto de Storage
    // y después el registro correspondiente de galeria.

    $router->delete(
        '/api/superadmin/galeria/:id',
        [$superadmin, 'eliminarFotoGaleria'],
        array_merge(
            $mwSuperadmin,
            $auditar(
                'ELIMINAR_GALERIA',
                fn (array $r) => 'Eliminación de fotografía #' .
                    ($r['params']['id'] ?? '')
            )
        )
    );

    // -----------------------------------------------------
    // INFORMACIÓN INSTITUCIONAL
    // -----------------------------------------------------

    $router->post(
        '/api/superadmin/informacion',
        [$superadmin, 'guardarInformacionInstitucional'],
        array_merge(
            $mwSuperadmin,
            $auditar(
                'GUARDAR_INFORMACION',
                'Actualización de información institucional'
            )
        )
    );

    $router->get(
        '/api/superadmin/bitacora',
        [$superadmin, 'consultarBitacora'],
        $mwSuperadmin
    );

    // =====================================================
    // DIRECCIÓN
    // =====================================================

    $mwDirector = [
        $tokenMw,
        AuthMiddleware::permitirRoles('direccion', 'director')
    ];

    // -----------------------------------------------------
    // DOCENTES
    // -----------------------------------------------------

    $router->get(
        '/api/director/docentes',
        [$director, 'listarDocentes'],
        $mwDirector
    );

    $router->post(
        '/api/director/docentes',
        [$director, 'crearDocente'],
        array_merge(
            $mwDirector,
            $auditar('CREAR_DOCENTE', 'Registro de un docente.')
        )
    );

    $router->put(
        '/api/director/docentes/:id',
        [$director, 'actualizarDocente'],
        array_merge(
            $mwDirector,
            $auditar(
                'ACTUALIZAR_DOCENTE',
                fn (array $r) => 'Actualización de docente #' .
                    ($r['params']['id'] ?? '')
            )
        )
    );

    // -----------------------------------------------------
    // ASIGNACIONES DOCENTES
    // -----------------------------------------------------

    $router->get(
        '/api/director/asignaciones',
        [$director, 'listarAsignaciones'],
        $mwDirector
    );

    $router->post(
        '/api/director/asignaciones',
        [$director, 'crearAsignacion'],
        array_merge(
            $mwDirector,
            $auditar(
                'CREAR_ASIGNACION_DOCENTE',
                fn (array $r) => 'Creación de asignación docente para sección #' .
                    ($r['body']['id_seccion'] ?? '')
            )
        )
    );

    $router->put(
        '/api/director/asignaciones/:id',
        [$director, 'actualizarAsignacion'],
        array_merge(
            $mwDirector,
            $auditar(
                'ACTUALIZAR_ASIGNACION_DOCENTE',
                fn (array $r) => 'Actualización de asignación docente #' .
                    ($r['params']['id'] ?? '')
            )
        )
    );

    $router->patch(
        '/api/director/asignaciones/:id/estado',
        [$director, 'cambiarEstadoAsignacion'],
        array_merge(
            $mwDirector,
            $auditar(
                'CAMBIAR_ESTADO_ASIGNACION_DOCENTE',
                fn (array $r) => 'Cambio de estado de asignación docente #' .
                    ($r['params']['id'] ?? '')
            )
        )
    );

    // -----------------------------------------------------
    // CATÁLOGO ACADÉMICO
    // -----------------------------------------------------

    $router->get(
        '/api/director/catalogo',
        [$director, 'listarCatalogoAcademico'],
        $mwDirector
    );

    $router->post(
        '/api/director/grados',
        [$director, 'crearGrado'],
        array_merge(
            $mwDirector,
            $auditar(
                'CREAR_GRADO',
                fn (array $r) => 'Registro de grado: ' .
                    ($r['body']['nombre_grado'] ?? '')
            )
        )
    );

    $router->put(
        '/api/director/grados/:id',
        [$director, 'actualizarGrado'],
        array_merge(
            $mwDirector,
            $auditar(
                'ACTUALIZAR_GRADO',
                fn (array $r) => 'Actualización de grado #' .
                    ($r['params']['id'] ?? '')
            )
        )
    );

    $router->post(
        '/api/director/asignaturas',
        [$director, 'crearAsignatura'],
        array_merge(
            $mwDirector,
            $auditar(
                'CREAR_ASIGNATURA',
                fn (array $r) => 'Registro de asignatura: ' .
                    ($r['body']['nombre_asignatura'] ?? '')
            )
        )
    );

    $router->put(
        '/api/director/asignaturas/:id',
        [$director, 'actualizarAsignatura'],
        array_merge(
            $mwDirector,
            $auditar(
                'ACTUALIZAR_ASIGNATURA',
                fn (array $r) => 'Actualización de asignatura #' .
                    ($r['params']['id'] ?? '')
            )
        )
    );

    $router->post(
        '/api/director/aulas',
        [$director, 'crearAula'],
        array_merge(
            $mwDirector,
            $auditar(
                'CREAR_AULA',
                fn (array $r) => 'Registro de aula: ' .
                    ($r['body']['nombre_aula'] ?? '')
            )
        )
    );

    $router->put(
        '/api/director/aulas/:id',
        [$director, 'actualizarAula'],
        array_merge(
            $mwDirector,
            $auditar(
                'ACTUALIZAR_AULA',
                fn (array $r) => 'Actualización de aula #' .
                    ($r['params']['id'] ?? '')
            )
        )
    );

    $router->post(
        '/api/director/turnos',
        [$director, 'crearTurno'],
        array_merge(
            $mwDirector,
            $auditar(
                'CREAR_TURNO',
                fn (array $r) => 'Registro de turno: ' .
                    ($r['body']['nombre_turno'] ?? '')
            )
        )
    );

    $router->put(
        '/api/director/turnos/:id',
        [$director, 'actualizarTurno'],
        array_merge(
            $mwDirector,
            $auditar(
                'ACTUALIZAR_TURNO',
                fn (array $r) => 'Actualización de turno #' .
                    ($r['params']['id'] ?? '')
            )
        )
    );

    // -----------------------------------------------------
    // HORARIOS ACADÉMICOS
    // -----------------------------------------------------

    $router->get(
        '/api/director/horarios',
        [$horario, 'listarHorarios'],
        $mwDirector
    );

    $router->post(
        '/api/director/horarios',
        [$horario, 'crearHorario'],
        array_merge(
            $mwDirector,
            $auditar(
                'CREAR_HORARIO',
                fn (array $r) => 'Creación de horario para asignación #' .
                    ($r['body']['id_asignacion'] ?? '')
            )
        )
    );

    $router->put(
        '/api/director/horarios/:id',
        [$horario, 'actualizarHorario'],
        array_merge(
            $mwDirector,
            $auditar(
                'ACTUALIZAR_HORARIO_ACADEMICO',
                fn (array $r) => 'Actualización de horario #' .
                    ($r['params']['id'] ?? '')
            )
        )
    );

    $router->put(
        '/api/director/horarios/:id/estado',
        [$horario, 'cambiarEstadoHorario'],
        array_merge(
            $mwDirector,
            $auditar(
                'CAMBIAR_ESTADO_HORARIO',
                fn (array $r) => 'Cambio de estado del horario #' .
                    ($r['params']['id'] ?? '') . ' -> ' .
                    ($r['body']['estado'] ?? '')
            )
        )
    );

    // -----------------------------------------------------
    // SOLICITUDES DE MODIFICACIÓN DE NOTAS
    // -----------------------------------------------------

    $router->get(
        '/api/director/solicitudes',
        [$director, 'listarSolicitudesModificacion'],
        $mwDirector
    );

    $router->put(
        '/api/director/solicitudes/:id',
        [$director, 'resolverSolicitudModificacion'],
        array_merge(
            $mwDirector,
            $auditar(
                'RESOLVER_SOLICITUD_NOTA',
                fn (array $r) => 'Resolución solicitud #' .
                    ($r['params']['id'] ?? '') . ' -> ' .
                    ($r['body']['estado'] ?? '')
            )
        )
    );

    $router->get(
        '/api/director/bitacora',
        [$director, 'consultarBitacora'],
        $mwDirector
    );

    // -----------------------------------------------------
    // ASISTENCIA DE DIRECCIÓN
    // -----------------------------------------------------

    $router->get(
        '/api/director/asistencia',
        [$asistencia, 'listarAsistenciaDirector'],
        $mwDirector
    );

    // =====================================================
    // SECRETARÍA
    // =====================================================

    $mwSecretaria = [
        $tokenMw,
        AuthMiddleware::permitirRoles('secretaria')
    ];

    $router->get(
        '/api/secretaria/estudiantes',
        [$secretaria, 'listarEstudiantes'],
        $mwSecretaria
    );

    $router->post(
        '/api/secretaria/estudiantes',
        [$secretaria, 'registrarEstudiante'],
        array_merge(
            $mwSecretaria,
            $auditar('REGISTRAR_ESTUDIANTE', 'Registro de un estudiante.')
        )
    );

    $router->put(
        '/api/secretaria/estudiantes/:id',
        [$secretaria, 'actualizarEstudiante'],
        array_merge(
            $mwSecretaria,
            $auditar(
                'ACTUALIZAR_ESTUDIANTE',
                fn (array $r) => 'Actualización de estudiante #' .
                    ($r['params']['id'] ?? '')
            )
        )
    );

    $router->get(
        '/api/secretaria/representantes',
        [$secretaria, 'listarRepresentantes'],
        $mwSecretaria
    );

    $router->post(
        '/api/secretaria/representantes',
        [$secretaria, 'crearRepresentante'],
        array_merge(
            $mwSecretaria,
            $auditar('CREAR_REPRESENTANTE', 'Registro de un representante.')
        )
    );

    $router->put(
        '/api/secretaria/representantes/:id',
        [$secretaria, 'actualizarRepresentante'],
        array_merge(
            $mwSecretaria,
            $auditar(
                'ACTUALIZAR_REPRESENTANTE',
                fn (array $r) => 'Actualización de representante #' .
                    ($r['params']['id'] ?? '')
            )
        )
    );

    $router->get(
        '/api/secretaria/estudiante-representante',
        [$secretaria, 'listarVinculosRepresentantes'],
        $mwSecretaria
    );

    $router->post(
        '/api/secretaria/estudiante-representante',
        [$secretaria, 'vincularRepresentante'],
        array_merge(
            $mwSecretaria,
            $auditar(
                'VINCULAR_REPRESENTANTE',
                fn (array $r) => 'Vínculo estudiante #' .
                    ($r['body']['id_estudiante'] ?? '') .
                    ' con representante #' .
                    ($r['body']['id_representante'] ?? '')
            )
        )
    );

    $router->delete(
        '/api/secretaria/estudiante-representante/:idEstudiante/:idRepresentante',
        [$secretaria, 'desvincularRepresentante'],
        array_merge(
            $mwSecretaria,
            $auditar(
                'DESVINCULAR_REPRESENTANTE',
                fn (array $r) => 'Desvinculación estudiante #' .
                    ($r['params']['idEstudiante'] ?? '') .
                    ' con representante #' .
                    ($r['params']['idRepresentante'] ?? '')
            )
        )
    );

    $router->get(
        '/api/secretaria/secciones',
        [$secretaria, 'listarSecciones'],
        $mwSecretaria
    );

    $router->post(
        '/api/secretaria/secciones',
        [$secretaria, 'crearSeccion'],
        array_merge(
            $mwSecretaria,
            $auditar(
                'CREAR_SECCION',
                fn (array $r) => 'Creación de sección: ' .
                    ($r['body']['nombre_seccion'] ?? '')
            )
        )
    );

    $router->put(
        '/api/secretaria/secciones/:id',
        [$secretaria, 'actualizarSeccion'],
        array_merge(
            $mwSecretaria,
            $auditar(
                'ACTUALIZAR_SECCION',
                fn (array $r) => 'Actualización de sección #' .
                    ($r['params']['id'] ?? '')
            )
        )
    );

    $router->get(
        '/api/secretaria/inscripciones',
        [$secretaria, 'listarInscripciones'],
        $mwSecretaria
    );

    $router->post(
        '/api/secretaria/inscripciones',
        [$secretaria, 'registrarInscripcion'],
        array_merge(
            $mwSecretaria,
            $auditar(
                'REGISTRAR_INSCRIPCION',
                fn (array $r) => 'Inscripción estudiante #' .
                    ($r['body']['id_estudiante'] ?? '')
            )
        )
    );

    $router->put(
        '/api/secretaria/inscripciones/:id',
        [$secretaria, 'actualizarInscripcion'],
        array_merge(
            $mwSecretaria,
            $auditar(
                'ACTUALIZAR_INSCRIPCION',
                fn (array $r) => 'Actualización de inscripción #' .
                    ($r['params']['id'] ?? '')
            )
        )
    );

    $router->get(
        '/api/secretaria/inscripciones/:id/recaudos',
        [$secretaria, 'listarRecaudosPorInscripcion'],
        $mwSecretaria
    );

    // -----------------------------------------------------
    // DESCARGA DE ARCHIVOS DE RECAUDOS
    // -----------------------------------------------------

    $router->get(
        '/api/archivos/recaudos/:idRecaudo/descarga',
        [$secretaria, 'obtenerEnlaceArchivoRecaudo'],
        [$tokenMw]
    );

    // -----------------------------------------------------
    // CARGA Y REEMPLAZO DE ARCHIVOS DE RECAUDOS
    // -----------------------------------------------------

    $router->post(
        '/api/secretaria/inscripciones/:id/recaudos/:idRecaudo/archivo',
        [$secretaria, 'subirArchivoRecaudo'],
        array_merge(
            $mwSecretaria,
            $auditar(
                'SUBIR_ARCHIVO_RECAUDO',
                fn (array $r) => 'Carga o reemplazo de archivo para recaudo #' .
                    ($r['params']['idRecaudo'] ?? '')
            )
        )
    );

    // -----------------------------------------------------
    // ELIMINACIÓN DE ARCHIVOS DE RECAUDOS
    // -----------------------------------------------------

    $router->delete(
        '/api/secretaria/inscripciones/:id/recaudos/:idRecaudo/archivo',
        [$secretaria, 'eliminarArchivoRecaudo'],
        array_merge(
            $mwSecretaria,
            $auditar(
                'ELIMINAR_ARCHIVO_RECAUDO',
                fn (array $r) => 'Eliminación de archivo del recaudo #' .
                    ($r['params']['idRecaudo'] ?? '')
            )
        )
    );

    $router->get(
        '/api/secretaria/documentos',
        [$secretaria, 'listarDocumentos'],
        $mwSecretaria
    );

    $router->post(
        '/api/secretaria/documentos',
        [$secretaria, 'guardarDocumento'],
        array_merge(
            $mwSecretaria,
            $auditar('GUARDAR_DOCUMENTO', 'Registro documental en Secretaría')
        )
    );

    $router->get(
        '/api/secretaria/horarios',
        [$secretaria, 'listarHorarios'],
        $mwSecretaria
    );

    $router->post(
        '/api/secretaria/horarios',
        [$horario, 'crearHorario'],
        array_merge(
            $mwSecretaria,
            $auditar(
                'CREAR_HORARIO_SECRETARIA',
                fn (array $r) => 'Horario para asignación #' .
                    ($r['body']['id_asignacion'] ?? '')
            )
        )
    );

    $router->put(
        '/api/secretaria/horarios/:id',
        [$horario, 'actualizarHorario'],
        array_merge(
            $mwSecretaria,
            $auditar(
                'ACTUALIZAR_HORARIO_SECRETARIA',
                fn (array $r) => 'Actualización de horario #' .
                    ($r['params']['id'] ?? '')
            )
        )
    );

    $router->patch(
        '/api/secretaria/horarios/:id/estado',
        [$horario, 'cambiarEstadoHorario'],
        array_merge(
            $mwSecretaria,
            $auditar(
                'CAMBIAR_ESTADO_HORARIO_SECRETARIA',
                fn (array $r) => 'Cambio de estado de horario #' .
                    ($r['params']['id'] ?? '')
            )
        )
    );

    $router->get(
        '/api/secretaria/reportes',
        [$secretaria, 'listarReportes'],
        $mwSecretaria
    );

    $router->post(
        '/api/secretaria/reportes',
        [$secretaria, 'emitirReporte'],
        array_merge(
            $mwSecretaria,
            $auditar(
                'EMITIR_REPORTE_SECRETARIA',
                fn (array $r) => 'Notificación de Secretaría a estudiante #' .
                    ($r['body']['id_estudiante'] ?? '')
            )
        )
    );

    $router->get(
        '/api/secretaria/storage/pendientes',
        [$secretaria, 'listarEliminacionesPendientes'],
        $mwSecretaria
    );

    $router->post(
        '/api/secretaria/storage/pendientes/reintentar',
        [$secretaria, 'reintentarEliminacionesPendientes'],
        array_merge(
            $mwSecretaria,
            $auditar(
                'REINTENTAR_ELIMINACIONES_STORAGE',
                'Reintento de eliminaciones pendientes en Storage'
            )
        )
    );

    // =====================================================
    // DOCENTE
    // =====================================================

    $mwDocente = [
        $tokenMw,
        AuthMiddleware::permitirRoles('docente', 'docentes')
    ];

    // -----------------------------------------------------
    // PERFIL Y ASIGNACIONES DEL DOCENTE
    // -----------------------------------------------------

    $router->get(
        '/api/docente/perfil',
        [$docente, 'listarPerfilDocente'],
        $mwDocente
    );

    $router->get(
        '/api/docente/asignaciones',
        [$docente, 'listarAsignacionesDocente'],
        $mwDocente
    );

    // -----------------------------------------------------
    // HORARIOS, ALUMNOS Y CALIFICACIONES
    // -----------------------------------------------------

    $router->get(
        '/api/docente/horarios',
        [$docente, 'listarHorariosDocente'],
        $mwDocente
    );

    $router->get(
        '/api/docente/alumnos',
        [$docente, 'listarAlumnosDocente'],
        $mwDocente
    );

    $router->get(
        '/api/docente/calificaciones',
        [$docente, 'listarCalificaciones'],
        $mwDocente
    );

    $router->post(
        '/api/docente/calificaciones',
        [$docente, 'registrarCalificacion'],
        array_merge(
            $mwDocente,
            $auditar(
                'REGISTRAR_CALIFICACION',
                fn (array $r) => 'Calificación estudiante #' .
                    ($r['body']['id_estudiante'] ?? '')
            )
        )
    );

    // -----------------------------------------------------
    // ASISTENCIA DEL DOCENTE
    // -----------------------------------------------------

    $router->get(
        '/api/docente/asistencia',
        [$asistencia, 'listarAsistencia'],
        $mwDocente
    );

    $router->post(
        '/api/docente/asistencia',
        [$asistencia, 'registrarAsistencia'],
        array_merge(
            $mwDocente,
            $auditar(
                'REGISTRAR_ASISTENCIA',
                fn (array $r) => 'Registro de asistencia de sección #' .
                    ($r['body']['id_seccion'] ?? '')
            )
        )
    );

    $router->put(
        '/api/docente/asistencia/:id',
        [$asistencia, 'actualizarAsistencia'],
        array_merge(
            $mwDocente,
            $auditar(
                'ACTUALIZAR_ASISTENCIA',
                fn (array $r) => 'Actualización de asistencia #' .
                    ($r['params']['id'] ?? '')
            )
        )
    );

    // -----------------------------------------------------
    // SOLICITUDES Y REPORTES DEL DOCENTE
    // -----------------------------------------------------

    $router->get(
        '/api/docente/solicitudes',
        [$docente, 'listarSolicitudesDocente'],
        $mwDocente
    );

    $router->post(
        '/api/docente/solicitudes',
        [$docente, 'solicitarModificacionNota'],
        array_merge(
            $mwDocente,
            $auditar(
                'SOLICITAR_MODIFICACION_NOTA',
                fn (array $r) => 'Solicitud cambio de nota #' .
                    ($r['body']['id_calificacion'] ?? '')
            )
        )
    );

    $router->get(
        '/api/docente/reportes',
        [$docente, 'listarReportesDocente'],
        $mwDocente
    );

    $router->post(
        '/api/docente/reportes',
        [$docente, 'crearReporteDocente'],
        array_merge(
            $mwDocente,
            $auditar(
                'EMITIR_REPORTE_DOCENTE',
                fn (array $r) => 'Reporte docente a estudiante #' .
                    ($r['body']['id_estudiante'] ?? '')
            )
        )
    );

    // =====================================================
    // REPRESENTANTE
    // =====================================================

    $mwRepresentante = [
        $tokenMw,
        AuthMiddleware::permitirRoles('representante', 'representantes')
    ];

    $router->get(
        '/api/representante/resumen',
        [$representante, 'obtenerResumenRepresentante'],
        $mwRepresentante
    );

    $router->get(
        '/api/representante/horarios',
        [$representante, 'obtenerHorariosRepresentado'],
        $mwRepresentante
    );

    $router->get(
        '/api/representante/recaudos',
        [$representante, 'obtenerRecaudosRepresentado'],
        $mwRepresentante
    );

    // -----------------------------------------------------
    // ASISTENCIA DEL REPRESENTANTE
    // -----------------------------------------------------

    $router->get(
        '/api/representante/asistencia',
        [$asistencia, 'listarAsistenciaRepresentante'],
        $mwRepresentante
    );

    $router->put(
        '/api/representante/reportes/:id/leido',
        [$representante, 'marcarReporteLeido'],
        array_merge(
            $mwRepresentante,
            $auditar(
                'MARCAR_REPORTE_LEIDO',
                fn (array $r) => 'Reporte #' .
                    ($r['params']['id'] ?? '') .
                    ' marcado como leído'
            )
        )
    );
}
