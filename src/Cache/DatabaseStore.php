<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Cache;

use Closure;
use Laravel\Brainfuck\Database\Connection;

/**
 * A database-backed cache. The table holds one row per key with an expiration
 * timestamp; expired rows are removed when read.
 */
final class DatabaseStore implements Store
{
    /** @var Closure(): int */
    private readonly Closure $clock;

    /**
     * @param Closure(): int|null $clock
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly string $table = 'cache',
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): int => time();
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $row = $this->connection->table($this->table)->where('key', $key)->first();

        if ($row === null) {
            return $default;
        }

        $expiration = $row['expiration'] ?? null;
        $expiration = is_numeric($expiration) ? (int) $expiration : 0;

        if ($expiration !== 0 && $expiration <= ($this->clock)()) {
            $this->connection->table($this->table)->where('key', $key)->delete();

            return $default;
        }

        $value = $row['value'] ?? null;

        if (! is_string($value)) {
            return $default;
        }

        $decoded = @unserialize($value, ['allowed_classes' => true]);

        return $decoded === false && $value !== serialize(false) ? $default : $decoded;
    }

    public function put(string $key, mixed $value, ?int $seconds = null): bool
    {
        $expiration = $seconds === null ? 0 : ($this->clock)() + $seconds;
        $query = $this->connection->table($this->table);
        $existing = $query->where('key', $key)->exists();

        $attributes = [
            'value' => serialize($value),
            'expiration' => $expiration,
        ];

        if ($existing) {
            $this->connection->table($this->table)->where('key', $key)->update($attributes);

            return true;
        }

        $this->connection->table($this->table)->insert(['key' => $key] + $attributes);

        return true;
    }

    public function has(string $key): bool
    {
        $missing = new \stdClass();

        return $this->get($key, $missing) !== $missing;
    }

    public function forget(string $key): bool
    {
        $this->connection->table($this->table)->where('key', $key)->delete();

        return true;
    }

    public function flush(): bool
    {
        $this->connection->table($this->table)->delete();

        return true;
    }

    public function increment(string $key, int $value = 1): int
    {
        return $this->connection->transaction(function () use ($key, $value): int {
            $row = $this->connection->table($this->table)->where('key', $key)->first();
            $expiration = 0;
            $current = null;

            if ($row !== null) {
                $expiration = is_numeric($row['expiration'] ?? null) ? (int) $row['expiration'] : 0;

                if ($expiration !== 0 && $expiration <= ($this->clock)()) {
                    $expiration = 0;
                    $current = null;
                    $this->connection->table($this->table)->where('key', $key)->delete();
                    $row = null;
                } else {
                    $raw = $row['value'] ?? null;
                    $current = is_string($raw) ? @unserialize($raw, ['allowed_classes' => true]) : null;
                }
            }

            $next = (is_int($current) ? $current : (is_numeric($current) ? (int) $current : 0)) + $value;

            if ($row === null) {
                $this->connection->table($this->table)->insert([
                    'key' => $key,
                    'value' => serialize($next),
                    'expiration' => $expiration,
                ]);
            } else {
                $this->connection->table($this->table)->where('key', $key)->update([
                    'value' => serialize($next),
                    'expiration' => $expiration,
                ]);
            }

            return $next;
        });
    }

    public function decrement(string $key, int $value = 1): int
    {
        return $this->increment($key, -$value);
    }
}
