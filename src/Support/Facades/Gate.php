<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Support\Facades;

use Laravel\Brainfuck\Auth\Access\Gate as AccessGate;

/**
 * @method static void define(string $ability, callable $callback)
 * @method static void policy(string $model, string $policy)
 * @method static \Laravel\Brainfuck\Auth\Access\Gate forUser(\Laravel\Brainfuck\Auth\Authenticatable|null $user)
 * @method static bool allows(string $ability, mixed ...$arguments)
 * @method static bool denies(string $ability, mixed ...$arguments)
 * @method static bool any(list<string> $abilities, mixed ...$arguments)
 * @method static bool none(list<string> $abilities, mixed ...$arguments)
 * @method static void authorize(string $ability, mixed ...$arguments)
 */
final class Gate extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return AccessGate::class;
    }
}
