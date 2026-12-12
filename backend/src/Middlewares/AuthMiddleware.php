<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Core\Http;
use App\Core\Session;

/**
 * Middlewares de verificación de sesión PHP y autorización por rol.
 */
final class AuthMiddleware
{
    public static function normalizarRol(?string $rol): string
    {
        $valor = mb_strtolower(trim((string) $rol), 'UTF-8');
        $mapaAcentos = [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
            'ä' => 'a', 'ë' => 'e', 'ï' => 'i', 'ö' => 'o', 'ü' => 'u',
            'ñ' => 'n',
        ];
        return strtr($valor, $mapaAcentos);
    }

    public static function esRolSuperadmin(?string $rol): bool
    {
        return in_array(self::normalizarRol($rol), ['superadmin', 'superadministrador'], true);
    }

    public static function esRolRepresentante(?string $rol): bool
    {
        return in_array(self::normalizarRol($rol), ['representante', 'representantes'], true);
    }

    public static function verificarToken(): callable
    {
        return function (array $req, callable $next): array {
            $headers = $req['headers'] ?? [];
            $authHeader = '';
            foreach ($headers as $key => $val) {
                if (strtolower((string) $key) === 'authorization') {
                    $authHeader = trim((string) $val);
                    break;
                }
            }

            $token = str_starts_with($authHeader, 'Bearer ')
                ? trim(substr($authHeader, 7))
                : '';

            $usuario = Session::obtenerUsuario($token !== '' ? $token : null);
            if (!is_array($usuario)) {
                return Http::json(['mensaje' => 'Acceso no autorizado o sesión expirada. Inicia sesión para continuar.'], 401);
            }

            $req['usuario'] = $usuario;
            return $next($req);
        };
    }

    /**
     * Superadmin tiene prioridad máxima y acceso total sin restricciones operativas.
     */
    public static function permitirRoles(string ...$rolesPermitidos): callable
    {
        $permitidos = array_map([self::class, 'normalizarRol'], $rolesPermitidos);

        return function (array $req, callable $next) use ($permitidos): array {
            $usuario = $req['usuario'] ?? null;
            if (!is_array($usuario)) {
                return Http::json(['mensaje' => 'Sesión no válida.'], 401);
            }

            $rolUsuario = self::normalizarRol((string) ($usuario['Nombre_rol'] ?? $usuario['rol'] ?? ''));
            if (self::esRolSuperadmin($rolUsuario) || in_array($rolUsuario, $permitidos, true)) {
                return $next($req);
            }

            return Http::json(['mensaje' => 'No tienes permisos para acceder a este módulo.'], 403);
        };
    }
}
