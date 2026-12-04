<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Auth\Passwords;

use Closure;
use Laravel\Brainfuck\Auth\Authenticatable;
use Laravel\Brainfuck\Auth\CanResetPassword;
use Laravel\Brainfuck\Auth\UserProvider;
use Laravel\Brainfuck\Mail\Mailer;
use Laravel\Brainfuck\Mail\Messages\ResetPassword;

/**
 * Creates reset links and consumes them. Tokens are single use and expire
 * after the configured window.
 */
final class PasswordBroker
{
    public const RESET_LINK_SENT = 'passwords.sent';

    public const RESET_LINK_FAILED = 'passwords.user';

    public const PASSWORD_RESET = 'passwords.reset';

    public const INVALID_TOKEN = 'passwords.token';

    public const RESET_THROTTLED = 'passwords.throttled';

    public function __construct(
        private readonly TokenRepository $tokens,
        private readonly UserProvider $provider,
        private readonly Mailer $mailer,
        private readonly string $url,
        private readonly int $expireMinutes = 60,
    ) {
    }

    /**
     * @param array<string, mixed> $credentials
     */
    public function sendResetLink(array $credentials): string
    {
        $email = $credentials['email'] ?? null;

        if (! is_string($email) || $email === '') {
            return self::RESET_LINK_FAILED;
        }

        $user = $this->provider->retrieveByCredentials(['email' => $email]);

        if (! $user instanceof CanResetPassword) {
            return self::RESET_LINK_FAILED;
        }

        if ($this->tokens->recentlyCreated($email)) {
            return self::RESET_THROTTLED;
        }

        $token = $this->tokens->create($email);
        $url = rtrim($this->url, '/').'/reset-password/'.$token.'?email='.urlencode($email);

        $this->mailer->to($user->getEmailForPasswordReset())->send(
            new ResetPassword($user->getEmailForPasswordReset(), $url, $this->expireMinutes),
        );

        return self::RESET_LINK_SENT;
    }

    /**
     * @param array<string, mixed> $credentials
     * @param Closure(CanResetPassword&Authenticatable, string): void $callback
     */
    public function reset(array $credentials, Closure $callback): string
    {
        $email = $credentials['email'] ?? null;
        $token = $credentials['token'] ?? null;
        $password = $credentials['password'] ?? null;

        if (! is_string($email) || ! is_string($token) || ! is_string($password)) {
            return self::INVALID_TOKEN;
        }

        if (! $this->tokens->exists($email, $token)) {
            return self::INVALID_TOKEN;
        }

        $user = $this->provider->retrieveByCredentials(['email' => $email]);

        if (! $user instanceof CanResetPassword) {
            return self::RESET_LINK_FAILED;
        }

        $callback($user, $password);

        $this->tokens->delete($email);

        return self::PASSWORD_RESET;
    }

    public function tokens(): TokenRepository
    {
        return $this->tokens;
    }
}
