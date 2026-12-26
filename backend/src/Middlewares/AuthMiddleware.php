<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Config\SupabaseClient;
use App\Core\Http;
use Throwable;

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
        return preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $value
        ) === 1;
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

    /**
     * Traduce errores de infraestructura de Supabase a respuestas HTTP.
     *
     * Los errores de autenticación y de autorización de negocio se
     * clasifican por separado en el flujo principal.
     */
    private static function estadoErrorServicio(array $respuesta): int
    {
        $status = (int) ($respuesta['status'] ?? 0);

        if (in_array($status, [408, 429, 503], true)) {
            return 503;
        }

        if ($status === 0 || $status >= 500) {
            return 502;
        }

        return 500;
    }

    /**
     * Extrae el token Bearer sin aceptar cabeceras mal formadas.
     */
    private static function obtenerToken(array $headers): ?string
    {
        foreach ($headers as $key => $value) {
            if (strtolower((string) $key) !== 'authorization') {
                continue;
            }

            if (!is_string($value)) {
                return null;
            }

            $header = trim($value);

            if (
                preg_match(
                    '/^Bearer\s+([^\s]+)$/i',
                    $header,
                    $matches
                ) !== 1
            ) {
                return null;
            }

            return trim($matches[1]) !== ''
                ? trim($matches[1])
                : null;
        }

        return null;
    }

    public static function verificarToken(?SupabaseClient $supabase): callable
    {
        return function (array $req, callable $next) use ($supabase): array {
            /*
             * El cliente puede reutilizarse entre solicitudes.
             * Nunca debe conservar un JWT de una solicitud anterior.
             */
            if ($supabase !== null) {
                $supabase->clearAccessToken();
            }

            if ($supabase === null || !$supabase->isConfigured()) {
                return Http::json([
                    'mensaje' => 'El servicio de autenticación no está configurado.',
                ], 503);
            }

            $token = self::obtenerToken($req['headers'] ?? []);

            if ($token === null) {
                return Http::json([
                    'mensaje' => 'Falta el token de acceso. Inicia sesión para continuar.',
                ], 401);
            }

            /*
             * Primero se valida el JWT directamente contra Supabase Auth.
             * Un error de conexión no equivale a un token inválido.
             */
            try {
                $authUser = $supabase->authGetUser($token);
            } catch (Throwable $e) {
                error_log(
                    '[AuthMiddleware] Error verificando JWT en Supabase Auth: '
                    . $e->getMessage()
                );

                $supabase->clearAccessToken();

                return Http::json([
                    'mensaje' => 'No se pudo verificar la sesión con el servicio de autenticación.',
                ], 502);
            }

            /*
             * Si Supabase Auth devuelve un error, se clasifica según
             * el código HTTP recibido.
             */
            if (($authUser['error'] ?? null) !== null) {
                $status = (int) ($authUser['status'] ?? 0);

                error_log(
                    '[AuthMiddleware] Supabase Auth rechazó o no pudo verificar el JWT. HTTP '
                    . $status
                );

                $supabase->clearAccessToken();

                if (in_array($status, [408, 429, 503], true)) {
                    return Http::json([
                        'mensaje' => 'El servicio de autenticación no está disponible temporalmente.',
                    ], 503);
                }

                if ($status === 0 || $status >= 500) {
                    return Http::json([
                        'mensaje' => 'No se pudo verificar la sesión con el servicio de autenticación.',
                    ], 502);
                }

                return Http::json([
                    'mensaje' => 'La sesión no es válida o ha expirado. Inicia sesión nuevamente.',
                ], 401);
            }

            /*
             * Extraer el UUID del usuario autenticado.
             * No se consulta el perfil institucional si el identificador
             * devuelto por Supabase Auth no es válido.
             */
            $authUserId = (string) ($authUser['data']['id'] ?? '');

            if (!self::esUuid($authUserId)) {
                $supabase->clearAccessToken();

                return Http::json([
                    'mensaje' => 'La sesión no es válida o ha expirado. Inicia sesión nuevamente.',
                ], 401);
            }

            /*
             * Desde este punto, las consultas PostgREST deben ejecutarse
             * con el JWT del usuario para que Supabase aplique RLS.
             *
             * El finally garantiza que el token no sobreviva a esta
             * solicitud, incluso si el controlador lanza una excepción.
             */
            $supabase->setAccessToken($token);

            try {
                /*
                 * Consultar el perfil institucional asociado al UUID
                 * autenticado por Supabase Auth.
                 */
                try {
                    $perfilRes = $supabase->select(
                        'usuarios',
                        'id_usuario,id_rol,nombre_usuario,correo,nombres,apellidos,foto_url,estado,auth_user_id',
                        ['auth_user_id' => 'eq.' . $authUserId],
                        ['maybeSingle' => true]
                    );
                } catch (Throwable $e) {
                    error_log(
                        '[AuthMiddleware] Excepción consultando perfil: '
                        . $e->getMessage()
                    );

                    return Http::json([
                        'mensaje' => 'No se pudo verificar el perfil institucional.',
                    ], 502);
                }

                if (($perfilRes['error'] ?? null) !== null) {
                    error_log(
                        '[AuthMiddleware] Error consultando perfil institucional. HTTP '
                        . (int) ($perfilRes['status'] ?? 0)
                    );

                    return Http::json([
                        'mensaje' => 'No se pudo verificar el perfil institucional.',
                    ], self::estadoErrorServicio($perfilRes));
                }

                $perfil = $perfilRes['data'] ?? null;

                if (
                    !is_array($perfil)
                    || (int) ($perfil['id_usuario'] ?? 0) < 1
                ) {
                    return Http::json([
                        'mensaje' => 'La cuenta no tiene un perfil institucional activo.',
                    ], 403);
                }

                if ((int) ($perfil['estado'] ?? 0) !== 1) {
                    return Http::json([
                        'mensaje' => 'La cuenta no tiene un perfil institucional activo.',
                    ], 403);
                }

                /*
                 * Consultar el rol institucional desde PostgreSQL.
                 * No se confía en metadatos de rol enviados por el cliente.
                 */
                try {
                    $rolRes = $supabase->select(
                        'roles',
                        'id_rol,nombre_rol',
                        ['id_rol' => 'eq.' . (string) $perfil['id_rol']],
                        ['maybeSingle' => true]
                    );
                } catch (Throwable $e) {
                    error_log(
                        '[AuthMiddleware] Excepción consultando rol: '
                        . $e->getMessage()
                    );

                    return Http::json([
                        'mensaje' => 'No se pudo verificar el rol institucional.',
                    ], 502);
                }

                if (($rolRes['error'] ?? null) !== null) {
                    error_log(
                        '[AuthMiddleware] Error consultando rol institucional. HTTP '
                        . (int) ($rolRes['status'] ?? 0)
                    );

                    return Http::json([
                        'mensaje' => 'No se pudo verificar el rol institucional.',
                    ], self::estadoErrorServicio($rolRes));
                }

                $rolData = $rolRes['data'] ?? null;

                if (!is_array($rolData)) {
                    return Http::json([
                        'mensaje' => 'El rol institucional no está configurado correctamente.',
                    ], 403);
                }

                $rolNombre = (string) ($rolData['nombre_rol'] ?? '');

                if (!self::esRolValido($rolNombre)) {
                    error_log(
                        '[AuthMiddleware] Rol institucional no reconocido: '
                        . $rolNombre
                    );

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
            } finally {
                $supabase->clearAccessToken();
            }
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

            /*
             * Cada rol accede exclusivamente a los módulos autorizados.
             * Superadministrador no hereda permisos de los demás roles.
             */
            if (in_array($rolUsuario, $permitidos, true)) {
                return $next($req);
            }

            return Http::json([
                'mensaje' => 'No tienes permisos para acceder a este módulo.',
            ], 403);
        };
    }
}
