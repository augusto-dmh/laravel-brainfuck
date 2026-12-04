<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Support\Facades;

use Laravel\Brainfuck\Filesystem\FilesystemManager;

/**
 * @method static \Laravel\Brainfuck\Filesystem\Filesystem disk(string|null $name = null)
 * @method static string defaultDisk()
 * @method static void forgetDisk(string|null $name = null)
 */
final class Storage extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return FilesystemManager::class;
    }
}
