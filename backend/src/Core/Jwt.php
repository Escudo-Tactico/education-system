<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Implementación minimalista y estricta de JWT (HS256) sin secretos de respaldo.
 */
final class Jwt
{
    public static function encode(array $payload, string $secret, int $ttlSeconds = 28800): string
    {
        $secret = trim($secret);
        if ($secret === '') {
            throw new RuntimeException('JWT_SECRET no está configurado en el servidor.');
        }

        $now = time();
        $claims = array_merge($payload, [
            'iat' => $now,
            'exp' => $now + $ttlSeconds,
        ]);

        $headerEncoded = self::base64UrlEncode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $payloadEncoded = self::base64UrlEncode(json_encode($claims, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        $signature = hash_hmac('sha256', "{$headerEncoded}.{$payloadEncoded}", $secret, true);
        $signatureEncoded = self::base64UrlEncode($signature);

        return "{$headerEncoded}.{$payloadEncoded}.{$signatureEncoded}";
    }

    public static function decode(string $token, string $secret): array
    {
        $secret = trim($secret);
        if ($secret === '') {
            throw new RuntimeException('JWT_SECRET no está configurado en el servidor.');
        }

        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new RuntimeException('Formato de token inválido.');
        }

        [$headerEncoded, $payloadEncoded, $signatureEncoded] = $parts;

        $header = json_decode(self::base64UrlDecode($headerEncoded), true);
        if (!is_array($header) || ($header['alg'] ?? '') !== 'HS256') {
            throw new RuntimeException('Algoritmo de token no soportado.');
        }

        $expectedSignature = hash_hmac('sha256', "{$headerEncoded}.{$payloadEncoded}", $secret, true);
        $providedSignature = self::base64UrlDecode($signatureEncoded);

        if ($providedSignature === '' || !hash_equals($expectedSignature, $providedSignature)) {
            throw new RuntimeException('Firma de token inválida.');
        }

        $payload = json_decode(self::base64UrlDecode($payloadEncoded), true);
        if (!is_array($payload)) {
            throw new RuntimeException('Contenido de token inválido.');
        }

        if (isset($payload['exp']) && time() >= (int) $payload['exp']) {
            throw new RuntimeException('El token ha expirado.');
        }

        return $payload;
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $data): string
    {
        $remainder = strlen($data) % 4;
        if ($remainder > 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return $decoded === false ? '' : $decoded;
    }
}
