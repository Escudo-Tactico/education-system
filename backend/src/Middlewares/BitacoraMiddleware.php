<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Config\SupabaseClient;
use Throwable;

/**
 * Registro de auditoría en la tabla bitacora.
 */
final class BitacoraMiddleware
{
    private const MAX_ACCION = 100;
    private const MAX_DESCRIPCION = 1000;
    private const MAX_MOTIVO = 1000;

    /**
     * Únicamente estas acciones pueden conservar el motivo
     * enviado en el cuerpo de la petición.
     */
    private const ACCIONES_CON_MOTIVO = [
        'SOLICITAR_MODIFICACION_NOTA',
    ];

    /**
     * Inserta un registro de auditoría.
     */
    public static function registrarBitacora(
        ?SupabaseClient $supabase,
        int|string|null $idUsuario,
        string $accionGrado,
        string $descripcion,
        string $motivo = ''
    ): void {
        if ($supabase === null || $idUsuario === null) {
            return;
        }

        $idValidado = filter_var(
            (string) $idUsuario,
            FILTER_VALIDATE_INT
        );

        if ($idValidado === false || $idValidado <= 0) {
            return;
        }

        $accionGrado = trim($accionGrado);
        $descripcion = trim($descripcion);
        $motivo = trim($motivo);

        if (
            $accionGrado === ''
            || $descripcion === ''
            || self::longitud($accionGrado) > self::MAX_ACCION
            || self::longitud($descripcion) > self::MAX_DESCRIPCION
            || self::longitud($motivo) > self::MAX_MOTIVO
        ) {
            error_log(
                '[BitacoraMiddleware] Registro omitido: datos invalidos o demasiado extensos.'
            );

            return;
        }

        try {
            $res = $supabase->insert('bitacora', [
                'id_usuario' => $idValidado,
                'accion' => $accionGrado,
                'descripcion' => $descripcion,
                'motivo' => $motivo,
                'fecha_hora' => gmdate('c'),
            ]);

            if (
                !is_array($res)
                || ($res['error'] ?? null) !== null
            ) {
                error_log(
                    '[BitacoraMiddleware] No se pudo insertar el registro de auditoria.'
                );
            }
        } catch (Throwable $e) {
            error_log(
                '[BitacoraMiddleware] Excepcion al registrar la auditoria: '
                . get_class($e)
            );
        }
    }

    /**
     * Registra la acción solamente cuando la respuesta es HTTP 2xx.
     *
     * El motivo se guarda únicamente si la acción está autorizada
     * en ACCIONES_CON_MOTIVO.
     */
    public static function auditarAccion(
        SupabaseClient $supabase,
        string $accionGrado,
        callable|string|null $construirDescripcion = null
    ): callable {
        return function (
            array $req,
            callable $next
        ) use (
            $supabase,
            $accionGrado,
            $construirDescripcion
        ): array {
            // Si el controlador lanza una excepción, se propaga
            // sin generar un registro de operación exitosa.
            $response = $next($req);

            $status = filter_var(
                $response['status'] ?? null,
                FILTER_VALIDATE_INT
            );

            $idUsuario = $req['usuario']['id_usuario'] ?? null;

            if (
                $status === false
                || $status === null
                || $status < 200
                || $status >= 300
                || $idUsuario === null
            ) {
                return $response;
            }

            try {
                if (is_callable($construirDescripcion)) {
                    $descripcion = (string) $construirDescripcion($req);
                } elseif (
                    is_string($construirDescripcion)
                    && trim($construirDescripcion) !== ''
                ) {
                    $descripcion = trim($construirDescripcion);
                } else {
                    $descripcion = (string) ($req['method'] ?? 'REQ')
                        . ' '
                        . (string) ($req['path'] ?? '');
                }

                // Por defecto no se almacena ningún motivo.
                $motivo = '';

                // Solo se conserva el motivo en acciones autorizadas.
                if (
                    in_array(
                        strtoupper(trim($accionGrado)),
                        self::ACCIONES_CON_MOTIVO,
                        true
                    )
                ) {
                    $motivo = trim(
                        (string) ($req['body']['motivo'] ?? '')
                    );
                }

                self::registrarBitacora(
                    $supabase,
                    $idUsuario,
                    $accionGrado,
                    $descripcion,
                    $motivo
                );
            } catch (Throwable $e) {
                // Un fallo de auditoría nunca debe alterar
                // una respuesta exitosa del controlador.
                error_log(
                    '[BitacoraMiddleware] No se pudo construir la auditoria: '
                    . get_class($e)
                );
            }

            return $response;
        };
    }

    /**
     * Calcula la longitud respetando UTF-8 cuando mbstring está disponible.
     */
    private static function longitud(string $valor): int
    {
        return function_exists('mb_strlen')
            ? mb_strlen($valor, 'UTF-8')
            : strlen($valor);
    }
}
