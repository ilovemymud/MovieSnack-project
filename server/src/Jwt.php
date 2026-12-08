<?php

declare(strict_types=1);

namespace App;

final class Jwt
{
    public static function encode(array $payload, string $secret, int $ttl): string
    {
        $now = time();
        $payload['iat'] ??= $now;
        $payload['exp'] ??= $now + $ttl;

        $headerEncoded = self::base64UrlEncode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $payloadEncoded = self::base64UrlEncode(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        $signature = hash_hmac('sha256', $headerEncoded . '.' . $payloadEncoded, $secret, true);
        return $headerEncoded . '.' . $payloadEncoded . '.' . self::base64UrlEncode($signature);
    }

    public static function decode(string $token, string $secret): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }

        [$headerEncoded, $payloadEncoded, $signatureEncoded] = $parts;
        if ($headerEncoded === '' || $payloadEncoded === '' || $signatureEncoded === '') {
            return null;
        }

        $headerRaw = self::base64UrlDecode($headerEncoded);
        $payloadRaw = self::base64UrlDecode($payloadEncoded);
        $signature = self::base64UrlDecode($signatureEncoded);
        if ($headerRaw === null || $payloadRaw === null || $signature === null) {
            return null;
        }

        $header = json_decode($headerRaw, true);
        if (!is_array($header) || ($header['alg'] ?? '') !== 'HS256') {
            return null;
        }

        $expected = hash_hmac('sha256', $headerEncoded . '.' . $payloadEncoded, $secret, true);
        if (!hash_equals($expected, $signature)) {
            return null;
        }

        $payload = json_decode($payloadRaw, true);
        if (!is_array($payload)) {
            return null;
        }

        $exp = $payload['exp'] ?? null;
        if (!is_numeric($exp) || (int) $exp <= time()) {
            return null;
        }

        return $payload;
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $data): ?string
    {
        $remainder = strlen($data) % 4;
        if ($remainder !== 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return $decoded === false ? null : $decoded;
    }
}
