<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Database;

use RuntimeException;

/**
 * Base class for database seeders.
 */
abstract class Seeder
{
    abstract public function run(): void;

    /** Run another seeder class. */
    public function call(string $class): void
    {
        if (! class_exists($class)) {
            throw new RuntimeException("Seeder [{$class}] does not exist.");
        }

        $seeder = new $class();

        if (! $seeder instanceof self) {
            throw new RuntimeException("Seeder [{$class}] must extend ".self::class.'.');
        }

        $seeder->run();
    }
}
