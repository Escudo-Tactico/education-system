# Autenticación y seguridad del backend SIGES

## Modelo de identidad

- Supabase Auth es el proveedor de identidad. `public.usuarios` conserva el perfil institucional y se relaciona con `auth.users(id)` mediante `auth_user_id`.
- El backend transforma la contraseña con `md5(md5(password))` por compatibilidad con el requisito académico y entrega ese resultado a Supabase Auth. No guarda la contraseña ni el resultado MD5 en `public.usuarios`.
- MD5 es débil y no debe considerarse un algoritmo moderno de almacenamiento de contraseñas. La transformación se conserva temporalmente para no bloquear cuentas; cualquier sustitución exige una migración compatible.
- El backend valida el Bearer token mediante `GET /auth/v1/user` y después consulta el perfil institucional usando el JWT del usuario. PostgreSQL aplica las políticas RLS.
- El rol se obtiene de `public.roles`, nunca de un dato enviado por el cliente. Solo se admiten `SUPERADMINISTRADOR`, `DIRECTOR`, `SECRETARIA`, `DOCENTE` y `REPRESENTANTE`.
- El catálogo real de roles verificado el 15-12-2026 es: 1 DIRECTOR, 2 SECRETARIA, 3 DOCENTE, 4 REPRESENTANTE y 5 SUPERADMINISTRADOR. El backend resuelve el rol por nombre; no debe inferir permisos únicamente por el ID.
- Las cuentas institucionales deben tener perfil asociado y `estado = 1`. Un usuario Auth sin perfil, inactivo o con rol no reconocido no obtiene acceso.

## Variables de entorno y claves

Configurar `SUPABASE_URL` y `SUPABASE_PUBLISHABLE_KEY`. Se admite temporalmente `SUPABASE_ANON_KEY` como alternativa legacy.

La clave `SUPABASE_SECRET_KEY` se utiliza únicamente para operaciones administrativas desde el servidor. Se admite temporalmente `SUPABASE_SERVICE_ROLE_KEY` como compatibilidad legacy. Nunca debe llegar al navegador ni al repositorio.

Las consultas ordinarias usan la publishable key y el JWT de usuario. Las operaciones administrativas usan métodos separados (`selectPrivileged`, `insertPrivileged`, `updatePrivileged`) que requieren la clave administrativa. Las peticiones cURL verifican explícitamente el certificado TLS y el nombre del servidor; no siguen redirecciones HTTP.

## Endpoints de autenticación

- `POST /api/auth/login`: valida el correo, autentica contra Supabase Auth, busca el perfil activo y comprueba que el rol pertenezca al catálogo institucional. Si la identidad Auth no tiene perfil, está inactiva, el rol falta o falla la consulta del perfil, el backend intenta revocar la sesión recién creada y limpia el token local del cliente HTTP.
- `POST /api/auth/logout`: recibe un Bearer token y solicita el cierre de la sesión local (`scope=local`).
- `POST /api/auth/recuperar-password`: solicita recuperación mediante Supabase Auth. La respuesta es genérica para no revelar si un correo existe.
- `POST /api/auth/restablecer-password`: valida el token, comprueba que la identidad corresponda a un perfil institucional activo, aplica MD5 doble y actualiza la contraseña. Después solicita cierre global (`scope=global`) para revocar los refresh tokens de las sesiones anteriores.
- `POST /api/auth/registro`: permanece bloqueado. Las cuentas se crean mediante un flujo administrativo protegido.

**Importante sobre revocación:** Supabase documenta que los access tokens JWT ya emitidos pueden seguir siendo válidos hasta su expiración aunque se revoquen las sesiones/refresh tokens. El middleware consulta Supabase Auth y el perfil activo en cada petición protegida; la desactivación del perfil también impide que las funciones RLS resuelvan un usuario institucional activo.

## Portal público y RLS

Las políticas RLS actuales de `galeria`, `informacion_institucional` y `docentes` permiten SELECT a usuarios autenticados, no al rol `anon`. Para mantener públicos los endpoints del portal, `PortalController` realiza las lecturas desde el backend mediante la clave administrativa y proyecta solo campos públicos:
- Galería: título, descripción, ruta de imagen, fecha y estado.
- Información institucional: misión, visión, objetivos, descripción y fecha.
- Docentes: nombres, apellidos y estado.

La clave administrativa nunca se entrega al navegador. Si falta en el servidor, estos endpoints responden con error de configuración en lugar de intentar una consulta anónima bloqueada por RLS.

## Middleware y autorización

- `AuthMiddleware::verificarToken()` valida el token con Supabase Auth, comprueba el UUID de identidad, busca el perfil institucional activo y resuelve el rol desde PostgreSQL.
- `AuthMiddleware::esRolValido()` rechaza roles fuera del catálogo institucional.
- `AuthMiddleware::permitirRoles()` comprueba los roles autorizados por ruta. El Superadministrador conserva acceso transversal a los módulos protegidos por este middleware, según la regla de negocio actual.
- Las rutas de login, logout y recuperación no usan el middleware de módulos: cada una aplica su propia validación. Logout y restablecimiento verifican el Bearer token con Supabase Auth.

## Gestión de usuarios y Superadministrador

El alta ordinaria se encuentra bajo `/api/superadmin/usuarios` y exige token válido más rol Superadministrador. El backend crea primero la identidad en Supabase Auth Admin API y luego el perfil en `public.usuarios`, enlazándolo mediante `auth_user_id`. Si falla la inserción del perfil, intenta eliminar la identidad creada como compensación.

El alta solicita nombres, apellidos, nombre de usuario, correo, contraseña inicial (mínimo 12 caracteres) y un rol existente. No permite crear otro Superadministrador desde el alta ordinaria. Las respuestas de administración y el perfil público de inicio de sesión no exponen `auth_user_id` como dato interno.

El primer Superadministrador se configura únicamente mediante `backend/scripts/bootstrap_superadmin.php`, ejecutado desde CLI y habilitado temporalmente con `SUPABASE_BOOTSTRAP_SUPERADMIN_ENABLED=true`. Después del alta se debe volver a `false` y retirar las variables `BOOTSTRAP_SUPERADMIN_*` del entorno.

## Estado verificado de Supabase (15-12-2026)

Proyecto `Education System` (`lxidgdufxryanddsdvoj`), PostgreSQL 17:

- El catálogo `public.roles` contiene cinco roles institucionales.
- En la inspección realizada, `auth.users` y `public.usuarios` no contienen usuarios/perfiles. Por tanto, todavía no hay cuentas reales con las que ejecutar una prueba integral de login.
- Las tablas del esquema `public` tienen RLS habilitado. Las políticas consultadas restringen `usuarios` al perfil asociado con `auth.uid()`.
- Las siete funciones auxiliares están en `private`, usan `SECURITY DEFINER` con `search_path` vacío y conceden ejecución a `authenticated`, no a `anon`.
- `private.credenciales_md5_legacy` está protegida con RLS FORCE y no concede permisos de tabla a `anon` ni a `authenticated`. No debe convertirse en fuente de autenticación.
- `public.bitacora` no tiene políticas RLS ni permisos de tabla para usuarios normales. El backend la consulta mediante la clave administrativa desde rutas protegidas.
- El asesor de seguridad muestra avisos informativos por las dos tablas anteriores sin políticas. En el estado actual, la falta de políticas no concede acceso a usuarios normales porque tampoco tienen privilegios de tabla.
- No se aplicaron cambios de esquema ni de datos durante esta revisión.

## Pruebas

Ejecutar desde la raíz del repositorio:

- `php backend/tests/auth_tests.php`
- `php backend/tests/superadmin_tests.php`
- `php backend/tests/route_tests.php`
- `php backend/tests/portal_tests.php`
- `php backend/tests/run_tests.php` (incluye autenticación, rutas/permisos, Portal, Superadmin, Dirección, Secretaría, bitácora, Representante y Docente)

Las pruebas usan un transporte simulado. Verifican el flujo del código, pero no sustituyen una prueba de integración contra cuentas reales de Supabase. La prueba integral de autenticación queda pendiente hasta crear una cuenta de prueba institucional y su perfil asociado.

## Pendientes controlados

1. Definir una migración compatible para abandonar MD5 doble sin bloquear cuentas existentes.
2. Diseñar la entrega y custodia de refresh tokens antes de implementar renovación de sesión; no exponerlos en respuestas ni persistirlos en almacenamiento inseguro.
3. Ejecutar pruebas reales con una cuenta de prueba y verificar el acceso de cada rol.
4. Mantener las migraciones SQL versionadas en el repositorio y contrastadas con el esquema remoto.
5. Revisar la política CORS y HTTPS en el entorno real de despliegue.

## Diferencia entre ramas Git

En la revisión del 12-12-2026, `main` usa sesiones nativas PHP, mientras que `rey-line` implementa autenticación JWT de Supabase Auth. La integración de esta rama en `main` requiere una revisión coordinada del contrato de autenticación; no se debe fusionar automáticamente el historial completo de `rey-line`.
