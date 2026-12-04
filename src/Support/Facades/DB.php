<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Support\Facades;

/**
 * @method static \Laravel\Brainfuck\Database\Connection connection(?string $name = null)
 * @method static \Laravel\Brainfuck\Database\QueryBuilder table(string $table, ?string $connection = null)
 * @method static \Laravel\Brainfuck\Database\Schema\Builder schema(?string $connection = null)
 * @method static string getDefaultConnection()
 * @method static void setDefaultConnection(string $name)
 */
final class DB extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'db';
    }
}
