# Auditoría y seguridad de la base de datos SIGES

**Proyecto:** Sistema de Gestión Escolar (SIGES)  
**Institución:** Escuela Básica Bolivariana Maestro Feliciano Rodríguez  
**Fecha de auditoría:** 3 de diciembre de 2026  
**Motor de base de datos:** PostgreSQL (Supabase)  
**Rama de trabajo:** `desarrollo-base-datos`  
**Estado:** Auditoría en progreso

---

## 1. Objetivo

Realizar una revisión de la estructura, integridad y seguridad de la base de datos del sistema SIGES, verificando los permisos de acceso, las políticas de seguridad a nivel de fila (RLS), las funciones auxiliares, los triggers y las relaciones entre las tablas.

El propósito es garantizar que cada usuario pueda consultar y modificar únicamente la información correspondiente a sus responsabilidades dentro de la institución.

## 2. Roles del sistema

Se establecieron los siguientes roles:

| ID | Rol | Responsabilidad |
|---|---|---|
| 1 | DIRECTOR | Supervisión y gestión institucional y académica. |
| 2 | SECRETARIA | Inscripciones y gestión administrativa escolar. |
| 3 | DOCENTE | Gestión de asistencia, calificaciones y reportes de sus estudiantes asignados. |
| 4 | REPRESENTANTE | Consulta de información de sus representados. |

La autenticación se realiza mediante Supabase Auth. La tabla `usuarios` mantiene la relación con `auth.users` mediante `auth_user_id`.

No se almacenan contraseñas en texto plano en las tablas públicas de la base de datos.

## 3. Tablas revisadas

Durante la auditoría se revisaron diez tablas relacionadas con la seguridad y las operaciones académicas.

### 3.1. Tablas principales

- `asistencia`
- `calificaciones`
- `reportes`
- `solicitudes_modificacion_notas`

### 3.2. Tablas relacionadas

- `usuarios`
- `docentes`
- `representantes`
- `estudiante_representante`
- `asignaciones_docentes`
- `inscripciones`

## 4. Cambios de seguridad realizados

### 4.1. Permisos de acceso

Se revisaron y ajustaron los privilegios de las diez tablas.

En las tablas principales y relacionadas se restringieron permisos innecesarios como:

- `TRUNCATE`
- `TRIGGER`
- `REFERENCES`

Se estableció una separación de permisos:

- `anon`: sin permisos de acceso a las tablas auditadas.
- `authenticated`: permisos de consulta y operaciones específicas según las responsabilidades de cada tabla.
- `service_role`: permisos operativos necesarios para los procesos de servicio.

En las tablas principales, los usuarios autenticados pueden consultar, insertar y actualizar según las políticas RLS, sin permiso de eliminación directa.

En las tablas relacionadas, las operaciones de inserción y actualización para usuarios autenticados se limitaron a `inscripciones`.

### 4.2. Seguridad RLS

Se verificó que las diez tablas auditadas tuvieran Row Level Security (RLS) habilitado y forzado.

Se aplicaron las siguientes configuraciones:

- RLS habilitado.
- RLS forzado mediante `FORCE ROW LEVEL SECURITY`.
- Políticas de acceso según el rol del usuario.
- Restricciones para consultar información de otros usuarios o estudiantes sin autorización.

### 4.3. Protección mediante triggers

Se verificó la existencia de cuatro triggers de protección:

| Trigger | Función |
|---|---|
| `trg_proteger_asistencia` | Protege campos identificadores y de registro de asistencia. |
| `trg_proteger_calificacion` | Protege campos identificadores y de registro de calificaciones. |
| `trg_proteger_actualizacion_reporte` | Controla las modificaciones de reportes. |
| `trg_proteger_solicitud_modificacion` | Protege las solicitudes de modificación de notas. |

Estos mecanismos ayudan a impedir modificaciones no autorizadas de campos sensibles.

### 4.4. Funciones auxiliares de seguridad

Se revisaron seis funciones:

| Función | Propósito |
|---|---|
| `mi_id_usuario()` | Obtiene el identificador del usuario autenticado. |
| `mi_rol()` | Obtiene el rol del usuario. |
| `tiene_rol()` | Comprueba si el usuario tiene un rol determinado. |
| `es_docente_de_asignacion()` | Comprueba si el docente tiene una asignación activa. |
| `es_docente_de_seccion()` | Comprueba si el docente está asignado a una sección y período. |
| `es_representante_del_estudiante()` | Comprueba la relación entre representante y estudiante. |

Se verificaron sus propietarios, configuración `SECURITY DEFINER`, estabilidad y permisos de ejecución.

## 5. Políticas de seguridad revisadas

Se revisaron las políticas RLS de las diez tablas.

Entre las reglas identificadas se encuentran:

- El docente puede consultar asistencia y calificaciones de sus asignaciones.
- El docente puede registrar asistencia y calificaciones en las asignaciones correspondientes.
- El docente puede actualizar registros de su asignación, aunque hayan sido registrados originalmente por otro docente.
- Se conserva el usuario que realizó el registro original.
- El representante puede consultar información relacionada con sus representados.
- El representante puede marcar como leídos los reportes que tiene autorizados.
- La secretaría puede realizar operaciones de inscripción.
- El director puede consultar información académica y supervisar las solicitudes de modificación de notas.
- Las solicitudes de modificación de notas son creadas por docentes y respondidas por el director.

La revisión de permisos de consulta del director y de secretaría sobre las tablas `docentes` y `representantes` continúa pendiente.

## 6. Revisión de la tabla inscripciones

Durante la auditoría se identificaron aspectos que deben corregirse antes de finalizar la seguridad de esta tabla.

### 6.1. Estructura actual

La tabla contiene los siguientes campos:

| Campo | Tipo | Situación |
|---|---|---|
| `id_inscripcion` | bigint | Clave primaria. |
| `id_estudiante` | bigint | Obligatorio. |
| `id_periodo` | bigint | Obligatorio. |
| `id_grado` | bigint | Actualmente permite NULL. |
| `id_seccion` | bigint | Obligatorio. |
| `fecha_inscripcion` | date | Permite NULL. |
| `estado` | varchar | Obligatorio, valor predeterminado ACTIVA. |

### 6.2. Restricciones actuales

Se identificaron las siguientes restricciones:

- `Inscripciones_pkey`
- `Inscripciones_id_estudiante_fkey`
- `Inscripciones_id_grado_fkey`
- `Inscripciones_id_periodo_fkey`
- `Inscripciones_id_seccion_fkey`
- `fk_inscripciones_seccion_grado`
- `uq_inscripcion_estudiante_seccion_periodo`
- `chk_inscripciones_estado`

La clave foránea compuesta `fk_inscripciones_seccion_grado` garantiza que la sección corresponda al grado indicado.

### 6.3. Reglas de negocio acordadas

Se establecieron dos reglas:

1. Toda inscripción debe tener obligatoriamente un grado.
2. Un estudiante no puede estar inscrito en dos secciones diferentes durante el mismo período académico.

Por tanto, se propone:

- Cambiar `id_grado` a `NOT NULL`.
- Sustituir la restricción única actual por una restricción `UNIQUE (id_estudiante, id_periodo)`.

### 6.4. Dependencia pendiente

Al intentar modificar la restricción única actual, PostgreSQL impidió eliminarla porque existe una clave foránea dependiente:

`fk_calif_estudiante_inscripcion`

Esta clave foránea pertenece a la tabla `calificaciones` y depende del índice asociado a la restricción única actual.

**No se utilizó CASCADE ni se eliminó la relación.**

La modificación quedó pendiente hasta revisar la definición de dicha clave foránea y determinar cómo conservar la integridad referencial de las calificaciones.

## 7. Decisiones sobre la gestión de inscripciones

Se confirmó que la secretaría puede corregir los datos de una inscripción cuando sea necesario, incluyendo:

- Estudiante.
- Grado.
- Sección.
- Período académico.
- Fecha de inscripción.
- Estado.

Por tanto, la protección de esta tabla debe permitir esas correcciones exclusivamente a los usuarios autorizados, respetando las restricciones de integridad de la base de datos.

La política actual de actualización permite modificar cualquier columna de las filas autorizadas. Se debe evaluar una protección adicional para garantizar la validez de las modificaciones.

## 8. Pendientes de auditoría

Las siguientes actividades deben completarse antes de considerar finalizada la auditoría:

1. Resolver la dependencia entre `calificaciones` e `inscripciones`.
2. Aplicar las reglas de grado obligatorio y unicidad por estudiante y período.
3. Revisar los permisos de consulta del director y secretaría sobre docentes y representantes.
4. Revisar las políticas RLS de las demás tablas del sistema.
5. Revisar los permisos de secuencias y funciones.
6. Comprobar la integridad de las relaciones entre las tablas.
7. Realizar pruebas de acceso con los cuatro roles.
8. Documentar las migraciones SQL ejecutadas en el repositorio.

## 9. Estado del desarrollo

Al finalizar esta jornada, la base de datos cuenta con una estructura de seguridad revisada en diez tablas, permisos ajustados, RLS habilitado y forzado, funciones auxiliares verificadas y triggers de protección en las cuatro tablas principales.

La auditoría general todavía no está finalizada.

El desarrollo del backend no se ha iniciado. Se continuará primero con la revisión y estabilización de la base de datos para evitar problemas de integridad, permisos y funcionamiento durante la implementación.

## 10. Control de cambios

Este documento registra el estado de la auditoría al 3 de diciembre de 2026.

Las modificaciones posteriores deberán documentarse mediante migraciones SQL ordenadas y versionadas en GitHub, manteniendo un historial de los cambios realizados en Supabase.

**Repositorio:** `Escudo-Tactico/education-system`  
**Rama:** `desarrollo-base-datos`
