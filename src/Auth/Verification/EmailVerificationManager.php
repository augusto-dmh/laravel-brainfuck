<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Auth\Verification;

use Laravel\Brainfuck\Auth\AuthManager;
use Laravel\Brainfuck\Auth\Passwords\DatabaseTokenRepository;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Mail\MailManager;
use RuntimeException;

/**
 * Resolves the configured email verifier.
 */
final class EmailVerificationManager
{
    private ?EmailVerifier $verifier = null;

    public function __construct(private readonly Application $application)
    {
    }

    public function verifier(): EmailVerifier
    {
        if ($this->verifier !== null) {
            return $this->verifier;
        }

        $config = $this->application->config()->get('auth.verification');
        $config = is_array($config) ? $config : [];

        $providerName = $config['provider'] ?? 'users';
        $providerName = is_string($providerName) && $providerName !== '' ? $providerName : 'users';

        $table = $config['table'] ?? 'email_verification_tokens';
        $table = is_string($table) && $table !== '' ? $table : 'email_verification_tokens';

        $expire = $config['expire'] ?? 1440;
        $expire = is_int($expire) && $expire > 0 ? $expire : 1440;

        $auth = $this->application->make(AuthManager::class);

        if (! $auth instanceof AuthManager) {
            throw new RuntimeException('The auth manager could not be resolved.');
        }

        $mail = $this->application->make(MailManager::class);

        if (! $mail instanceof MailManager) {
            throw new RuntimeException('The mail manager could not be resolved.');
        }

        return $this->verifier = new EmailVerifier(
            new DatabaseTokenRepository($this->application->db()->connection(), $table, $expire, 0),
            $auth->provider($providerName),
            $mail->mailer(),
            $this->url(),
            $expire,
        );
    }

    public function forget(): void
    {
        $this->verifier = null;
    }

    /**
     * Forward verifier calls (send, verify, ...) to the resolved verifier.
     *
     * @param array<int, mixed> $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        return $this->verifier()->{$method}(...$arguments);
    }

    private function url(): string
    {
        $url = $this->application->config()->get('app.url', 'http://localhost');

        return is_string($url) && $url !== '' ? $url : 'http://localhost';
    }
}
