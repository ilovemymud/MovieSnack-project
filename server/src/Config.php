<?php

declare(strict_types=1);

namespace App;

final class Config
{
    private static bool $loaded = false;

    /** @var array<string, string> */
    private static array $values = [];

    /** @var array<string, string> */
    private const DEFAULTS = [
        'DB_HOST' => '127.0.0.1',
        'DB_PORT' => '5432',
        'DB_NAME' => 'moviesnack',
        'DB_USER' => 'postgres',
        'DB_PASS' => '',
        'JWT_SECRET' => 'change-me-in-production-moviesnack-secret',
        'JWT_TTL' => '604800',
        'REDIS_ENABLED' => 'true',
        'REDIS_HOST' => '127.0.0.1',
        'REDIS_PORT' => '6379',
        'REDIS_PASS' => '',
        'CORS_ORIGIN' => '*',
        'APP_DEBUG' => 'false',
    ];

    public static function load(?string $envFile = null): void
    {
        if (self::$loaded && $envFile === null) {
            return;
        }

        $path = $envFile ?? (__DIR__ . '/../.env');
        if (is_file($path)) {
            $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if ($lines !== false) {
                foreach ($lines as $line) {
                    $trimmed = trim($line);
                    if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                        continue;
                    }
                    $pos = strpos($trimmed, '=');
                    if ($pos === false) {
                        continue;
                    }
                    $key = trim(substr($trimmed, 0, $pos));
                    $val = trim(substr($trimmed, $pos + 1));
                    if (strlen($val) >= 2) {
                        $first = $val[0];
                        $last = $val[strlen($val) - 1];
                        if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                            $val = substr($val, 1, -1);
                        }
                    }
                    if ($key !== '') {
                        self::$values[$key] = $val;
                    }
                }
            }
        }

        self::$loaded = true;
    }

    public static function get(string $key, ?string $default = null): string
    {
        self::load();

        $envVal = getenv($key);
        if ($envVal !== false) {
            return (string) $envVal;
        }
        if (isset($_ENV[$key])) {
            return (string) $_ENV[$key];
        }
        if (isset(self::$values[$key])) {
            return self::$values[$key];
        }
        if ($default !== null) {
            return $default;
        }

        return self::DEFAULTS[$key] ?? '';
    }

    public static function int(string $key, int $default = 0): int
    {
        $val = self::get($key, (string) $default);
        return is_numeric($val) ? (int) $val : $default;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $val = strtolower(trim(self::get($key, $default ? 'true' : 'false')));
        if (in_array($val, ['1', 'true', 'yes', 'on'], true)) {
            return true;
        }
        if (in_array($val, ['0', 'false', 'no', 'off'], true)) {
            return false;
        }

        return $default;
    }
}
