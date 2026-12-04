<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Auth\Passwords;

use Laravel\Brainfuck\Auth\AuthManager;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Mail\MailManager;
use RuntimeException;

/**
 * Resolves configured password brokers.
 */
final class PasswordBrokerManager
{
    /** @var array<string, PasswordBroker> */
    private array $brokers = [];

    public function __construct(private readonly Application $application)
    {
    }

    public function broker(?string $name = null): PasswordBroker
    {
        $name ??= $this->defaultBroker();

        if (isset($this->brokers[$name])) {
            return $this->brokers[$name];
        }

        return $this->brokers[$name] = $this->createBroker($name);
    }

    public function defaultBroker(): string
    {
        $name = $this->application->config()->get('auth.defaults.passwords', 'users');

        return is_string($name) && $name !== '' ? $name : 'users';
    }

    public function forgetBroker(?string $name = null): void
    {
        unset($this->brokers[$name ?? $this->defaultBroker()]);
    }

    /**
     * Forward broker calls (sendResetLink, reset, ...) to the default broker.
     *
     * @param array<int, mixed> $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        return $this->broker()->{$method}(...$arguments);
    }

    private function createBroker(string $name): PasswordBroker
    {
        $config = $this->application->config()->get('auth.passwords.'.$name);

        if (! is_array($config)) {
            throw new RuntimeException("Password broker [{$name}] is not configured.");
        }

        $providerName = $config['provider'] ?? 'users';
        $providerName = is_string($providerName) && $providerName !== '' ? $providerName : 'users';

        $table = $config['table'] ?? 'password_reset_tokens';
        $table = is_string($table) && $table !== '' ? $table : 'password_reset_tokens';

        $expire = $config['expire'] ?? 60;
        $expire = is_int($expire) && $expire > 0 ? $expire : 60;

        $throttle = $config['throttle'] ?? 60;
        $throttle = is_int($throttle) && $throttle >= 0 ? $throttle : 60;

        $auth = $this->application->make(AuthManager::class);

        if (! $auth instanceof AuthManager) {
            throw new RuntimeException('The auth manager could not be resolved.');
        }

        $mail = $this->application->make(MailManager::class);

        if (! $mail instanceof MailManager) {
            throw new RuntimeException('The mail manager could not be resolved.');
        }

        return new PasswordBroker(
            new DatabaseTokenRepository($this->application->db()->connection(), $table, $expire, $throttle),
            $auth->provider($providerName),
            $mail->mailer(),
            $this->url(),
            $expire,
        );
    }

    private function url(): string
    {
        $url = $this->application->config()->get('app.url', 'http://localhost');

        return is_string($url) && $url !== '' ? $url : 'http://localhost';
    }
}
