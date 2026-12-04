<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Mail\Messages;

use Laravel\Brainfuck\Mail\Mailable;

/**
 * The email carrying a forgotten-password reset link.
 */
final class ResetPassword extends Mailable
{
    public function __construct(
        private readonly string $email,
        private readonly string $url,
        private readonly int $expireMinutes = 60,
    ) {
    }

    protected function build(): void
    {
        $url = htmlspecialchars($this->url, ENT_QUOTES, 'UTF-8');

        $this->subject('Reset your password')
            ->to($this->email)
            ->html(
                '<h1>Reset your password</h1>'
                .'<p>Use the link below to choose a new password.</p>'
                .'<p><a href="'.$url.'">Reset password</a></p>'
                .'<p>This link expires in '.$this->expireMinutes.' minutes. If you did not request a reset, ignore this email.</p>',
            )
            ->text(
                "Reset your password\n\n"
                .$this->url."\n\n"
                .'This link expires in '.$this->expireMinutes.' minutes. If you did not request a reset, ignore this email.',
            );
    }
}
