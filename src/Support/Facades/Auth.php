<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Support\Facades;

use Laravel\Brainfuck\Auth\AuthManager;

/**
 * @method static \Laravel\Brainfuck\Auth\SessionGuard guard(string|null $name = null)
 * @method static \Laravel\Brainfuck\Auth\Authenticatable|null user()
 * @method static bool check()
 * @method static bool guest()
 * @method static int|string|null id()
 * @method static void login(\Laravel\Brainfuck\Auth\Authenticatable $user, bool $remember = false)
 * @method static void logout()
 * @method static bool attempt(array<string, mixed> $credentials, bool $remember = false)
 * @method static bool validate(array<string, mixed> $credentials)
 */
final class Auth extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return AuthManager::class;
    }
}
