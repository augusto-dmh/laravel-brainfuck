<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Http\Client;

use InvalidArgumentException;
use JsonException;

/**
 * A response returned by the HTTP client.
 */
final class ClientResponse
{
    /**
     * @param  array<string, list<string>>  $headers
     */
    public function __construct(
        private readonly int $status,
        private readonly array $headers,
        private readonly string $body,
    ) {
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    /**
     * @return array<string, mixed>
     */
    public function json(): array
    {
        try {
            $decoded = json_decode($this->body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('The response body is not valid JSON.', 0, $exception);
        }

        if (! is_array($decoded)) {
            throw new InvalidArgumentException('The response JSON is not an object or array.');
        }

        return $decoded;
    }

    public function header(string $name): ?string
    {
        $values = $this->headers[strtolower($name)] ?? [];

        return $values === [] ? null : $values[0];
    }

    /**
     * @return array<string, list<string>>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function successful(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    public function ok(): bool
    {
        return $this->status === 200;
    }

    public function redirect(): bool
    {
        return $this->status >= 300 && $this->status < 400;
    }

    public function clientError(): bool
    {
        return $this->status >= 400 && $this->status < 500;
    }

    public function serverError(): bool
    {
        return $this->status >= 500;
    }

    public function failed(): bool
    {
        return $this->serverError();
    }

    public function throw(): self
    {
        if ($this->clientError() || $this->failed()) {
            throw new RequestException($this, "HTTP request failed with status {$this->status}.");
        }

        return $this;
    }
}
