<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Config\Env;
use App\Core\Http;
use App\Core\Jwt;
use Throwable;

/**
 * Middlewares de verificación de token JWT y autorización por rol.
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

            if ($token === '') {
                return Http::json(['mensaje' => 'Acceso no autorizado. Inicia sesión para continuar.'], 401);
            }

            $secret = trim((string) Env::get('JWT_SECRET', ''));
            if ($secret === '') {
                error_log('[AuthMiddleware] JWT_SECRET no configurado en el servidor.');
                return Http::json(['mensaje' => 'Configuración de autenticación incompleta en el servidor.'], 500);
            }

            try {
                $req['usuario'] = Jwt::decode($token, $secret);
            } catch (Throwable $e) {
                return Http::json(['mensaje' => 'Tu sesión ha expirado o el token no es válido.'], 401);
            }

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
            if ($rolUsuario === 'superadmin' || in_array($rolUsuario, $permitidos, true)) {
                return $next($req);
            }

            return Http::json(['mensaje' => 'No tienes permisos para acceder a este módulo.'], 403);
        };
    }
}
