<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Http;

/**
 * Collects cookies during a request so middleware and guards can queue them
 * without holding a reference to the final response.
 */
final class CookieJar
{
    /** @var array<string, Cookie> */
    private array $queued = [];

    public function queue(Cookie $cookie): Cookie
    {
        $this->queued[$cookie->name()] = $cookie;

        return $cookie;
    }

    public function forget(string $name, string $path = '/', string $domain = ''): Cookie
    {
        return $this->queue(Cookie::forget($name, $path, $domain));
    }

    /** @return list<Cookie> */
    public function queued(): array
    {
        return array_values($this->queued);
    }

    public function flush(): void
    {
        $this->queued = [];
    }
}
