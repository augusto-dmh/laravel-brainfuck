<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Auth;

/**
 * A user that can request a password reset link.
 */
interface CanResetPassword
{
    public function getEmailForPasswordReset(): string;
}
