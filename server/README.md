# MovieSnack Backend (PHP 8+ & PostgreSQL)

REST API для приложения **MovieSnack**, реализующий контракт [API.md](../client/API.md).

## Возможности

- **PHP 8+ без сторонних зависимостей** (чистый PDO + OpenSSL/HMAC JWT + опциональный `ext-redis`).
- **PostgreSQL** (`schema.sql` + `seed.sql` + CLI-инициализатор `database/init.php`).
- **JWT-авторизация (HS256)** и серверная проверка ролей (`user`, `admin`), пароли через `password_hash` (`bcrypt`).
- **Опциональный кэш Redis**: кэширует список жанров, блюда по жанрам (`moviesnack:v{ver}:*`) и статистику админки (`moviesnack:admin:stats`). Если Redis не запущен или `REDIS_ENABLED=false`, бэкенд прозрачно работает напрямую с PostgreSQL без ошибок и задержек.
- **Единый локальный сервер (`router.php`)**: отдаёт статику из `client/` и проксирует `/api/*` на `server/public/index.php`.

## Структура

```text
server/
├── .env.example          # Шаблон конфигурации БД, JWT и Redis
├── docker-compose.yml    # Опциональные контейнеры PostgreSQL 18 и Redis 7
├── router.php            # Единый роутер для встроенного PHP-сервера (client + /api)
├── database/
│   ├── schema.sql        # Схема таблиц PostgreSQL
│   ├── seed.sql          # Начальные данные (демо-пользователи, жанры, блюда, связи, фильмы)
│   └── init.php          # Скрипт создания БД и применения schema.sql + seed.sql
├── public/
│   ├── index.php         # Точка входа REST API
│   └── .htaccess         # Rewrite-правила для Apache (OSPanel / OpenServer)
├── scripts/
│   ├── start.ps1         # Быстрый запуск локального сервера на Windows
│   └── test_api.php      # End-to-end проверка всех маршрутов API
└── src/
    ├── bootstrap.php     # PSR-4 автозагрузка и загрузка .env
    ├── Config.php
    ├── Database.php
    ├── Cache.php
    ├── Jwt.php
    ├── Http.php
    ├── AuthMiddleware.php
    ├── Router.php
    └── Controllers/
        ├── AuthController.php
        ├── PairingController.php
        ├── UserController.php
        └── AdminController.php
```

## Быстрый старт (Windows + локальный PostgreSQL)

### Вариант 1: единый запуск через `start.bat`

1. Скопируйте `server\.env.example` в `server\.env` и укажите пароль от PostgreSQL в `DB_PASS` (если пропустить этот шаг, `start.bat` создаст `server\.env` автоматически и напомнит про пароль).
2. Запустите [start.bat](../start.bat) двойным кликом или из терминала:

```cmd
start.bat
```

Скрипт сам найдёт `php.exe` (в `PATH` или OSPanel), подключит `pdo_pgsql`, при настроенном `.env` инициализирует БД PostgreSQL, откроет браузер и запустит единый сервер (`http://127.0.0.1:8000/`).

### Вариант 2: вручную через PowerShell

1. Скопируйте шаблон конфигурации и укажите пароль от PostgreSQL:

```powershell
Copy-Item server\.env.example server\.env
```

Откройте `server\.env` и пропишите актуальный `DB_PASS` (и при необходимости `JWT_SECRET`).

2. Инициализируйте базу данных (`moviesnack`, таблицы и тестовые данные):

```powershell
& "C:\OSPanel\modules\PHP-8.3\php.exe" -d extension=pdo_pgsql server\database\init.php
```

> Также можно выполнить [schema.sql](database/schema.sql) и [seed.sql](database/seed.sql) вручную через pgAdmin / DBeaver.

3. Запустите единый сервер (фронтенд + `/api`):

```powershell
powershell -ExecutionPolicy Bypass -File server\scripts\start.ps1
```

Приложение откроется по адресу `http://127.0.0.1:8000/`.

4. (Опционально) Проверьте все эндпоинты API:

```powershell
& "C:\OSPanel\modules\PHP-8.3\php.exe" server\scripts\test_api.php
```

## Демо-аккаунты (из `seed.sql`)

- Администратор: `admin@mail.ru` / `admin123`
- Пользователь: `user@mail.ru` / `user123`

## Запуск через Docker (альтернатива)

Если используете Docker Desktop для БД и Redis:

```powershell
docker compose -f server\docker-compose.yml up -d
```

В этом случае в `server\.env` укажите `DB_PASS=moviesnack_pass`.

## Схема базы данных

- `users` (`id`, `email`, `password_hash`, `role`, `created_at`)
- `genres` (`id`, `name`)
- `foods` (`id`, `name`)
- `genre_food_pairs` (`id`, `genre_id`, `food_id`)
- `movies` (`id`, `title`, `year`, `genre_id`)
- `favorites` (`id`, `user_id`, `food_id`, `created_at`)
- `pick_history` (`id`, `user_id`, `genre_id`, `food_id`, `genre_name`, `food_name`, `created_at`)
- `ratings` (`id`, `history_id`, `user_id`, `value`, `created_at`, `updated_at`)
