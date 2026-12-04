<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Cache;

/**
 * The contract every cache backend implements.
 *
 * Values are stored already serialized by the store, so implementations may
 * choose their own on-disk or in-memory representation.
 */
interface Store
{
    public function get(string $key, mixed $default = null): mixed;

    public function put(string $key, mixed $value, ?int $seconds = null): bool;

    public function has(string $key): bool;

    public function forget(string $key): bool;

    public function flush(): bool;

    public function increment(string $key, int $value = 1): int;

    public function decrement(string $key, int $value = 1): int;
}
