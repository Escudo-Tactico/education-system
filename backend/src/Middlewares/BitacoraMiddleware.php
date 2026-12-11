<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Config\SupabaseClient;
use Throwable;

/**
 * Registro de auditoría en la tabla Bitacora.
 */
final class BitacoraMiddleware
{
    public static function registrarBitacora(
        ?SupabaseClient $supabase,
        int|string|null $idUsuario,
        string $accionGrado,
        string $descripcion,
        string $motivo = ''
    ): void {
        if ($supabase === null || $idUsuario === null || $idUsuario === '') {
            return;
        }

        try {
            // La columna en Supabase se llama in_usuario según el esquema acordado
            $res = $supabase->insert('Bitacora', [
                'in_usuario' => $idUsuario,
                'accion_grado' => $accionGrado,
                'descripcion' => $descripcion,
                'motivo' => $motivo,
                'fecha_hora' => gmdate('c'),
            ]);

            if ($res['error'] !== null) {
                error_log('[BitacoraMiddleware] Error insertando en Bitacora: ' . $res['error']);
            }
        } catch (Throwable $e) {
            error_log('[BitacoraMiddleware] Excepción al registrar en Bitacora: ' . $e->getMessage());
        }
    }

    /**
     * Middleware que audita la acción tras una respuesta exitosa (2xx).
     */
    public static function auditarAccion(SupabaseClient $supabase, string $accionGrado, callable|string|null $construirDescripcion = null): callable
    {
        return function (array $req, callable $next) use ($supabase, $accionGrado, $construirDescripcion): array {
            $response = $next($req);
            $status = (int) ($response['status'] ?? 500);
            $idUsuario = $req['usuario']['id_usuario'] ?? null;

            if ($status >= 200 && $status < 300 && $idUsuario !== null) {
                if (is_callable($construirDescripcion)) {
                    $descripcion = (string) $construirDescripcion($req);
                } elseif (is_string($construirDescripcion) && $construirDescripcion !== '') {
                    $descripcion = $construirDescripcion;
                } else {
                    $descripcion = ($req['method'] ?? 'REQ') . ' ' . ($req['path'] ?? '');
                }

                $motivo = (string) (($req['body']['motivo'] ?? '') ?: '');
                self::registrarBitacora($supabase, $idUsuario, $accionGrado, $descripcion, $motivo);
            }

            return $response;
        };
    }
}
