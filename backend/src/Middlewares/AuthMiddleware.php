<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Config\SupabaseClient;
use App\Core\Http;

/** Valida el JWT con Supabase Auth y resuelve el perfil/rol institucional desde PostgreSQL. */
final class AuthMiddleware
{
    public static function esRolValido(?string $rol): bool
    {
        return in_array(self::normalizarRol($rol), [
            'superadmin',
            'direccion',
            'secretaria',
            'docente',
            'representante',
        ], true);
    }

    private static function esUuid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $value) === 1;
    }

    public static function normalizarRol(?string $rol): string
    {
        $valor = strtolower(trim((string) $rol));
        $acentos = [
            'Á' => 'a',
            'É' => 'e',
            'Í' => 'i',
            'Ó' => 'o',
            'Ú' => 'u',
            'Ü' => 'u',
            'Ñ' => 'n',
            'á' => 'a',
            'é' => 'e',
            'í' => 'i',
            'ó' => 'o',
            'ú' => 'u',
            'ü' => 'u',
            'ñ' => 'n',
        ];

        $valor = strtr($valor, $acentos);

        return match ($valor) {
            'superadministrador' => 'superadmin',
            'director' => 'direccion',
            'docentes' => 'docente',
            'representantes' => 'representante',
            default => $valor,
        };
    }

    public static function verificarToken(?SupabaseClient $supabase): callable
    {
        return function (array $req, callable $next) use ($supabase): array {
            if ($supabase === null || !$supabase->isConfigured()) {
                return Http::json([
                    'mensaje' => 'El servicio de autenticación no está configurado.',
                ], 503);
            }

            $token = '';

            foreach (($req['headers'] ?? []) as $key => $value) {
                if (strtolower((string) $key) === 'authorization') {
                    $header = trim((string) $value);

                    if (preg_match('/^Bearer\s+(.+)$/i', $header, $m) === 1) {
                        $token = trim($m[1]);
                    }

                    break;
                }
            }

            if ($token === '') {
                return Http::json([
                    'mensaje' => 'Falta el token de acceso. Inicia sesión para continuar.',
                ], 401);
            }

            $authUser = $supabase->authGetUser($token);
            $authUserId = (string) ($authUser['data']['id'] ?? '');

            if ($authUser['error'] !== null || !self::esUuid($authUserId)) {
                $supabase->clearAccessToken();

                return Http::json([
                    'mensaje' => 'La sesión no es válida o ha expirado. Inicia sesión nuevamente.',
                ], 401);
            }

            $supabase->setAccessToken($token);

            $perfilRes = $supabase->select(
                'usuarios',
                'id_usuario,id_rol,nombre_usuario,correo,nombres,apellidos,foto_url,estado,auth_user_id',
                ['auth_user_id' => 'eq.' . $authUserId],
                ['maybeSingle' => true]
            );

            if ($perfilRes['error'] !== null) {
                error_log('[AuthMiddleware] Error consultando perfil: ' . $perfilRes['error']);
                $supabase->clearAccessToken();

                return Http::json([
                    'mensaje' => 'No se pudo verificar el perfil institucional.',
                ], 500);
            }

            $perfil = $perfilRes['data'];

            if (
                !is_array($perfil)
                || (int) ($perfil['id_usuario'] ?? 0) < 1
                || (int) ($perfil['estado'] ?? 0) !== 1
            ) {
                $supabase->clearAccessToken();

                return Http::json([
                    'mensaje' => 'La cuenta no tiene un perfil institucional activo.',
                ], 403);
            }

            $rolRes = $supabase->select(
                'roles',
                'id_rol,nombre_rol',
                ['id_rol' => 'eq.' . (string) $perfil['id_rol']],
                ['maybeSingle' => true]
            );

            if ($rolRes['error'] !== null || !is_array($rolRes['data'])) {
                error_log(
                    '[AuthMiddleware] Error consultando rol: '
                    . (string) ($rolRes['error'] ?? 'Rol inexistente')
                );

                $supabase->clearAccessToken();

                return Http::json([
                    'mensaje' => 'El rol institucional no está configurado correctamente.',
                ], 403);
            }

            $rolNombre = (string) ($rolRes['data']['nombre_rol'] ?? '');

            if (!self::esRolValido($rolNombre)) {
                error_log('[AuthMiddleware] Rol institucional no reconocido: ' . $rolNombre);
                $supabase->clearAccessToken();

                return Http::json([
                    'mensaje' => 'El rol institucional no está autorizado para acceder al sistema.',
                ], 403);
            }

            $req['usuario'] = [
                'id_usuario' => $perfil['id_usuario'],
                'id_rol' => $perfil['id_rol'],
                'nombre_usuario' => $perfil['nombre_usuario'],
                'correo' => $perfil['correo'],
                'nombres' => $perfil['nombres'],
                'apellidos' => $perfil['apellidos'],
                'foto_url' => $perfil['foto_url'],
                'auth_user_id' => $perfil['auth_user_id'],
                'Nombre_rol' => $rolNombre,
                'rol' => self::normalizarRol($rolNombre),
            ];

            return $next($req);
        };
    }

    public static function permitirRoles(string ...$rolesPermitidos): callable
    {
        $permitidos = array_map(
            [self::class, 'normalizarRol'],
            $rolesPermitidos
        );

        return function (array $req, callable $next) use ($permitidos): array {
            $usuario = $req['usuario'] ?? null;

            if (!is_array($usuario)) {
                return Http::json([
                    'mensaje' => 'Sesión no válida.',
                ], 401);
            }

            $rolUsuario = self::normalizarRol(
                (string) ($usuario['Nombre_rol'] ?? $usuario['rol'] ?? '')
            );

            if (!self::esRolValido($rolUsuario)) {
                return Http::json([
                    'mensaje' => 'El rol de la sesión no es válido.',
                ], 403);
            }

            // Cada rol accede exclusivamente a los módulos autorizados.
            // Superadministrador no hereda permisos de los demás roles.
            if (in_array($rolUsuario, $permitidos, true)) {
                return $next($req);
            }

            return Http::json([
                'mensaje' => 'No tienes permisos para acceder a este módulo.',
            ], 403);
        };
    }
}
