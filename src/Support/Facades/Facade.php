<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Support\Facades;

use Laravel\Brainfuck\Foundation\Application;
use RuntimeException;

/**
 * Base class for Laravel-style static facades.
 *
 * A facade resolves its accessor from the application container every call,
 * which keeps long-running processes honest and tests simple.
 */
abstract class Facade
{
    private static ?Application $application = null;

    public static function setApplication(Application $application): void
    {
        self::$application = $application;
    }

    public static function flush(): void
    {
        self::$application = null;
    }

    public static function application(): Application
    {
        if (self::$application === null) {
            throw new RuntimeException('The facade application has not been bootstrapped.');
        }

        return self::$application;
    }

    /** @return array<int, mixed> */
    /**
     * @param  array<int, mixed>  $arguments
     */
    public static function __callStatic(string $method, array $arguments): mixed
    {
        $instance = static::application()->make(static::getFacadeAccessor());

        return $instance->{$method}(...$arguments);
    }

    abstract protected static function getFacadeAccessor(): string;
}
