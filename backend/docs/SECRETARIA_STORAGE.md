# Recaudos de Secretaría y reintentos de eliminación en Storage

## Alcance

Documenta el manejo de archivos de recaudos de inscripción en el bucket
`documentos-escolares` de Supabase Storage y la cola de reintentos para
objetos que no pudieron eliminarse en el primer intento.

Archivos relacionados:

- `backend/src/Controllers/SecretariaController.php`
- `backend/src/Routes/api.php`
- `backend/tests/pruebas_pendientes_siges.php`
- `backend/tests/run_tests.php`

## Flujo de operaciones

1. **Subida o reemplazo** (`POST /api/secretaria/inscripciones/:id/recaudos/:idRecaudo/archivo`, `multipart/form-data` con campo `archivo`; PDF, JPEG o PNG de hasta 15 MB):
   - Se carga el archivo nuevo en Storage usando el JWT del usuario.
   - Se actualiza la referencia en `inscripcion_documentos`.
   - Si falla la actualización, se intenta revertir el archivo nuevo; si la
     reversión falla, la ruta se registra en la cola de pendientes.
   - Si existía un archivo anterior y su eliminación falla después de
     actualizar la referencia, también se registra en la cola.
2. **Eliminación** (`DELETE /api/secretaria/inscripciones/:id/recaudos/:idRecaudo/archivo`):
   - Primero se desvincula la referencia (`ruta_archivo = null`).
   - Después se elimina el objeto de Storage.
   - Si el objeto no se puede eliminar, la referencia queda desvinculada y la
     ruta se registra como limpieza pendiente. La respuesta es `500` con
     `pendiente_reintento: true`.
   - Si la eliminación posterior es exitosa, cualquier entrada previa de esa
     ruta se retira de la cola.

3. **Consulta y descarga**:
   - `GET /api/secretaria/inscripciones/:id/recaudos` lista los recaudos de la inscripción.
   - `GET /api/archivos/recaudos/:idRecaudo/descarga` devuelve una URL firmada temporal (`archivo.url`) solo si el usuario puede ver el recaudo.

## Cola de pendientes

- Archivo por defecto: `backend/storage/eliminaciones_pendientes.json`.
- Se crea automáticamente el directorio si no existe.
- Estructura: mapa indexado por `bucket:ruta`; cada entrada guarda `bucket`,
  `ruta`, `origen`, `intentos`, `ultimo_error`, `fecha_registro` y
  `ultimo_intento`.
- El directorio `backend/storage/` debe ser escribible por el proceso PHP.
- Los archivos `*.json` de esa carpeta están excluidos de Git mediante
  `/backend/storage/*.json` en `.gitignore`.
- En pruebas se puede inyectar una ruta temporal con
  `setArchivoPendientesStorage()`.

## Endpoints

Ambos requieren `Authorization: Bearer <token>` y están protegidos por el
middleware de Secretaría (con acceso transversal de Superadministrador según
la regla institucional).

### `GET /api/secretaria/storage/pendientes`

Lista las eliminaciones pendientes sin modificar la cola.

Respuesta `200`:

```json
{
  "pendientes": [
    {
      "bucket": "documentos-escolares",
      "ruta": "25/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.pdf",
      "origen": "eliminarArchivoRecaudo",
      "intentos": 1,
      "ultimo_error": "Storage temporalmente no disponible",
      "fecha_registro": "2026-12-27T18:00:00+00:00",
      "ultimo_intento": "2026-12-27T18:00:00+00:00"
    }
  ],
  "total": 1
}
```

### `POST /api/secretaria/storage/pendientes/reintentar`

Recorre la cola y reintenta borrar cada objeto en Storage. Las rutas inválidas
(`..`, barra inicial o vacías) se reportan como error y permanecen en la cola.
Un `200` o un `404` de Storage se consideran limpieza completada; cualquier
otro resultado incrementa `intentos` y actualiza `ultimo_error`.

Respuesta `200`:

```json
{
  "mensaje": "Reintento de eliminaciones pendientes completado.",
  "eliminados": 1,
  "pendientes": 0,
  "errores": []
}
```

La operación queda registrada en la bitácora con la acción
`REINTENTAR_ELIMINACIONES_STORAGE`.

## Seguridad y consideraciones operativas

- Las consultas de recaudos usan el JWT del usuario y respetan RLS; no se
  aceptan rutas enviadas por el cliente para operar sobre Storage.
- La eliminación de objetos usa el token del usuario autenticado; por eso el
  endpoint de reintento requiere una sesión válida de Secretaría.
- Los enlaces de descarga firmados se generan con la clave administrativa solo
  después de verificar que el usuario puede consultar el recaudo.
- El reintento es actualmente manual. No existe una tarea programada; si se
  requiere automatización debe agregarse un cron/CLI que llame al reintento con
  credenciales de servicio o una cuenta autorizada.
- La escritura del JSON usa `LOCK_EX`, pero el ciclo lectura-modificación-
  escritura no está aislado entre procesos concurrentes. Para cargas altas o
  ejecuciones simultáneas conviene mover la cola a una tabla dedicada o
  añadir bloqueo de archivo sobre toda la operación.

## Pruebas

Casos cubiertos en `backend/tests/pruebas_pendientes_siges.php` (18–22):

- Eliminación exitosa en Storage.
- Fallo de Storage al eliminar y registro en cola con `pendiente_reintento`.
- Listado de pendientes conservando la ruta.
- Reintento exitoso que vacía la cola.
- Generación de enlace firmado.
- Rechazo de enlace sin autorización/visibilidad del recaudo.

Ejecución completa:

```powershell
C:\xampp\php\php.exe backend/tests/run_tests.php
```
