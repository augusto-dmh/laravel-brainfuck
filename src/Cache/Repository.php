<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Cache;

use Closure;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * A cache repository that applies a key prefix and offers the higher-level
 * operations (remember, pull, add) on top of a store.
 */
final class Repository implements Store
{
    public function __construct(
        private readonly Store $store,
        private readonly string $prefix = '',
    ) {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->store->get($this->key($key), $default);
    }

    public function put(string $key, mixed $value, ?int $seconds = null): bool
    {
        if ($seconds !== null && $seconds <= 0) {
            return $this->forget($key);
        }

        return $this->store->put($this->key($key), $value, $seconds);
    }

    public function forever(string $key, mixed $value): bool
    {
        return $this->store->put($this->key($key), $value);
    }

    public function has(string $key): bool
    {
        return $this->store->has($this->key($key));
    }

    public function missing(string $key): bool
    {
        return ! $this->has($key);
    }

    public function forget(string $key): bool
    {
        return $this->store->forget($this->key($key));
    }

    public function flush(): bool
    {
        return $this->store->flush();
    }

    public function increment(string $key, int $value = 1): int
    {
        return $this->store->increment($this->key($key), $value);
    }

    public function decrement(string $key, int $value = 1): int
    {
        return $this->store->decrement($this->key($key), $value);
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $this->get($key, $default);
        $this->forget($key);

        return $value;
    }

    public function add(string $key, mixed $value, ?int $seconds = null): bool
    {
        if ($this->has($key)) {
            return false;
        }

        return $this->put($key, $value, $seconds);
    }

    /**
     * @param Closure(): mixed $callback
     */
    public function remember(string $key, int|DateTimeInterface|null $ttl, Closure $callback): mixed
    {
        if ($this->has($key)) {
            return $this->get($key);
        }

        $value = $callback();
        $seconds = $this->seconds($ttl);

        if ($seconds !== null && $seconds <= 0) {
            $this->forget($key);
        } else {
            $this->put($key, $value, $seconds);
        }

        return $value;
    }

    /**
     * @param Closure(): mixed $callback
     */
    public function rememberForever(string $key, Closure $callback): mixed
    {
        return $this->remember($key, null, $callback);
    }

    public function getStore(): Store
    {
        return $this->store;
    }

    public function getPrefix(): string
    {
        return $this->prefix;
    }

    private function key(string $key): string
    {
        if ($key === '') {
            throw new InvalidArgumentException('A cache key may not be empty.');
        }

        return $this->prefix === '' ? $key : $this->prefix.$key;
    }

    private function seconds(int|DateTimeInterface|null $ttl): ?int
    {
        if ($ttl === null) {
            return null;
        }

        if ($ttl instanceof DateTimeInterface) {
            return $ttl->getTimestamp() - time();
        }

        return $ttl;
    }
}
