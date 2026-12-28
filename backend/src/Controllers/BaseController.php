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

    protected function enteroPositivo(mixed $valor): ?int
    {
        if (!is_int($valor) && !is_string($valor)) {
            return null;
        }
        $filtrado = filter_var($valor, FILTER_VALIDATE_INT);
        if ($filtrado === false || $filtrado < 1) {
            return null;
        }
        return (int) $filtrado;
    }

    protected function fechaValida(?string $fecha): bool
    {
        $texto = trim((string) $fecha);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $texto, $m) !== 1) {
            return false;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    protected function numeroEnRango(mixed $valor, float $min, float $max): ?float
    {
        if (!is_numeric($valor)) {
            return null;
        }
        $num = (float) $valor;
        if (!is_finite($num) || $num < $min || $num > $max) {
            return null;
        }
        return $num;
    }
}
