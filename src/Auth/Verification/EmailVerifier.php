<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Auth\Verification;

use Laravel\Brainfuck\Auth\Authenticatable;
use Laravel\Brainfuck\Auth\MustVerifyEmail;
use Laravel\Brainfuck\Auth\Passwords\TokenRepository;
use Laravel\Brainfuck\Auth\UserProvider;
use Laravel\Brainfuck\Mail\Mailer;
use Laravel\Brainfuck\Mail\Messages\VerifyEmail;

/**
 * Sends and consumes email-verification tokens.
 */
final class EmailVerifier
{
    public function __construct(
        private readonly TokenRepository $tokens,
        private readonly UserProvider $provider,
        private readonly Mailer $mailer,
        private readonly string $url,
        private readonly int $expireMinutes = 1440,
    ) {
    }

    public function send(MustVerifyEmail&Authenticatable $user): void
    {
        if ($user->hasVerifiedEmail()) {
            return;
        }

        $email = $user->getEmailForVerification();
        $token = $this->tokens->create($email);
        $url = rtrim($this->url, '/').'/email/verify/'.$token.'?email='.urlencode($email);

        $this->mailer->to($email)->send(new VerifyEmail($email, $url, $this->expireMinutes));
    }

    public function verify(string $email, string $token): bool
    {
        if (! $this->tokens->exists($email, $token)) {
            return false;
        }

        $user = $this->provider->retrieveByCredentials(['email' => $email]);

        if (! $user instanceof MustVerifyEmail) {
            return false;
        }

        $user->markEmailAsVerified();
        $this->tokens->delete($email);

        return true;
    }

    public function tokens(): TokenRepository
    {
        return $this->tokens;
    }
}
