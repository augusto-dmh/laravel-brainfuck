<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Support\Facades;

/**
 * @method static string basePath(string $path = '')
 * @method static \Laravel\Brainfuck\Config\Repository config()
 * @method static \Laravel\Brainfuck\Support\Container container()
 * @method static mixed make(string $abstract)
 * @method static string environment()
 * @method static bool isLocal()
 * @method static bool isDebug()
 */
final class App extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'app';
    }
}
