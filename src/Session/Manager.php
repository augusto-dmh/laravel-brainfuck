<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Session;

use Laravel\Brainfuck\Http\Cookie;
use Laravel\Brainfuck\Http\Request;

/**
 * Starts sessions from request cookies and persists them back to the handler.
 */
final class Manager
{
    public function __construct(
        private readonly Handler $handler,
        private readonly string $cookieName = 'brainfuck_session',
        private readonly int $lifetime = 7200,
        private readonly string $path = '/',
        private readonly string $domain = '',
        private readonly bool $secure = false,
        private readonly bool $httpOnly = true,
        private readonly string $sameSite = 'Lax',
    ) {
    }

    public function start(Request $request): Store
    {
        $id = $request->cookie($this->cookieName);

        if ($id === null || ! self::validId($id)) {
            $id = self::generateId();
        }

        $store = new Store($id, $this->handler->read($id) ?? []);
        $store->ageFlashData();

        return $store;
    }

    public function save(Store $store): void
    {
        $this->handler->write($store->id(), $store->all());

        $previous = $store->previousId();

        if ($previous !== null && $previous !== $store->id()) {
            $this->handler->destroy($previous);
        }

        $store->clearPreviousId();
    }

    public function destroy(Store $store): void
    {
        $this->handler->destroy($store->id());
    }

    public function cookie(Store $store): Cookie
    {
        return new Cookie(
            $this->cookieName,
            $store->id(),
            time() + $this->lifetime,
            $this->path,
            $this->domain,
            $this->secure,
            $this->httpOnly,
            $this->sameSite,
        );
    }

    public function handler(): Handler
    {
        return $this->handler;
    }

    public static function generateId(): string
    {
        return bin2hex(random_bytes(20));
    }

    public static function validId(string $id): bool
    {
        return preg_match('/^[a-f0-9]{40}$/', $id) === 1;
    }
}
