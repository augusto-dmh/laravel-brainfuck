<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Http;

use InvalidArgumentException;

/**
 * An HTTP cookie with sensible defaults.
 */
final class Cookie
{
    private string $name;

    private string $value;

    private int $expires;

    private string $path;

    private string $domain;

    private bool $secure;

    private bool $httpOnly;

    /** @var 'Lax'|'Strict'|'None' */
    private string $sameSite;

    public function __construct(
        string $name,
        string $value = '',
        int $expires = 0,
        string $path = '/',
        string $domain = '',
        bool $secure = false,
        bool $httpOnly = true,
        string $sameSite = 'Lax',
    ) {
        if (preg_match("/^[!#$%&'*+\\-.^_`|~0-9A-Za-z]+$/", $name) !== 1) {
            throw new InvalidArgumentException("Invalid cookie name [{$name}].");
        }

        if (preg_match('/[\r\n;]/', $value) === 1) {
            throw new InvalidArgumentException('A cookie value may not contain control characters or semicolons.');
        }

        $normalized = ucfirst(strtolower($sameSite));

        if (! in_array($normalized, ['Lax', 'Strict', 'None'], true)) {
            throw new InvalidArgumentException("Invalid SameSite value [{$sameSite}].");
        }

        if ($normalized === 'None' && ! $secure) {
            throw new InvalidArgumentException('SameSite=None cookies must be secure.');
        }

        $this->name = $name;
        $this->value = $value;
        $this->expires = $expires;
        $this->path = $path;
        $this->domain = $domain;
        $this->secure = $secure;
        $this->httpOnly = $httpOnly;
        $this->sameSite = $normalized;
    }

    public static function forget(string $name, string $path = '/', string $domain = ''): self
    {
        return new self($name, '', time() - 3600, $path, $domain);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function value(): string
    {
        return $this->value;
    }

    public function expires(): int
    {
        return $this->expires;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function domain(): string
    {
        return $this->domain;
    }

    public function isSecure(): bool
    {
        return $this->secure;
    }

    public function isHttpOnly(): bool
    {
        return $this->httpOnly;
    }

    public function sameSite(): string
    {
        return $this->sameSite;
    }

    public function withExpires(int $expires): self
    {
        $clone = clone $this;
        $clone->expires = $expires;

        return $clone;
    }

    public function toHeader(): string
    {
        $header = $this->name.'='.rawurlencode($this->value);

        if ($this->expires !== 0) {
            $header .= '; Expires='.gmdate('D, d M Y H:i:s \G\M\T', $this->expires);
            $header .= '; Max-Age='.max(0, $this->expires - time());
        }

        if ($this->path !== '') {
            $header .= '; Path='.$this->path;
        }

        if ($this->domain !== '') {
            $header .= '; Domain='.$this->domain;
        }

        if ($this->secure) {
            $header .= '; Secure';
        }

        if ($this->httpOnly) {
            $header .= '; HttpOnly';
        }

        $header .= '; SameSite='.$this->sameSite;

        return $header;
    }
}
