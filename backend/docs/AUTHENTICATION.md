# Autenticación y acceso a datos de SIGES

## Modelo adoptado

- El backend transforma la contraseña recibida mediante MD5 doble (`md5(md5(password))`) y entrega ese resultado a Supabase Auth, que verifica la credencial y emite el access token JWT. Supabase Auth conserva su propio hash con sal; el backend no guarda la contraseña ni el resultado MD5 en `public.usuarios`.
- `public.usuarios` conserva el perfil institucional y se relaciona con `auth.users` mediante `auth_user_id`.
- El backend valida cada Bearer token contra `GET /auth/v1/user` antes de resolver el perfil institucional.
- Las consultas REST se envían con la publishable key en `apikey` y el JWT del usuario en `Authorization: Bearer ...`. PostgreSQL aplica así las políticas RLS como el usuario autenticado.
- Los permisos se resuelven desde `public.roles`; el frontend no concede permisos.

## Variables de entorno

Configurar `SUPABASE_URL` y `SUPABASE_PUBLISHABLE_KEY`. Se admite temporalmente `SUPABASE_ANON_KEY` como alternativa de bajo privilegio para la clave legacy.

No configurar una clave `service_role` o `sb_secret` para las operaciones ordinarias de los controladores. Esas claves omiten RLS y no deben llegar al navegador ni al repositorio.

## Endpoints

- `POST /api/auth/login`: recibe `correo` y `password` en texto por HTTPS; el backend aplica MD5 doble antes de llamar a Supabase Auth y devuelve el JWT de Supabase y el perfil institucional.
- `POST /api/auth/logout`: recibe el JWT en `Authorization: Bearer ...` y solicita a Supabase Auth cerrar la sesión local.
- `POST /api/auth/recuperar-password`: solicita recuperación mediante Supabase Auth y redirige a `FRONTEND_RESET_PASSWORD_URL` cuando está configurada; responde de forma genérica para no revelar si una cuenta existe.
- `POST /api/auth/restablecer-password`: recibe el access token de recuperación como Bearer y una nueva contraseña; el backend valida la sesión, aplica MD5 doble y actualiza la contraseña en Supabase Auth.
- `POST /api/auth/registro`: permanece bloqueado. Las cuentas deben crearse mediante un flujo administrativo protegido.

## Relación de identidad y perfil

El identificador `user.id` de Supabase Auth debe coincidir con `public.usuarios.auth_user_id`. El perfil debe estar activo (`estado = 1`) y el rol se consulta por `id_rol` en `public.roles`.

Los roles se comparan por `nombre_rol`, normalizados. `SUPERADMINISTRADOR` se reconoce como `superadmin`; no se asigna autoridad usando IDs fijos.

## Prueba automatizada del bloque de autenticación

Ejecutar desde la raíz del repositorio: `php backend/tests/auth_tests.php`. Estas pruebas usan transporte simulado; no sustituyen una prueba de integración con credenciales y usuarios reales. La suite general anterior se conserva en `backend/tests/run_tests.php` y deberá actualizarse cuando se migren los demás controladores al esquema vigente.

## Pendientes antes de producción

1. Implementar alta administrativa de usuarios mediante Supabase Auth Admin API, sin exponer claves secretas.
2. Implementar renovación de tokens con refresh token en cookie HttpOnly/Secure y ajustar el frontend.
3. Revisar RLS de `bitacora` y adaptar su escritura a las columnas reales.
4. Ejecutar pruebas de integración con cuentas de prueba y verificar permisos de cada rol.
5. Configurar HTTPS, CORS restrictivo y protección contra fuerza bruta.


## Gestión administrativa de usuarios y Superadministrador

El alta ordinaria de cuentas está protegida por las rutas `/api/superadmin/usuarios` y requiere token válido más rol `SUPERADMINISTRADOR`. El backend crea primero la identidad en Supabase Auth Admin API y después el perfil en `public.usuarios`, enlazándolo mediante `auth_user_id`. Si falla el perfil, intenta eliminar la identidad creada para compensar la operación.

El alta solicita nombres, apellidos, nombre de usuario, correo, contraseña inicial (mínimo 12 caracteres) y rol existente. Antes de crear la identidad, el backend transforma la contraseña con MD5 doble, igual que en el inicio de sesión. La cuenta se crea con correo confirmado porque el Superadministrador valida el alta institucional antes de entregarla. El perfil no almacena contraseñas. El alta ordinaria no permite asignar ni crear otro rol `SUPERADMINISTRADOR`.

Las consultas administrativas de usuarios/roles y las actualizaciones de perfiles utilizan métodos privilegiados separados. Solo deben invocarse desde controladores detrás del middleware `verificarToken` + `permitirRoles('superadmin')`. La clave secreta se usa en el encabezado `apikey`; no se trata como JWT de usuario. Las consultas ordinarias siguen usando el JWT del usuario y RLS.

### Primer Superadministrador

Como no existe actualmente un perfil Superadministrador, la primera cuenta se crea mediante el script CLI `backend/scripts/bootstrap_superadmin.php`. Nunca existe una ruta HTTP de bootstrap.

1. Configura temporalmente en `backend/.env` la URL, publishable key, secret key y las variables `BOOTSTRAP_SUPERADMIN_*`.
2. Establece `SUPABASE_BOOTSTRAP_SUPERADMIN_ENABLED=true`.
3. Ejecuta desde la raíz del repositorio: `php backend/scripts/bootstrap_superadmin.php`.
4. Comprueba que se creó la identidad y el perfil enlazado.
5. Inmediatamente vuelve `SUPABASE_BOOTSTRAP_SUPERADMIN_ENABLED=false` y elimina las variables `BOOTSTRAP_SUPERADMIN_*`. Mantén la clave secreta solo en el entorno privado del backend.

El script se niega a ejecutarse fuera de CLI y si ya existe un perfil con rol `SUPERADMINISTRADOR`. No lo ejecutes hasta que el despliegue tenga un `.env` privado configurado. No se han creado usuarios reales ni se ha cambiado el esquema de Supabase durante este bloque.


### Convención académica de contraseña

Para cumplir el requisito del proyecto, todas las contraseñas enviadas a Supabase Auth deben transformarse exactamente como `md5(md5(password))`. El cliente web envía la contraseña original únicamente al backend mediante HTTPS; la transformación se realiza en PHP. No se debe aplicar MD5 a `SUPABASE_PUBLISHABLE_KEY` ni a `SUPABASE_SECRET_KEY`. Todo flujo futuro de cambio o restablecimiento de contraseña debe reutilizar `App\\Security\\PasswordHasher::toAuthPassword()` antes de actualizar la credencial en Auth. El flujo de restablecimiento usa `frontend/pages/restablecer-password.html` y `frontend/js/reset-password.js`. Configura `FRONTEND_RESET_PASSWORD_URL` en `backend/.env` y agrega esa URL a la lista de redirecciones permitidas en Supabase Auth. La pantalla recibe el access token de recuperación en el fragmento URL y lo entrega al backend como Bearer; no guarda ese token en localStorage.
