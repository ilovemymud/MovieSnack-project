<?php

declare(strict_types=1);

namespace App;

final class Cache
{
    private static ?self $instance = null;

    private ?\Redis $redis = null;
    private bool $attempted = false;
    private bool $available = false;

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function isAvailable(): bool
    {
        return $this->client() !== null;
    }

    public function getJson(string $key): mixed
    {
        $client = $this->client();
        if ($client === null) {
            return null;
        }

        try {
            $raw = $client->get($key);
            if (!is_string($raw) || $raw === '') {
                return null;
            }
            $decoded = json_decode($raw, true);
            return json_last_error() === JSON_ERROR_NONE ? $decoded : null;
        } catch (\Throwable) {
            $this->markUnavailable();
            return null;
        }
    }

    public function setJson(string $key, mixed $value, int $ttl = 300): void
    {
        $client = $this->client();
        if ($client === null) {
            return;
        }

        try {
            $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($encoded !== false) {
                $client->setex($key, max(1, $ttl), $encoded);
            }
        } catch (\Throwable) {
            $this->markUnavailable();
        }
    }

    public function delete(string ...$keys): void
    {
        if ($keys === []) {
            return;
        }
        $client = $this->client();
        if ($client === null) {
            return;
        }

        try {
            $client->del($keys);
        } catch (\Throwable) {
            $this->markUnavailable();
        }
    }

    public function getVersion(string $namespace): int
    {
        $client = $this->client();
        if ($client === null) {
            return 1;
        }

        $key = 'moviesnack:v:' . $namespace;
        try {
            $val = $client->get($key);
            if ($val === false || !is_numeric($val)) {
                $client->setnx($key, '1');
                return 1;
            }
            return max(1, (int) $val);
        } catch (\Throwable) {
            $this->markUnavailable();
            return 1;
        }
    }

    public function bumpVersion(string $namespace): void
    {
        $client = $this->client();
        if ($client === null) {
            return;
        }

        try {
            $client->incr('moviesnack:v:' . $namespace);
        } catch (\Throwable) {
            $this->markUnavailable();
        }
    }

    private function client(): ?\Redis
    {
        if ($this->attempted) {
            return $this->available ? $this->redis : null;
        }
        $this->attempted = true;

        if (!Config::bool('REDIS_ENABLED', true) || !class_exists(\Redis::class)) {
            $this->available = false;
            return null;
        }

        try {
            $redis = new \Redis();
            $connected = @$redis->connect(
                Config::get('REDIS_HOST', '127.0.0.1'),
                Config::int('REDIS_PORT', 6379),
                0.3
            );
            if (!$connected) {
                $this->available = false;
                return null;
            }

            $pass = Config::get('REDIS_PASS', '');
            if ($pass !== '') {
                $redis->auth($pass);
            }

            $this->redis = $redis;
            $this->available = true;
            return $this->redis;
        } catch (\Throwable) {
            $this->markUnavailable();
            return null;
        }
    }

    private function markUnavailable(): void
    {
        $this->redis = null;
        $this->available = false;
    }
}
