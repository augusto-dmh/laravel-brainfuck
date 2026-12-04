<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Http;

use InvalidArgumentException;
use JsonException;

final class Response
{
    /** @var array<string, string> */
    private array $headers;

    /** @var array<string, Cookie> */
    private array $cookies = [];

    /**
     * @param array<string, string> $headers
     */
    public function __construct(private string $body = '', private int $status = 200, array $headers = [])
    {
        $this->assertValidStatus($status);
        $this->headers = [];
        foreach ($headers as $name => $value) {
            $this->headers[$this->assertValidHeaderName($name)] = $this->assertValidHeaderValue($value);
        }
    }

    /**
     * @param array<string, string> $headers
     */
    public static function text(string $body, int $status = 200, array $headers = []): self
    {
        $response = new self($body, $status, $headers);

        return self::withDefaultContentType($response, 'text/plain; charset=UTF-8');
    }

    /**
     * @param array<string, string> $headers
     */
    public static function html(string $body, int $status = 200, array $headers = []): self
    {
        $response = new self($body, $status, $headers);

        return self::withDefaultContentType($response, 'text/html; charset=UTF-8');
    }

    /**
     * @param array<string, string> $headers
     */
    public static function json(mixed $data, int $status = 200, array $headers = []): self
    {
        try {
            $body = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $e) {
            throw new InvalidArgumentException('Unable to encode JSON response: '.$e->getMessage(), 0, $e);
        }

        $response = new self($body, $status, $headers);

        return self::withDefaultContentType($response, 'application/json');
    }

    public static function redirect(string $location, int $status = 302): self
    {
        return new self('', $status, ['Location' => $location]);
    }

    public static function notFound(string $body = 'Not Found'): self
    {
        return new self($body, 404);
    }

    public static function noContent(): self
    {
        return new self('', 204);
    }

    public function body(): string
    {
        return $this->body;
    }

    public function status(): int
    {
        return $this->status;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function header(string $name): ?string
    {
        $lookup = strtolower($name);
        foreach ($this->headers as $headerName => $value) {
            if (strtolower($headerName) === $lookup) {
                return $value;
            }
        }

        return null;
    }

    public function withHeader(string $name, string $value): self
    {
        $clone = clone $this;
        $name = $this->assertValidHeaderName($name);
        $value = $this->assertValidHeaderValue($value);

        foreach ($clone->headers as $existing => $_) {
            if (strtolower($existing) === strtolower($name)) {
                unset($clone->headers[$existing]);
            }
        }
        $clone->headers[$name] = $value;

        return $clone;
    }

    public function withStatus(int $status): self
    {
        $this->assertValidStatus($status);
        $clone = clone $this;
        $clone->status = $status;

        return $clone;
    }

    public function withCookie(Cookie $cookie): self
    {
        $clone = clone $this;
        $clone->cookies[$cookie->name()] = $cookie;

        return $clone;
    }

    public function withoutCookie(string $name): self
    {
        $clone = clone $this;
        unset($clone->cookies[$name]);

        return $clone;
    }

    /**
     * @return array<string, Cookie>
     */
    public function cookies(): array
    {
        return $this->cookies;
    }

    public function cookie(string $name): ?Cookie
    {
        return $this->cookies[$name] ?? null;
    }

    public function send(): void
    {
        if (! headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                header($name.': '.$value, false);
            }
            foreach ($this->cookies as $cookie) {
                header('Set-Cookie: '.$cookie->toHeader(), false);
            }
        }

        echo $this->body;
    }

    private function assertValidStatus(int $status): void
    {
        if ($status < 100 || $status > 599) {
            throw new InvalidArgumentException("Invalid HTTP status: {$status}");
        }
    }

    private static function withDefaultContentType(self $response, string $contentType): self
    {
        if ($response->header('Content-Type') !== null) {
            return $response;
        }

        return $response->withHeader('Content-Type', $contentType);
    }

    private function assertValidHeaderName(string $name): string
    {
        if ($name === '' || preg_match("/[\r\n]/", $name) === 1) {
            throw new InvalidArgumentException('Invalid HTTP header name.');
        }

        return $name;
    }

    private function assertValidHeaderValue(string $value): string
    {
        if (preg_match("/[\r\n]/", $value) === 1) {
            throw new InvalidArgumentException('Invalid HTTP header value.');
        }

        return $value;
    }
}
