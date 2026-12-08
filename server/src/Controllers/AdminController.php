<?php

declare(strict_types=1);

namespace App\Controllers;

use App\AuthMiddleware;
use App\Cache;
use App\Database;
use App\Http;
use PDOException;

final class AdminController
{
    public static function users(): void
    {
        AuthMiddleware::requireUser('admin');

        $rows = Database::connection()
            ->query('SELECT id, email, role FROM users ORDER BY id ASC')
            ->fetchAll();

        $users = array_map(
            static fn(array $r): array => [
                'id' => (int) $r['id'],
                'email' => (string) $r['email'],
                'role' => (string) $r['role'],
            ],
            $rows
        );

        Http::json($users);
    }

    public static function updateUser(int $id): void
    {
        $me = AuthMiddleware::requireUser('admin');
        if ($id === $me['id']) {
            Http::error('Нельзя изменить самого себя', 422);
        }

        $body = Http::body();
        $role = (string) ($body['role'] ?? '');
        if (!in_array($role, ['user', 'admin'], true)) {
            Http::error('Некорректная роль', 422);
        }

        $stmt = Database::connection()->prepare('UPDATE users SET role = :role WHERE id = :id');
        $stmt->execute(['role' => $role, 'id' => $id]);

        if ($stmt->rowCount() === 0) {
            Http::error('Пользователь не найден', 404);
        }

        Http::json(['ok' => true]);
    }

    public static function deleteUser(int $id): void
    {
        $me = AuthMiddleware::requireUser('admin');
        if ($id === $me['id']) {
            Http::error('Нельзя удалить самого себя', 422);
        }

        $stmt = Database::connection()->prepare('DELETE FROM users WHERE id = :id');
        $stmt->execute(['id' => $id]);

        if ($stmt->rowCount() === 0) {
            Http::error('Пользователь не найден', 404);
        }

        Cache::instance()->delete('moviesnack:admin:stats');

        Http::json(['ok' => true]);
    }

    public static function genres(): void
    {
        self::listCatalog('genres');
    }

    public static function createGenre(): void
    {
        self::createCatalogItem('genres', 60, 'Такой жанр уже существует');
    }

    public static function updateGenre(int $id): void
    {
        self::updateCatalogItem('genres', $id, 60, 'Такой жанр уже существует');
    }

    public static function deleteGenre(int $id): void
    {
        self::deleteCatalogItem('genres', $id);
    }

    public static function foods(): void
    {
        self::listCatalog('foods');
    }

    public static function createFood(): void
    {
        self::createCatalogItem('foods', 120, 'Такое блюдо уже существует');
    }

    public static function updateFood(int $id): void
    {
        self::updateCatalogItem('foods', $id, 120, 'Такое блюдо уже существует');
    }

    public static function deleteFood(int $id): void
    {
        self::deleteCatalogItem('foods', $id);
    }

    public static function pairs(): void
    {
        AuthMiddleware::requireUser('admin');

        $rows = Database::connection()->query(
            'SELECT p.id, g.id AS genre_id, g.name AS genre_name, f.id AS food_id, f.name AS food_name
             FROM genre_food_pairs p
             JOIN genres g ON g.id = p.genre_id
             JOIN foods f ON f.id = p.food_id
             ORDER BY p.id ASC'
        )->fetchAll();

        $pairs = array_map(
            static fn(array $r): array => [
                'id' => (int) $r['id'],
                'genre' => ['id' => (int) $r['genre_id'], 'name' => (string) $r['genre_name']],
                'food' => ['id' => (int) $r['food_id'], 'name' => (string) $r['food_name']],
            ],
            $rows
        );

        Http::json($pairs);
    }

    public static function createPair(): void
    {
        AuthMiddleware::requireUser('admin');

        $body = Http::body();
        $genreId = filter_var($body['genre_id'] ?? null, FILTER_VALIDATE_INT);
        $foodId = filter_var($body['food_id'] ?? null, FILTER_VALIDATE_INT);

        if ($genreId === false || $genreId <= 0 || $foodId === false || $foodId <= 0) {
            Http::error('Выберите жанр и блюдо', 422);
        }

        $pdo = Database::connection();
        $gStmt = $pdo->prepare('SELECT 1 FROM genres WHERE id = :id');
        $gStmt->execute(['id' => $genreId]);
        $fStmt = $pdo->prepare('SELECT 1 FROM foods WHERE id = :id');
        $fStmt->execute(['id' => $foodId]);

        if (!$gStmt->fetchColumn() || !$fStmt->fetchColumn()) {
            Http::error('Выберите жанр и блюдо', 422);
        }

        try {
            $stmt = $pdo->prepare('INSERT INTO genre_food_pairs (genre_id, food_id) VALUES (:gid, :fid)');
            $stmt->execute(['gid' => $genreId, 'fid' => $foodId]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23505') {
                Http::error('Такая связь уже есть', 422);
            }
            throw $e;
        }

        self::invalidateCatalogAndStats();

        Http::json(['ok' => true], 201);
    }

    public static function deletePair(int $id): void
    {
        AuthMiddleware::requireUser('admin');

        $stmt = Database::connection()->prepare('DELETE FROM genre_food_pairs WHERE id = :id');
        $stmt->execute(['id' => $id]);

        if ($stmt->rowCount() === 0) {
            Http::error('Связь не найдена', 404);
        }

        self::invalidateCatalogAndStats();

        Http::json(['ok' => true]);
    }

    public static function stats(): void
    {
        AuthMiddleware::requireUser('admin');

        $cache = Cache::instance();
        $cached = $cache->getJson('moviesnack:admin:stats');
        if (is_array($cached)) {
            Http::json($cached);
        }

        $pdo = Database::connection();
        $counts = $pdo->query(
            'SELECT
                 (SELECT COUNT(*) FROM users) AS users,
                 (SELECT COUNT(*) FROM genres) AS genres,
                 (SELECT COUNT(*) FROM foods) AS foods,
                 (SELECT COUNT(*) FROM genre_food_pairs) AS pairs,
                 (SELECT COUNT(*) FROM pick_history) AS picks,
                 (SELECT ROUND(AVG(value)::numeric, 2) FROM ratings) AS avg_rating'
        )->fetch();

        $topRows = $pdo->query(
            'SELECT COALESCE(f.name, h.food_name) AS name, COUNT(*)::int AS picks
             FROM pick_history h
             LEFT JOIN foods f ON f.id = h.food_id
             GROUP BY COALESCE(f.name, h.food_name)
             ORDER BY picks DESC, name ASC
             LIMIT 5'
        )->fetchAll();

        $stats = [
            'users' => (int) $counts['users'],
            'genres' => (int) $counts['genres'],
            'foods' => (int) $counts['foods'],
            'pairs' => (int) $counts['pairs'],
            'picks' => (int) $counts['picks'],
            'avg_rating' => $counts['avg_rating'] !== null ? (float) $counts['avg_rating'] : null,
            'top_foods' => array_map(
                static fn(array $r): array => [
                    'name' => (string) $r['name'],
                    'picks' => (int) $r['picks'],
                ],
                $topRows
            ),
        ];

        $cache->setJson('moviesnack:admin:stats', $stats, 60);

        Http::json($stats);
    }

    private static function listCatalog(string $kind): void
    {
        AuthMiddleware::requireUser('admin');
        $table = self::catalogTable($kind);

        $rows = Database::connection()
            ->query("SELECT id, name FROM {$table} ORDER BY id ASC")
            ->fetchAll();

        $items = array_map(
            static fn(array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name']],
            $rows
        );

        Http::json($items);
    }

    private static function createCatalogItem(string $kind, int $maxLength, string $duplicateMessage): void
    {
        AuthMiddleware::requireUser('admin');
        $table = self::catalogTable($kind);
        $name = self::validateCatalogName($maxLength);

        try {
            $stmt = Database::connection()->prepare(
                "INSERT INTO {$table} (name) VALUES (:name) RETURNING id, name"
            );
            $stmt->execute(['name' => $name]);
            $item = $stmt->fetch();
        } catch (PDOException $e) {
            if ($e->getCode() === '23505') {
                Http::error($duplicateMessage, 422);
            }
            throw $e;
        }

        self::invalidateCatalogAndStats();

        Http::json(['id' => (int) $item['id'], 'name' => (string) $item['name']], 201);
    }

    private static function updateCatalogItem(string $kind, int $id, int $maxLength, string $duplicateMessage): void
    {
        AuthMiddleware::requireUser('admin');
        $table = self::catalogTable($kind);
        $name = self::validateCatalogName($maxLength);

        try {
            $stmt = Database::connection()->prepare("UPDATE {$table} SET name = :name WHERE id = :id");
            $stmt->execute(['name' => $name, 'id' => $id]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23505') {
                Http::error($duplicateMessage, 422);
            }
            throw $e;
        }

        if ($stmt->rowCount() === 0) {
            Http::error('Не найдено', 404);
        }

        self::invalidateCatalogAndStats();

        Http::json(['ok' => true]);
    }

    private static function deleteCatalogItem(string $kind, int $id): void
    {
        AuthMiddleware::requireUser('admin');
        $table = self::catalogTable($kind);

        $stmt = Database::connection()->prepare("DELETE FROM {$table} WHERE id = :id");
        $stmt->execute(['id' => $id]);

        if ($stmt->rowCount() === 0) {
            Http::error('Не найдено', 404);
        }

        self::invalidateCatalogAndStats();

        Http::json(['ok' => true]);
    }

    private static function catalogTable(string $kind): string
    {
        return match ($kind) {
            'genres' => 'genres',
            'foods' => 'foods',
        };
    }

    private static function validateCatalogName(int $maxLength): string
    {
        $body = Http::body();
        $name = trim((string) ($body['name'] ?? ''));

        if ($name === '') {
            Http::error('Введите название', 422);
        }
        if (mb_strlen($name) > $maxLength) {
            Http::error("Название не должно превышать {$maxLength} символов", 422);
        }

        return $name;
    }

    private static function invalidateCatalogAndStats(): void
    {
        $cache = Cache::instance();
        $cache->bumpVersion('catalog');
        $cache->delete('moviesnack:admin:stats');
    }
}
