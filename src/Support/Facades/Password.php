<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Support\Facades;

use Laravel\Brainfuck\Auth\Passwords\PasswordBrokerManager;

/**
 * @method static \Laravel\Brainfuck\Auth\Passwords\PasswordBroker broker(string|null $name = null)
 * @method static string defaultBroker()
 * @method static string sendResetLink(array<string, mixed> $credentials)
 * @method static string reset(array<string, mixed> $credentials, \Closure $callback)
 */
final class Password extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return PasswordBrokerManager::class;
    }
}
