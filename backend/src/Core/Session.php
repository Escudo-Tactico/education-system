<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Manejo de sesiones nativas de PHP (compatible con cookie y Bearer session_id).
 */
final class Session
{
    private const SESSION_NAME = 'SIGES_SESSID';
    private const TTL_SECONDS = 28800; // 8 horas

    private static bool $testMode = false;
    /** @var array<string, array{usuario: array<string, mixed>, expires_at: int}> */
    private static array $testStore = [];

    public static function enableTestMode(): void
    {
        self::$testMode = true;
        self::$testStore = [];
    }

    public static function disableTestMode(): void
    {
        self::$testMode = false;
        self::$testStore = [];
    }

    public static function iniciar(array $usuario): string
    {
        $expiresAt = time() + self::TTL_SECONDS;

        if (self::$testMode) {
            $id = bin2hex(random_bytes(16));
            self::$testStore[$id] = [
                'usuario' => $usuario,
                'expires_at' => $expiresAt,
            ];
            return $id;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        session_name(self::SESSION_NAME);
        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'gc_maxlifetime' => self::TTL_SECONDS,
        ]);
        session_regenerate_id(true);

        $_SESSION['usuario'] = $usuario;
        $_SESSION['expires_at'] = $expiresAt;

        $id = session_id() ?: '';
        session_write_close();

        return $id;
    }

    public static function obtenerUsuario(?string $bearerToken = null): ?array
    {
        $token = trim((string) $bearerToken);

        if (self::$testMode) {
            if ($token === '' || !isset(self::$testStore[$token])) {
                return null;
            }
            $entry = self::$testStore[$token];
            if (time() >= $entry['expires_at']) {
                unset(self::$testStore[$token]);
                return null;
            }
            return $entry['usuario'];
        }

        $cookieId = trim((string) ($_COOKIE[self::SESSION_NAME] ?? ''));
        $sessionId = $token !== '' ? $token : $cookieId;

        if (!self::esIdValido($sessionId)) {
            return null;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        session_name(self::SESSION_NAME);
        session_id($sessionId);
        session_start([
            'use_cookies' => $token === '',
            'read_and_close' => true,
        ]);

        $usuario = $_SESSION['usuario'] ?? null;
        $expiresAt = (int) ($_SESSION['expires_at'] ?? 0);

        if (!is_array($usuario) || ($expiresAt > 0 && time() >= $expiresAt)) {
            self::cerrar($sessionId);
            return null;
        }

        return $usuario;
    }

    public static function cerrar(?string $bearerToken = null): void
    {
        $token = trim((string) $bearerToken);

        if (self::$testMode) {
            if ($token !== '') {
                unset(self::$testStore[$token]);
            }
            return;
        }

        $cookieId = trim((string) ($_COOKIE[self::SESSION_NAME] ?? ''));
        $sessionId = $token !== '' ? $token : $cookieId;
        if (!self::esIdValido($sessionId)) {
            return;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        session_name(self::SESSION_NAME);
        session_id($sessionId);
        session_start(['use_cookies' => false]);
        $_SESSION = [];
        session_destroy();
    }

    private static function esIdValido(string $id): bool
    {
        return $id !== '' && preg_match('/^[a-zA-Z0-9,-]{16,128}$/', $id) === 1;
    }
}
