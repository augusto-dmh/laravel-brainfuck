<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Auth;

use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Hashing\Hasher;
use Laravel\Brainfuck\Http\CookieJar;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Support\Arr;
use RuntimeException;

/**
 * Resolves configured guards and providers.
 */
final class AuthManager
{
    public function __construct(private readonly Application $application)
    {
    }

    public function guard(?string $name = null): SessionGuard
    {
        $name ??= $this->defaultGuard();

        $guardConfig = $this->application->config()->get('auth.guards.'.$name);
        $guardConfig = is_array($guardConfig) ? $guardConfig : [];

        $driver = $guardConfig['driver'] ?? 'session';

        if ($driver !== 'session') {
            throw new RuntimeException("Unsupported guard driver [{$driver}].");
        }

        $providerName = $guardConfig['provider'] ?? 'users';
        $providerName = is_string($providerName) ? $providerName : 'users';

        $provider = $this->createProvider($providerName);

        $request = $this->application->make(Request::class);
        $cookies = $this->application->make(CookieJar::class);

        if (! $request instanceof Request) {
            throw new RuntimeException('No request is bound. Start a session before authenticating.');
        }

        if (! $request->hasSession()) {
            throw new RuntimeException('No session is attached to the request.');
        }

        if (! $cookies instanceof CookieJar) {
            throw new RuntimeException('The cookie jar could not be resolved.');
        }

        return new SessionGuard(
            $provider,
            $request,
            $cookies,
            $name,
            $this->rememberFor(),
        );
    }

    public function user(): ?Authenticatable
    {
        return $this->guard()->user();
    }

    public function check(): bool
    {
        return $this->guard()->check();
    }

    public function guest(): bool
    {
        return ! $this->check();
    }

    public function id(): int|string|null
    {
        return $this->guard()->id();
    }

    public function login(Authenticatable $user, bool $remember = false): void
    {
        $this->guard()->login($user, $remember);
    }

    public function logout(): void
    {
        $this->guard()->logout();
    }

    /**
     * @param array<string, mixed> $credentials
     */
    public function attempt(array $credentials, bool $remember = false): bool
    {
        return $this->guard()->attempt($credentials, $remember);
    }

    /**
     * @param array<string, mixed> $credentials
     */
    public function validate(array $credentials): bool
    {
        return $this->guard()->validate($credentials);
    }

    public function defaultGuard(): string
    {
        $name = $this->application->config()->get('auth.defaults.guard', 'web');

        return is_string($name) && $name !== '' ? $name : 'web';
    }

    public function provider(?string $name = null): UserProvider
    {
        $name ??= $this->defaultProvider();

        return $this->createProvider($name);
    }

    public function defaultProvider(): string
    {
        $name = $this->application->config()->get('auth.defaults.provider', 'users');

        return is_string($name) && $name !== '' ? $name : 'users';
    }

    private function createProvider(string $name): UserProvider
    {
        $config = $this->application->config()->get('auth.providers.'.$name);
        $config = is_array($config) ? $config : [];

        $driver = $config['driver'] ?? 'eloquent';

        if ($driver !== 'eloquent') {
            throw new RuntimeException("Unsupported user provider [{$driver}].");
        }

        $modelClass = $config['model'] ?? null;

        if (! is_string($modelClass) || ! class_exists($modelClass)) {
            throw new RuntimeException("The user model for provider [{$name}] does not exist.");
        }

        $model = new $modelClass();

        if (! $model instanceof Model || ! $model instanceof Authenticatable) {
            throw new RuntimeException("The user model [{$modelClass}] must extend Model and implement Authenticatable.");
        }

        $hasher = $this->application->make(Hasher::class);

        if (! $hasher instanceof Hasher) {
            throw new RuntimeException('The hasher could not be resolved.');
        }

        return new EloquentUserProvider($model, $hasher);
    }

    private function rememberFor(): int
    {
        $minutes = $this->application->config()->get('auth.remember', 576000);
        $minutes = is_int($minutes) && $minutes > 0 ? $minutes : 576000;

        return $minutes * 60;
    }
}
