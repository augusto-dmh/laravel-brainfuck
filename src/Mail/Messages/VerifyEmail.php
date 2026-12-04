<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Mail\Messages;

use Laravel\Brainfuck\Mail\Mailable;

/**
 * The email carrying an email-verification link.
 */
final class VerifyEmail extends Mailable
{
    public function __construct(
        private readonly string $email,
        private readonly string $url,
        private readonly int $expireMinutes = 1440,
    ) {
    }

    protected function build(): void
    {
        $url = htmlspecialchars($this->url, ENT_QUOTES, 'UTF-8');

        $this->subject('Verify your email address')
            ->to($this->email)
            ->html(
                '<h1>Verify your email address</h1>'
                .'<p>Confirm that this address belongs to your account.</p>'
                .'<p><a href="'.$url.'">Verify email</a></p>'
                .'<p>This link expires in '.($this->expireMinutes / 60).' hours. If you did not create an account, ignore this email.</p>',
            )
            ->text(
                "Verify your email address\n\n"
                .$this->url."\n\n"
                .'This link expires in '.($this->expireMinutes / 60).' hours. If you did not create an account, ignore this email.',
            );
    }
}
