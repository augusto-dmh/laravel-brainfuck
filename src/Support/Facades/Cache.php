<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Support\Facades;

use Laravel\Brainfuck\Cache\CacheManager;

/**
 * @method static \Laravel\Brainfuck\Cache\Repository store(string|null $name = null)
 * @method static \Laravel\Brainfuck\Cache\Store driver(string|null $name = null)
 * @method static string defaultStore()
 * @method static mixed get(string $key, mixed $default = null)
 * @method static bool put(string $key, mixed $value, int|null $seconds = null)
 * @method static bool forever(string $key, mixed $value)
 * @method static bool has(string $key)
 * @method static bool missing(string $key)
 * @method static bool forget(string $key)
 * @method static bool flush()
 * @method static int increment(string $key, int $value = 1)
 * @method static int decrement(string $key, int $value = 1)
 * @method static mixed pull(string $key, mixed $default = null)
 * @method static bool add(string $key, mixed $value, int|null $seconds = null)
 * @method static mixed remember(string $key, int|\DateTimeInterface|null $ttl, \Closure $callback)
 * @method static mixed rememberForever(string $key, \Closure $callback)
 */
final class Cache extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return CacheManager::class;
    }
}
