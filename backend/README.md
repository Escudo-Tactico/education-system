# Backend PHP — Escuela Maestro Feliciano Rodríguez

API REST en **PHP 8+** conectada a Supabase mediante PostgREST (`curl` + `openssl`), usando sesiones nativas de PHP.

## Requisitos
- PHP 8.0 o superior (`C:\xampp\php\php.exe` en XAMPP) con las extensiones `curl`, `openssl`, `json` y `mbstring` habilitadas.

## Instalación y arranque

1. Copia `backend/.env.example` a `backend/.env` y completa tus credenciales:
   - `APP_ENV=development`
   - `SUPABASE_URL`
   - `SUPABASE_SERVICE_ROLE_KEY`
   - `CORS_ALLOWED_ORIGINS` (orígenes permitidos separados por coma)
   - `ALLOW_PUBLIC_REGISTRATION=false` (mantiene bloqueado el autorregistro público según la regla institucional)
2. Inicia el servidor integrado de PHP en el puerto `3000` (compatible con `API_BASE_URL` del frontend):
   ```powershell
   php -S localhost:3000 -t backend/public
   ```
   Si usas XAMPP sin `php` en el `PATH`:
   ```powershell
   C:\xampp\php\php.exe -S localhost:3000 -t backend/public
   ```
3. Verifica el estado en `GET http://localhost:3000/api/salud`.

## Documentación

- [Autenticación y seguridad](docs/AUTHENTICATION.md)
- [Recaudos y reintentos de eliminación en Storage](docs/SECRETARIA_STORAGE.md)

## Operaciones destacadas

- **Secretaría:** edición de estudiantes, secciones, inscripciones y representantes; listado, alta y desvinculación de vínculos estudiante-representante; consulta, creación, edición y cambio de estado de horarios; carga, descarga y eliminación de archivos de recaudos; y reintento manual de eliminaciones pendientes de Storage.
  - `PUT /api/secretaria/representantes/:id`
  - `GET|POST /api/secretaria/estudiante-representante`
  - `DELETE /api/secretaria/estudiante-representante/:idEstudiante/:idRepresentante`
  - `POST /api/secretaria/horarios`, `PUT /api/secretaria/horarios/:id`, `PATCH /api/secretaria/horarios/:id/estado`
  - `GET /api/secretaria/inscripciones/:id/recaudos`
  - `POST|DELETE /api/secretaria/inscripciones/:id/recaudos/:idRecaudo/archivo` (multipart, campo `archivo`; PDF/JPEG/PNG hasta 15 MB)
  - `GET /api/archivos/recaudos/:idRecaudo/descarga` (devuelve URL firmada temporal)
  - `GET /api/secretaria/storage/pendientes` y `POST /api/secretaria/storage/pendientes/reintentar`
- **Superadministración:** alta y edición de usuarios (estado numérico `0` inactivo, `1` activo, `2` suspendido), restablecimiento de contraseña (mínimo 12 caracteres), eliminación de perfil y cuenta Auth, edición y cierre/reapertura de períodos académicos, listado/edición/eliminación de galería y actualización de información institucional.
  - `PUT /api/superadmin/usuarios/:id/password`
  - `DELETE /api/superadmin/usuarios/:id`
  - `PUT /api/superadmin/periodos/:id`
  - `GET|POST /api/superadmin/galeria` y `DELETE /api/superadmin/galeria/:id`
  - `POST /api/superadmin/informacion` (enviar `id_informacion` para actualizar)
- Las operaciones privilegiadas requieren `SUPABASE_SECRET_KEY` configurada en el servidor; si falta, responden `503`. Los paneles Secretaría y Superadmin del frontend ya consumen estos endpoints.

## Pruebas automatizadas
Ejecuta la suite de pruebas unitarias y de rutas (incluye compatibilidad con PHP 8.0):
```powershell
C:\xampp\php\php.exe backend/tests/run_tests.php
```
