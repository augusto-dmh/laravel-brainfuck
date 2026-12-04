<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Auth;

use Laravel\Brainfuck\Http\Cookie;
use Laravel\Brainfuck\Http\CookieJar;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Session\Store;

/**
 * Session-backed authentication with an optional remember-me cookie.
 */
final class SessionGuard
{
    private ?Authenticatable $user = null;

    private bool $resolved = false;

    private bool $viaRemember = false;

    public function __construct(
        private readonly UserProvider $provider,
        private readonly Request $request,
        private readonly CookieJar $cookies,
        private readonly string $name = 'web',
        private readonly int $rememberFor = 34560000,
    ) {
    }

    public function user(): ?Authenticatable
    {
        if ($this->resolved) {
            return $this->user;
        }

        $this->resolved = true;

        $id = $this->session()->get($this->sessionKey());

        if (is_int($id) || is_string($id)) {
            $user = $this->provider->retrieveById($id);

            if ($user !== null) {
                return $this->user = $user;
            }

            $this->session()->forget($this->sessionKey());
        }

        return $this->user = $this->userFromRememberCookie();
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    public function guest(): bool
    {
        return ! $this->check();
    }

    public function id(): int|string|null
    {
        return $this->user()?->getAuthIdentifier();
    }

    public function login(Authenticatable $user, bool $remember = false): void
    {
        $this->session()->put($this->sessionKey(), $user->getAuthIdentifier());
        $this->session()->regenerate();

        $this->user = $user;
        $this->resolved = true;

        if ($remember) {
            $this->queueRememberCookie($user);
        } else {
            $this->cookies->forget($this->rememberCookieName());
        }
    }

    public function loginUsingId(int|string $id, bool $remember = false): bool
    {
        $user = $this->provider->retrieveById($id);

        if ($user === null) {
            return false;
        }

        $this->login($user, $remember);

        return true;
    }

    /**
     * @param array<string, mixed> $credentials
     */
    public function attempt(array $credentials, bool $remember = false): bool
    {
        $user = $this->provider->retrieveByCredentials($credentials);

        if ($user === null || ! $this->provider->validateCredentials($user, $credentials)) {
            return false;
        }

        $this->login($user, $remember);

        return true;
    }

    /**
     * @param array<string, mixed> $credentials
     */
    public function validate(array $credentials): bool
    {
        $user = $this->provider->retrieveByCredentials($credentials);

        return $user !== null && $this->provider->validateCredentials($user, $credentials);
    }

    public function logout(): void
    {
        $user = $this->user();

        $this->session()->forget($this->sessionKey());
        $this->session()->regenerate();
        $this->session()->regenerateToken();

        if ($user !== null) {
            $this->provider->updateRememberToken($user, null);
        }

        $this->cookies->forget($this->rememberCookieName());

        $this->user = null;
        $this->resolved = true;
        $this->viaRemember = false;
    }

    public function viaRemember(): bool
    {
        return $this->viaRemember;
    }

    public function setUser(Authenticatable $user): void
    {
        $this->user = $user;
        $this->resolved = true;
    }

    public function sessionKey(): string
    {
        return 'login_'.$this->name.'_'.sha1(static::class);
    }

    public function rememberCookieName(): string
    {
        return 'remember_'.$this->name.'_'.sha1(static::class);
    }

    private function userFromRememberCookie(): ?Authenticatable
    {
        $cookie = $this->request->cookie($this->rememberCookieName());

        if ($cookie === null || $cookie === '') {
            return null;
        }

        $parts = explode('|', $cookie, 2);

        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }

        $user = $this->provider->retrieveByToken($parts[0], $parts[1]);

        if ($user === null) {
            return null;
        }

        $this->session()->put($this->sessionKey(), $user->getAuthIdentifier());
        $this->viaRemember = true;

        return $user;
    }

    private function queueRememberCookie(Authenticatable $user): void
    {
        $token = bin2hex(random_bytes(30));

        $this->provider->updateRememberToken($user, $token);

        $this->cookies->queue(new Cookie(
            $this->rememberCookieName(),
            $user->getAuthIdentifier().'|'.$token,
            time() + $this->rememberFor,
            '/',
            '',
            false,
            true,
            'Lax',
        ));
    }

    private function session(): Store
    {
        return $this->request->session();
    }
}
