<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Cache;
use App\Config;
use App\Database;
use App\Http;
use App\Jwt;
use PDOException;

final class AuthController
{
    public static function register(): void
    {
        $body = Http::body();
        $email = trim((string) ($body['email'] ?? ''));
        $password = (string) ($body['password'] ?? '');

        if ($email === '' || mb_strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            Http::error('Введите корректный email', 422);
        }

        if (mb_strlen($password) < 6) {
            Http::error('Пароль должен быть не короче 6 символов', 422);
        }

        $pdo = Database::connection();
        $exists = $pdo->prepare('SELECT 1 FROM users WHERE LOWER(email) = LOWER(:email)');
        $exists->execute(['email' => $email]);
        if ($exists->fetchColumn()) {
            Http::error('Email уже занят', 422);
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);

        try {
            $stmt = $pdo->prepare(
                "INSERT INTO users (email, password_hash, role) VALUES (:email, :hash, 'user') RETURNING id, email, role"
            );
            $stmt->execute(['email' => $email, 'hash' => $hash]);
            $user = $stmt->fetch();
        } catch (PDOException $e) {
            if ($e->getCode() === '23505') {
                Http::error('Email уже занят', 422);
            }
            throw $e;
        }

        Cache::instance()->delete('moviesnack:admin:stats');

        Http::json(self::sessionResponse($user), 201);
    }

    public static function login(): void
    {
        $body = Http::body();
        $email = trim((string) ($body['email'] ?? ''));
        $password = (string) ($body['password'] ?? '');

        if ($email === '' || $password === '') {
            Http::error('Введите email и пароль', 422);
        }

        $stmt = Database::connection()->prepare(
            'SELECT id, email, password_hash, role FROM users WHERE LOWER(email) = LOWER(:email)'
        );
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            Http::error('Неверный email или пароль', 401);
        }

        Http::json(self::sessionResponse($user));
    }

    private static function sessionResponse(array $user): array
    {
        $payload = [
            'sub' => (int) $user['id'],
            'email' => (string) $user['email'],
            'role' => (string) $user['role'],
        ];
        $token = Jwt::encode(
            $payload,
            Config::get('JWT_SECRET'),
            Config::int('JWT_TTL', 604800)
        );

        return [
            'token' => $token,
            'user' => [
                'id' => (int) $user['id'],
                'email' => (string) $user['email'],
                'role' => (string) $user['role'],
            ],
        ];
    }
}
