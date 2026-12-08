<?php

declare(strict_types=1);

namespace App;

final class AuthMiddleware
{
    public static function optionalUser(): ?array
    {
        $token = Http::bearerToken();
        if ($token === null) {
            return null;
        }

        $payload = Jwt::decode($token, Config::get('JWT_SECRET'));
        if ($payload === null || !isset($payload['sub']) || !is_numeric($payload['sub'])) {
            return null;
        }

        $userId = (int) $payload['sub'];
        if ($userId <= 0) {
            return null;
        }

        $stmt = Database::connection()->prepare('SELECT id, email, role FROM users WHERE id = :id');
        $stmt->execute(['id' => $userId]);
        $user = $stmt->fetch();
        if (!$user) {
            return null;
        }

        return [
            'id' => (int) $user['id'],
            'email' => (string) $user['email'],
            'role' => (string) $user['role'],
        ];
    }

    public static function requireUser(?string $role = null): array
    {
        $user = self::optionalUser();
        if ($user === null) {
            Http::error('Требуется вход', 401);
        }

        if ($role !== null && $user['role'] !== $role) {
            Http::error('Нет доступа', 403);
        }

        return $user;
    }
}
