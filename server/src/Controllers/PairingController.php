<?php

declare(strict_types=1);

namespace App\Controllers;

use App\AuthMiddleware;
use App\Cache;
use App\Database;
use App\Http;

final class PairingController
{
    public static function health(): void
    {
        $dbStatus = 'ok';
        $httpCode = 200;
        try {
            Database::connection()->query('SELECT 1')->fetchColumn();
        } catch (\Throwable) {
            $dbStatus = 'error';
            $httpCode = 503;
        }

        $redisStatus = Cache::instance()->isAvailable() ? 'ok' : 'unavailable';

        Http::json([
            'status' => $dbStatus === 'ok' ? 'ok' : 'error',
            'db' => $dbStatus,
            'redis' => $redisStatus,
        ], $httpCode);
    }

    public static function genres(): void
    {
        Http::json(self::loadGenres());
    }

    public static function pairing(): void
    {
        $genreIdRaw = Http::query('genre_id');
        if ($genreIdRaw === null || !ctype_digit($genreIdRaw) || (int) $genreIdRaw <= 0) {
            Http::error('Жанр не найден', 404);
        }
        $genreId = (int) $genreIdRaw;

        $genre = null;
        foreach (self::loadGenres() as $item) {
            if ($item['id'] === $genreId) {
                $genre = $item;
                break;
            }
        }
        if ($genre === null) {
            Http::error('Жанр не найден', 404);
        }

        $foods = self::loadFoodsForGenre($genreId);
        if ($foods === []) {
            Http::error('Для жанра пока нет блюд', 404);
        }

        $excludeRaw = Http::query('exclude');
        $excludeId = (is_string($excludeRaw) && ctype_digit($excludeRaw)) ? (int) $excludeRaw : 0;

        $candidates = $foods;
        if (count($candidates) > 1 && $excludeId > 0) {
            $filtered = array_values(array_filter(
                $candidates,
                static fn(array $f): bool => $f['id'] !== $excludeId
            ));
            if ($filtered !== []) {
                $candidates = $filtered;
            }
        }

        $food = $candidates[random_int(0, count($candidates) - 1)];
        $response = [
            'genre' => $genre,
            'food' => $food,
        ];

        $user = AuthMiddleware::optionalUser();
        if ($user !== null) {
            $stmt = Database::connection()->prepare(
                'INSERT INTO pick_history (user_id, genre_id, food_id, genre_name, food_name)
                 VALUES (:uid, :gid, :fid, :gname, :fname)
                 RETURNING id'
            );
            $stmt->execute([
                'uid' => $user['id'],
                'gid' => $genre['id'],
                'fid' => $food['id'],
                'gname' => $genre['name'],
                'fname' => $food['name'],
            ]);
            $historyId = $stmt->fetchColumn();
            if ($historyId !== false) {
                $response['history_id'] = (int) $historyId;
            }
            Cache::instance()->delete('moviesnack:admin:stats');
        }

        Http::json($response);
    }

    public static function searchMovies(): void
    {
        AuthMiddleware::requireUser();

        $q = trim((string) Http::query('q', ''));
        if ($q === '') {
            Http::json([]);
        }

        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
        $stmt = Database::connection()->prepare(
            "SELECT m.title, m.year, g.id AS genre_id, g.name AS genre_name
             FROM movies m
             JOIN genres g ON g.id = m.genre_id
             WHERE m.title ILIKE :q ESCAPE '\\'
             ORDER BY m.title ASC
             LIMIT 50"
        );
        $stmt->execute(['q' => '%' . $escaped . '%']);

        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[] = [
                'title' => (string) $row['title'],
                'year' => (int) $row['year'],
                'genre' => [
                    'id' => (int) $row['genre_id'],
                    'name' => (string) $row['genre_name'],
                ],
            ];
        }

        Http::json($result);
    }

    /** @return array<int, array{id: int, name: string}> */
    private static function loadGenres(): array
    {
        $cache = Cache::instance();
        $version = $cache->getVersion('catalog');
        $cacheKey = "moviesnack:v{$version}:genres";

        $cached = $cache->getJson($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $rows = Database::connection()
            ->query('SELECT id, name FROM genres ORDER BY id ASC')
            ->fetchAll();

        $genres = array_map(
            static fn(array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name']],
            $rows
        );
        $cache->setJson($cacheKey, $genres, 300);

        return $genres;
    }

    /** @return array<int, array{id: int, name: string}> */
    private static function loadFoodsForGenre(int $genreId): array
    {
        $cache = Cache::instance();
        $version = $cache->getVersion('catalog');
        $cacheKey = "moviesnack:v{$version}:genre_foods:{$genreId}";

        $cached = $cache->getJson($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $stmt = Database::connection()->prepare(
            'SELECT f.id, f.name
             FROM genre_food_pairs p
             JOIN foods f ON f.id = p.food_id
             WHERE p.genre_id = :gid
             ORDER BY f.id ASC'
        );
        $stmt->execute(['gid' => $genreId]);

        $foods = array_map(
            static fn(array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name']],
            $stmt->fetchAll()
        );
        $cache->setJson($cacheKey, $foods, 300);

        return $foods;
    }
}
