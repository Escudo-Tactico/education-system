<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Http;

/**
 * Controlador público del portal institucional.
 */
final class PortalController extends BaseController
{
    public function obtenerGaleriaPublica(array $req): array
    {
        if ($this->supabase === null || !$this->supabase->isConfigured()) {
            return Http::json(['fotos' => []], 200);
        }

        $res = $this->supabase->select(
            'Galeria',
            'id_foto,titulo,descripcion,ruta_imagen,fecha_publicacion,estado',
            ['estado' => 'eq.activo'],
            ['order' => 'id_foto.asc', 'limit' => 5]
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError('PortalController::obtenerGaleriaPublica', $res['error'], 'No se pudo cargar la galería institucional.', 500);
        }

        return Http::json(['fotos' => $res['data'] ?? []], 200);
    }

    public function obtenerInformacionPublica(array $req): array
    {
        if ($this->supabase === null || !$this->supabase->isConfigured()) {
            return Http::json(['informacion' => null], 200);
        }

        $res = $this->supabase->select(
            'Inftomacion institucional',
            'id_informacion,mision,vision,objetivos,descripcion,fecha_actualizacion',
            [],
            ['order' => 'id_informacion.desc', 'limit' => 1, 'maybeSingle' => true]
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError('PortalController::obtenerInformacionPublica', $res['error'], 'No se pudo cargar la información institucional.', 500);
        }

        return Http::json(['informacion' => $res['data'] ?? null], 200);
    }

    /**
     * Exposición estrictamente pública: sin cedula, telefono, correo ni direccion.
     */
    public function obtenerDocentesPublicos(array $req): array
    {
        if ($this->supabase === null || !$this->supabase->isConfigured()) {
            return Http::json(['docentes' => []], 200);
        }

        $res = $this->supabase->select(
            'Docentes',
            'id_docente,nombres,apellidos,estado',
            ['estado' => 'eq.activo'],
            ['order' => 'apellidos.asc']
        );

        if ($res['error'] !== null) {
            return $this->logAndRespondError('PortalController::obtenerDocentesPublicos', $res['error'], 'No se pudo cargar el equipo docente.', 500);
        }

        return Http::json(['docentes' => $res['data'] ?? []], 200);
    }
}
