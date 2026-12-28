// config.js — Configuración central del frontend y esquema de Supabase

const APP_CONFIG = Object.freeze({
  INSTITUCION: Object.freeze({
    nombre: 'Escuela Maestro Feliciano Rodríguez',
    subtitulo: 'Portal Institucional y Gestión Escolar'
  }),

  API_BASE_URL: 'http://localhost:3000/api',

  STORAGE_KEYS: Object.freeze({
    TOKEN: 'mf_token',
    USUARIO: 'mf_usuario'
  }),

  ROLES: Object.freeze({
    SUPERADMIN: 'superadmin',
    DIRECCION: 'direccion',
    SECRETARIA: 'secretaria',
    DOCENTE: 'docente',
    REPRESENTANTE: 'representante'
  }),

  ESTADOS_INSCRIPCION: Object.freeze({
    ACTIVA: 'ACTIVA',
    INACTIVA: 'INACTIVA'
  }),

  // Tablas y columnas exactas de Supabase
  CAMPOS_MODELO: Object.freeze({
    Roles: Object.freeze(['Id_Rol', 'Nombre_rol', 'Descripcion']),
    Usuarios: Object.freeze(['id_usuario', 'id_rol', 'nombre_usuario', 'correo', 'contraseña', 'estado', 'fecha_creacion']),
    Docentes: Object.freeze(['id_docente', 'id_usuario', 'cedula', 'nombres', 'apellidos', 'telefono', 'correo', 'direccion', 'estado']),
    Representantes: Object.freeze(['id_representante', 'id_usuario', 'cedula', 'Nombres', 'Apellidos', 'telefono', 'correo', 'direccion']),
    Estudiantes: Object.freeze(['id_estudiante', 'cedula_escolar', 'nombres', 'apellidos', 'fecha_nacimiento', 'sexo', 'direccion', 'estado']),
    'Estudiante-representante': Object.freeze(['id_representante_estudiante', 'id_estudiante', 'id_representante', 'parentesco', 'es_principal']),
    'Periodo academicos': Object.freeze(['id_periodo', 'nombre_periodo', 'fecha_inicio', 'fecha_fin', 'estado']),
    Grados: Object.freeze(['id_grado', 'nombre_grado', 'descripcion', 'estado']),
    Secciones: Object.freeze(['id_seccion', 'id_grado', 'nombre_seccion', 'capacidad', 'id_aula', 'estado']),
    Asignaturas: Object.freeze(['id_asignatura', 'nombre_asignatura', 'descripcion', 'estado']),
    Aula: Object.freeze(['id_aula', 'nombre_aula', 'descripcion', 'estado']),
    Turnos: Object.freeze(['id_turno', 'nombre_turno', 'hora_inicio', 'hora_fin', 'estado']),
    Inscripciones: Object.freeze(['id_inscripcion', 'id_estudiante', 'id_periodo', 'id_grado', 'id_seccion', 'fecha_inscripcion', 'estado']),
    Documentos: Object.freeze(['id_documento', 'nombre_documento', 'descripcion', 'obligatorio', 'estado']),
    Calificaciones: Object.freeze(['id_calificacion', 'id_estudiante', 'id_asignatura', 'calificacion', 'actividad', 'observacion', 'fecha_registro', 'id_usuario_registro']),
    Solicitudes_modificacion: Object.freeze(['id_solicitud', 'id_calificacion', 'id_usuario_solicitante', 'id_usuario_autorizador', 'nota_anterior', 'nota_nueva', 'motivo', 'estado']),
    Reportes: Object.freeze(['id_reporte', 'id_estudiante', 'id_representante', 'id_usuario_autor', 'titulo', 'tipo_reporte', 'comentario', 'fecha_creacion']),
    Galeria: Object.freeze(['id_foto', 'id_usuario', 'titulo', 'descripcion', 'ruta_imagen', 'fecha_publicacion', 'estado']),
    'Inftomacion institucional': Object.freeze(['id_informacion', 'id_usuario', 'mision', 'vision', 'objetivos', 'descripcion', 'fecha_actualizacion']),
    Bitacora: Object.freeze(['id_bitacora', 'in_usuario', 'accion_grado', 'descripcion', 'motivo', 'fecha_hora'])
  })
});

const API_CONFIG = Object.freeze({
  baseUrl: APP_CONFIG.API_BASE_URL,
  endpoints: Object.freeze({
    login: '/auth/login',
    registro: '/auth/registro',
    recuperarPassword: '/auth/recuperar-password',
    restablecerPassword: '/auth/restablecer-password',
    portalGaleria: '/portal/galeria',
    portalInformacion: '/portal/informacion',
    portalDocentes: '/portal/docentes',
    superadminUsuarios: '/superadmin/usuarios',
    superadminRoles: '/superadmin/roles',
    superadminHorarios: '/superadmin/horarios',
    superadminPeriodos: '/superadmin/periodos',
    superadminGaleria: '/superadmin/galeria',
    superadminInformacion: '/superadmin/informacion',
    superadminBitacora: '/superadmin/bitacora',
    directorDocentes: '/director/docentes',
    directorCatalogo: '/director/catalogo',
    directorGrados: '/director/grados',
    directorAsignaturas: '/director/asignaturas',
    directorAulas: '/director/aulas',
    directorTurnos: '/director/turnos',
    directorSolicitudes: '/director/solicitudes',
    directorBitacora: '/director/bitacora',
    estudiantes: '/secretaria/estudiantes',
    secretariaRepresentantes: '/secretaria/representantes',
    secretariaVinculos: '/secretaria/estudiante-representante',
    secciones: '/secretaria/secciones',
    inscripciones: '/secretaria/inscripciones',
    archivosRecaudos: '/archivos/recaudos',
    documentos: '/secretaria/documentos',
    secretariaHorarios: '/secretaria/horarios',
    secretariaStoragePendientes: '/secretaria/storage/pendientes',
    secretariaStorageReintentar: '/secretaria/storage/pendientes/reintentar',
    secretariaReportes: '/secretaria/reportes',
    docenteHorarios: '/docente/horarios',
    docenteCalificaciones: '/docente/calificaciones',
    docenteSolicitudes: '/docente/solicitudes',
    docenteReportes: '/docente/reportes',
    representanteResumen: '/representante/resumen'
  })
});

function construirUrlApi(ruta = '') {
  const base = APP_CONFIG.API_BASE_URL.replace(/\/+$/, '');
  const segmento = String(ruta).replace(/^\/+/, '');
  return segmento ? `${base}/${segmento}` : base;
}

if (typeof window !== 'undefined') {
  window.APP_CONFIG = APP_CONFIG;
  window.API_CONFIG = API_CONFIG;
  window.construirUrlApi = construirUrlApi;
}
