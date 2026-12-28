<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Http;

/**
 * Controlador público del portal institucional.
 *
 * Gestiona la información institucional, la galería pública
 * y la consulta pública del equipo docente.
 *
 * El bucket galeria-institucional permanece privado.
 * Las fotografías se entregan mediante enlaces firmados temporales.
 */
final class PortalController extends BaseController
{
    private const BUCKET_GALERIA = 'galeria-institucional';
    private const DURACION_URL_FIRMADA = 300;

    /**
     * Valida las rutas internas de las fotografías de galería.
     *
     * Formato esperado:
     * id_usuario/32_caracteres_hexadecimales.extension
     *
     * Ejemplo:
     * 12/a1b2c3d4e5f678901234567890abcdef.jpg
     */
    private function esRutaGaleriaValida(string $ruta): bool
    {
        return preg_match(
            '/^[1-9][0-9]*\/[a-f0-9]{32}\.(?:jpg|png|webp)$/i',
            $ruta
        ) === 1;
    }

    /**
     * Genera una URL firmada temporal para una fotografía.
     *
     * Nunca devuelve una ruta interna como si fuera una URL pública.
     */
    private function obtenerUrlFirmadaGaleria(string $ruta): ?string
    {
        if (!$this->esRutaGaleriaValida($ruta)) {
            return null;
        }

        $firmada = $this->supabase->createSignedStorageUrl(
            self::BUCKET_GALERIA,
            $ruta,
            self::DURACION_URL_FIRMADA
        );

        if (
    !is_array($firmada)
    || ($firmada['error'] ?? null) !== null
    || !is_array($firmada['data'] ?? null)
    ) {
            error_log(
                '[PortalController::obtenerUrlFirmadaGaleria] '
                . 'No se pudo generar el enlace temporal de una fotografía.'
            );

            return null;
        }

        $url = $firmada['data']['signedUrl']
            ?? $firmada['data']['signedURL']
            ?? null;

        if (!is_string($url) || $url === '') {
            error_log(
                '[PortalController::obtenerUrlFirmadaGaleria] '
                . 'Supabase no devolvió una URL firmada válida.'
            );

            return null;
        }

        $partes = parse_url($url);

        if (
            !is_array($partes)
            || strtolower((string) ($partes['scheme'] ?? '')) !== 'https'
            || empty($partes['host'])
        ) {
            error_log(
                '[PortalController::obtenerUrlFirmadaGaleria] '
                . 'Supabase devolvió una URL firmada con formato no válido.'
            );

            return null;
        }

        return $url;
    }

    /**
     * Obtiene las fotografías publicadas de la galería institucional.
     *
     * La consulta se realiza en el servidor con la clave administrativa,
     * limitando los resultados a fotografías activas y seleccionando
     * exclusivamente los campos necesarios.
     *
     * Las imágenes se entregan mediante URLs firmadas temporales.
     * Nunca se expone la ruta interna del almacenamiento.
     */
    public function obtenerGaleriaPublica(array $req): array
    {
        if (
            $this->supabase === null
            || !$this->supabase->isConfigured()
        ) {
            return Http::json([
                'fotos' => [],
            ], 200);
        }

        $res = $this->supabase->selectPrivileged(
            'galeria',
            'id_foto,titulo,descripcion,ruta_imagen,fecha_publicacion,estado',
            ['estado' => 'eq.true'],
            [
                'order' => 'id_foto.asc',
                'limit' => 5,
            ]
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'PortalController::obtenerGaleriaPublica',
                $res['error'],
                'No se pudo cargar la galería institucional.',
                500
            );
        }

        $fotos = [];

        foreach (($res['data'] ?? []) as $foto) {
            if (!is_array($foto)) {
                continue;
            }

            $ruta = trim((string) ($foto['ruta_imagen'] ?? ''));

            // Nunca entregar la ruta interna del bucket.
            $foto['ruta_imagen'] = null;

            if ($ruta !== '') {
                $foto['ruta_imagen'] =
                    $this->obtenerUrlFirmadaGaleria($ruta);
            }

            $fotos[] = $foto;
        }

        return Http::json([
            'fotos' => $fotos,
        ], 200);
    }

    /**
     * Obtiene la información institucional pública.
     *
     * No expone identificadores de usuarios ni datos privados.
     */
    public function obtenerInformacionPublica(array $req): array
    {
        if (
            $this->supabase === null
            || !$this->supabase->isConfigured()
        ) {
            return Http::json([
                'informacion' => null,
            ], 200);
        }

        $res = $this->supabase->select(
            'informacion_institucional',
            'id_informacion,mision,vision,objetivos,descripcion,fecha_actualizacion',
            [],
            [
                'order' => 'id_informacion.desc',
                'limit' => 1,
                'maybeSingle' => true,
            ]
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'PortalController::obtenerInformacionPublica',
                $res['error'],
                'No se pudo cargar la información institucional.',
                500
            );
        }

        return Http::json([
            'informacion' => $res['data'] ?? null,
        ], 200);
    }

    /**
     * Consulta pública del equipo docente.
     *
     * Exposición estrictamente limitada:
     * - Identificador del docente.
     * - Nombres.
     * - Apellidos.
     * - Estado.
     *
     * No se exponen cédulas, teléfonos, correos ni direcciones.
     */
    public function obtenerDocentesPublicos(array $req): array
    {
        if (
            $this->supabase === null
            || !$this->supabase->isConfigured()
        ) {
            return Http::json([
                'docentes' => [],
            ], 200);
        }

        $res = $this->supabase->select(
            'docentes',
            'id_docente,nombres,apellidos,estado',
            ['estado' => 'eq.true'],
            [
                'order' => 'apellidos.asc',
            ]
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError(
                'PortalController::obtenerDocentesPublicos',
                $res['error'],
                'No se pudo cargar el equipo docente.',
                500
            );
        }

        return Http::json([
            'docentes' => $res['data'] ?? [],
        ], 200);
    }
}
