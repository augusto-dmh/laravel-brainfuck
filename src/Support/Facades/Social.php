<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Support\Facades;

use Laravel\Brainfuck\Auth\Social\SocialManager;

/**
 * @method static \Laravel\Brainfuck\Auth\Social\Provider driver(string|null $name = null)
 * @method static void extend(string $name, \Closure $factory)
 * @method static void forget(string|null $name = null)
 * @method static string defaultDriver()
 */
final class Social extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return SocialManager::class;
    }
}
