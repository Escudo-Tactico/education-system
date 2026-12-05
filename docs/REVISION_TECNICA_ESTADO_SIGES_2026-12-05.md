# Revisión técnica del proyecto SIGES y estado de la base de datos

**Proyecto:** Sistema de Gestión Escolar — Escuela Maestro Feliciano Rodríguez  
**Repositorio:** `Escudo-Tactico/education-system`  
**Rama revisada:** `desarrollo-base-datos`  
**Fecha de revisión:** 5 de diciembre de 2026  
**Motor de datos:** PostgreSQL mediante Supabase  
**Alcance:** inventario del repositorio, revisión estática del código disponible y estado documentado de la base de datos.

---

## 1. Objetivo y criterio de revisión

Este informe deja constancia de lo que está incorporado actualmente en la rama revisada y de los elementos que todavía no aparecen, no están conectados o necesitan validación.

La revisión se realizó sobre los archivos versionados en GitHub. Por ello, permite describir el contenido del repositorio y detectar inconsistencias visibles en el código, pero no sustituye una ejecución del sistema ni una inspección en vivo del proyecto Supabase.

Se distinguen tres estados:

- **Presente:** existe un archivo o implementación visible en la rama.
- **Parcial:** hay una estructura inicial, pero faltan componentes o validaciones para considerarla terminada.
- **Pendiente / no acreditado:** no se encontró evidencia suficiente dentro del repositorio para afirmar que está implementado o probado.

## 2. Inventario del repositorio

La rama contiene una base de proyecto con tres áreas principales:

### 2.1. Documentación en la raíz y en `docs/`

- `README.md`: descripción general, módulos funcionales y tecnologías.
- `PROJECT_CONTEXT.md`: contexto del proyecto, entidades y convenciones de nombres.
- `GIT.md`: guía básica de comandos Git.
- `docs/SEGURIDAD_Y_AUDITORIA_BASE_DE_DATOS.md`: registro previo de auditoría de seguridad.
- `docs/REVISION_TECNICA_ESTADO_SIGES_2026-12-05.md`: este informe.

### 2.2. Frontend

La carpeta `frontend/` contiene:

- Portal de entrada: `index.html`.
- Estilos: `css/styles.css` y `css/styles-extra.css`.
- Lógica JavaScript: configuración, autenticación, interfaz y módulos para superadministración, dirección, secretaría, docentes, representantes y portal.
- Vistas HTML para inicio de sesión, registro y paneles por perfil.

También existe un archivo independiente en la raíz, `panel_secretaria.html`, además del panel ubicado en `frontend/pages/panel-secretaria.html`. Debe determinarse si el archivo de la raíz es un prototipo antiguo o si todavía tiene uso, para evitar mantener dos versiones del mismo módulo.

### 2.3. Backend

La carpeta `backend/` contiene:

- `package.json` y `.env.example`.
- `README.md` con instrucciones de instalación.
- `src/app.js` como punto de entrada de Express.
- Configuración de Supabase.
- Controladores para autenticación, portal, superadministración, dirección, secretaría, docentes y representantes.
- Middleware de autenticación JWT y registro en bitácora.

La estructura es una base de API REST, pero no está completa en esta rama.

## 3. Hallazgo bloqueante del backend

El archivo `backend/src/app.js` importa los módulos:

- `./routes/auth.routes`
- `./routes/portal.routes`
- `./routes/superadmin.routes`
- `./routes/director.routes`
- `./routes/secretaria.routes`
- `./routes/docente.routes`
- `./routes/representante.routes`

Sin embargo, en el árbol versionado de `backend/src/` no aparece la carpeta `routes/` ni esos archivos.

Por tanto, el punto de entrada requiere módulos que no están presentes en la rama. En su estado actual, la aplicación no puede considerarse lista para iniciar correctamente hasta incorporar las rutas y verificar que cada una invoque los controladores y aplique los middlewares correspondientes.

También faltan en el repositorio pruebas automatizadas que acrediten el funcionamiento de los endpoints.

## 4. Estado de la base de datos en Git

### 4.1. Documentación existente

El archivo `docs/SEGURIDAD_Y_AUDITORIA_BASE_DE_DATOS.md` registra una auditoría anterior. Allí se documentan diez tablas relacionadas con seguridad y operaciones académicas, revisión de permisos, RLS, funciones auxiliares y cuatro triggers de protección.

Ese documento también deja expresamente pendientes aspectos de integridad en inscripciones, revisión de permisos, pruebas por rol y otras verificaciones. Debe leerse como un registro de auditoría con pendientes, no como una certificación de cierre.

### 4.2. Migraciones SQL

En el árbol de archivos de la rama no se encontró una carpeta de migraciones ni scripts SQL versionados que permitan reproducir la estructura y los cambios de Supabase.

El documento de auditoría menciona una migración aplicada en Supabase, pero el archivo SQL correspondiente no está incorporado en esta rama. En consecuencia, el repositorio no ofrece todavía un historial reproducible de los cambios de base de datos.

**Trabajo pendiente prioritario:** incorporar los scripts SQL reales, ordenados y revisados, que correspondan a los cambios efectivamente aplicados. No deben reconstruirse migraciones por suposición ni marcar como aplicada una modificación que no se haya contrastado con Supabase.

### 4.3. Observaciones de las revisiones recientes

En las revisiones de la base de datos se señalaron aspectos que requieren cierre antes de dar por terminada la auditoría:

- Confirmar la unicidad de la relación entre docentes y usuarios; se reportó que `docentes.id_usuario` no tenía una restricción UNIQUE.
- Completar las reglas de integridad para asignaciones de docentes, asignaturas, secciones y períodos.
- Validar la relación entre asistencia e inscripción.
- Revisar las reglas de eliminación para evitar que se pierda historial académico.
- Comprobar la coherencia entre el rol de una cuenta y su perfil asociado.
- Terminar la revisión de la bitácora y de los permisos que la protegen.
- Verificar las políticas de acceso y las operaciones permitidas para cada perfil.
- Completar la revisión de estados, fechas y restricciones de negocio.
- Incorporar y contrastar las migraciones en Git.

Estos puntos se registran como pendientes de verificación; este informe no afirma que ya hayan sido corregidos en Supabase.

### 4.4. Evidencia de Storage

El código del portal y del módulo de superadministración utiliza el campo `ruta_imagen` para referencias de imágenes de galería. En el repositorio no se encontró un flujo completo de carga de archivos a Supabase Storage ni una política documentada de acceso a fotografías de estudiantes.

La existencia de una ruta de imagen en una tabla no demuestra que la carga, el almacenamiento privado, la autorización y la visualización estén implementados de extremo a extremo.

## 5. Revisión estática del backend

### 5.1. Elementos que sí están presentes

- Servidor Express con parser JSON y CORS.
- Endpoint de salud `GET /api/salud`.
- Cliente de Supabase configurado desde variables de entorno.
- Controladores por área funcional.
- Verificación de tokens JWT.
- Middleware para registrar acciones en la bitácora.
- Hash de contraseñas con bcrypt en los flujos de creación de usuarios.

### 5.2. Riesgos y correcciones necesarias

**Secreto JWT de respaldo.** Tanto la generación como la verificación de tokens utilizan `clave_temporal_desarrollo` cuando `JWT_SECRET` no está configurado. En un entorno real el servidor debe detener el arranque o rechazar la autenticación si falta un secreto fuerte; no debe emitir tokens con una clave fija conocida.

**Registro público de representantes.** El controlador de autenticación contiene una operación de autorregistro público de representantes. Esto contradice la regla funcional establecida para el proyecto: las cuentas deben ser creadas por Dirección o Secretaría. El endpoint y el formulario público asociado deben retirarse o quedar bloqueados y sustituirse por el flujo administrativo autorizado.

**Compatibilidad con contraseñas en texto plano.** El inicio de sesión compara la contraseña directamente cuando el valor almacenado no parece un hash bcrypt. Ese mecanismo mantiene compatibilidad con contraseñas sin hash y debe eliminarse después de definir una migración segura de credenciales.

**Recuperación de contraseña incompleta.** El controlador registra la solicitud en bitácora y devuelve un mensaje que indica que se envió un correo, pero en el código revisado no aparece una integración de correo ni la generación y validación de un enlace de recuperación. El mensaje actual no acredita que el correo haya sido enviado.

**CORS abierto.** La aplicación utiliza `cors()` sin una lista de orígenes permitidos. Antes de desplegar debe restringirse a los dominios autorizados.

**Validación de operaciones y permisos.** Los controladores ejecutan operaciones de lectura y escritura con el cliente Supabase configurado mediante `SUPABASE_SERVICE_ROLE_KEY`. Esa clave omite las restricciones RLS para las operaciones que realiza el servidor. Por ello, la autorización por rol y por registro debe comprobarse expresamente en las rutas/controladores; no basta con confiar en RLS.

**Manejo de errores.** Varios controladores capturan errores y devuelven mensajes genéricos, lo que dificulta diagnosticar fallos de esquema o relaciones. Debe conservarse el detalle en registros internos sin exponer información sensible al cliente.

## 6. Inconsistencias de integración que deben revisarse

- El frontend apunta a `http://localhost:3000/api`, por lo que esa configuración no está lista para un despliegue sin parametrizar el entorno.
- Los nombres de tablas y columnas utilizados por frontend y backend deben contrastarse con el esquema real de Supabase. Se observan nombres con mayúsculas, espacios y guiones, por ejemplo `Periodo academicos`, `Estudiante-representante` e `Inftomacion institucional`. Debe confirmarse que coincidan exactamente con los identificadores reales.
- El README y `PROJECT_CONTEXT.md` describen convenciones que no siempre coinciden literalmente con los nombres consultados en los controladores. Se necesita un único diccionario de datos oficial.
- El controlador de dirección consulta catálogos y solicitudes; el controlador docente registra calificaciones, solicitudes y reportes; Secretaría registra estudiantes, secciones e inscripciones. Falta comprobar que las rutas apliquen los roles y permisos previstos.
- El controlador de representante consulta estudiantes, inscripciones, calificaciones y reportes. Debe verificarse que la autorización por vínculo familiar se aplique en servidor y en base de datos, no solo en la interfaz.

## 7. Estado resumido: qué hay y qué falta

| Área | Estado observado en Git | Trabajo necesario |
|---|---|---|
| Portal institucional | Presente | Conectar y probar con datos reales |
| Paneles por perfil | Presentes | Validar flujos y permisos |
| Configuración frontend | Presente | Parametrizar URL por entorno |
| Backend Express | Parcial | Incorporar rutas faltantes y probar arranque |
| Controladores por perfil | Presentes | Validar consultas, nombres y reglas |
| Autenticación JWT | Parcial | Eliminar secreto de respaldo y autorregistro público |
| Contraseñas | Parcial | Retirar compatibilidad con texto plano |
| Recuperación de contraseña | Incompleta | Implementar envío y validación real |
| Bitácora | Parcial | Completar controles, pruebas y trazabilidad |
| Base de datos documentada | Parcial | Actualizar auditoría con resultados finales |
| Migraciones SQL en Git | No encontradas | Versionar scripts reales de Supabase |
| RLS y políticas | Documentadas parcialmente | Probar cada operación por perfil |
| Integridad y restricciones | En revisión | Resolver hallazgos y validar constraints |
| Supabase Storage | No acreditado en el repositorio | Implementar y probar carga/lectura autorizada |
| Pruebas automatizadas | No encontradas | Crear pruebas de API, permisos e integridad |
| Despliegue | No acreditado | Configurar entornos, secretos y dominios |

## 8. Orden recomendado de trabajo

1. Cerrar la auditoría de Supabase y obtener el inventario real de tablas, constraints, índices, funciones, triggers, políticas y buckets.
2. Generar o recuperar las migraciones SQL que representan exactamente los cambios aplicados y versionarlas en Git.
3. Resolver los hallazgos de integridad y permisos antes de conectar operaciones sensibles del backend.
4. Incorporar los archivos de rutas faltantes y verificar que el servidor arranque.
5. Corregir los riesgos de autenticación, creación de cuentas, recuperación de contraseñas y CORS.
6. Unificar los nombres del modelo de datos entre documentación, frontend, backend y Supabase.
7. Implementar y probar Storage para fotografías y galería.
8. Ejecutar pruebas de integración con los perfiles Superadministrador, Dirección, Secretaría, Docente y Representante.
9. Actualizar la documentación y considerar la base de datos lista solo cuando exista evidencia de ejecución y pruebas.

## 9. Conclusión

El repositorio contiene una interfaz institucional con paneles por perfil, una estructura inicial de backend Express, controladores funcionales en desarrollo y documentación de auditoría de la base de datos.

No obstante, todavía no representa una entrega integrada y reproducible: faltan los módulos de rutas que requiere el punto de entrada del backend, no se encontraron migraciones SQL versionadas, hay riesgos en el flujo de autenticación y creación de cuentas, y quedan pendientes verificaciones de integridad, permisos y almacenamiento.

La siguiente etapa debe centrarse en cerrar esas brechas y mantener sincronizados Supabase y GitHub. Este informe describe el contenido visible de la rama `desarrollo-base-datos`; cualquier cambio posterior deberá reflejarse mediante commits y migraciones revisables.
