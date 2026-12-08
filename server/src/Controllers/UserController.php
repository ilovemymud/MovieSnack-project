<?php

declare(strict_types=1);

namespace App\Controllers;

use App\AuthMiddleware;
use App\Cache;
use App\Database;
use App\Http;
use DateTimeImmutable;
use DateTimeInterface;
use PDOException;

final class UserController
{
    public static function favorites(): void
    {
        $user = AuthMiddleware::requireUser();

        $stmt = Database::connection()->prepare(
            'SELECT fav.id, f.id AS food_id, f.name AS food_name
             FROM favorites fav
             JOIN foods f ON f.id = fav.food_id
             WHERE fav.user_id = :uid
             ORDER BY fav.id DESC'
        );
        $stmt->execute(['uid' => $user['id']]);

        $items = [];
        foreach ($stmt->fetchAll() as $row) {
            $items[] = [
                'id' => (int) $row['id'],
                'food' => [
                    'id' => (int) $row['food_id'],
                    'name' => (string) $row['food_name'],
                ],
            ];
        }

        Http::json($items);
    }

    public static function addFavorite(): void
    {
        $user = AuthMiddleware::requireUser();
        $body = Http::body();
        $foodId = filter_var($body['food_id'] ?? null, FILTER_VALIDATE_INT);

        if ($foodId === false || $foodId <= 0) {
            Http::error('Укажите блюдо', 422);
        }

        $pdo = Database::connection();
        $foodCheck = $pdo->prepare('SELECT 1 FROM foods WHERE id = :id');
        $foodCheck->execute(['id' => $foodId]);
        if (!$foodCheck->fetchColumn()) {
            Http::error('Блюдо не найдено', 404);
        }

        try {
            $stmt = $pdo->prepare('INSERT INTO favorites (user_id, food_id) VALUES (:uid, :fid)');
            $stmt->execute(['uid' => $user['id'], 'fid' => $foodId]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23505') {
                Http::error('Уже в избранном', 422);
            }
            throw $e;
        }

        Http::json(['ok' => true], 201);
    }

    public static function deleteFavorite(int $id): void
    {
        $user = AuthMiddleware::requireUser();

        $stmt = Database::connection()->prepare(
            'DELETE FROM favorites WHERE id = :id AND user_id = :uid'
        );
        $stmt->execute(['id' => $id, 'uid' => $user['id']]);

        if ($stmt->rowCount() === 0) {
            Http::error('Запись не найдена', 404);
        }

        Http::json(['ok' => true]);
    }

    public static function history(): void
    {
        $user = AuthMiddleware::requireUser();

        $stmt = Database::connection()->prepare(
            'SELECT
                 h.id,
                 COALESCE(g.name, h.genre_name) AS genre,
                 COALESCE(f.name, h.food_name) AS food,
                 h.created_at,
                 r.value AS rating
             FROM pick_history h
             LEFT JOIN genres g ON g.id = h.genre_id
             LEFT JOIN foods f ON f.id = h.food_id
             LEFT JOIN ratings r ON r.history_id = h.id
             WHERE h.user_id = :uid
             ORDER BY h.created_at DESC, h.id DESC'
        );
        $stmt->execute(['uid' => $user['id']]);

        $items = [];
        foreach ($stmt->fetchAll() as $row) {
            $items[] = [
                'id' => (int) $row['id'],
                'genre' => (string) $row['genre'],
                'food' => (string) $row['food'],
                'date' => (new DateTimeImmutable((string) $row['created_at']))->format(DateTimeInterface::ATOM),
                'rating' => $row['rating'] !== null ? (int) $row['rating'] : null,
            ];
        }

        Http::json($items);
    }

    public static function rate(): void
    {
        $user = AuthMiddleware::requireUser();
        $body = Http::body();

        $historyId = filter_var($body['history_id'] ?? null, FILTER_VALIDATE_INT);
        $value = filter_var($body['value'] ?? null, FILTER_VALIDATE_INT);

        if ($historyId === false || $historyId <= 0 || $value === false || $value < 1 || $value > 5) {
            Http::error('Некорректная оценка', 422);
        }

        $pdo = Database::connection();
        $check = $pdo->prepare('SELECT 1 FROM pick_history WHERE id = :id AND user_id = :uid');
        $check->execute(['id' => $historyId, 'uid' => $user['id']]);
        if (!$check->fetchColumn()) {
            Http::error('Запись истории не найдена', 404);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO ratings (history_id, user_id, value)
             VALUES (:hid, :uid, :val)
             ON CONFLICT (history_id) DO UPDATE
             SET value = EXCLUDED.value, updated_at = NOW()'
        );
        $stmt->execute([
            'hid' => $historyId,
            'uid' => $user['id'],
            'val' => $value,
        ]);

        Cache::instance()->delete('moviesnack:admin:stats');

        Http::json(['ok' => true]);
    }
}
