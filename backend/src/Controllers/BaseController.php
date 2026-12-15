<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config\SupabaseClient;
use App\Core\Http;

/**
 * Base común para todos los controladores del sistema.
 */
abstract class BaseController
{
    public function __construct(protected ?SupabaseClient $supabase)
    {
    }

    protected function asegurarDb(): ?array
    {
        if ($this->supabase === null || !$this->supabase->isConfigured()) {
            return Http::json(['mensaje' => 'La base de datos no está configurada en el servidor.'], 503);
        }
        return null;
    }

    protected function asegurarClaveAdministrativa(): ?array
    {
        if ($this->supabase === null || !$this->supabase->hasAdminKey()) {
            return Http::json(['mensaje' => 'Esta operación requiere configurar la clave administrativa de Supabase en el servidor.'], 503);
        }
        return null;
    }

    protected function logAndRespondError(string $contexto, string $detalleInterno, string $mensajeCliente, int $status = 500): array
    {
        error_log("[{$contexto}] {$detalleInterno}");
        return Http::json(['mensaje' => $mensajeCliente], $status);
    }
}
