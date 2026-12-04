<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Support\Facades;

/**
 * @method static mixed get(string $key, mixed $default = null)
 * @method static void set(string $key, mixed $value)
 * @method static bool has(string $key)
 * @method static array<string, mixed> all()
 */
final class Config extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'config';
    }
}
