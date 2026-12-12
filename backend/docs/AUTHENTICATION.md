# Autenticación y acceso a datos de SIGES

## Modelo adoptado

- Supabase Auth verifica correo y contraseña y emite el access token JWT.
- `public.usuarios` conserva el perfil institucional y se relaciona con `auth.users` mediante `auth_user_id`.
- El backend valida cada Bearer token contra `GET /auth/v1/user` antes de resolver el perfil institucional.
- Las consultas REST se envían con la publishable key en `apikey` y el JWT del usuario en `Authorization: Bearer ...`. PostgreSQL aplica así las políticas RLS como el usuario autenticado.
- Los permisos se resuelven desde `public.roles`; el frontend no concede permisos.

## Variables de entorno

Configurar `SUPABASE_URL` y `SUPABASE_PUBLISHABLE_KEY`. Se admite temporalmente `SUPABASE_ANON_KEY` como alternativa de bajo privilegio para la clave legacy.

No configurar una clave `service_role` o `sb_secret` para las operaciones ordinarias de los controladores. Esas claves omiten RLS y no deben llegar al navegador ni al repositorio.

## Endpoints

- `POST /api/auth/login`: recibe `correo` y `password`; devuelve el JWT de Supabase y el perfil institucional.
- `POST /api/auth/logout`: recibe el JWT en `Authorization: Bearer ...` y solicita a Supabase Auth cerrar la sesión local.
- `POST /api/auth/recuperar-password`: solicita recuperación mediante Supabase Auth y responde de forma genérica para no revelar si una cuenta existe.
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
