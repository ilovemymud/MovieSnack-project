<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

use App\Config;
use App\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

Config::load();

$host = Config::get('DB_HOST', '127.0.0.1');
$port = Config::get('DB_PORT', '5432');
$dbName = Config::get('DB_NAME', 'moviesnack');
$user = Config::get('DB_USER', 'postgres');
$pass = Config::get('DB_PASS', '');

if (!preg_match('/^[a-zA-Z0-9_]+$/', $dbName)) {
    fwrite(STDERR, "Ошибка: некорректное имя базы данных DB_NAME='{$dbName}'. Разрешены только латинские буквы, цифры и _.\n");
    exit(1);
}

echo "Подключение к PostgreSQL ({$host}:{$port}, user={$user})...\n";

try {
    $maintenanceDsn = sprintf('pgsql:host=%s;port=%s;dbname=postgres', $host, $port);
    $adminPdo = new PDO($maintenanceDsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $stmt = $adminPdo->prepare('SELECT 1 FROM pg_database WHERE datname = :name');
    $stmt->execute(['name' => $dbName]);
    if (!$stmt->fetchColumn()) {
        echo "База данных '{$dbName}' не найдена, создаём...\n";
        $adminPdo->exec('CREATE DATABASE "' . $dbName . '" ENCODING \'UTF8\'');
        echo "База данных '{$dbName}' создана.\n";
    } else {
        echo "База данных '{$dbName}' уже существует.\n";
    }
    $adminPdo = null;
} catch (Throwable $e) {
    fwrite(STDERR, "Не удалось подключиться к PostgreSQL или создать БД: " . $e->getMessage() . "\n");
    fwrite(STDERR, "Проверьте параметры DB_HOST, DB_PORT, DB_USER, DB_PASS в файле server/.env.\n");
    exit(1);
}

try {
    $pdo = Database::connection();
    $schemaSql = file_get_contents(__DIR__ . '/schema.sql');
    $seedSql = file_get_contents(__DIR__ . '/seed.sql');

    if ($schemaSql === false || $seedSql === false) {
        throw new RuntimeException('Не удалось прочитать schema.sql или seed.sql');
    }

    echo "Применение schema.sql...\n";
    $pdo->exec($schemaSql);

    echo "Применение seed.sql...\n";
    $pdo->exec($seedSql);

    echo "Готово! База данных '{$dbName}' инициализирована.\n";
    echo "Демо-аккаунты:\n";
    echo "  admin@mail.ru / admin123 (admin)\n";
    echo "  user@mail.ru  / user123  (user)\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Ошибка при применении SQL: " . $e->getMessage() . "\n");
    exit(1);
}
