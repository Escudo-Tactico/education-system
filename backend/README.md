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

## Pruebas automatizadas
Ejecuta la suite de pruebas unitarias y de rutas (incluye compatibilidad con PHP 8.0):
```powershell
C:\xampp\php\php.exe backend/tests/run_tests.php
```
