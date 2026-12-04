<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Support\Facades;

use Laravel\Brainfuck\Auth\Verification\EmailVerificationManager;

/**
 * @method static \Laravel\Brainfuck\Auth\Verification\EmailVerifier verifier()
 * @method static void send(\Laravel\Brainfuck\Auth\MustVerifyEmail&\Laravel\Brainfuck\Auth\Authenticatable $user)
 * @method static bool verify(string $email, string $token)
 */
final class EmailVerification extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return EmailVerificationManager::class;
    }
}
