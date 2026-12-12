<?php

declare(strict_types=1);

namespace App\\Controllers;

use App\\Config\\Env;
use App\\Core\\Http;
use App\\Middlewares\\AuthMiddleware;
use App\\Security\\PasswordHasher;

/** Autenticación delegada en Supabase Auth; usuarios contiene solo el perfil institucional. */
final class AuthController extends BaseController
{
    public function login(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $this->supabase->clearAccessToken();
        $body = $req['body'] ?? [];
        $correo = strtolower(trim((string) ($body['correo'] ?? '')));
        $password = (string) ($body['password'] ?? '');
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || $password === '') {
            return Http::json(['mensaje' => 'Ingresa un correo electrónico válido y tu contraseña.'], 400);
        }

        $auth = $this->supabase->authSignInWithPassword($correo, PasswordHasher::toAuthPassword($password));
        if ($auth['error'] !== null || !is_array($auth['data'])) {
            $status = in_array($auth['status'], [400, 401, 403], true) ? 401 : 502;
            return Http::json([
                'mensaje' => $status === 401 ? 'Correo o contraseña incorrectos.' : 'No fue posible validar las credenciales en este momento.',
            ], $status);
        }

        $accessToken = (string) ($auth['data']['access_token'] ?? '');
        $authUserId = (string) ($auth['data']['user']['id'] ?? '');
        if ($accessToken === '' || !self::esUuid($authUserId)) {
            if ($accessToken !== '') {
                $this->revocarSesion($accessToken, 'local', 'login con respuesta incompleta');
            }
            return Http::json(['mensaje' => 'Supabase Auth devolvió una sesión incompleta.'], 502);
        }

        $this->supabase->setAccessToken($accessToken);
        $perfilRes = $this->supabase->select(
            'usuarios',
            'id_usuario,id_rol,nombre_usuario,correo,nombres,apellidos,foto_url,estado,auth_user_id',
            ['auth_user_id' => 'eq.' . $authUserId],
            ['maybeSingle' => true]
        );
        if ($perfilRes['error'] !== null) {
            error_log('[AuthController::login] Error consultando perfil: ' . $perfilRes['error']);
            $this->revocarSesion($accessToken, 'local', 'error al consultar perfil');
            return Http::json(['mensaje' => 'No se pudo cargar el perfil institucional.'], 500);
        }

        $perfil = $perfilRes['data'];
        if (!is_array($perfil) || (int) ($perfil['id_usuario'] ?? 0) < 1) {
            $this->revocarSesion($accessToken, 'local', 'perfil institucional inexistente');
            return Http::json(['mensaje' => 'La cuenta no tiene un perfil institucional asociado. Contacta con el administrador del sistema.'], 403);
        }
        if ((int) ($perfil['estado'] ?? 0) !== 1) {
            $this->revocarSesion($accessToken, 'local', 'perfil institucional inactivo');
            return Http::json(['mensaje' => 'Tu cuenta institucional está inactiva. Contacta con Dirección o Superadministrador.'], 403);
        }

        $rolRes = $this->supabase->select(
            'roles',
            'id_rol,nombre_rol',
            ['id_rol' => 'eq.' . (string) ($perfil['id_rol'] ?? '')],
            ['maybeSingle' => true]
        );
        $rolNombre = is_array($rolRes['data']) ? (string) ($rolRes['data']['nombre_rol'] ?? '') : '';
        if ($rolRes['error'] !== null || !AuthMiddleware::esRolValido($rolNombre)) {
            error_log('[AuthController::login] Rol inválido o no configurado: ' . (string) ($rolRes['error'] ?? $rolNombre));
            $this->revocarSesion($accessToken, 'local', 'rol institucional inválido');
            return Http::json(['mensaje' => 'El rol de esta cuenta no está configurado correctamente.'], 403);
        }

        $usuario = [
            'id_usuario' => $perfil['id_usuario'],
            'id_rol' => $perfil['id_rol'],
            'nombre_usuario' => $perfil['nombre_usuario'],
            'correo' => $perfil['correo'],
            'nombres' => $perfil['nombres'],
            'apellidos' => $perfil['apellidos'],
            'foto_url' => $perfil['foto_url'],
            'Nombre_rol' => $rolNombre,
            'auth_user_id' => $perfil['auth_user_id'],
        ];

        $this->supabase->clearAccessToken();
        return Http::json([
            'mensaje' => 'Inicio de sesión exitoso.',
            'token' => $accessToken,
            'expires_in' => (int) ($auth['data']['expires_in'] ?? 3600),
            'token_type' => $auth['data']['token_type'] ?? 'bearer',
            'usuario' => $usuario,
        ], 200);
    }

    public function registrarRepresentantePublico(array $req): array
    {
        return Http::json([
            'mensaje' => 'El registro público está deshabilitado. Las cuentas deben crearse mediante un flujo administrativo protegido.',
        ], 403);
    }

    public function recuperarPassword(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $correo = strtolower(trim((string) ($req['body']['correo'] ?? '')));
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            return Http::json(['mensaje' => 'Ingresa un correo electrónico válido.'], 400);
        }

        $redirectTo = trim((string) Env::get('FRONTEND_RESET_PASSWORD_URL', ''));
        $res = $this->supabase->authRecover($correo, $redirectTo !== '' ? $redirectTo : null);
        if ($res['error'] !== null) {
            error_log('[AuthController::recuperarPassword] ' . $res['error']);
            return Http::json(['mensaje' => 'No fue posible procesar la recuperación en este momento.'], 502);
        }

        // Respuesta uniforme para evitar enumeración de cuentas.
        return Http::json([
            'mensaje' => 'Si el correo está asociado a una cuenta, recibirás las instrucciones de recuperación.',
        ], 202);
    }

    public function restablecerPassword(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $token = self::bearerToken($req['headers'] ?? []);
        $password = (string) ($req['body']['password'] ?? '');
        if ($token === '') {
            return Http::json(['mensaje' => 'El enlace de recuperación no contiene una sesión válida. Solicita uno nuevo.'], 401);
        }
        $longitud = function_exists('mb_strlen') ? mb_strlen($password, 'UTF-8') : strlen($password);
        if ($longitud < 12) {
            return Http::json(['mensaje' => 'La nueva contraseña debe tener al menos 12 caracteres.'], 400);
        }

        $authUser = $this->supabase->authGetUser($token);
        $authUserId = (string) ($authUser['data']['id'] ?? '');
        if ($authUser['error'] !== null || !self::esUuid($authUserId)) {
            return Http::json(['mensaje' => 'El enlace de recuperación expiró o ya no es válido. Solicita uno nuevo.'], 401);
        }

        // Un enlace de Auth por sí solo no basta: debe existir un perfil institucional activo.
        $this->supabase->setAccessToken($token);
        $perfil = $this->supabase->select(
            'usuarios',
            'id_usuario,estado,auth_user_id',
            ['auth_user_id' => 'eq.' . $authUserId],
            ['maybeSingle' => true]
        );
        $this->supabase->clearAccessToken();

        if ($perfil['error'] !== null) {
            error_log('[AuthController::restablecerPassword] Error consultando perfil: ' . $perfil['error']);
            return Http::json(['mensaje' => 'No se pudo verificar el perfil institucional.'], 500);
        }
        if (!is_array($perfil['data']) || (int) ($perfil['data']['estado'] ?? 0) !== 1) {
            return Http::json(['mensaje' => 'La cuenta no tiene un perfil institucional activo. Contacta con el administrador del sistema.'], 403);
        }

        $updated = $this->supabase->authUpdateUserPassword($token, PasswordHasher::toAuthPassword($password));
        if ($updated['error'] !== null) {
            error_log('[AuthController::restablecerPassword] ' . $updated['error']);
            return Http::json(['mensaje' => 'No fue posible actualizar la contraseña. Solicita un nuevo enlace e inténtalo otra vez.'], 502);
        }

        // Revoca los refresh tokens de todas las sesiones. Los JWT ya emitidos siguen válidos hasta expirar.
        $revocacion = $this->supabase->authSignOut($token, 'global');
        if ($revocacion['error'] !== null) {
            error_log('[AuthController::restablecerPassword] La contraseña cambió, pero no se pudieron revocar todas las sesiones: ' . $revocacion['error']);
            return Http::json([
                'mensaje' => 'La contraseña fue actualizada, pero no se pudieron cerrar todas las sesiones anteriores. Inicia sesión nuevamente y solicita apoyo administrativo si detectas una sesión activa.',
                'sesiones_revocadas' => false,
            ], 200);
        }

        return Http::json([
            'mensaje' => 'La contraseña fue actualizada correctamente. Se revocaron los refresh tokens de las sesiones anteriores; los tokens de acceso ya emitidos vencen según su expiración.',
            'sesiones_revocadas' => true,
        ], 200);
    }

    public function logout(array $req): array
    {
        if ($this->supabase === null || !$this->supabase->isConfigured()) {
            return Http::json(['mensaje' => 'El servicio de autenticación no está disponible.'], 503);
        }

        $token = self::bearerToken($req['headers'] ?? []);
        if ($token === '') {
            return Http::json(['mensaje' => 'No se recibió una sesión válida.'], 401);
        }

        $res = $this->supabase->authSignOut($token, 'local');
        $this->supabase->clearAccessToken();
        if ($res['error'] !== null) {
            error_log('[AuthController::logout] ' . $res['error']);
            return Http::json(['mensaje' => 'No fue posible cerrar la sesión en Supabase Auth.'], 502);
        }

        return Http::json(['mensaje' => 'Sesión cerrada correctamente.'], 200);
    }

    private function revocarSesion(string $token, string $scope, string $contexto): void
    {
        if ($token === '') {
            return;
        }
        $res = $this->supabase->authSignOut($token, $scope);
        if ($res['error'] !== null) {
            error_log('[AuthController] No se pudo revocar sesión (' . $contexto . '): ' . $res['error']);
        }
        $this->supabase->clearAccessToken();
    }

    private static function bearerToken(array $headers): string
    {
        foreach ($headers as $key => $value) {
            if (strtolower((string) $key) === 'authorization') {
                $header = trim((string) $value);
                return preg_match('/^Bearer\\s+(.+)$/i', $header, $m) === 1 ? trim($m[1]) : '';
            }
        }
        return '';
    }

    private static function esUuid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $value) === 1;
    }
}
