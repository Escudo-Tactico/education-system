# Segunda fase: seguridad, base de datos y validación técnica de SIGES

**Fecha:** 12 de diciembre de 2026  
**Responsable de la revisión:** Reyber Carrasco  
**Proyecto:** Sistema de Gestión Escolar (SIGES)  
**Institución:** Escuela Básica Bolivariana Maestro Feliciano Rodríguez  
**Base de revisión:** rama `main`, rama `rey-line` y proyecto Supabase `Education System`.

## 1. Objetivo

En esta segunda fase continué la revisión técnica iniciada el 12 de diciembre. Revisé la protección del repositorio, el estado real de Supabase, las políticas RLS, las funciones de autorización, los triggers, el historial de migraciones y las pruebas automatizadas disponibles.

Esta fase deja registradas las correcciones seguras que pude aplicar y separa los asuntos que necesitan coordinación técnica antes de cambiar código o estructura de producción.

## 2. Protección del repositorio

Preparé una actualización de `.gitignore` para excluir:

- Archivos `.env` y sus variantes locales o de entorno.
- Archivos de respaldo como `.bak`, `.backup`, `.old` y `.orig`.
- Archivos temporales habituales de editores.

Se mantienen permitidos los archivos de ejemplo `.env.example` y variantes terminadas en `.example`, porque sirven para documentar la configuración sin publicar credenciales reales.

La regla de exclusión no elimina archivos que ya estuvieran versionados. Es necesario revisar por separado cualquier secreto que se haya publicado anteriormente y rotarlo cuando corresponda.

## 3. Estado real de Supabase

La inspección se realizó contra el proyecto `Education System`, que respondió como activo.

La inspección de solo lectura confirmó:

- 25 tablas en el esquema `public`.
- 59 políticas RLS registradas en `public`.
- RLS habilitado en las 25 tablas.
- 7 funciones `SECURITY DEFINER` ubicadas en el esquema privado.
- 4 triggers de protección en tablas académicas y de reportes.
- Las 7 funciones privadas revisadas tienen `search_path` vacío y están concedidas a `authenticated`.
- No se encontraron concesiones de ejecución de esas funciones a `anon` en el resultado consultado.

La tabla `roles` contiene registros y las tablas principales de operación académica consultadas no tienen registros. La inspección no modificó datos ni estructura.

## 4. Revisión de funciones y triggers

Las siete funciones privadas revisadas son:

- `mi_id_usuario`
- `mi_rol`
- `tiene_rol`
- `es_representante_del_estudiante`
- `es_docente_de_asignacion`
- `es_docente_de_seccion`
- `puede_consultar_horario`

Las funciones verifican identidad institucional, rol, relación del representante con el estudiante y asignaciones docentes. Las cuatro funciones de protección impiden alterar los datos originales de asistencias, calificaciones, reportes y solicitudes de modificación de notas.

Los cuatro triggers están instalados como `BEFORE UPDATE` en las tablas correspondientes. La revisión fue estática de sus definiciones; todavía hacen falta pruebas de comportamiento con usuarios de prueba por cada rol.

## 5. Diferencia entre el esquema SQL y la base real

El archivo versionado `supabase/postgres_public_schema.sql` no representa el esquema actual completo. El contenido revisado usa nombres de tablas con mayúsculas y solo incluye un conjunto reducido de tablas, mientras que Supabase tiene 25 tablas en minúsculas y estructuras posteriores, como asignaciones docentes, asistencia, horarios, lapsos académicos y campos adicionales de usuarios y estudiantes.

Por esa diferencia, no se debe ejecutar ese archivo como si fuera una instalación actual ni usarlo como base para reconstruir la base de datos sin una actualización controlada.

## 6. Historial de migraciones

Supabase reporta cuatro migraciones aplicadas:

- `20261205165458_aislar_funciones_rls_y_optimizar_politicas`
- `20261205165801_crear_indices_faltantes_claves_foraneas`
- `20261205165829_crear_bucket_privado_documentos_escolares`
- `20261212190805_require_user_names_and_add_superadmin_role`

En la revisión del repositorio no pude localizar los archivos SQL fuente de esas migraciones dentro de una carpeta `supabase/migrations`. Por eso, el historial de Supabase existe, pero no está reproducido de forma verificable en GitHub.

No generé migraciones ficticias ni volví a ejecutar cambios ya aplicados. El siguiente paso es recuperar y versionar los SQL originales o reconstruir una línea base validada a partir del esquema real, coordinándolo con quien administra la base de datos.

## 7. Revisión de pruebas del backend

En `rey-line` están disponibles las pruebas automatizadas de autenticación y Superadministrador, y el ejecutor `backend/tests/run_tests.php` las incluye como suites vigentes.

Estas pruebas usan un transporte simulado para probar las respuestas del backend. Por tanto, validan lógica bajo escenarios controlados, pero no sustituyen pruebas integrales contra Supabase ni prueban todos los endpoints académicos.

La revisión también identificó que el código de autenticación aplica MD5 doble antes de enviar la contraseña a Supabase Auth. MD5 es un algoritmo obsoleto y este preprocesamiento no debe considerarse un mecanismo seguro de almacenamiento de contraseñas. No cambié ese flujo en esta fase porque puede afectar el acceso de cuentas existentes; requiere acordar una transición y probar recuperación e inicio de sesión antes de modificarlo.

## 8. Estado de ramas y coordinación

En la comparación consultada:

- `rey-line` está 80 commits por delante de `main` y no está detrás.
- `Tom-Line` está 1 commit detrás de `main` y no tiene commits propios por integrar.

Los cambios de `rey-line` incluyen backend, frontend, documentación y CI. Por esa razón no se integraron los 80 commits en bloque. Tomás debe publicar su trabajo académico en `Tom-Line` antes de que exista algo nuevo de su rama para revisar e integrar.

## 9. Cambios preparados en esta fase

1. Preparé reglas reforzadas para `.gitignore` que excluyen variantes de archivos de entorno y respaldos, conservando los ejemplos de configuración.
2. Consulté Supabase en modo de solo lectura para verificar tablas, políticas, funciones, permisos, triggers y migraciones.
3. Identifiqué que el esquema SQL versionado está desactualizado respecto a la base real.
4. Identifiqué que las cuatro migraciones aplicadas en Supabase no están disponibles como archivos fuente localizables en el repositorio.
5. Documenté las limitaciones de las pruebas automatizadas y el riesgo del preprocesamiento MD5 doble.
6. Confirmé que todavía no hay commits propios de Tomás en `Tom-Line` para integrar.

## 10. Pendientes para cerrar completamente la fase

- Recuperar y versionar las migraciones SQL originales o validar una línea base reproducible.
- Preparar pruebas de autorización por rol con cuentas de prueba para Director, Secretaría, Docente y Representante.
- Añadir pruebas funcionales de los módulos académicos y de sus operaciones contra un entorno de pruebas.
- Revisar con el equipo una transición segura desde el preprocesamiento MD5 doble.
- Recibir los commits académicos de Tomás y revisar su compatibilidad con los controladores de Reyber.
- Verificar desde una copia local que las nuevas reglas de `.gitignore` ignoran los archivos locales previstos y conservan los ejemplos.
- Integrar a `main` los módulos de backend únicamente después de las pruebas y revisión de compatibilidad.

## 11. Conclusión

La segunda fase permitió comprobar el estado real de la seguridad y estructura de Supabase y preparar una mejora para la exclusión de archivos sensibles en Git. También detecté dos asuntos de organización importantes: el esquema SQL de GitHub no está actualizado y las migraciones aplicadas en Supabase no tienen sus archivos fuente localizables en el repositorio.

No realicé cambios de estructura en la base de datos, no eliminé registros, no reconstruí migraciones y no fusioné ramas de trabajo. La auditoría y la documentación quedaron preparadas; la validación funcional integral y la integración del backend continúan pendientes de pruebas y coordinación con Tomás.
