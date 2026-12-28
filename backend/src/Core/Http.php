<?php

declare(strict_types=1);

namespace App\Core;

use App\Config\Env;

/**
 * Utilidades HTTP para respuestas JSON, lectura de cuerpo y control de CORS.
 */
final class Http
{
    private static ?array $testResponse = null;
    private static bool $testMode = false;

    public static function enableTestMode(): void
    {
        self::$testMode = true;
        self::$testResponse = null;
    }

    public static function disableTestMode(): void
    {
        self::$testMode = false;
        self::$testResponse = null;
    }

    public static function getLastTestResponse(): ?array
    {
        return self::$testResponse;
    }

    public static function applyCors(
        ?string $requestOrigin = null,
        string $method = 'GET'
    ): bool {
        $allowedRaw = Env::get('CORS_ALLOWED_ORIGINS', '');

        $allowedList = array_values(
            array_filter(
                array_map('trim', explode(',', (string) $allowedRaw))
            )
        );

        $origin = $requestOrigin ?? ($_SERVER['HTTP_ORIGIN'] ?? '');

        if (!self::$testMode) {
            if ($allowedList === [] || in_array('*', $allowedList, true)) {
                if (
                    $origin !== ''
                    && Env::get('APP_ENV', 'development') !== 'production'
                ) {
                    header("Access-Control-Allow-Origin: {$origin}");
                    header('Vary: Origin');
                } elseif (Env::get('APP_ENV', 'development') !== 'production') {
                    header('Access-Control-Allow-Origin: *');
                }
            } elseif ($origin !== '' && in_array($origin, $allowedList, true)) {
                header("Access-Control-Allow-Origin: {$origin}");
                header('Vary: Origin');
            }

            header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, Authorization');
        }

        if (strtoupper($method) === 'OPTIONS') {
            if (!self::$testMode) {
                http_response_code(204);
            } else {
                self::$testResponse = [
                    'status' => 204,
                    'body' => null,
                ];
            }

            return true;
        }

        return false;
    }

    public static function json(array $payload, int $status = 200): array
    {
        if (self::$testMode) {
            self::$testResponse = [
                'status' => $status,
                'body' => $payload,
            ];

            return self::$testResponse;
        }

        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');

        echo json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        return [
            'status' => $status,
            'body' => $payload,
        ];
    }

    /**
     * Lee el cuerpo según el Content-Type de la solicitud.
     *
     * - multipart/form-data: utiliza $_POST.
     * - application/x-www-form-urlencoded: utiliza $_POST.
     * - Otros tipos: intenta decodificar JSON.
     */
    public static function readRequestBody(
        ?string $contentType = null,
        ?string $rawInput = null
    ): array {
        $contentType = strtolower(
            trim(explode(';', (string) ($contentType ?? ''))[0])
        );

        if (
            $contentType === 'multipart/form-data'
            || $contentType === 'application/x-www-form-urlencoded'
        ) {
            return is_array($_POST ?? null) ? $_POST : [];
        }

        return self::readJsonBody($rawInput);
    }

    /**
     * Lee y decodifica el cuerpo JSON de una petición HTTP.
     */
    public static function readJsonBody(?string $rawInput = null): array
    {
        $raw = $rawInput ?? file_get_contents('php://input');

        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            return [];
        }

        return $decoded;
    }
}
