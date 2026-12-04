<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Auth;

/**
 * A user whose email address can be verified.
 */
interface MustVerifyEmail
{
    public function hasVerifiedEmail(): bool;

    public function markEmailAsVerified(): void;

    public function getEmailForVerification(): string;
}
