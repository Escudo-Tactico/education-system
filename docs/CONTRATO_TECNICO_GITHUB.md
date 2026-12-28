# CONTRATO TÉCNICO DE ORGANIZACIÓN Y TRABAJO COLABORATIVO CON GITHUB

**Proyecto:** Sistema de Gestión Escolar (SIGES)  
**Institución:** Escuela Básica Bolivariana Maestro Feliciano Rodríguez  
**Repositorio oficial:** `Escudo-Tactico/education-system`  
**Backend:** PHP  
**Frontend:** HTML, CSS y JavaScript  
**Base de datos:** Supabase PostgreSQL  

---

## 1. Objetivo del contrato

El presente documento establece las normas de organización, distribución de responsabilidades y trabajo colaborativo que seguirá el equipo durante el desarrollo de SIGES.

Su finalidad es mantener el código organizado, evitar conflictos entre los integrantes, facilitar la integración de los avances y garantizar que los cambios realizados en el proyecto sean revisados antes de incorporarse a otras ramas.

Cada integrante trabajará en la rama que ya tiene asignada en el repositorio. No será necesario crear ramas adicionales para desarrollar las actividades establecidas en este contrato.

## 2. Integrantes y responsabilidades

El equipo estará conformado por cuatro integrantes, distribuidos en dos áreas principales: backend y base de datos, y frontend.

### 2.1. Reyber Carrasco – Backend y coordinación técnica

Responsabilidades:

- Coordinar la estructura general del backend.
- Trabajar en la conexión entre PHP y Supabase.
- Desarrollar y mantener el sistema de autenticación.
- Implementar la gestión de sesiones, seguridad y permisos.
- Organizar los roles y sus respectivos niveles de acceso.
- Desarrollar las funciones correspondientes al Superadministrador y al Director.
- Revisar la integración entre el backend, el frontend y la base de datos.
- Coordinar las migraciones SQL y verificar su compatibilidad con el esquema existente.
- Revisar los cambios técnicos antes de su integración.

### 2.2. Tomás – Backend y base de datos

Responsabilidades:

- Desarrollar los módulos correspondientes a Secretaría.
- Trabajar con la gestión de estudiantes y representantes.
- Implementar las operaciones de inscripción y documentación.
- Desarrollar las funciones relacionadas con docentes.
- Trabajar con calificaciones, asistencia y horarios.
- Implementar los reportes y consultas necesarias.
- Colaborar en las operaciones de base de datos.
- Preparar migraciones SQL cuando sean necesarias.
- Verificar que las operaciones del backend respeten las relaciones y restricciones de Supabase.

### 2.3. Sebastián – Frontend

Responsabilidades:

- Desarrollar las interfaces correspondientes a Secretaría.
- Trabajar en las interfaces del módulo de Docentes.
- Implementar formularios, tablas, consultas y elementos visuales.
- Conectar las interfaces con los endpoints proporcionados por el backend.
- Mantener la coherencia visual y funcional de los módulos asignados.
- Verificar que las interfaces manejen correctamente los estados de carga, errores y respuestas del servidor.

### 2.4. Fabiola – Frontend

Responsabilidades:

- Desarrollar el portal institucional.
- Trabajar en las interfaces del panel del Director.
- Desarrollar las interfaces del Superadministrador.
- Trabajar en el portal de Representantes.
- Implementar las secciones visuales de la galería institucional.
- Conectar las interfaces con los endpoints correspondientes.
- Mantener la coherencia visual del sistema y verificar el funcionamiento de los módulos asignados.

**Aclaración:** Fabiola y Rossana corresponden a la misma integrante. Se considera una sola persona dentro de la distribución de responsabilidades y se utilizará la rama existente `Fabiola-line`.

## 3. Organización de las ramas de GitHub

El equipo utilizará exclusivamente las ramas existentes en el repositorio. No se crearán ramas adicionales como parte de esta organización.

La distribución acordada es la siguiente:

| Rama | Responsable | Función |
|---|---|---|
| `main` | Equipo | Mantener la versión estable e integrada del proyecto. |
| `rey-line` | Reyber | Desarrollo de las tareas asignadas a Reyber. |
| `Tom-Line` | Tomás | Desarrollo de las tareas asignadas a Tomás. |
| `sebas-line` | Sebastián | Desarrollo de las tareas asignadas a Sebastián. |
| `Fabiola-line` | Fabiola | Desarrollo de las tareas asignadas a Fabiola. |

### 3.1. Reglas para trabajar con las ramas

1. Cada integrante trabajará en su propia rama.
2. No se crearán ramas adicionales sin autorización del equipo.
3. No se realizarán cambios directamente en `main`.
4. `rey-line` será la rama de trabajo de Reyber, no una rama obligatoria para recibir los cambios de todos.
5. Los cambios no tendrán que dirigirse automáticamente a `main` ni a `rey-line`.
6. La rama de destino dependerá del módulo, de las necesidades de integración y de lo acordado por el equipo.
7. Antes de modificar archivos que compartan varios integrantes, se deberá coordinar el trabajo para evitar conflictos.

## 4. Integración de cambios mediante Pull Requests

La incorporación de cambios entre ramas se realizará mediante Pull Requests (PR).

Un integrante no podrá considerar integrado su trabajo únicamente por haber realizado un commit o haber subido sus archivos al repositorio.

El procedimiento será el siguiente:

1. El integrante desarrolla y prueba sus cambios en su propia rama.
2. Realiza los commits correspondientes.
3. Sube los cambios a GitHub.
4. Abre un Pull Request hacia la rama de destino acordada.
5. Explica qué modificó, qué archivos fueron afectados y qué pruebas realizó.
6. Otro integrante revisa el código y comprueba que los cambios no afecten otras funcionalidades.
7. Se solicita y registra la aprobación correspondiente.
8. Una vez aprobada la integración, se realiza el merge.

**Ningún integrante deberá integrar cambios en otra rama sin la revisión y aprobación correspondientes.**

La aprobación deberá quedar registrada en GitHub mediante el mecanismo de revisión del Pull Request. Si se requiere integrar cambios en `main`, deberá existir una aprobación expresa antes de realizar el merge.

## 5. Normas para realizar commits

Los commits deberán describir de manera clara el trabajo realizado.

Se utilizará el siguiente formato:

`tipo(área): descripción breve`

Ejemplos:

- `feat(auth): implementar autenticación de usuarios`
- `fix(secretaria): corregir validación de inscripciones`
- `feat(docentes): agregar consulta de horarios`
- `feat(superadmin): implementar gestión de roles`
- `fix(database): corregir relación de asistencia`
- `docs(project): actualizar documentación técnica`

Se evitarán mensajes generales como `cambios`, `avance`, `arreglos` o `actualización`.

Cada commit deberá representar un conjunto coherente de modificaciones.

## 6. Organización del backend y la base de datos

El backend estará desarrollado en PHP y utilizará Supabase como servicio de base de datos y autenticación, de acuerdo con la arquitectura que se defina y valide durante la implementación.

Se deberán cumplir las siguientes condiciones:

- Las operaciones sensibles deberán validarse en el backend.
- Los permisos deberán comprobarse antes de permitir operaciones administrativas.
- Las consultas deberán utilizar los nombres reales de las tablas y columnas existentes.
- Las relaciones entre tablas deberán respetarse.
- Los cambios estructurales de la base de datos deberán documentarse mediante migraciones SQL.
- Las migraciones deberán almacenarse en `supabase/migrations/`.
- No se ejecutarán scripts que reemplacen o eliminen estructuras existentes sin revisión previa.
- Las claves privadas y credenciales no deberán publicarse en GitHub.
- La clave `service_role` nunca deberá exponerse en el frontend.

## 7. Organización del frontend

El frontend estará desarrollado con HTML, CSS y JavaScript.

Los integrantes responsables deberán:

- Mantener una estructura organizada de archivos.
- Evitar duplicar componentes y funciones.
- Utilizar los endpoints definidos por el backend.
- Validar los formularios antes de enviar información.
- Mostrar mensajes claros cuando ocurran errores.
- Respetar los permisos y las funciones de cada rol.
- Mantener la identidad visual institucional del sistema.

El frontend no deberá asumir que ocultar un botón es suficiente para proteger una operación. La autorización deberá comprobarse también en el backend.

## 8. Roles y permisos del sistema

El sistema deberá contemplar los siguientes roles:

1. **SUPERADMINISTRADOR:** administración general del sistema, gestión de roles y usuarios administrativos, y supervisión de la configuración general.
2. **DIRECTOR:** supervisión institucional y acceso a los módulos administrativos que le correspondan.
3. **SECRETARIA:** gestión de inscripciones, estudiantes, representantes y documentación.
4. **DOCENTE:** gestión de las actividades académicas que tenga asignadas.
5. **REPRESENTANTE:** consulta de información únicamente de los estudiantes asociados a su cuenta.

La asignación de permisos deberá realizarse de forma centralizada y coherente con la base de datos. No se deberán establecer identificadores de roles fijos en el frontend sin verificar su correspondencia con los roles reales.

La creación y administración del Superadministrador deberá contar con controles especiales para impedir que usuarios sin autorización puedan obtener ese nivel de acceso.

## 9. Comunicación y coordinación

Para mantener una organización adecuada:

- Cada integrante deberá informar los avances de su módulo.
- Los problemas que afecten a otros módulos deberán comunicarse antes de realizar modificaciones.
- Los cambios en tablas, columnas, endpoints o estructuras compartidas deberán notificarse al equipo.
- Las tareas pendientes deberán registrarse y actualizarse mediante Issues de GitHub cuando corresponda.
- Las decisiones que afecten la arquitectura deberán discutirse antes de implementarse.
- Se deberá evitar modificar simultáneamente los mismos archivos sin coordinación.

## 10. Criterios para considerar una tarea finalizada

Una tarea se considerará terminada cuando:

- El código esté desarrollado en la rama correspondiente.
- Se hayan realizado las pruebas pertinentes.
- No se hayan introducido errores conocidos en funcionalidades relacionadas.
- Los cambios estén documentados cuando corresponda.
- El Pull Request tenga una descripción clara.
- Se haya realizado la revisión y aprobación necesarias.
- La integración se haya completado en la rama acordada.

## 11. Protección del repositorio

El repositorio deberá mantenerse organizado y protegido.

Se establece como norma del equipo que `main` no recibirá modificaciones directas y que los cambios deberán pasar por Pull Requests y aprobación previa.

Se recomienda configurar las reglas de protección de `main` para:

- Impedir modificaciones directas.
- Exigir Pull Requests para incorporar cambios.
- Exigir al menos una aprobación antes del merge.
- Evitar la integración de cambios que no hayan pasado las comprobaciones establecidas.

Estas reglas deberán configurarse y verificarse en GitHub. Su inclusión en este contrato no significa que ya estén activadas.

## 12. Acuerdo final

Todos los integrantes se comprometen a respetar la distribución de responsabilidades, trabajar en las ramas existentes que tienen asignadas y mantener una comunicación constante durante el desarrollo.

Los cambios se integrarán mediante Pull Requests, con revisión y aprobación previa. Ningún integrante podrá asumir que sus modificaciones deben incorporarse automáticamente a `main` o a `rey-line`.

El propósito de esta organización es mantener un desarrollo ordenado, reducir conflictos, facilitar la revisión del código y asegurar que cada módulo funcione correctamente antes de integrarse al sistema general.

**Este contrato entrará en vigor una vez revisado y aceptado por los integrantes del equipo.**
