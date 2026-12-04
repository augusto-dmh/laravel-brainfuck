<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Support\Facades;

use Laravel\Brainfuck\Hashing\Hasher;

/**
 * @method static string make(string $value)
 * @method static bool check(string $value, string $hash)
 * @method static bool needsRehash(string $hash)
 * @method static string algorithm()
 */
final class Hash extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return Hasher::class;
    }
}
