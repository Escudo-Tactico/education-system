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

    protected function logAndRespondError(string $contexto, string $detalleInterno, string $mensajeCliente, int $status = 500): array
    {
        error_log("[{$contexto}] {$detalleInterno}");
        return Http::json(['mensaje' => $mensajeCliente], $status);
    }

    /**
     * Valida que un valor sea un entero positivo (>= 1).
     * Devuelve un array con 'valido' => bool y 'valor' => int|null.
     */
    protected function validarEnteroPositivo($valor, string $nombreCampo): array
    {
        if ($valor === null || $valor === '' || $valor === false) {
            return [
                'valido' => false,
                'valor' => null,
                'mensaje' => "El campo {$nombreCampo} es obligatorio y debe ser un número positivo.",
            ];
        }

        $intVal = (int) $valor;

        if ($intVal <= 0 || (string) $intVal !== (string) trim((string) $valor)) {
            return [
                'valido' => false,
                'valor' => null,
                'mensaje' => "El campo {$nombreCampo} debe ser un número entero positivo (no se aceptan negativos ni cero).",
            ];
        }

        return ['valido' => true, 'valor' => $intVal, 'mensaje' => null];
    }

    /**
     * Valida que un entero esté dentro de un rango mínimo y máximo.
     * Devuelve un array con 'valido' => bool y 'valor' => int|null.
     */
    protected function validarRangoEntero($valor, string $nombreCampo, int $min, int $max): array
    {
        $positivo = $this->validarEnteroPositivo($valor, $nombreCampo);
        if (!$positivo['valido']) {
            return $positivo;
        }

        $intVal = $positivo['valor'];

        if ($intVal < $min || $intVal > $max) {
            return [
                'valido' => false,
                'valor' => null,
                'mensaje' => "El campo {$nombreCampo} debe estar entre {$min} y {$max}.",
            ];
        }

        return ['valido' => true, 'valor' => $intVal, 'mensaje' => null];
    }
}
